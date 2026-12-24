"""Quem está fazendo a requisição e de onde ela veio."""

from collections.abc import Awaitable, Callable
from typing import Annotated
from urllib.parse import urlsplit

from fastapi import Cookie, Depends, Request, Response
from fastapi.responses import JSONResponse

from estoque.banco import SessaoBanco
from estoque.config import obter_configuracao
from estoque.erros import NaoAutenticado, SemPermissao
from estoque.modelos import Papel, Usuario
from estoque.servicos import contas

NOME_DO_COOKIE = "sessao"
METODOS_DE_LEITURA = {"GET", "HEAD", "OPTIONS"}

TokenDaSessao = Annotated[str | None, Cookie(alias=NOME_DO_COOKIE, include_in_schema=False)]


def usuario_atual(sessao: SessaoBanco, token: TokenDaSessao = None) -> Usuario:
    usuario = contas.usuario_da_sessao(sessao, token) if token else None
    if usuario is None:
        raise NaoAutenticado("Entre na sua conta para continuar.")
    return usuario


UsuarioAtual = Annotated[Usuario, Depends(usuario_atual)]


def exigir_administrador(usuario: UsuarioAtual) -> Usuario:
    if usuario.papel is not Papel.ADMIN:
        raise SemPermissao("Área restrita aos administradores.")
    return usuario


def gravar_cookie(resposta: Response, token: str) -> None:
    resposta.set_cookie(
        NOME_DO_COOKIE,
        token,
        max_age=int(contas.DURACAO_DA_SESSAO.total_seconds()),
        httponly=True,
        secure=obter_configuracao().cookie_seguro,
        samesite="lax",
    )


async def recusar_outros_sites(
    requisicao: Request, seguir: Callable[[Request], Awaitable[Response]]
) -> Response:
    """Impede que outro site altere dados usando o cookie de quem está logado aqui."""
    origem = requisicao.headers.get("origin")
    if origem and requisicao.method not in METODOS_DE_LEITURA:
        mesma = urlsplit(origem).netloc == requisicao.headers.get("host")
        if not mesma and origem not in obter_configuracao().origens_permitidas:
            return JSONResponse(
                {"detail": "Origem não permitida.", "codigo": "origem_invalida"}, 403
            )
    return await seguir(requisicao)
