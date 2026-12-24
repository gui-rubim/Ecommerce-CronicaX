from datetime import UTC, datetime
from typing import Annotated, Literal, Self
from uuid import UUID

from pydantic import (
    AfterValidator,
    BaseModel,
    ConfigDict,
    EmailStr,
    Field,
    SecretStr,
    StringConstraints,
    computed_field,
    model_validator,
)

from estoque.modelos import Papel, StatusPagamento, StatusPedido, TipoMovimentacao


class Saida(BaseModel):
    model_config = ConfigDict(from_attributes=True)


class Erro(BaseModel):
    detail: str
    codigo: str


class CategoriaSaida(Saida):
    nome: str
    slug: str


class ImagemSaida(Saida):
    url: str
    texto_alternativo: str


class ProdutoSaida(Saida):
    id: int
    sku: str
    slug: str
    nome: str
    descricao: str
    preco_centavos: int
    quantidade: int
    categoria: CategoriaSaida
    imagens: list[ImagemSaida]


class PaginaDeProdutos(BaseModel):
    itens: list[ProdutoSaida]
    total: int
    pagina: int
    paginas: int


class ContaSaida(Saida):
    nome: str
    email: str
    papel: Papel


class LoginEntrada(BaseModel):
    email: EmailStr
    senha: SecretStr = Field(max_length=128)


class CadastroEntrada(BaseModel):
    nome: Annotated[str, StringConstraints(strip_whitespace=True, min_length=2, max_length=120)]
    email: EmailStr
    senha: SecretStr = Field(min_length=8, max_length=128)


class ItemEntrada(BaseModel):
    produto_id: int = Field(ge=1, le=2_147_483_647)
    quantidade: int = Field(ge=1, le=999)


def _sem_repetir(itens: list[ItemEntrada]) -> list[ItemEntrada]:
    if len({item.produto_id for item in itens}) != len(itens):
        raise ValueError("cada produto pode aparecer uma vez só")
    return itens


Itens = Annotated[
    list[ItemEntrada], Field(min_length=1, max_length=50), AfterValidator(_sem_repetir)
]


class CarrinhoEntrada(BaseModel):
    itens: Itens


class LinhaDoCarrinho(BaseModel):
    produto_id: int
    slug: str
    nome: str
    imagem: str | None
    preco_centavos: int
    quantidade: int
    disponivel: int
    total_centavos: int


class CarrinhoSaida(BaseModel):
    linhas: list[LinhaDoCarrinho]
    subtotal_centavos: int
    frete_centavos: int
    total_centavos: int
    pode_comprar: bool


def _texto(maximo: int, minimo: int = 1) -> StringConstraints:
    return StringConstraints(strip_whitespace=True, min_length=minimo, max_length=maximo)


UFS = "AC|AL|AM|AP|BA|CE|DF|ES|GO|MA|MG|MS|MT|PA|PB|PE|PI|PR|RJ|RN|RO|RR|RS|SC|SE|SP|TO"


class Endereco(Saida):
    destinatario: Annotated[str, _texto(120, 2)]
    cep: Annotated[str, StringConstraints(pattern=r"^\d{8}$")]
    logradouro: Annotated[str, _texto(160)]
    numero: Annotated[str, _texto(20)]
    complemento: Annotated[str, _texto(80, 0)] = ""
    bairro: Annotated[str, _texto(80)]
    cidade: Annotated[str, _texto(80)]
    uf: Annotated[str, StringConstraints(pattern=f"^({UFS})$")]


class PedidoEntrada(BaseModel):
    chave: UUID = Field(description="Gerada pelo site. Repetir a chave devolve o mesmo pedido.")
    itens: Itens
    endereco: Endereco


class ItemDoPedido(Saida):
    produto_id: int
    nome: str
    quantidade: int
    preco_centavos: int


class PagamentoSaida(Saida):
    id: int
    status: StatusPagamento
    valor_centavos: int


class PedidoBase(Saida):
    id: int
    status: StatusPedido
    itens: list[ItemDoPedido]
    subtotal_centavos: int
    frete_centavos: int
    total_centavos: int
    criado_em: datetime
    reserva_expira_em: datetime
    pagamento: PagamentoSaida | None = Field(description="A tentativa mais recente.")

    @computed_field(description="Calculado aqui para não depender do relógio do cliente.")
    def segundos_para_pagar(self) -> int:
        if self.status is not StatusPedido.AGUARDANDO_PAGAMENTO:
            return 0
        return max(0, int((self.reserva_expira_em - datetime.now(UTC)).total_seconds()))


class PedidoSaida(PedidoBase, Endereco):
    pass


class PedidoDoPainel(PedidoBase):
    endereco: Endereco | None = Field(description="Oculto para o administrador de demonstração.")


class ProdutoDoPainel(ProdutoSaida):
    ativo: bool


class PaginaDoPainel(BaseModel):
    itens: list[ProdutoDoPainel]
    total: int
    pagina: int
    paginas: int


Preco = Annotated[int, Field(ge=0, le=100_000_000)]
Nome = Annotated[str, _texto(160, 2)]
Descricao = Annotated[str, _texto(5_000, 0)]


class ProdutoNovo(BaseModel):
    sku: Annotated[str, StringConstraints(to_upper=True, pattern=r"^[A-Za-z0-9-]{2,40}$")]
    nome: Nome
    descricao: Descricao = ""
    preco_centavos: Preco
    categoria: str
    imagem_url: Annotated[str, StringConstraints(pattern=r"^(https://|/[^/])", max_length=500)] = (
        "/produtos/sem-foto.svg"
    )


class ProdutoAlterado(BaseModel):
    """Só o que for enviado muda. A quantidade só muda por movimentação."""

    model_config = ConfigDict(extra="forbid")

    nome: Nome | None = None
    descricao: Descricao | None = None
    preco_centavos: Preco | None = None
    ativo: bool | None = None


class MovimentacaoEntrada(BaseModel):
    tipo: Literal[TipoMovimentacao.ENTRADA, TipoMovimentacao.AJUSTE]
    variacao: int = Field(ge=-100_000, le=100_000)
    motivo: Annotated[str, _texto(200, 3)]

    @model_validator(mode="after")
    def conferir_sinal(self) -> Self:
        if self.variacao == 0:
            raise ValueError("a variação não pode ser zero")
        if self.tipo is TipoMovimentacao.ENTRADA and self.variacao < 0:
            raise ValueError("uma entrada precisa ser positiva")
        return self


class MovimentacaoSaida(Saida):
    id: int
    tipo: TipoMovimentacao
    variacao: int
    motivo: str
    pedido_id: int | None
    criado_em: datetime


class EstoqueBaixo(Saida):
    id: int
    nome: str
    quantidade: int


class Resumo(BaseModel):
    vendas_centavos: int
    pedidos_a_enviar: int
    pedidos_aguardando_pagamento: int
    estoque_baixo: list[EstoqueBaixo]
