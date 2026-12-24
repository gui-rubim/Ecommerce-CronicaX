from typing import Annotated

from pydantic import (
    AfterValidator,
    BaseModel,
    ConfigDict,
    EmailStr,
    Field,
    SecretStr,
    StringConstraints,
)

from estoque.modelos import Papel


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
