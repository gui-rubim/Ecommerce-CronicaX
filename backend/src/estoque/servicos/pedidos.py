"""Pedidos e reserva de estoque.

As funções não fazem commit: tudo o que acontece em uma chamada vale junto ou não vale.

Ordem das travas, sempre a mesma para não haver deadlock:
usuário, depois pedido, depois produtos em ordem de id.
"""

from collections.abc import Mapping, Sequence
from datetime import UTC, datetime, timedelta
from uuid import UUID

from sqlalchemy import func, select, update
from sqlalchemy.orm import Session, selectinload

from estoque.erros import MuitosPedidosAbertos, NaoEncontrado, PedidoNaoPermiteAcao
from estoque.modelos import (
    ItemPedido,
    MovimentacaoEstoque,
    Pedido,
    StatusPedido,
    TipoMovimentacao,
    Usuario,
)
from estoque.servicos.carrinho import calcular_frete
from estoque.servicos.estoque import alterar_quantidade, movimentar

DURACAO_DA_RESERVA = timedelta(minutes=30)
# Impede que uma conta prenda o estoque inteiro sem pagar.
MAXIMO_DE_PEDIDOS_ABERTOS = 3


def criar_pedido(
    sessao: Session,
    *,
    usuario_id: int,
    chave: UUID,
    quantidades: Mapping[int, int],
    endereco: Mapping[str, str],
) -> Pedido:
    """Reserva o estoque e registra o pedido."""
    # A trava no usuário coloca os envios dele em fila: clique duplo vira um pedido só.
    sessao.execute(select(Usuario.id).where(Usuario.id == usuario_id).with_for_update())
    repetido = sessao.scalar(
        select(Pedido).where(Pedido.usuario_id == usuario_id, Pedido.chave == chave)
    )
    if repetido:
        return repetido
    abertos = sessao.scalar(
        select(func.count())
        .select_from(Pedido)
        .where(
            Pedido.usuario_id == usuario_id,
            Pedido.status == StatusPedido.AGUARDANDO_PAGAMENTO,
        )
    )
    if (abertos or 0) >= MAXIMO_DE_PEDIDOS_ABERTOS:
        raise MuitosPedidosAbertos(
            "Você tem pedidos demais aguardando pagamento. Pague ou cancele um deles."
        )

    itens = []
    for produto_id, quantidade in sorted(quantidades.items()):
        produto = alterar_quantidade(sessao, produto_id, -quantidade, so_ativo=True)
        itens.append(
            ItemPedido(
                produto_id=produto_id,
                quantidade=quantidade,
                nome=produto.nome,
                preco_centavos=produto.preco_centavos,
            )
        )

    subtotal = sum(item.preco_centavos * item.quantidade for item in itens)
    frete = calcular_frete(subtotal)
    pedido = Pedido(
        usuario_id=usuario_id,
        chave=chave,
        itens=itens,
        subtotal_centavos=subtotal,
        frete_centavos=frete,
        total_centavos=subtotal + frete,
        reserva_expira_em=datetime.now(UTC) + DURACAO_DA_RESERVA,
        **endereco,
    )
    sessao.add(pedido)
    sessao.flush()
    sessao.add_all(
        MovimentacaoEstoque(
            produto_id=item.produto_id,
            pedido_id=pedido.id,
            tipo=TipoMovimentacao.RESERVA,
            variacao=-item.quantidade,
        )
        for item in itens
    )
    sessao.flush()
    return pedido


def devolver_estoque(sessao: Session, pedidos: Sequence[int], motivo: str) -> None:
    """Quem chama precisa ter acabado de encerrar esses pedidos, nesta transação."""
    itens = sessao.scalars(
        select(ItemPedido)
        .where(ItemPedido.pedido_id.in_(pedidos))
        .order_by(ItemPedido.produto_id, ItemPedido.pedido_id)
    )
    for item in itens.all():
        movimentar(
            sessao,
            produto_id=item.produto_id,
            pedido_id=item.pedido_id,
            tipo=TipoMovimentacao.DEVOLUCAO,
            variacao=item.quantidade,
            motivo=motivo,
        )


def reservar_de_novo(sessao: Session, pedido_id: int) -> None:
    """Quem chama precisa ter travado o pedido, já expirado, nesta transação."""
    itens = sessao.scalars(
        select(ItemPedido).where(ItemPedido.pedido_id == pedido_id).order_by(ItemPedido.produto_id)
    )
    for item in itens.all():
        movimentar(
            sessao,
            produto_id=item.produto_id,
            pedido_id=pedido_id,
            tipo=TipoMovimentacao.RESERVA,
            variacao=-item.quantidade,
            motivo="Pagamento aprovado depois do prazo",
        )


def liberar_reservas_vencidas(sessao: Session) -> int:
    """Expira pedidos não pagos e devolve o estoque. Faz commit só se houver algo a fazer."""
    vencidos = (
        select(Pedido.id)
        .where(
            Pedido.status == StatusPedido.AGUARDANDO_PAGAMENTO,
            Pedido.reserva_expira_em < func.now(),
        )
        .order_by(Pedido.id)
        .limit(50)
        # Se outra requisição já está cuidando de um pedido, este processo pula ele.
        .with_for_update(skip_locked=True)
    )
    ids = sessao.scalars(vencidos).all()
    if not ids:
        return 0
    sessao.execute(update(Pedido).where(Pedido.id.in_(ids)).values(status=StatusPedido.EXPIRADO))
    devolver_estoque(sessao, ids, "Reserva expirada")
    sessao.commit()
    return len(ids)


def cancelar_pedido(sessao: Session, *, usuario_id: int, pedido_id: int) -> Pedido:
    """O status só muda se ainda estiver aguardando, então o estoque volta uma vez só."""
    cancelado = sessao.scalar(
        update(Pedido)
        .where(
            Pedido.id == pedido_id,
            Pedido.usuario_id == usuario_id,
            Pedido.status == StatusPedido.AGUARDANDO_PAGAMENTO,
        )
        .values(status=StatusPedido.CANCELADO)
        .returning(Pedido.id)
    )
    if cancelado is None:
        obter_pedido(sessao, usuario_id=usuario_id, pedido_id=pedido_id)
        raise PedidoNaoPermiteAcao("Este pedido não pode mais ser cancelado.")
    devolver_estoque(sessao, [pedido_id], "Pedido cancelado")
    return obter_pedido(sessao, usuario_id=usuario_id, pedido_id=pedido_id)


def obter_pedido(sessao: Session, *, usuario_id: int, pedido_id: int) -> Pedido:
    """Pedido de outra pessoa responde igual a pedido que não existe."""
    pedido = sessao.scalar(
        select(Pedido).where(Pedido.id == pedido_id, Pedido.usuario_id == usuario_id)
    )
    if pedido is None:
        raise NaoEncontrado("Pedido não encontrado.")
    return pedido


def listar_pedidos(sessao: Session, usuario_id: int) -> Sequence[Pedido]:
    return sessao.scalars(
        select(Pedido)
        .where(Pedido.usuario_id == usuario_id)
        .order_by(Pedido.id.desc())
        .limit(100)
        .options(selectinload(Pedido.itens), selectinload(Pedido.pagamentos))
    ).all()
