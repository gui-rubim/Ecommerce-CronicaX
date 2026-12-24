from collections.abc import Sequence

from fastapi import APIRouter, status

from estoque.banco import SessaoBanco
from estoque.esquemas import Erro, PedidoEntrada, PedidoSaida
from estoque.modelos import Pedido
from estoque.seguranca import UsuarioAtual
from estoque.servicos import pedidos

rotas = APIRouter(
    prefix="/pedidos",
    tags=["pedidos"],
    responses={401: {"model": Erro}, 404: {"model": Erro}, 409: {"model": Erro}},
)


@rotas.post(
    "",
    response_model=PedidoSaida,
    status_code=status.HTTP_201_CREATED,
    summary="Cria o pedido e reserva o estoque por 30 minutos",
)
def criar(dados: PedidoEntrada, usuario: UsuarioAtual, sessao: SessaoBanco) -> Pedido:
    usuario_id = usuario.id
    pedidos.liberar_reservas_vencidas(sessao)
    pedido = pedidos.criar_pedido(
        sessao,
        usuario_id=usuario_id,
        chave=dados.chave,
        quantidades={item.produto_id: item.quantidade for item in dados.itens},
        endereco=dados.endereco.model_dump(),
    )
    sessao.commit()
    return pedido


@rotas.get("", response_model=list[PedidoSaida], summary="Lista os meus pedidos")
def listar(usuario: UsuarioAtual, sessao: SessaoBanco) -> Sequence[Pedido]:
    usuario_id = usuario.id
    pedidos.liberar_reservas_vencidas(sessao)
    return pedidos.listar_pedidos(sessao, usuario_id)


@rotas.get("/{pedido_id}", response_model=PedidoSaida, summary="Mostra um pedido meu")
def obter(pedido_id: int, usuario: UsuarioAtual, sessao: SessaoBanco) -> Pedido:
    usuario_id = usuario.id
    pedidos.liberar_reservas_vencidas(sessao)
    return pedidos.obter_pedido(sessao, usuario_id=usuario_id, pedido_id=pedido_id)


@rotas.post(
    "/{pedido_id}/cancelamento",
    response_model=PedidoSaida,
    summary="Cancela um pedido ainda não pago e devolve o estoque",
)
def cancelar(pedido_id: int, usuario: UsuarioAtual, sessao: SessaoBanco) -> Pedido:
    pedido = pedidos.cancelar_pedido(sessao, usuario_id=usuario.id, pedido_id=pedido_id)
    sessao.commit()
    return pedido
