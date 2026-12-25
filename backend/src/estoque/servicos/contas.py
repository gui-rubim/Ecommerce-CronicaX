import hashlib
import secrets
from datetime import UTC, datetime, timedelta

from argon2 import PasswordHasher
from argon2.exceptions import VerifyMismatchError
from sqlalchemy import delete, func, select
from sqlalchemy.dialects.postgresql import insert
from sqlalchemy.orm import Session

from estoque.erros import EmailEmUso, MuitasTentativas, NaoAutenticado
from estoque.modelos import FalhaDeLogin, Papel, SessaoDeUsuario, Usuario

DURACAO_DA_SESSAO = timedelta(days=7)
JANELA_DE_FALHAS = timedelta(minutes=15)
MAXIMO_DE_FALHAS = 5
# O domínio .example é reservado e nunca pertence a alguém.
EMAIL_DO_ADMIN_DE_DEMONSTRACAO = "administracao@cronicax.example"

_senhas = PasswordHasher()
# Conferido quando o e-mail não existe, para a resposta demorar o mesmo tempo.
_HASH_FALSO = _senhas.hash(secrets.token_hex())


def _resumir(texto: str) -> str:
    return hashlib.sha256(texto.encode()).hexdigest()


def criar_usuario(
    sessao: Session, *, nome: str, email: str, senha: str, papel: Papel = Papel.CLIENTE
) -> Usuario:
    usuario: Usuario | None = sessao.scalar(
        insert(Usuario)
        .values(nome=nome, email=email.lower(), senha_hash=_senhas.hash(senha), papel=papel)
        # Dois cadastros simultâneos com o mesmo e-mail: o segundo não insere nada.
        .on_conflict_do_nothing(index_elements=[Usuario.email])
        .returning(Usuario)
    )
    if usuario is None:
        raise EmailEmUso("Já existe uma conta com este e-mail.")
    return usuario


def obter_conta_de_demonstracao(sessao: Session, papel: Papel) -> Usuario:
    """O administrador é um só. Cada cliente é novo, para ninguém ver o pedido do outro."""
    if papel is Papel.ADMIN:
        nome, email = "Administração", EMAIL_DO_ADMIN_DE_DEMONSTRACAO
        existente = sessao.scalar(
            select(Usuario).where(Usuario.email == email, Usuario.papel == Papel.ADMIN)
        )
        if existente:
            return existente
    else:
        nome, email = "Visitante", f"visitante-{secrets.token_hex(8)}@cronicax.example"
    # Ninguém conhece a senha, então só dá para entrar pelo botão da demonstração.
    return criar_usuario(sessao, nome=nome, email=email, senha=secrets.token_urlsafe(), papel=papel)


def autenticar(sessao: Session, *, email: str, senha: str, ip: str) -> Usuario:
    """Confere a senha. Em caso de falha, grava a tentativa antes de recusar."""
    email = email.lower()
    chave = _resumir(f"{email}|{ip}")
    inicio = datetime.now(UTC) - JANELA_DE_FALHAS
    sessao.execute(delete(FalhaDeLogin).where(FalhaDeLogin.criado_em < inicio))
    falhas = sessao.scalar(
        select(func.count()).select_from(FalhaDeLogin).where(FalhaDeLogin.chave == chave)
    )
    if (falhas or 0) >= MAXIMO_DE_FALHAS:
        raise MuitasTentativas("Muitas tentativas. Espere 15 minutos e tente de novo.")

    usuario = sessao.scalar(select(Usuario).where(Usuario.email == email))
    try:
        _senhas.verify(usuario.senha_hash if usuario else _HASH_FALSO, senha)
    except VerifyMismatchError:
        usuario = None
    if usuario is None:
        sessao.add(FalhaDeLogin(chave=chave))
        sessao.commit()
        raise NaoAutenticado("E-mail ou senha incorretos.")

    sessao.execute(delete(FalhaDeLogin).where(FalhaDeLogin.chave == chave))
    return usuario


def abrir_sessao(sessao: Session, usuario: Usuario) -> str:
    """Devolve o token que vai no cookie."""
    agora = datetime.now(UTC)
    sessao.execute(delete(SessaoDeUsuario).where(SessaoDeUsuario.expira_em < agora))
    token = secrets.token_urlsafe(32)
    sessao.add(
        SessaoDeUsuario(
            token_hash=_resumir(token),
            usuario_id=usuario.id,
            expira_em=agora + DURACAO_DA_SESSAO,
        )
    )
    return token


def fechar_sessao(sessao: Session, token: str) -> None:
    sessao.execute(delete(SessaoDeUsuario).where(SessaoDeUsuario.token_hash == _resumir(token)))


def usuario_da_sessao(sessao: Session, token: str) -> Usuario | None:
    return sessao.scalar(
        select(Usuario)
        .join(SessaoDeUsuario)
        .where(
            SessaoDeUsuario.token_hash == _resumir(token),
            SessaoDeUsuario.expira_em > datetime.now(UTC),
        )
    )
