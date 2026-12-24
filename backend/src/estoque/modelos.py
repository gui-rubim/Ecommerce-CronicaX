from datetime import datetime
from enum import StrEnum
from uuid import UUID

from sqlalchemy import (
    CheckConstraint,
    DateTime,
    Enum,
    ForeignKey,
    Index,
    MetaData,
    String,
    Text,
    UniqueConstraint,
    func,
    text,
)
from sqlalchemy.orm import DeclarativeBase, Mapped, mapped_column, relationship


class Base(DeclarativeBase):
    metadata = MetaData(
        naming_convention={
            "ix": "ix_%(column_0_label)s",
            "uq": "uq_%(table_name)s_%(column_0_name)s",
            "ck": "ck_%(table_name)s_%(constraint_name)s",
            "fk": "fk_%(table_name)s_%(column_0_name)s",
            "pk": "pk_%(table_name)s",
        }
    )


def coluna_enum(tipo: type[StrEnum], nome: str) -> Enum:
    """Guarda o valor como texto, com a lista de valores garantida pelo banco."""
    return Enum(
        tipo,
        name=nome,
        native_enum=False,
        create_constraint=True,
        length=30,
        values_callable=lambda opcoes: [opcao.value for opcao in opcoes],
    )


class TipoMovimentacao(StrEnum):
    ENTRADA = "entrada"
    AJUSTE = "ajuste"
    RESERVA = "reserva"
    DEVOLUCAO = "devolucao"


class Categoria(Base):
    __tablename__ = "categorias"

    id: Mapped[int] = mapped_column(primary_key=True)
    nome: Mapped[str] = mapped_column(String(80))
    slug: Mapped[str] = mapped_column(String(80), unique=True)


class Produto(Base):
    __tablename__ = "produtos"
    __table_args__ = (
        CheckConstraint("preco_centavos >= 0", name="preco_nao_negativo"),
        CheckConstraint("quantidade >= 0", name="quantidade_nao_negativa"),
    )

    id: Mapped[int] = mapped_column(primary_key=True)
    sku: Mapped[str] = mapped_column(String(40), unique=True)
    slug: Mapped[str] = mapped_column(String(160), unique=True)
    nome: Mapped[str] = mapped_column(String(160))
    descricao: Mapped[str] = mapped_column(Text, default="")
    preco_centavos: Mapped[int]
    # Só muda por servicos/estoque.py, que registra a movimentação junto.
    quantidade: Mapped[int] = mapped_column(default=0, server_default="0")
    ativo: Mapped[bool] = mapped_column(default=True, server_default="true")
    categoria_id: Mapped[int] = mapped_column(ForeignKey("categorias.id"), index=True)
    criado_em: Mapped[datetime] = mapped_column(DateTime(timezone=True), server_default=func.now())
    atualizado_em: Mapped[datetime] = mapped_column(
        DateTime(timezone=True), server_default=func.now(), onupdate=func.now()
    )

    categoria: Mapped[Categoria] = relationship()
    imagens: Mapped[list["ImagemProduto"]] = relationship(
        order_by="ImagemProduto.ordem", cascade="all, delete-orphan"
    )


class ImagemProduto(Base):
    __tablename__ = "imagens_produto"
    __table_args__ = (UniqueConstraint("produto_id", "ordem"),)

    id: Mapped[int] = mapped_column(primary_key=True)
    produto_id: Mapped[int] = mapped_column(ForeignKey("produtos.id"))
    url: Mapped[str] = mapped_column(String(500))
    texto_alternativo: Mapped[str] = mapped_column(String(200))
    ordem: Mapped[int] = mapped_column(default=0)


class MovimentacaoEstoque(Base):
    __tablename__ = "movimentacoes_estoque"
    __table_args__ = (CheckConstraint("variacao <> 0", name="variacao_diferente_de_zero"),)

    id: Mapped[int] = mapped_column(primary_key=True)
    produto_id: Mapped[int] = mapped_column(ForeignKey("produtos.id"), index=True)
    pedido_id: Mapped[int | None] = mapped_column(ForeignKey("pedidos.id"), index=True)
    tipo: Mapped[TipoMovimentacao] = mapped_column(
        coluna_enum(TipoMovimentacao, "tipo_movimentacao")
    )
    variacao: Mapped[int]
    motivo: Mapped[str] = mapped_column(String(200), default="")
    criado_em: Mapped[datetime] = mapped_column(DateTime(timezone=True), server_default=func.now())


class Papel(StrEnum):
    CLIENTE = "cliente"
    ADMIN = "admin"


class Usuario(Base):
    __tablename__ = "usuarios"
    __table_args__ = (CheckConstraint("email = lower(email)", name="email_minusculo"),)

    id: Mapped[int] = mapped_column(primary_key=True)
    nome: Mapped[str] = mapped_column(String(120))
    email: Mapped[str] = mapped_column(String(254), unique=True)
    senha_hash: Mapped[str] = mapped_column(String(200))
    papel: Mapped[Papel] = mapped_column(coluna_enum(Papel, "papel"), default=Papel.CLIENTE)
    criado_em: Mapped[datetime] = mapped_column(DateTime(timezone=True), server_default=func.now())


