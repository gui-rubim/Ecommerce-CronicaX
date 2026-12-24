from fastapi import FastAPI

from estoque.rotas import saude

app = FastAPI(
    title="Almox",
    description="Loja de equipamentos para empresas que não vende o que não tem.",
    version="0.1.0",
    docs_url="/api/docs",
    redoc_url=None,
    openapi_url="/api/openapi.json",
)
app.include_router(saude.rotas, prefix="/api")
