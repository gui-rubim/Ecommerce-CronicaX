"""O que o administrador vê e faz. A permissão é conferida nas rotas."""

from collections.abc import Collection, Sequence
from typing import Any

from sqlalchemy import ColumnElement, func, or_, select, update
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session, selectinload

from estoque.erros import NaoEncontrado, PedidoNaoPermiteAcao, SkuEmUso
from estoque.esquemas import ProdutoNovo
from estoque.modelos import (
    Categoria,
    ImagemProduto,
    MovimentacaoEstoque,
    Pedido,
    Produto,
    StatusPedido,
)
from estoque.servicos.pagamentos import estornar_pagamento
from estoque.servicos.pedidos import devolver_estoque
from estoque.texto import gerar_slug

ESTOQUE_BAIXO = 5
VENDIDOS = (StatusPedido.PAGO, StatusPedido.ENVIADO, StatusPedido.ENTREGUE)


def somar_vendas(sessao: Session) -> int:
    soma = select(func.coalesce(func.sum(Pedido.total_centavos), 0))
    return int(sessao.scalars(soma.where(Pedido.status.in_(VENDIDOS))).one())


def contar_pedidos(sessao: Session, status: StatusPedido) -> int:
    contagem = select(func.count()).select_from(Pedido).where(Pedido.status == status)
    return sessao.scalars(contagem).one()


def listar_estoque_baixo(sessao: Session) -> Sequence[Produto]:
    return sessao.scalars(
        select(Produto)
        .where(Produto.ativo.is_(True), Produto.quantidade <= ESTOQUE_BAIXO)
        .order_by(Produto.quantidade, Produto.nome)
        .limit(20)
    ).all()


def listar_produtos(
    sessao: Session, *, busca: str | None, pagina: int, por_pagina: int
) -> tuple[Sequence[Produto], int]:
    filtros: list[ColumnElement[bool]] = []
    if busca:
        filtros.append(
            or_(
                Produto.nome.icontains(busca, autoescape=True),
                Produto.sku.icontains(busca, autoescape=True),
            )
        )
    total = sessao.scalar(select(func.count()).select_from(Produto).where(*filtros)) or 0
    produtos = sessao.scalars(
        select(Produto)
        .where(*filtros)
        .order_by(Produto.nome, Produto.id)
        .limit(por_pagina)
        .offset((pagina - 1) * por_pagina)
        .options(selectinload(Produto.categoria), selectinload(Produto.imagens))
    ).all()
    return produtos, total


def obter_produto(sessao: Session, produto_id: int) -> Produto:
    produto = sessao.get(Produto, produto_id)
    if produto is None:
        raise NaoEncontrado("Produto não encontrado.")
    return produto


def criar_produto(sessao: Session, dados: ProdutoNovo) -> Produto:
    categoria = sessao.scalar(select(Categoria).where(Categoria.slug == dados.categoria))
    if categoria is None:
        raise NaoEncontrado("Categoria não encontrada.")
    produto = Produto(
        sku=dados.sku,
        # O SKU no fim evita que dois produtos de mesmo nome disputem o endereço.
        slug=f"{gerar_slug(dados.nome)[:110]}-{dados.sku.lower()}",
        nome=dados.nome,
        descricao=dados.descricao,
        preco_centavos=dados.preco_centavos,
        categoria=categoria,
        imagens=[ImagemProduto(url=dados.imagem_url, texto_alternativo=dados.nome)],
    )
    sessao.add(produto)
    try:
        sessao.flush()
    except IntegrityError as erro:
        sessao.rollback()
        raise SkuEmUso(f"Já existe um produto com o código {dados.sku}.") from erro
    return produto


def alterar_produto(sessao: Session, produto_id: int, mudancas: dict[str, Any]) -> Produto:
    produto = obter_produto(sessao, produto_id)
    for campo, valor in mudancas.items():
        setattr(produto, campo, valor)
    sessao.flush()
    return produto


def listar_movimentacoes(sessao: Session, produto_id: int) -> Sequence[MovimentacaoEstoque]:
    obter_produto(sessao, produto_id)
    return sessao.scalars(
        select(MovimentacaoEstoque)
        .where(MovimentacaoEstoque.produto_id == produto_id)
        .order_by(MovimentacaoEstoque.id.desc())
        .limit(100)
    ).all()


def listar_pedidos(sessao: Session, status: StatusPedido | None) -> Sequence[Pedido]:
    consulta = select(Pedido).order_by(Pedido.id.desc()).limit(100)
    if status:
        consulta = consulta.where(Pedido.status == status)
    return sessao.scalars(
        consulta.options(selectinload(Pedido.itens), selectinload(Pedido.pagamentos))
    ).all()


def avancar_pedido(
    sessao: Session, pedido_id: int, *, de: Collection[StatusPedido], para: StatusPedido
) -> Pedido:
    """Muda o status só se o pedido ainda estiver na etapa esperada."""
    mudou = sessao.scalar(
        update(Pedido)
        .where(Pedido.id == pedido_id, Pedido.status.in_(de))
        .values(status=para)
        .returning(Pedido.id)
    )
    pedido = sessao.get(Pedido, pedido_id, populate_existing=True)
    if pedido is None:
        raise NaoEncontrado("Pedido não encontrado.")
    if mudou is None:
        raise PedidoNaoPermiteAcao("O pedido não está na etapa certa para essa ação.")
    if para is StatusPedido.CANCELADO:
        estornar_pagamento(sessao, pedido_id)
        devolver_estoque(sessao, [pedido_id], "Cancelado pela loja")
    return pedido
