from sqlalchemy import Row, update
from sqlalchemy.orm import Session

from estoque.erros import EstoqueInsuficiente, NaoEncontrado
from estoque.modelos import MovimentacaoEstoque, Produto, TipoMovimentacao


def alterar_quantidade(
    sessao: Session, produto_id: int, variacao: int, *, so_ativo: bool = False
) -> Row[int, str, int]:
    """Soma a variação ao estoque e devolve a quantidade nova, o nome e o preço.

    A condição fica dentro do UPDATE, então o banco confere e altera de uma vez só.
    Se outra compra estiver mexendo no mesmo produto, esta espera e reavalia a condição
    com o valor novo. Ler antes e gravar depois venderia a mesma unidade duas vezes.
    """
    condicoes = [Produto.id == produto_id, Produto.quantidade + variacao >= 0]
    if so_ativo:
        condicoes.append(Produto.ativo.is_(True))
    linha = sessao.execute(
        update(Produto)
        .where(*condicoes)
        .values(quantidade=Produto.quantidade + variacao)
        .returning(Produto.quantidade, Produto.nome, Produto.preco_centavos)
        .execution_options(synchronize_session=False)
    ).one_or_none()
    if linha is None:
        produto = sessao.get(Produto, produto_id)
        if produto is None or (so_ativo and not produto.ativo):
            raise NaoEncontrado("Produto não encontrado.")
        raise EstoqueInsuficiente(f"Estoque insuficiente de {produto.nome}.")
    return linha


def movimentar(
    sessao: Session,
    *,
    produto_id: int,
    tipo: TipoMovimentacao,
    variacao: int,
    motivo: str = "",
    pedido_id: int | None = None,
) -> int:
    """Muda o estoque e registra o histórico. Quem chama é responsável pelo commit."""
    nova_quantidade = alterar_quantidade(sessao, produto_id, variacao).quantidade
    sessao.add(
        MovimentacaoEstoque(
            produto_id=produto_id,
            pedido_id=pedido_id,
            tipo=tipo,
            variacao=variacao,
            motivo=motivo,
        )
    )
    sessao.flush()
    return int(nova_quantidade)
