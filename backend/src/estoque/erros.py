from fastapi import Request
from fastapi.responses import JSONResponse


class ErroDeNegocio(Exception):
    """Uma regra da loja foi violada. Vira uma resposta HTTP com código estável."""

    status = 409
    codigo = "conflito"

    def __init__(self, mensagem: str) -> None:
        super().__init__(mensagem)
        self.mensagem = mensagem


class NaoEncontrado(ErroDeNegocio):
    status = 404
    codigo = "nao_encontrado"


class EstoqueInsuficiente(ErroDeNegocio):
    codigo = "estoque_insuficiente"


async def responder_erro_de_negocio(_: Request, erro: Exception) -> JSONResponse:
    assert isinstance(erro, ErroDeNegocio)
    return JSONResponse({"detail": erro.mensagem, "codigo": erro.codigo}, erro.status)
