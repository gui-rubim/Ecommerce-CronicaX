import os
from collections.abc import Callable, Iterator
from itertools import count
from pathlib import Path

import pytest
from alembic import command
from alembic.config import Config
from fastapi.testclient import TestClient
from sqlalchemy import Engine, create_engine, make_url, text
from sqlalchemy.orm import Session

from estoque.banco import obter_sessao
from estoque.main import app
from estoque.modelos import Base, Categoria, Produto, TipoMovimentacao
from estoque.servicos.estoque import movimentar

URL_PADRAO = "postgresql+psycopg://estoque:estoque@localhost:5432/estoque_teste"
RAIZ = Path(__file__).parents[2]

CriarProduto = Callable[..., Produto]


def recriar_banco(url: str) -> None:
    """Apaga e recria o banco. Recusa qualquer nome que não termine em _teste."""
    destino = make_url(url)
    nome = destino.database or ""
    if not nome.endswith("_teste"):
        raise RuntimeError(f"Os testes apagam dados e não rodam no banco {nome!r}.")
    manutencao = create_engine(destino.set(database="postgres"), isolation_level="AUTOCOMMIT")
    with manutencao.connect() as conexao:
        conexao.execute(text(f'DROP DATABASE IF EXISTS "{nome}" WITH (FORCE)'))
        conexao.execute(text(f'CREATE DATABASE "{nome}"'))
    manutencao.dispose()


def configurar_alembic(url: str) -> Config:
    config = Config(RAIZ / "alembic.ini")
    config.attributes["url"] = url
    return config


@pytest.fixture(scope="session")
def url_teste() -> str:
    return os.environ.get("TESTE_DATABASE_URL", URL_PADRAO)


@pytest.fixture(scope="session")
def engine(url_teste: str) -> Iterator[Engine]:
    recriar_banco(url_teste)
    command.upgrade(configurar_alembic(url_teste), "head")
    engine = create_engine(url_teste, pool_size=20, max_overflow=40)
    yield engine
    engine.dispose()


@pytest.fixture
def sessao(engine: Engine) -> Iterator[Session]:
    with Session(engine, expire_on_commit=False) as sessao:
        yield sessao
    tabelas = ", ".join(tabela.name for tabela in Base.metadata.sorted_tables)
    with engine.begin() as conexao:
        conexao.execute(text(f"TRUNCATE {tabelas} RESTART IDENTITY CASCADE"))


@pytest.fixture
def cliente(engine: Engine, sessao: Session) -> Iterator[TestClient]:
    def sessao_por_requisicao() -> Iterator[Session]:
        with Session(engine) as nova:
            yield nova

    app.dependency_overrides[obter_sessao] = sessao_por_requisicao
    yield TestClient(app, base_url="https://testserver")
    app.dependency_overrides.clear()


@pytest.fixture
def criar_produto(sessao: Session) -> CriarProduto:
    numeros = count(1)

    def criar(
        nome: str | None = None,
        *,
        quantidade: int = 0,
        preco_centavos: int = 1000,
        categoria: str = "geral",
        ativo: bool = True,
    ) -> Produto:
        numero = next(numeros)
        dona = sessao.query(Categoria).filter_by(slug=categoria).one_or_none()
        produto = Produto(
            sku=f"SKU-{numero}",
            slug=f"produto-{numero}",
            nome=nome or f"Produto {numero}",
            preco_centavos=preco_centavos,
            ativo=ativo,
            categoria=dona or Categoria(slug=categoria, nome=categoria.title()),
        )
        sessao.add(produto)
        sessao.flush()
        if quantidade:
            movimentar(
                sessao,
                produto_id=produto.id,
                tipo=TipoMovimentacao.ENTRADA,
                variacao=quantidade,
            )
        sessao.commit()
        sessao.refresh(produto)
        return produto

    return criar
