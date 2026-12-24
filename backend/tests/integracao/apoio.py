from uuid import uuid4

from sqlalchemy import func, select
from sqlalchemy.orm import Session

from estoque.modelos import MovimentacaoEstoque, Pedido, Produto, StatusPedido, Usuario

ENDERECO = {
    "destinatario": "Ana Teste",
    "cep": "01001000",
    "logradouro": "Praça da Sé",
    "numero": "1",
    "complemento": "",
    "bairro": "Sé",
    "cidade": "São Paulo",
    "uf": "SP",
}


def criar_usuarios(sessao: Session, quantos: int) -> list[int]:
    # Sem gerar hash de senha, que é lento de propósito.
    usuarios = [
        Usuario(nome=f"Cliente {n}", email=f"{uuid4()}@example.com", senha_hash="x")
        for n in range(quantos)
    ]
    sessao.add_all(usuarios)
    sessao.commit()
    return [usuario.id for usuario in usuarios]


def quantidade_de(sessao: Session, produto_id: int) -> int:
    """Lê o estoque e confere que ele bate com o histórico."""
    sessao.rollback()
    quantidade = sessao.scalars(select(Produto.quantidade).where(Produto.id == produto_id)).one()
    historico = sessao.scalars(
        select(func.coalesce(func.sum(MovimentacaoEstoque.variacao), 0)).where(
            MovimentacaoEstoque.produto_id == produto_id
        )
    ).one()
    assert quantidade == historico, "o estoque não bate com as movimentações"
    return quantidade


def contar_pedidos(sessao: Session, status: StatusPedido | None = None) -> int:
    sessao.rollback()
    consulta = select(func.count()).select_from(Pedido)
    if status:
        consulta = consulta.where(Pedido.status == status)
    return sessao.scalars(consulta).one()
