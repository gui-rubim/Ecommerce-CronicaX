"""O motivo de o projeto existir: várias pessoas disputando o mesmo estoque.

Cada comprador usa a própria conexão com o PostgreSQL, como na vida real.
"""

import time
from collections.abc import Callable, Sequence
from concurrent.futures import ThreadPoolExecutor
from datetime import UTC, datetime, timedelta
from threading import Barrier
from uuid import UUID, uuid4

import pytest
from fastapi.testclient import TestClient
from sqlalchemy import Engine, select, text, update
from sqlalchemy.orm import Session

from estoque.erros import ErroDeNegocio, EstoqueInsuficiente, PedidoNaoPermiteAcao
from estoque.main import app
from estoque.modelos import Pedido, Produto, StatusPedido
from estoque.servicos.pedidos import cancelar_pedido, criar_pedido, liberar_reservas_vencidas

from .apoio import ENDERECO, contar_pedidos, criar_usuarios, quantidade_de
from .conftest import CriarProduto


def ao_mesmo_tempo[T](acoes: Sequence[Callable[[], T]]) -> list[T | ErroDeNegocio]:
    """Alinha todas as ações na largada e dispara juntas."""
    largada = Barrier(len(acoes))

    def correr(acao: Callable[[], T]) -> T | ErroDeNegocio:
        largada.wait(timeout=10)
        try:
            return acao()
        except ErroDeNegocio as erro:
            return erro

    with ThreadPoolExecutor(len(acoes)) as executor:
        return list(executor.map(correr, acoes))


def comprar(
    engine: Engine, usuario_id: int, quantidades: dict[int, int], chave: UUID | None = None
) -> int:
    with Session(engine) as sessao, sessao.begin():
        pedido = criar_pedido(
            sessao,
            usuario_id=usuario_id,
            chave=chave or uuid4(),
            quantidades=quantidades,
            endereco=ENDERECO,
        )
        return pedido.id


def test_o_problema_versao_ingenua_vende_a_mesma_unidade_duas_vezes(
    engine: Engine, sessao: Session, criar_produto: CriarProduto
) -> None:
    """Ler, conferir no Python e só depois gravar. É o erro que o projeto evita."""
    produto_id = criar_produto(quantidade=1).id
    os_dois_leram = Barrier(2)

    def comprar_ingenuo() -> bool:
        with Session(engine) as propria, propria.begin():
            produto = propria.scalars(select(Produto).where(Produto.id == produto_id)).one()
            os_dois_leram.wait(timeout=10)
            if produto.quantidade < 1:
                return False
            produto.quantidade -= 1
            return True

    assert ao_mesmo_tempo([comprar_ingenuo] * 2) == [True, True], "vendeu 2 tendo só 1"


