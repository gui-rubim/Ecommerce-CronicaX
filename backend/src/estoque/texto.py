import re
import unicodedata


def gerar_slug(texto: str) -> str:
    """'Áudio e Reunião' vira 'audio-e-reuniao'."""
    sem_acento = unicodedata.normalize("NFKD", texto).encode("ascii", "ignore").decode()
    return re.sub(r"[^a-z0-9]+", "-", sem_acento.lower()).strip("-")
