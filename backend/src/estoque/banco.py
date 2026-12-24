from collections.abc import Iterator
from functools import lru_cache
from typing import Annotated

from fastapi import Depends
from sqlalchemy import Engine, create_engine
from sqlalchemy.orm import Session

from estoque.config import obter_configuracao


@lru_cache
def obter_engine() -> Engine:
    return create_engine(
        obter_configuracao().database_url,
        # Descarta conexões que o banco derrubou enquanto estavam paradas.
        pool_pre_ping=True,
        connect_args={"connect_timeout": 5},
    )


def obter_sessao() -> Iterator[Session]:
    with Session(obter_engine()) as sessao:
        yield sessao


SessaoBanco = Annotated[Session, Depends(obter_sessao)]
