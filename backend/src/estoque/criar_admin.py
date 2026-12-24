"""Cria um administrador. A senha é digitada na hora e não aparece na tela."""

import sys
from getpass import getpass

from pydantic import ValidationError
from sqlalchemy.orm import Session

from estoque.banco import obter_engine
from estoque.erros import EmailEmUso
from estoque.esquemas import CadastroEntrada
from estoque.modelos import Papel
from estoque.servicos.contas import criar_usuario


def principal() -> str | None:
    try:
        dados = CadastroEntrada.model_validate(
            {
                "nome": input("Nome: "),
                "email": input("E-mail: "),
                "senha": getpass("Senha (mínimo 8 caracteres): "),
            }
        )
        with Session(obter_engine()) as sessao, sessao.begin():
            criar_usuario(
                sessao,
                nome=dados.nome,
                email=dados.email,
                senha=dados.senha.get_secret_value(),
                papel=Papel.ADMIN,
            )
    except ValidationError as erro:
        return "\n".join(f"{e['loc'][0]}: {e['msg']}" for e in erro.errors())
    except EmailEmUso as erro:
        return erro.mensagem
    print("Administrador criado.")
    return None


if __name__ == "__main__":
    sys.exit(principal())
