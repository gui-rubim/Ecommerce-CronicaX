from collections.abc import Iterator

import pytest
from fastapi.testclient import TestClient
from sqlalchemy import create_engine
from sqlalchemy.orm import Session

from estoque.banco import obter_sessao
from estoque.main import app


@pytest.fixture
def cliente_sem_banco() -> Iterator[TestClient]:
    # A porta 1 não tem nenhum banco escutando.
    engine = create_engine("postgresql+psycopg://x:x@127.0.0.1:1/x")

    def sessao_sem_banco() -> Iterator[Session]:
        with Session(engine) as sessao:
            yield sessao

    app.dependency_overrides[obter_sessao] = sessao_sem_banco
    yield TestClient(app)
    app.dependency_overrides.clear()


def test_saude_responde_503_quando_o_banco_esta_fora(cliente_sem_banco: TestClient) -> None:
    resposta = cliente_sem_banco.get("/api/saude")

    assert resposta.status_code == 503
    assert resposta.json() == {"detail": "Banco de dados indisponível"}
