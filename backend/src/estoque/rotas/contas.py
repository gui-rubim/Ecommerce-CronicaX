from fastapi import APIRouter, Request, Response, status

from estoque.banco import SessaoBanco
from estoque.esquemas import CadastroEntrada, ContaSaida, Erro, LoginEntrada
from estoque.modelos import Usuario
from estoque.seguranca import NOME_DO_COOKIE, TokenDaSessao, UsuarioAtual, gravar_cookie
from estoque.servicos import contas

rotas = APIRouter(prefix="/conta", tags=["conta"])


@rotas.get(
    "",
    response_model=ContaSaida,
    summary="Mostra quem está logado",
    responses={401: {"model": Erro}},
)
def mostrar(usuario: UsuarioAtual) -> Usuario:
    return usuario


@rotas.post(
    "",
    response_model=ContaSaida,
    status_code=status.HTTP_201_CREATED,
    summary="Cria a conta e já entra nela",
    responses={409: {"model": Erro}},
)
def criar(dados: CadastroEntrada, sessao: SessaoBanco, resposta: Response) -> Usuario:
    usuario = contas.criar_usuario(
        sessao, nome=dados.nome, email=dados.email, senha=dados.senha.get_secret_value()
    )
    token = contas.abrir_sessao(sessao, usuario)
    sessao.commit()
    gravar_cookie(resposta, token)
    return usuario


@rotas.post(
    "/entrar",
    response_model=ContaSaida,
    summary="Entra na conta",
    responses={401: {"model": Erro}, 429: {"model": Erro}},
)
def entrar(
    dados: LoginEntrada, sessao: SessaoBanco, requisicao: Request, resposta: Response
) -> Usuario:
    usuario = contas.autenticar(
        sessao,
        email=dados.email,
        senha=dados.senha.get_secret_value(),
        ip=requisicao.client.host if requisicao.client else "",
    )
    token = contas.abrir_sessao(sessao, usuario)
    sessao.commit()
    gravar_cookie(resposta, token)
    return usuario


@rotas.post("/sair", status_code=status.HTTP_204_NO_CONTENT, summary="Sai da conta")
def sair(sessao: SessaoBanco, resposta: Response, token: TokenDaSessao = None) -> None:
    if token:
        contas.fechar_sessao(sessao, token)
        sessao.commit()
    resposta.delete_cookie(NOME_DO_COOKIE)