class SessaoDeUsuario(Base):
    __tablename__ = "sessoes"

    id: Mapped[int] = mapped_column(primary_key=True)
    # Só o hash fica no banco. Quem ler a tabela não consegue entrar como ninguém.
    token_hash: Mapped[str] = mapped_column(String(64), unique=True)
    usuario_id: Mapped[int] = mapped_column(ForeignKey("usuarios.id"), index=True)
    expira_em: Mapped[datetime] = mapped_column(DateTime(timezone=True))

    usuario: Mapped[Usuario] = relationship()


class FalhaDeLogin(Base):
    __tablename__ = "falhas_de_login"

    id: Mapped[int] = mapped_column(primary_key=True)
    # Hash de e-mail e IP juntos, para não guardar o IP de ninguém.
    chave: Mapped[str] = mapped_column(String(64), index=True)
    criado_em: Mapped[datetime] = mapped_column(DateTime(timezone=True), server_default=func.now())


class StatusPedido(StrEnum):
    AGUARDANDO_PAGAMENTO = "aguardando_pagamento"
    PAGO = "pago"
    ENVIADO = "enviado"
    ENTREGUE = "entregue"
    CANCELADO = "cancelado"
    EXPIRADO = "expirado"


class Pedido(Base):
    __tablename__ = "pedidos"
    __table_args__ = (
        UniqueConstraint("usuario_id", "chave"),
        CheckConstraint(
            "total_centavos = subtotal_centavos + frete_centavos", name="total_confere"
        ),
        Index(
            "ix_pedidos_reservas_abertas",
            "reserva_expira_em",
            postgresql_where=text("status = 'aguardando_pagamento'"),
        ),
    )

    id: Mapped[int] = mapped_column(primary_key=True)
    usuario_id: Mapped[int] = mapped_column(ForeignKey("usuarios.id"))
    # Gerada pelo site. Repetir o envio com a mesma chave devolve o mesmo pedido.
    chave: Mapped[UUID]
    status: Mapped[StatusPedido] = mapped_column(
        coluna_enum(StatusPedido, "status_pedido"), default=StatusPedido.AGUARDANDO_PAGAMENTO
    )
    reserva_expira_em: Mapped[datetime] = mapped_column(DateTime(timezone=True))
    subtotal_centavos: Mapped[int]
    frete_centavos: Mapped[int]
    total_centavos: Mapped[int]
    criado_em: Mapped[datetime] = mapped_column(DateTime(timezone=True), server_default=func.now())

    destinatario: Mapped[str] = mapped_column(String(120))
    cep: Mapped[str] = mapped_column(String(8))
    logradouro: Mapped[str] = mapped_column(String(160))
    numero: Mapped[str] = mapped_column(String(20))
    complemento: Mapped[str] = mapped_column(String(80), default="")
    bairro: Mapped[str] = mapped_column(String(80))
    cidade: Mapped[str] = mapped_column(String(80))
    uf: Mapped[str] = mapped_column(String(2))

    itens: Mapped[list["ItemPedido"]] = relationship(order_by="ItemPedido.id")
    pagamentos: Mapped[list["Pagamento"]] = relationship(order_by="Pagamento.id")

    @property
    def pagamento(self) -> "Pagamento | None":
        """A tentativa mais recente."""
        return self.pagamentos[-1] if self.pagamentos else None


class ItemPedido(Base):
    __tablename__ = "itens_pedido"
    __table_args__ = (
        UniqueConstraint("pedido_id", "produto_id"),
        CheckConstraint("quantidade > 0", name="quantidade_positiva"),
    )

    id: Mapped[int] = mapped_column(primary_key=True)
    pedido_id: Mapped[int] = mapped_column(ForeignKey("pedidos.id"))
    produto_id: Mapped[int] = mapped_column(ForeignKey("produtos.id"))
    quantidade: Mapped[int]
    # Nome e preço do momento da compra. Mudar o produto não altera pedidos antigos.
    nome: Mapped[str] = mapped_column(String(160))
    preco_centavos: Mapped[int]


class StatusPagamento(StrEnum):
    PENDENTE = "pendente"
    APROVADO = "aprovado"
    RECUSADO = "recusado"
    ESTORNADO = "estornado"


class Pagamento(Base):
    __tablename__ = "pagamentos"
    __table_args__ = (
        CheckConstraint("valor_centavos >= 0", name="valor_nao_negativo"),
        # Segunda barreira contra cobrança dupla, caso o código erre.
        Index(
            "uq_pagamentos_um_pendente",
            "pedido_id",
            unique=True,
            postgresql_where=text("status = 'pendente'"),
        ),
        Index(
            "uq_pagamentos_um_aprovado",
            "pedido_id",
            unique=True,
            postgresql_where=text("status = 'aprovado'"),
        ),
    )

    id: Mapped[int] = mapped_column(primary_key=True)
    pedido_id: Mapped[int] = mapped_column(ForeignKey("pedidos.id"), index=True)
    status: Mapped[StatusPagamento] = mapped_column(
        coluna_enum(StatusPagamento, "status_pagamento"), default=StatusPagamento.PENDENTE
    )
    valor_centavos: Mapped[int]
    criado_em: Mapped[datetime] = mapped_column(DateTime(timezone=True), server_default=func.now())
