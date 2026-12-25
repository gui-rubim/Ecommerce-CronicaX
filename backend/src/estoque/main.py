from fastapi import FastAPI

from estoque.erros import ErroDeNegocio, responder_erro_de_negocio
from estoque.rotas import (
    carrinho,
    catalogo,
    contas,
    demonstracao,
    pagamentos,
    painel,
    pedidos,
    saude,
)
from estoque.seguranca import recusar_outros_sites

app = FastAPI(
    title="CrônicaX",
    description="Loja com controle de estoque que não vende o que não tem.",
    version="0.1.0",
    docs_url="/api/docs",
    redoc_url=None,
    openapi_url="/api/openapi.json",
)
app.middleware("http")(recusar_outros_sites)
app.add_exception_handler(ErroDeNegocio, responder_erro_de_negocio)
for modulo in (saude, catalogo, carrinho, contas, demonstracao, pedidos, pagamentos, painel):
    app.include_router(modulo.rotas, prefix="/api")
