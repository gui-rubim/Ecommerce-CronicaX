from datetime import UTC, datetime, timedelta
from typing import Any
from uuid import uuid4

import pytest
from fastapi.testclient import TestClient
from httpx import Response
from sqlalchemy import event, update
from sqlalchemy.orm import Session

from estoque.main import app
from estoque.modelos import ItemPedido, Pedido, StatusPedido

from .apoio import ENDERECO, contar_pedidos, quantidade_de
from .conftest import CriarProduto


def cadastrar(cliente: TestClient) -> TestClient:
    dados = {"nome": "Ana", "email": f"{uuid4()}@example.com", "senha": "senha-de-teste"}
    assert cliente.post("/api/conta", json=dados).status_code == 201
    return cliente


@pytest.fixture
def logado(cliente: TestClient) -> TestClient:
    return cadastrar(cliente)


def comprar(cliente: TestClient, *itens: tuple[int, int], **extra: Any) -> Response:
    corpo = {
        "chave": str(uuid4()),
        "itens": [{"produto_id": id_, "quantidade": qtd} for id_, qtd in itens],
        "endereco": ENDERECO,
    }
    resposta: Response = cliente.post("/api/pedidos", json=corpo | extra)
    return resposta


def vencer_reservas(sessao: Session) -> None:
    sessao.execute(update(Pedido).values(reserva_expira_em=datetime.now(UTC) - timedelta(1)))
    sessao.commit()


def test_compra_reserva_o_estoque_e_congela_o_preco(
    logado: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    monitor = criar_produto("Monitor", quantidade=5, preco_centavos=100_000)
    cabo = criar_produto("Cabo", quantidade=9, preco_centavos=1_000)

    resposta = comprar(logado, (cabo.id, 3), (monitor.id, 1))
    monitor.preco_centavos = 999_999
    sessao.commit()

    assert resposta.status_code == 201
    pedido = logado.get(f"/api/pedidos/{resposta.json()['id']}").json()
    assert pedido["status"] == "aguardando_pagamento"
    assert (pedido["subtotal_centavos"], pedido["total_centavos"]) == (103_000, 107_900)
    assert 1700 < pedido["segundos_para_pagar"] <= 1800
    assert (quantidade_de(sessao, monitor.id), quantidade_de(sessao, cabo.id)) == (4, 6)


def test_um_item_sem_estoque_nao_mexe_nos_outros(
    logado: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    tem = criar_produto(quantidade=5)
    falta = criar_produto(quantidade=1)

    resposta = comprar(logado, (tem.id, 2), (falta.id, 2))

    assert resposta.status_code == 409
    assert resposta.json()["codigo"] == "estoque_insuficiente"
    assert (quantidade_de(sessao, tem.id), quantidade_de(sessao, falta.id)) == (5, 1)
    assert contar_pedidos(sessao) == 0


def test_erro_depois_da_baixa_desfaz_tudo(
    logado: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=1)

    def falhar(*_: object) -> None:
        # Neste ponto o estoque já foi baixado, mas o pedido ainda não foi confirmado.
        raise RuntimeError("falha proposital")

    event.listen(ItemPedido, "before_insert", falhar)
    try:
        sem_estourar = TestClient(app, "https://testserver", raise_server_exceptions=False)
        sem_estourar.cookies = logado.cookies
        assert comprar(sem_estourar, (produto.id, 1)).status_code == 500
    finally:
        event.remove(ItemPedido, "before_insert", falhar)

    assert quantidade_de(sessao, produto.id) == 1
    assert contar_pedidos(sessao) == 0
    assert comprar(logado, (produto.id, 1)).status_code == 201


def test_cancelar_devolve_o_estoque_uma_vez(
    logado: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=2)
    caminho = f"/api/pedidos/{comprar(logado, (produto.id, 2)).json()['id']}/cancelamento"

    respostas = [logado.post(caminho).status_code for _ in range(2)]

    assert respostas == [200, 409]
    assert quantidade_de(sessao, produto.id) == 2


def test_reserva_vencida_volta_para_a_vitrine(
    logado: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=1)
    pedido = comprar(logado, (produto.id, 1)).json()
    assert logado.get(f"/api/produtos/{produto.slug}").json()["quantidade"] == 0

    vencer_reservas(sessao)

    assert logado.get(f"/api/produtos/{produto.slug}").json()["quantidade"] == 1
    assert logado.get(f"/api/pedidos/{pedido['id']}").json()["status"] == "expirado"
    assert quantidade_de(sessao, produto.id) == 1


def test_repetir_o_envio_devolve_o_mesmo_pedido(
    logado: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=5)
    chave = str(uuid4())

    ids = {comprar(logado, (produto.id, 1), chave=chave).json()["id"] for _ in range(3)}

    assert len(ids) == 1
    assert quantidade_de(sessao, produto.id) == 4


def test_limita_pedidos_sem_pagamento(
    logado: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=10)

    respostas = [comprar(logado, (produto.id, 1)).status_code for _ in range(4)]

    assert respostas == [201, 201, 201, 409]
    assert contar_pedidos(sessao, StatusPedido.AGUARDANDO_PAGAMENTO) == 3


def test_ninguem_ve_nem_cancela_pedido_de_outra_pessoa(
    logado: TestClient, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=1)
    caminho = f"/api/pedidos/{comprar(logado, (produto.id, 1)).json()['id']}"
    outra = cadastrar(TestClient(app, "https://testserver"))

    assert outra.get(caminho).status_code == 404
    assert outra.post(f"{caminho}/cancelamento").status_code == 404
    assert outra.get("/api/pedidos").json() == []
    assert len(logado.get("/api/pedidos").json()) == 1


def test_exige_login(cliente: TestClient) -> None:
    assert comprar(cliente, (1, 1)).status_code == 401


@pytest.mark.parametrize("campo", [{"cep": "123"}, {"uf": "XX"}, {"cidade": " "}])
def test_endereco_invalido(logado: TestClient, campo: dict[str, str]) -> None:
    assert comprar(logado, (1, 1), endereco=ENDERECO | campo).status_code == 422
