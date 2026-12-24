from alembic import command
from sqlalchemy import make_url

from .conftest import configurar_alembic, recriar_banco


def test_migrations_sobem_descem_e_batem_com_os_modelos(url_teste: str) -> None:
    base = make_url(url_teste)
    nome = str(base.database).removesuffix("_teste") + "_migrations_teste"
    url = base.set(database=nome).render_as_string(hide_password=False)
    recriar_banco(url)
    config = configurar_alembic(url)

    command.upgrade(config, "head")
    command.downgrade(config, "base")
    command.upgrade(config, "head")

    command.check(config)
