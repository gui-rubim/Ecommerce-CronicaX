from collections.abc import Mapping
from dataclasses import dataclass

from sqlalchemy import select
from sqlalchemy.orm import Session, selectinload

from estoque.modelos import Produto

FRETE_CENTAVOS = 4_900
FRETE_GRATIS_A_PARTIR_DE = 200_000


def calcular_frete(subtotal_centavos: int) -> int:
    return 0 if subtotal_centavos >= FRETE_GRATIS_A_PARTIR_DE else FRETE_CENTAVOS


@dataclass
class Linha:
    produto: Produto
    quantidade: int

    @property
    def total_centavos(self) -> int:
        return self.produto.preco_centavos * self.quantidade


def montar_linhas(sessao: Session, quantidades: Mapping[int, int]) -> list[Linha]:
    """Junta o que está no carrinho com nome, preço e estoque atuais.

    Produto apagado ou desativado some do resultado.
    """
    produtos = sessao.scalars(
        select(Produto)
        .where(Produto.id.in_(quantidades), Produto.ativo.is_(True))
        .options(selectinload(Produto.imagens))
    )
    por_id = {produto.id: produto for produto in produtos}
    return [Linha(por_id[id_], qtd) for id_, qtd in quantidades.items() if id_ in por_id]
