from collections.abc import Iterator
from uuid import uuid4

import pytest
from fastapi.routing import APIRoute
from fastapi.testclient import TestClient
from sqlalchemy import Engine, update
from sqlalchemy.orm import Session

from estoque.modelos import Pagamento, Papel, Pedido, StatusPagamento, StatusPedido
from estoque.rotas.painel import rotas
from estoque.servicos.contas import abrir_sessao, criar_usuario
from estoque.servicos.pedidos import criar_pedido

from .apoio import ENDERECO, criar_usuarios, quantidade_de
from .conftest import CriarProduto


def entrar_como(cliente: TestClient, sessao: Session, papel: Papel) -> None:
    usuario = criar_usuario(
        sessao, nome="Teste", email=f"{uuid4()}@example.com", senha="senha-de-teste", papel=papel
    )
    cliente.cookies.set("sessao", abrir_sessao(sessao, usuario))
    sessao.commit()


@pytest.fixture
def admin(cliente: TestClient, sessao: Session) -> Iterator[TestClient]:
    entrar_como(cliente, sessao, Papel.ADMIN)
    yield cliente


@pytest.fixture
def pedido_id(engine: Engine, sessao: Session, criar_produto: CriarProduto) -> int:
    produto = criar_produto(quantidade=5, preco_centavos=1_000)
    (cliente,) = criar_usuarios(sessao, 1)
    with Session(engine) as propria, propria.begin():
        return criar_pedido(
            propria,
            usuario_id=cliente,
            chave=uuid4(),
            quantidades={produto.id: 2},
            endereco=ENDERECO,
        ).id


ROTAS = [
    (metodo, rota.path)
    for rota in rotas.routes
    if isinstance(rota, APIRoute)
    for metodo in rota.methods or ()
]


@pytest.mark.parametrize(("metodo", "caminho"), ROTAS)
def test_toda_rota_do_painel_exige_administrador(
    cliente: TestClient, sessao: Session, metodo: str, caminho: str
) -> None:
    url = "/api" + caminho.format(produto_id=1, pedido_id=1, acao="enviar")

    assert cliente.request(metodo, url, json={}).status_code == 401
    entrar_como(cliente, sessao, Papel.CLIENTE)
    assert cliente.request(metodo, url, json={}).status_code == 403


def test_cadastra_abastece_altera_e_desativa(
    admin: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    criar_produto(categoria="audio")
    novo = {"sku": "au-novo", "nome": "Caixa Nova", "preco_centavos": 5_000, "categoria": "audio"}

    criado = admin.post("/api/painel/produtos", json=novo)
    assert criado.status_code == 201
    produto = criado.json()
    assert (produto["sku"], produto["slug"]) == ("AU-NOVO", "caixa-nova-au-novo")
    assert produto["quantidade"] == 0
    assert admin.post("/api/painel/produtos", json=novo).json()["codigo"] == "sku_em_uso"

    caminho = f"/api/painel/produtos/{produto['id']}"
    entrada = {"tipo": "entrada", "variacao": 10, "motivo": "Compra do fornecedor"}
    assert admin.post(f"{caminho}/movimentacoes", json=entrada).json()["quantidade"] == 10
    perda = {"tipo": "ajuste", "variacao": -3, "motivo": "Avaria"}
    assert admin.post(f"{caminho}/movimentacoes", json=perda).json()["quantidade"] == 7
    demais = {"tipo": "ajuste", "variacao": -8, "motivo": "Contagem"}
    assert admin.post(f"{caminho}/movimentacoes", json=demais).status_code == 409
    historico = admin.get(f"{caminho}/movimentacoes").json()
    assert [linha["variacao"] for linha in historico] == [-3, 10]
    assert quantidade_de(sessao, produto["id"]) == 7

    assert admin.patch(caminho, json={"preco_centavos": 4_000}).json()["nome"] == "Caixa Nova"
    assert admin.patch(caminho, json={"ativo": False}).status_code == 200
    assert admin.get(f"/api/produtos/{produto['slug']}").status_code == 404
    assert admin.get("/api/painel/produtos", params={"busca": "au-novo"}).json()["total"] == 1


def test_quantidade_nao_muda_pela_edicao(admin: TestClient, criar_produto: CriarProduto) -> None:
    produto = criar_produto(quantidade=1)

    resposta = admin.patch(f"/api/painel/produtos/{produto.id}", json={"quantidade": 50})

    assert resposta.status_code == 422


@pytest.mark.parametrize(
    "dados",
    [
        {"tipo": "entrada", "variacao": -1, "motivo": "abc"},
        {"tipo": "ajuste", "variacao": 0, "motivo": "abc"},
        {"tipo": "reserva", "variacao": 1, "motivo": "abc"},
        {"tipo": "ajuste", "variacao": 1, "motivo": ""},
    ],
)
def test_movimentacao_invalida(admin: TestClient, dados: dict[str, str | int]) -> None:
    assert admin.post("/api/painel/produtos/1/movimentacoes", json=dados).status_code == 422


def test_pedido_segue_a_ordem_das_etapas(
    admin: TestClient, sessao: Session, pedido_id: int
) -> None:
    def agir(acao: str) -> int:
        return int(admin.post(f"/api/painel/pedidos/{pedido_id}/{acao}").status_code)

    assert agir("enviar") == 409, "não envia sem pagamento"
    sessao.execute(update(Pedido).values(status=StatusPedido.PAGO))
    sessao.commit()
    resumo = admin.get("/api/painel/resumo").json()
    assert (resumo["pedidos_a_enviar"], resumo["vendas_centavos"]) == (1, 6_900)

    assert [agir("entregar"), agir("enviar"), agir("enviar")] == [409, 200, 409]
    assert [agir("entregar"), agir("cancelar")] == [200, 409]
    assert admin.post("/api/painel/pedidos/999/enviar").status_code == 404


def test_loja_cancela_e_o_estoque_volta(admin: TestClient, sessao: Session, pedido_id: int) -> None:
    produto_id = admin.get("/api/painel/pedidos").json()[0]["itens"][0]["produto_id"]
    assert quantidade_de(sessao, produto_id) == 3
    assert admin.get("/api/painel/resumo").json()["estoque_baixo"][0]["quantidade"] == 3

    assert admin.post(f"/api/painel/pedidos/{pedido_id}/cancelar").status_code == 200

    assert quantidade_de(sessao, produto_id) == 5
    assert admin.get("/api/painel/pedidos", params={"status": "pago"}).json() == []


def test_loja_cancela_pedido_pago_e_estorna(
    admin: TestClient, sessao: Session, pedido_id: int
) -> None:
    pedido = sessao.get_one(Pedido, pedido_id)
    produto_id = pedido.itens[0].produto_id
    pedido.status = StatusPedido.PAGO
    pedido.pagamentos.append(Pagamento(valor_centavos=1, status=StatusPagamento.APROVADO))
    sessao.commit()

    cancelado = admin.post(f"/api/painel/pedidos/{pedido_id}/cancelar").json()

    assert (cancelado["status"], cancelado["pagamento"]["status"]) == ("cancelado", "estornado")
    assert cancelado["endereco"]["cidade"] == "São Paulo"
    assert quantidade_de(sessao, produto_id) == 5
    assert admin.post(f"/api/painel/pedidos/{pedido_id}/cancelar").status_code == 409
