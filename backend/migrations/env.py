from alembic import context
from sqlalchemy import create_engine

from estoque.config import obter_configuracao
from estoque.modelos import Base

# Os testes informam outro banco por aqui.
url = context.config.attributes.get("url") or obter_configuracao().database_url

with create_engine(url).connect() as conexao:
    context.configure(connection=conexao, target_metadata=Base.metadata)
    with context.begin_transaction():
        context.run_migrations()
