from functools import lru_cache

from pydantic_settings import BaseSettings, SettingsConfigDict


class Configuracao(BaseSettings):
    model_config = SettingsConfigDict(env_file=("../.env", ".env"), extra="ignore")

    database_url: str = "postgresql+psycopg://estoque:estoque@localhost:5432/estoque"


@lru_cache
def obter_configuracao() -> Configuracao:
    return Configuracao()
