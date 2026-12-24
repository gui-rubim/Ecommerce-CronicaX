from collections.abc import Callable
from typing import Any

import pytest
from fastapi.testclient import TestClient
from sqlalchemy import Engine, func, select
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session

from estoque.main import app
from estoque.modelos import Pagamento, Pedido, StatusPagamento
from estoque.servicos.pagamentos import receber_resposta, vencer_reserva
from estoque.servicos.pedidos import liberar_reservas_vencidas

from .apoio import quantidade_de
from .conftest import CriarProduto
from .test_concorrencia import ao_mesmo_tempo
from .test_pedidos import cadastrar, comprar


@pytest.fixture
def logado(cliente: TestClient) -> TestClient:
    return cadastrar(cliente)


def pagar(cliente: TestClient, pedido_id: int) -> dict[str, Any]:
    resposta = cliente.post(f"/api/pedidos/{pedido_id}/pagamentos")
    assert resposta.status_code == 200, resposta.text
    pedido: dict[str, Any] = resposta.json()
    return pedido


def responder(cliente: TestClient, pedido: dict[str, Any], resultado: str) -> tuple[str, str]:
    """Situação do pedido e do pagamento depois da resposta do banco."""
    caminho = f"/api/pedidos/{pedido['id']}/pagamentos/{pedido['pagamento']['id']}/resposta"
    resposta = cliente.post(caminho, json={"resultado": resultado})
    assert resposta.status_code == 200, resposta.text
    return resposta.json()["status"], resposta.json()["pagamento"]["status"]


def vencer(cliente: TestClient, pedido: dict[str, Any]) -> None:
    resposta = cliente.post(f"/api/pedidos/{pedido['id']}/vencimento")
    assert (resposta.status_code, resposta.json()["status"]) == (200, "expirado")


def test_recusa_seguida_de_nova_tentativa(
    logado: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=3, preco_centavos=1_000)
    pedido_id = comprar(logado, (produto.id, 2)).json()["id"]

    primeira = pagar(logado, pedido_id)
    assert primeira["pagamento"]["valor_centavos"] == primeira["total_centavos"] == 6_900
    assert pagar(logado, pedido_id)["pagamento"] == primeira["pagamento"], "reaproveita a cobrança"
    assert responder(logado, primeira, "recusado") == ("aguardando_pagamento", "recusado")
    assert quantidade_de(sessao, produto.id) == 1, "a reserva continua valendo"

    segunda = pagar(logado, pedido_id)
    assert responder(logado, segunda, "aprovado") == ("pago", "aprovado")
    assert quantidade_de(sessao, produto.id) == 1, "pagar não baixa o estoque outra vez"
    assert logado.post(f"/api/pedidos/{pedido_id}/pagamentos").status_code == 409
    assert logado.post(f"/api/pedidos/{pedido_id}/cancelamento").status_code == 409
    assert logado.post(f"/api/pedidos/{pedido_id}/vencimento").status_code == 409


def test_resposta_repetida_ou_contraria_nao_muda_nada(
    logado: TestClient, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=1)
    pedido = pagar(logado, comprar(logado, (produto.id, 1)).json()["id"])

    for resultado in ("aprovado", "aprovado", "recusado"):
        assert responder(logado, pedido, resultado) == ("pago", "aprovado")


def test_pagamento_atrasado_reserva_de_novo_se_houver_estoque(
    logado: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=1)
    pedido = pagar(logado, comprar(logado, (produto.id, 1)).json()["id"])
    vencer(logado, pedido)
    assert quantidade_de(sessao, produto.id) == 1

    assert responder(logado, pedido, "aprovado") == ("pago", "aprovado")

    assert quantidade_de(sessao, produto.id) == 0


