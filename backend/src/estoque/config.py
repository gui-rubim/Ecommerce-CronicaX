from functools import lru_cache

from pydantic_settings import BaseSettings, SettingsConfigDict


class Configuracao(BaseSettings):
    model_config = SettingsConfigDict(env_file=("../.env", ".env"), extra="ignore")

    database_url: str = "postgresql+psycopg://estoque:estoque@localhost:5432/estoque"
    # Desligue só para rodar localmente, sem HTTPS.
    cookie_seguro: bool = True
    # Endereços do site, quando ele fica em um domínio diferente do da API.
    origens_permitidas: list[str] = []
    # Libera a entrada sem senha e APAGA pedidos e produtos sempre que a API sobe.
    modo_demonstracao: bool = False


@lru_cache
def obter_configuracao() -> Configuracao:
    return Configuracao()
