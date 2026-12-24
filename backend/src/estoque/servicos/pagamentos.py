"""Pagamento simulado, com as mesmas regras que um provedor real exigiria.

Iniciar o pagamento e receber a resposta do banco são passos separados, porque na vida
real a resposta chega depois, pode chegar duas vezes e pode chegar tarde demais.

As funções não fazem commit. A trava é sempre no pedido, antes de olhar o pagamento.
"""

from datetime import UTC, datetime

from sqlalchemy import select, update
from sqlalchemy.orm import Session

from estoque.erros import EstoqueInsuficiente, NaoEncontrado, PedidoNaoPermiteAcao
from estoque.modelos import Pagamento, Pedido, StatusPagamento, StatusPedido
from estoque.servicos.pedidos import reservar_de_novo


def _travar_pedido(sessao: Session, *, usuario_id: int, pedido_id: int) -> Pedido:
    pedido = sessao.scalar(
        select(Pedido)
        .where(Pedido.id == pedido_id, Pedido.usuario_id == usuario_id)
        .with_for_update()
        .execution_options(populate_existing=True)
    )
    if pedido is None:
        raise NaoEncontrado("Pedido não encontrado.")
    return pedido


def iniciar_pagamento(sessao: Session, *, usuario_id: int, pedido_id: int) -> Pedido:
    """Abre uma cobrança. Se já houver uma esperando resposta, usa a mesma."""
    pedido = _travar_pedido(sessao, usuario_id=usuario_id, pedido_id=pedido_id)
    if (
        pedido.status is not StatusPedido.AGUARDANDO_PAGAMENTO
        or pedido.reserva_expira_em <= datetime.now(UTC)
    ):
        raise PedidoNaoPermiteAcao("Este pedido não está aguardando pagamento.")
    pendente = sessao.scalar(
        select(Pagamento.id).where(
            Pagamento.pedido_id == pedido_id, Pagamento.status == StatusPagamento.PENDENTE
        )
    )
    if pendente is None:
        sessao.add(Pagamento(pedido_id=pedido_id, valor_centavos=pedido.total_centavos))
        sessao.flush()
    return pedido


def receber_resposta(
    sessao: Session, *, usuario_id: int, pedido_id: int, pagamento_id: int, aprovado: bool
) -> Pedido:
    """Aplica a resposta do banco. Resposta repetida não muda nada: vale a primeira."""
    pedido = _travar_pedido(sessao, usuario_id=usuario_id, pedido_id=pedido_id)
    pagamento = sessao.scalar(
        select(Pagamento)
        .where(Pagamento.id == pagamento_id, Pagamento.pedido_id == pedido_id)
        .execution_options(populate_existing=True)
    )
    if pagamento is None:
        raise NaoEncontrado("Pagamento não encontrado.")
    if pagamento.status is not StatusPagamento.PENDENTE:
        return pedido

    if not aprovado:
        pagamento.status = StatusPagamento.RECUSADO
    elif _garantir_estoque(sessao, pedido):
        pagamento.status = StatusPagamento.APROVADO
        pedido.status = StatusPedido.PAGO
    else:
        # O dinheiro entrou, mas não há o que entregar.
        pagamento.status = StatusPagamento.ESTORNADO
    sessao.flush()
    return pedido


def _garantir_estoque(sessao: Session, pedido: Pedido) -> bool:
    if pedido.status is StatusPedido.AGUARDANDO_PAGAMENTO:
        return True
    if pedido.status is not StatusPedido.EXPIRADO:
        return False
    try:
        # Se faltar um item, os que já tinham sido reservados nesta tentativa voltam.
        with sessao.begin_nested():
            reservar_de_novo(sessao, pedido.id)
    except EstoqueInsuficiente:
        return False
    return True


def vencer_reserva(sessao: Session, *, usuario_id: int, pedido_id: int) -> None:
    """Adianta o relógio da reserva, para ver o que acontece sem esperar 30 minutos."""
    pedido = _travar_pedido(sessao, usuario_id=usuario_id, pedido_id=pedido_id)
    if pedido.status is not StatusPedido.AGUARDANDO_PAGAMENTO:
        raise PedidoNaoPermiteAcao("Este pedido não está aguardando pagamento.")
    pedido.reserva_expira_em = datetime.now(UTC)
    sessao.flush()


def estornar_pagamento(sessao: Session, pedido_id: int) -> None:
    """Quem chama precisa ter acabado de cancelar o pedido, nesta transação."""
    sessao.execute(
        update(Pagamento)
        .where(Pagamento.pedido_id == pedido_id, Pagamento.status == StatusPagamento.APROVADO)
        .values(status=StatusPagamento.ESTORNADO)
    )
