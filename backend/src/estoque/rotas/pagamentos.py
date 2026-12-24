from enum import StrEnum

from fastapi import APIRouter
from pydantic import BaseModel

from estoque.banco import SessaoBanco
from estoque.esquemas import Erro, PedidoSaida
from estoque.modelos import Pedido
from estoque.seguranca import UsuarioAtual
from estoque.servicos import pagamentos
from estoque.servicos.pedidos import liberar_reservas_vencidas, obter_pedido

rotas = APIRouter(
    prefix="/pedidos/{pedido_id}",
    tags=["pagamento simulado"],
    responses={401: {"model": Erro}, 404: {"model": Erro}, 409: {"model": Erro}},
)


class Resultado(StrEnum):
    APROVADO = "aprovado"
    RECUSADO = "recusado"


class RespostaDoBanco(BaseModel):
    resultado: Resultado


@rotas.post("/pagamentos", response_model=PedidoSaida, summary="Inicia o pagamento do pedido")
def iniciar(pedido_id: int, usuario: UsuarioAtual, sessao: SessaoBanco) -> Pedido:
    pedido = pagamentos.iniciar_pagamento(sessao, usuario_id=usuario.id, pedido_id=pedido_id)
    sessao.commit()
    return pedido


@rotas.post(
    "/pagamentos/{pagamento_id}/resposta",
    response_model=PedidoSaida,
    summary="Faz o papel do banco: aprova ou recusa",
    description="Pode chegar repetida ou depois de a reserva vencer. "
    "Sem estoque para atender, o valor é estornado.",
)
def responder(
    pedido_id: int,
    pagamento_id: int,
    dados: RespostaDoBanco,
    usuario: UsuarioAtual,
    sessao: SessaoBanco,
) -> Pedido:
    pedido = pagamentos.receber_resposta(
        sessao,
        usuario_id=usuario.id,
        pedido_id=pedido_id,
        pagamento_id=pagamento_id,
        aprovado=dados.resultado is Resultado.APROVADO,
    )
    sessao.commit()
    return pedido


@rotas.post(
    "/vencimento",
    response_model=PedidoSaida,
    summary="Faz a reserva vencer agora, sem esperar 30 minutos",
)
def vencer(pedido_id: int, usuario: UsuarioAtual, sessao: SessaoBanco) -> Pedido:
    usuario_id = usuario.id
    pagamentos.vencer_reserva(sessao, usuario_id=usuario_id, pedido_id=pedido_id)
    sessao.commit()
    liberar_reservas_vencidas(sessao)
    return obter_pedido(sessao, usuario_id=usuario_id, pedido_id=pedido_id)
