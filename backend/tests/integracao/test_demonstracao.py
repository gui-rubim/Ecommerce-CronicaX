from collections.abc import Iterator
from pathlib import Path

import pytest
from fastapi.testclient import TestClient
from sqlalchemy import func, select
from sqlalchemy.orm import Session

from estoque import demonstracao
from estoque.config import Configuracao
from estoque.main import app
from estoque.modelos import Papel, Produto, Usuario
from estoque.rotas.demonstracao import modo_demonstracao
from estoque.servicos.contas import criar_usuario

from .apoio import quantidade_de
from .conftest import CriarProduto
from .test_pedidos import comprar


@pytest.fixture
def ligada(cliente: TestClient) -> Iterator[None]:
    app.dependency_overrides[modo_demonstracao] = lambda: True
    yield


def entrar(cliente: TestClient, papel: str) -> TestClient:
    assert cliente.post("/api/demonstracao/entrar", json={"papel": papel}).status_code == 200
    return cliente


def test_vem_desligada(cliente: TestClient) -> None:
    app.dependency_overrides[modo_demonstracao] = lambda: False

    assert cliente.get("/api/demonstracao").json() == {"ativa": False}
    assert cliente.post("/api/demonstracao/entrar", json={"papel": "admin"}).status_code == 404
    assert Configuracao.model_fields["modo_demonstracao"].default is False


def test_desligada_nao_apaga_nada(
    monkeypatch: pytest.MonkeyPatch, sessao: Session, criar_produto: CriarProduto
) -> None:
    criar_produto()
    monkeypatch.setattr(
        demonstracao, "obter_configuracao", lambda: Configuracao(modo_demonstracao=False)
    )
    monkeypatch.setattr(demonstracao, "restaurar", lambda _: pytest.fail("não podia restaurar"))

    assert "Nada foi alterado" in demonstracao.principal()


@pytest.mark.usefixtures("ligada")
def test_cada_visitante_tem_a_propria_conta(
    cliente: TestClient, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=5)
    outro = TestClient(app, "https://testserver")
    assert entrar(cliente, "cliente").get("/api/conta").json()["papel"] == "cliente"
    entrar(outro, "cliente")

    pedido = comprar(cliente, (produto.id, 1)).json()

    assert outro.get(f"/api/pedidos/{pedido['id']}").status_code == 404
    assert outro.get("/api/painel/resumo").status_code == 403


@pytest.mark.usefixtures("ligada")
def test_administrador_de_demonstracao_nao_ve_endereco(
    cliente: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=5, categoria="audio")
    pedido = comprar(entrar(cliente, "cliente"), (produto.id, 1)).json()
    entrar(cliente, "admin")
    entrar(cliente, "admin")

    lista = cliente.get("/api/painel/pedidos")
    cancelado = cliente.post(f"/api/painel/pedidos/{pedido['id']}/cancelar")

    assert lista.json()[0]["endereco"] is None
    assert "Ana Teste" not in lista.text + cancelado.text
    admins = select(func.count()).select_from(Usuario).where(Usuario.papel == Papel.ADMIN)
    assert sessao.scalars(admins).one() == 1
    novo = {"sku": "X-1", "nome": "Teste", "preco_centavos": 1, "categoria": "audio"}
    de_fora = novo | {"imagem_url": "https://outro.example/foto.png"}
    assert cliente.post("/api/painel/produtos", json=de_fora).status_code == 403
    assert cliente.post("/api/painel/produtos", json=novo).status_code == 201


@pytest.mark.usefixtures("ligada")
def test_restaurar_desfaz_a_bagunca_e_preserva_administradores(
    cliente: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    baguncado = criar_produto("Produto do visitante", quantidade=9)
    comprar(entrar(cliente, "cliente"), (baguncado.id, 1))
    criar_usuario(
        sessao, nome="Dona", email="dona@example.com", senha="senha-da-dona", papel=Papel.ADMIN
    )

    for _ in range(2):
        demonstracao.restaurar(sessao)
        sessao.commit()

    assert cliente.get("/api/conta").status_code == 401, "o visitante antigo não existe mais"
    produtos = {p.sku: p.id for p in sessao.scalars(select(Produto))}
    assert set(produtos) == {linha[0] for linha in demonstracao.PRODUTOS}
    assert quantidade_de(sessao, produtos["SP-IP128"]) == 1
    # 24 no início, menos nada; 8 menos os 2 vendidos; 15 com a venda cancelada devolvida.
    assert [quantidade_de(sessao, produtos[s]) for s in ("NB-MBA13", "NB-MBP14", "MN-34UW")] == [
        24,
        6,
        15,
    ]
    entrar(cliente, "admin")
    situacoes = [pedido["status"] for pedido in cliente.get("/api/painel/pedidos").json()]
    assert situacoes == ["pago", "pago", "enviado", "cancelado", "entregue", "entregue"]
    dona = {"email": "dona@example.com", "senha": "senha-da-dona"}
    assert cliente.post("/api/conta/entrar", json=dona).status_code == 200


def test_todo_produto_tem_foto() -> None:
    pasta = Path(__file__).parents[3] / "frontend/public/produtos"

    faltando = [
        sku for sku, *_ in demonstracao.PRODUTOS if not (pasta / f"{sku.lower()}.webp").is_file()
    ]

    assert faltando == []