def test_ultima_unidade_tem_um_comprador_so(
    cliente: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    """Pela API, do jeito que o site faz."""
    produto_id = criar_produto("iPhone", quantidade=1).id
    clientes = [TestClient(app, "https://testserver") for _ in range(2)]
    for numero, pessoa in enumerate(clientes):
        conta = {"nome": "Teste", "email": f"c{numero}@example.com", "senha": "senha-de-teste"}
        assert pessoa.post("/api/conta", json=conta).status_code == 201

    def pedir(pessoa: TestClient) -> int:
        corpo = {
            "chave": str(uuid4()),
            "itens": [{"produto_id": produto_id, "quantidade": 1}],
            "endereco": ENDERECO,
        }
        return int(pessoa.post("/api/pedidos", json=corpo).status_code)

    respostas = ao_mesmo_tempo([lambda p=pessoa: pedir(p) for pessoa in clientes])

    assert sorted(respostas) == [201, 409]  # type: ignore[type-var]
    assert quantidade_de(sessao, produto_id) == 0
    assert contar_pedidos(sessao) == 1


def test_segunda_compra_espera_a_primeira_terminar(
    engine: Engine, sessao: Session, criar_produto: CriarProduto
) -> None:
    """Ordem forçada: a compra A baixa o estoque e fica com a transação aberta."""
    produto_id = criar_produto(quantidade=1).id
    ana, bia = criar_usuarios(sessao, 2)

    with ThreadPoolExecutor(1) as executor, Session(engine) as compra_a:
        criar_pedido(
            compra_a, usuario_id=ana, chave=uuid4(), quantidades={produto_id: 1}, endereco=ENDERECO
        )
        compra_b = executor.submit(comprar, engine, bia, {produto_id: 1})
        esperar_por_trava(engine)
        assert not compra_b.done()

        compra_a.commit()

        with pytest.raises(EstoqueInsuficiente):
            compra_b.result(timeout=10)
    assert quantidade_de(sessao, produto_id) == 0


def esperar_por_trava(engine: Engine) -> None:
    consulta = text(
        "SELECT count(*) FROM pg_stat_activity"
        " WHERE datname = current_database() AND wait_event_type = 'Lock'"
    )
    limite = time.monotonic() + 10
    while time.monotonic() < limite:
        with engine.connect() as conexao:
            if conexao.scalar(consulta):
                return
        time.sleep(0.01)
    raise AssertionError("a segunda compra não ficou esperando a primeira")


def test_cinquenta_compradores_para_dez_unidades(
    engine: Engine, sessao: Session, criar_produto: CriarProduto
) -> None:
    produto_id = criar_produto(quantidade=10).id
    compradores = criar_usuarios(sessao, 50)

    resultados = ao_mesmo_tempo(
        [lambda c=comprador: comprar(engine, c, {produto_id: 1}) for comprador in compradores]
    )

    assert sum(isinstance(resultado, int) for resultado in resultados) == 10
    assert sum(isinstance(resultado, EstoqueInsuficiente) for resultado in resultados) == 40
    assert quantidade_de(sessao, produto_id) == 0
    assert contar_pedidos(sessao) == 10


def test_produtos_em_ordem_trocada_nao_travam_um_ao_outro(
    engine: Engine, sessao: Session, criar_produto: CriarProduto
) -> None:
    a, b = criar_produto(quantidade=100).id, criar_produto(quantidade=100).id
    compradores = criar_usuarios(sessao, 40)

    # Um deadlock apareceria aqui como erro do banco e derrubaria o teste.
    resultados = ao_mesmo_tempo(
        [
            lambda c=comprador, i=indice: comprar(
                engine, c, {a: 1, b: 1} if i % 2 else {b: 1, a: 1}
            )
            for indice, comprador in enumerate(compradores)
        ]
    )

    assert all(isinstance(resultado, int) for resultado in resultados)
    assert (quantidade_de(sessao, a), quantidade_de(sessao, b)) == (60, 60)


def test_clique_duplo_cria_um_pedido_so(
    engine: Engine, sessao: Session, criar_produto: CriarProduto
) -> None:
    produto_id = criar_produto(quantidade=10).id
    (ana,) = criar_usuarios(sessao, 1)
    chave = uuid4()

    ids = ao_mesmo_tempo([lambda: comprar(engine, ana, {produto_id: 1}, chave)] * 5)

    assert len(set(ids)) == 1
    assert quantidade_de(sessao, produto_id) == 9


def test_cancelar_e_expirar_juntos_devolve_o_estoque_uma_vez(
    engine: Engine, sessao: Session, criar_produto: CriarProduto
) -> None:
    produto_id = criar_produto(quantidade=3).id
    (ana,) = criar_usuarios(sessao, 1)
    pedido_id = comprar(engine, ana, {produto_id: 3})
    sessao.execute(update(Pedido).values(reserva_expira_em=datetime.now(UTC) - timedelta(1)))
    sessao.commit()

    def cancelar() -> int:
        with Session(engine) as propria, propria.begin():
            cancelar_pedido(propria, usuario_id=ana, pedido_id=pedido_id)
            return 1

    def expirar() -> int:
        with Session(engine) as propria:
            return liberar_reservas_vencidas(propria)

    resultados = ao_mesmo_tempo([cancelar, expirar] * 5)

    encerramentos = [r for r in resultados if isinstance(r, int)]
    assert sum(encerramentos) == 1
    assert all(isinstance(r, int | PedidoNaoPermiteAcao) for r in resultados)
    assert quantidade_de(sessao, produto_id) == 3
    assert contar_pedidos(sessao, StatusPedido.AGUARDANDO_PAGAMENTO) == 0
