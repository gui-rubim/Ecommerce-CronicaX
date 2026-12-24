from collections.abc import Sequence
from math import ceil
from typing import Annotated

from fastapi import APIRouter, Query

from estoque.banco import SessaoBanco
from estoque.esquemas import CategoriaSaida, Erro, PaginaDeProdutos, ProdutoSaida
from estoque.modelos import Categoria, Produto
from estoque.servicos import catalogo
from estoque.servicos.catalogo import Ordem
from estoque.servicos.pedidos import liberar_reservas_vencidas

rotas = APIRouter(tags=["catálogo"])


@rotas.get("/categorias", response_model=list[CategoriaSaida], summary="Lista as categorias")
def listar_categorias(sessao: SessaoBanco) -> Sequence[Categoria]:
    return catalogo.listar_categorias(sessao)


@rotas.get("/produtos", summary="Busca produtos à venda")
def listar_produtos(
    sessao: SessaoBanco,
    busca: Annotated[str | None, Query(max_length=80)] = None,
    categoria: Annotated[str | None, Query(max_length=80)] = None,
    ordem: Ordem = Ordem.NOVIDADES,
    pagina: Annotated[int, Query(ge=1, le=10_000)] = 1,
    por_pagina: Annotated[int, Query(ge=1, le=48)] = 12,
) -> PaginaDeProdutos:
    liberar_reservas_vencidas(sessao)
    produtos, total = catalogo.listar_produtos(
        sessao,
        busca=busca.strip() if busca else None,
        categoria=categoria,
        ordem=ordem,
        pagina=pagina,
        por_pagina=por_pagina,
    )
    return PaginaDeProdutos(
        itens=[ProdutoSaida.model_validate(produto) for produto in produtos],
        total=total,
        pagina=pagina,
        paginas=ceil(total / por_pagina),
    )


@rotas.get(
    "/produtos/{slug}",
    response_model=ProdutoSaida,
    summary="Mostra um produto",
    responses={404: {"model": Erro}},
)
def obter_produto(slug: str, sessao: SessaoBanco) -> Produto:
    liberar_reservas_vencidas(sessao)
    return catalogo.obter_produto(sessao, slug)
