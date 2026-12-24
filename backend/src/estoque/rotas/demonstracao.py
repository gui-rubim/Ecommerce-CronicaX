from typing import Annotated

from fastapi import APIRouter, Depends, Response
from pydantic import BaseModel

from estoque.banco import SessaoBanco
from estoque.config import obter_configuracao
from estoque.erros import NaoEncontrado
from estoque.esquemas import ContaSaida, Erro
from estoque.modelos import Papel, Usuario
from estoque.seguranca import gravar_cookie
from estoque.servicos import contas


def modo_demonstracao() -> bool:
    return obter_configuracao().modo_demonstracao


ModoDemonstracao = Annotated[bool, Depends(modo_demonstracao)]

rotas = APIRouter(prefix="/demonstracao", tags=["demonstração"])


class DemonstracaoSaida(BaseModel):
    ativa: bool


class EntradaNaDemonstracao(BaseModel):
    papel: Papel


@rotas.get("", summary="Diz se a entrada sem cadastro está ligada")
def mostrar(ativa: ModoDemonstracao) -> DemonstracaoSaida:
    return DemonstracaoSaida(ativa=ativa)


@rotas.post(
    "/entrar",
    response_model=ContaSaida,
    summary="Entra sem cadastro, como cliente ou administrador",
    responses={404: {"model": Erro}},
)
def entrar(
    dados: EntradaNaDemonstracao,
    ativa: ModoDemonstracao,
    sessao: SessaoBanco,
    resposta: Response,
) -> Usuario:
    if not ativa:
        raise NaoEncontrado("A demonstração está desligada.")
    usuario = contas.obter_conta_de_demonstracao(sessao, dados.papel)
    token = contas.abrir_sessao(sessao, usuario)
    sessao.commit()
    gravar_cookie(resposta, token)
    return usuario
