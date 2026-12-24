"""Grava a descrição da API em um arquivo, sem precisar subir o servidor."""

import json
import sys
from pathlib import Path

from estoque.main import app

if __name__ == "__main__":
    conteudo = json.dumps(app.openapi(), ensure_ascii=False, indent=2, sort_keys=True)
    Path(sys.argv[1]).write_text(conteudo + "\n", encoding="utf-8")
