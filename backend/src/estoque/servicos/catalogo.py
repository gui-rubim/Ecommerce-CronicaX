from collections.abc import Sequence
from enum import StrEnum
from typing import Any

from sqlalchemy import ColumnElement, func, or_, select
from sqlalchemy.orm import Session, joinedload, selectinload

from estoque.erros import NaoEncontrado
from estoque.modelos import Categoria, Produto


class Ordem(StrEnum):
    NOVIDADES = "novidades"
    MENOR_PRECO = "menor_preco"
    MAIOR_PRECO = "maior_preco"
    NOME = "nome"


COLUNAS_DE_ORDEM: dict[Ordem, ColumnElement[Any]] = {
    Ordem.NOVIDADES: Produto.criado_em.desc(),
    Ordem.MENOR_PRECO: Produto.preco_centavos.asc(),
    Ordem.MAIOR_PRECO: Produto.preco_centavos.desc(),
    Ordem.NOME: Produto.nome.asc(),
}


def listar_categorias(sessao: Session) -> Sequence[Categoria]:
    return sessao.scalars(select(Categoria).order_by(Categoria.nome)).all()


def listar_produtos(
    sessao: Session,
    *,
    busca: str | None,
    categoria: str | None,
    ordem: Ordem,
    pagina: int,
    por_pagina: int,
) -> tuple[Sequence[Produto], int]:
    filtros: list[ColumnElement[bool]] = [Produto.ativo.is_(True)]
    if busca:
        filtros.append(
            or_(
                Produto.nome.icontains(busca, autoescape=True),
                Produto.descricao.icontains(busca, autoescape=True),
            )
        )
    if categoria:
        filtros.append(Produto.categoria.has(Categoria.slug == categoria))

    total = sessao.scalar(select(func.count()).select_from(Produto).where(*filtros)) or 0
    produtos = sessao.scalars(
        select(Produto)
        .where(*filtros)
        # O id desempata, para um produto não aparecer em duas páginas.
        .order_by(COLUNAS_DE_ORDEM[ordem], Produto.id)
        .limit(por_pagina)
        .offset((pagina - 1) * por_pagina)
        .options(joinedload(Produto.categoria), selectinload(Produto.imagens))
    ).all()
    return produtos, total


def obter_produto(sessao: Session, slug: str) -> Produto:
    produto = sessao.scalar(select(Produto).where(Produto.slug == slug, Produto.ativo))
    if produto is None:
        raise NaoEncontrado("Produto não encontrado.")
    return produto
