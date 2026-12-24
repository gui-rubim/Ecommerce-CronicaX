import logging
from typing import Literal

from fastapi import APIRouter, HTTPException, status
from pydantic import BaseModel
from sqlalchemy import text
from sqlalchemy.exc import SQLAlchemyError

from estoque.banco import SessaoBanco

logger = logging.getLogger(__name__)
rotas = APIRouter(tags=["saúde"])


class Saude(BaseModel):
    status: Literal["ok"] = "ok"


@rotas.get(
    "/saude",
    summary="Verifica a API e o banco",
    responses={503: {"description": "Banco de dados indisponível"}},
)
def verificar_saude(sessao: SessaoBanco) -> Saude:
    try:
        sessao.execute(text("SELECT 1"))
    except SQLAlchemyError as erro:
        logger.exception("Falha ao consultar o banco")
        raise HTTPException(
            status.HTTP_503_SERVICE_UNAVAILABLE, "Banco de dados indisponível"
        ) from erro
    return Saude()