def test_pagamento_atrasado_sem_estoque_e_estornado(
    logado: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    sobra = criar_produto(quantidade=5)
    ultima = criar_produto(quantidade=1)
    pedido = pagar(logado, comprar(logado, (sobra.id, 2), (ultima.id, 1)).json()["id"])
    vencer(logado, pedido)
    outra = cadastrar(TestClient(app, "https://testserver"))
    assert comprar(outra, (ultima.id, 1)).status_code == 201

    assert responder(logado, pedido, "aprovado") == ("expirado", "estornado")

    # O produto que ainda tinha estoque não pode ficar reservado pela metade.
    assert (quantidade_de(sessao, sobra.id), quantidade_de(sessao, ultima.id)) == (5, 0)


def test_pagamento_aprovado_depois_do_cancelamento_e_estornado(
    logado: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=1)
    pedido = pagar(logado, comprar(logado, (produto.id, 1)).json()["id"])
    assert logado.post(f"/api/pedidos/{pedido['id']}/cancelamento").status_code == 200

    assert responder(logado, pedido, "aprovado") == ("cancelado", "estornado")

    assert quantidade_de(sessao, produto.id) == 1


def test_ninguem_paga_nem_vence_o_pedido_de_outra_pessoa(
    logado: TestClient, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=2)
    pedido = pagar(logado, comprar(logado, (produto.id, 1)).json()["id"])
    outra = cadastrar(TestClient(app, "https://testserver"))
    dela = pagar(outra, comprar(outra, (produto.id, 1)).json()["id"])
    caminho = f"/api/pedidos/{pedido['id']}"
    aprovar = {"resultado": "aprovado"}

    assert outra.post(f"{caminho}/pagamentos").status_code == 404
    assert outra.post(f"{caminho}/vencimento").status_code == 404
    alheio = f"/pagamentos/{pedido['pagamento']['id']}/resposta"
    assert outra.post(caminho + alheio, json=aprovar).status_code == 404
    # Pagamento de um pedido não serve para outro.
    assert outra.post(f"/api/pedidos/{dela['id']}{alheio}", json=aprovar).status_code == 404
    assert logado.get(caminho).json()["pagamento"]["status"] == "pendente"


@pytest.mark.parametrize("status", [StatusPagamento.PENDENTE, StatusPagamento.APROVADO])
def test_banco_recusa_cobranca_dupla(
    logado: TestClient, sessao: Session, criar_produto: CriarProduto, status: StatusPagamento
) -> None:
    pedido_id = comprar(logado, (criar_produto(quantidade=1).id, 1)).json()["id"]
    for _ in range(2):
        sessao.add(Pagamento(pedido_id=pedido_id, valor_centavos=1, status=status))

    with pytest.raises(IntegrityError):
        sessao.commit()
    sessao.rollback()


def test_respostas_simultaneas_e_reserva_vencendo_deixam_tudo_coerente(
    engine: Engine, logado: TestClient, sessao: Session, criar_produto: CriarProduto
) -> None:
    """Aprovação, recusa e vencimento do mesmo pedido, todos na mesma largada."""
    produto = criar_produto(quantidade=1)
    pedido = pagar(logado, comprar(logado, (produto.id, 1)).json()["id"])
    usuario_id = sessao.scalars(select(Pedido.usuario_id).where(Pedido.id == pedido["id"])).one()

    def resposta(aprovado: bool) -> Callable[[], None]:
        def enviar() -> None:
            with Session(engine) as propria, propria.begin():
                receber_resposta(
                    propria,
                    usuario_id=usuario_id,
                    pedido_id=pedido["id"],
                    pagamento_id=pedido["pagamento"]["id"],
                    aprovado=aprovado,
                )

        return enviar

    def vencer_agora() -> None:
        with Session(engine) as propria:
            vencer_reserva(propria, usuario_id=usuario_id, pedido_id=pedido["id"])
            propria.commit()
            liberar_reservas_vencidas(propria)

    ao_mesmo_tempo([resposta(True), resposta(False), vencer_agora] * 4)

    final = logado.get(f"/api/pedidos/{pedido['id']}").json()
    situacao = (final["status"], final["pagamento"]["status"])
    assert situacao in {("pago", "aprovado"), ("expirado", "recusado")}
    assert quantidade_de(sessao, produto.id) == (0 if final["status"] == "pago" else 1)
    assert sessao.scalars(select(func.count()).select_from(Pagamento)).one() == 1


def test_exige_login(cliente: TestClient) -> None:
    assert cliente.post("/api/pedidos/1/pagamentos").status_code == 401
