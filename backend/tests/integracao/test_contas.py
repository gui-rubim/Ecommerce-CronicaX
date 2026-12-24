from datetime import UTC, datetime, timedelta

import pytest
from fastapi.testclient import TestClient
from sqlalchemy import select, update
from sqlalchemy.orm import Session

from estoque.modelos import Papel, SessaoDeUsuario, Usuario

ANA = {"nome": "Ana", "email": "Ana@Example.com", "senha": "senha-da-ana"}


def entrar(cliente: TestClient, senha: str = ANA["senha"], email: str = ANA["email"]) -> int:
    resposta = cliente.post("/api/conta/entrar", json={"email": email, "senha": senha})
    return int(resposta.status_code)


def test_criar_conta_sair_e_entrar(cliente: TestClient, sessao: Session) -> None:
    assert cliente.get("/api/conta").status_code == 401

    criada = cliente.post("/api/conta", json=ANA)
    assert criada.status_code == 201
    assert criada.json() == {"nome": "Ana", "email": "ana@example.com", "papel": "cliente"}
    cookie = criada.headers["set-cookie"].lower()
    assert all(parte in cookie for parte in ("httponly", "secure", "samesite=lax"))
    assert cliente.get("/api/conta").json()["nome"] == "Ana"

    antigo = cliente.cookies["sessao"]
    assert cliente.post("/api/conta/sair").status_code == 204
    # O token antigo deixa de valer no servidor, não só no navegador.
    cliente.cookies.set("sessao", antigo)
    assert cliente.get("/api/conta").status_code == 401

    cliente.cookies.clear()
    assert entrar(cliente) == 200
    assert cliente.get("/api/conta").status_code == 200


def test_senha_e_token_nao_ficam_legiveis_no_banco(cliente: TestClient, sessao: Session) -> None:
    cliente.post("/api/conta", json=ANA)

    assert sessao.scalars(select(Usuario.senha_hash)).one().startswith("$argon2id$")
    assert sessao.scalars(select(SessaoDeUsuario.token_hash)).one() != cliente.cookies["sessao"]


def test_ninguem_se_cadastra_como_administrador(cliente: TestClient, sessao: Session) -> None:
    cliente.post("/api/conta", json={**ANA, "papel": "admin"})

    assert sessao.scalars(select(Usuario.papel)).one() is Papel.CLIENTE


def test_email_repetido_mesmo_com_maiusculas(cliente: TestClient) -> None:
    cliente.post("/api/conta", json=ANA)

    repetida = cliente.post("/api/conta", json={**ANA, "email": "ANA@example.COM"})

    assert repetida.status_code == 409
    assert repetida.json()["codigo"] == "email_em_uso"


def test_bloqueia_depois_de_cinco_senhas_erradas(cliente: TestClient) -> None:
    cliente.post("/api/conta", json=ANA)

    assert [entrar(cliente, "errada") for _ in range(6)] == [401] * 5 + [429]
    assert entrar(cliente) == 429
    # O bloqueio é daquele e-mail, não da loja inteira.
    assert entrar(cliente, email="outra@example.com") == 401


def test_sessao_vencida_nao_vale(cliente: TestClient, sessao: Session) -> None:
    cliente.post("/api/conta", json=ANA)
    sessao.execute(
        update(SessaoDeUsuario).values(expira_em=datetime.now(UTC) - timedelta(seconds=1))
    )
    sessao.commit()

    assert cliente.get("/api/conta").status_code == 401


@pytest.mark.parametrize("campo", [{"senha": "curta"}, {"email": "invalido"}, {"nome": " "}])
def test_cadastro_invalido(cliente: TestClient, campo: dict[str, str]) -> None:
    resposta = cliente.post("/api/conta", json={**ANA, **campo})

    assert resposta.status_code == 422


def test_recusa_alteracao_vinda_de_outro_site(cliente: TestClient) -> None:
    de_fora = cliente.post("/api/conta", json=ANA, headers={"Origin": "https://malicioso.example"})
    daqui = cliente.post("/api/conta", json=ANA, headers={"Origin": "https://testserver"})

    assert (de_fora.status_code, daqui.status_code) == (403, 201)
