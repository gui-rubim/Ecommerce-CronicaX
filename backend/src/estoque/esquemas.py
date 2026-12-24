from pydantic import BaseModel, ConfigDict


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
