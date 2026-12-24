from sqlalchemy import update
from sqlalchemy.orm import Session

from estoque.erros import EstoqueInsuficiente, NaoEncontrado
from estoque.modelos import MovimentacaoEstoque, Produto, TipoMovimentacao


def movimentar(
    sessao: Session,
    *,
    produto_id: int,
    tipo: TipoMovimentacao,
    variacao: int,
    motivo: str = "",
) -> int:
    """Muda o estoque e registra o histórico. Devolve a quantidade nova.

    A condição fica dentro do UPDATE, então o banco confere e altera de uma vez só.
    Quem chama é responsável pelo commit.
    """
    nova_quantidade = sessao.scalar(
        update(Produto)
        .where(Produto.id == produto_id, Produto.quantidade + variacao >= 0)
        .values(quantidade=Produto.quantidade + variacao)
        .returning(Produto.quantidade)
        .execution_options(synchronize_session=False)
    )
    if nova_quantidade is None:
        produto = sessao.get(Produto, produto_id)
        if produto is None:
            raise NaoEncontrado("Produto não encontrado.")
        raise EstoqueInsuficiente(f"Estoque insuficiente de {produto.nome}.")

    sessao.add(
        MovimentacaoEstoque(produto_id=produto_id, tipo=tipo, variacao=variacao, motivo=motivo)
    )
    sessao.flush()
    return nova_quantidade
