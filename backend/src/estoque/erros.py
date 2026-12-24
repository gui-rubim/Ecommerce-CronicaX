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


class PedidoNaoPermiteAcao(ErroDeNegocio):
    codigo = "pedido_nao_permite"


class MuitosPedidosAbertos(ErroDeNegocio):
    codigo = "muitos_pedidos_abertos"


class SkuEmUso(ErroDeNegocio):
    codigo = "sku_em_uso"


class NaoAutenticado(ErroDeNegocio):
    status = 401
    codigo = "nao_autenticado"


class SemPermissao(ErroDeNegocio):
    status = 403
    codigo = "sem_permissao"


class EmailEmUso(ErroDeNegocio):
    codigo = "email_em_uso"


class MuitasTentativas(ErroDeNegocio):
    status = 429
    codigo = "muitas_tentativas"


async def responder_erro_de_negocio(_: Request, erro: Exception) -> JSONResponse:
    assert isinstance(erro, ErroDeNegocio)
    return JSONResponse({"detail": erro.mensagem, "codigo": erro.codigo}, erro.status)
