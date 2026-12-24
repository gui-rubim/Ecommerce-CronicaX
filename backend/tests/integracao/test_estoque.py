import pytest
from sqlalchemy import func, select
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session

from estoque.demonstracao import PRODUTOS, cadastrar
from estoque.erros import EstoqueInsuficiente, NaoEncontrado
from estoque.modelos import MovimentacaoEstoque, Produto, TipoMovimentacao
from estoque.servicos.estoque import movimentar

from .conftest import CriarProduto


def somar_movimentacoes(sessao: Session, produto_id: int) -> int:
    soma = select(func.coalesce(func.sum(MovimentacaoEstoque.variacao), 0)).where(
        MovimentacaoEstoque.produto_id == produto_id
    )
    return sessao.scalars(soma).one()


def test_quantidade_e_sempre_a_soma_das_movimentacoes(
    sessao: Session, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=10)

    movimentar(sessao, produto_id=produto.id, tipo=TipoMovimentacao.AJUSTE, variacao=-3)
    nova = movimentar(sessao, produto_id=produto.id, tipo=TipoMovimentacao.ENTRADA, variacao=5)
    sessao.commit()
    sessao.refresh(produto)

    assert nova == produto.quantidade == 12
    assert somar_movimentacoes(sessao, produto.id) == 12


def test_ajuste_que_deixaria_negativo_e_recusado_sem_deixar_rastro(
    sessao: Session, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=2)

    with pytest.raises(EstoqueInsuficiente):
        movimentar(sessao, produto_id=produto.id, tipo=TipoMovimentacao.AJUSTE, variacao=-3)
    sessao.rollback()
    sessao.refresh(produto)

    assert produto.quantidade == 2
    assert somar_movimentacoes(sessao, produto.id) == 2


def test_produto_inexistente(sessao: Session) -> None:
    with pytest.raises(NaoEncontrado):
        movimentar(sessao, produto_id=999, tipo=TipoMovimentacao.ENTRADA, variacao=1)


def test_o_banco_recusa_quantidade_negativa_mesmo_sem_passar_pelo_servico(
    sessao: Session, criar_produto: CriarProduto
) -> None:
    produto = criar_produto(quantidade=1)
    produto.quantidade = -1

    with pytest.raises(IntegrityError, match="quantidade_nao_negativa"):
        sessao.flush()
    sessao.rollback()


def test_carga_de_demonstracao_nao_duplica(sessao: Session) -> None:
    assert cadastrar(sessao) == len(PRODUTOS)
    assert cadastrar(sessao) == 0
    assert sessao.scalar(select(func.count()).select_from(Produto)) == len(PRODUTOS)
