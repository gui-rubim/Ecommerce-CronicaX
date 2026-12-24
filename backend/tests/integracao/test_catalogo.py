import pytest
from fastapi.testclient import TestClient

from .conftest import CriarProduto


def nomes(cliente: TestClient, **filtros: str | int) -> list[str]:
    resposta = cliente.get("/api/produtos", params=filtros)
    assert resposta.status_code == 200, resposta.text
    return [item["nome"] for item in resposta.json()["itens"]]


def test_mostra_so_produtos_ativos(cliente: TestClient, criar_produto: CriarProduto) -> None:
    ativo = criar_produto("Monitor", quantidade=3)
    inativo = criar_produto("Antigo", ativo=False)

    assert nomes(cliente) == ["Monitor"]
    assert cliente.get(f"/api/produtos/{ativo.slug}").json()["quantidade"] == 3
    resposta = cliente.get(f"/api/produtos/{inativo.slug}")
    assert resposta.status_code == 404
    assert resposta.json()["codigo"] == "nao_encontrado"


def test_busca_categoria_e_ordem(cliente: TestClient, criar_produto: CriarProduto) -> None:
    criar_produto("Monitor grande", preco_centavos=300, categoria="monitores")
    criar_produto("Monitor pequeno", preco_centavos=100, categoria="monitores")
    criar_produto("Cabo", preco_centavos=200, categoria="acessorios")

    assert nomes(cliente, ordem="menor_preco") == ["Monitor pequeno", "Cabo", "Monitor grande"]
    assert nomes(cliente, busca=" MONITOR ", ordem="nome") == ["Monitor grande", "Monitor pequeno"]
    assert nomes(cliente, categoria="acessorios") == ["Cabo"]
    assert nomes(cliente, categoria="nao-existe") == []


def test_busca_trata_curingas_como_texto(cliente: TestClient, criar_produto: CriarProduto) -> None:
    criar_produto("Cabo")
    criar_produto("Desconto de 10%")

    assert nomes(cliente, busca="%") == ["Desconto de 10%"]


def test_paginas_nao_repetem_nem_pulam(cliente: TestClient, criar_produto: CriarProduto) -> None:
    esperados = {criar_produto(preco_centavos=500).nome for _ in range(5)}

    paginas = [
        nomes(cliente, ordem="menor_preco", por_pagina=2, pagina=pagina) for pagina in (1, 2, 3)
    ]

    assert [len(pagina) for pagina in paginas] == [2, 2, 1]
    assert {nome for pagina in paginas for nome in pagina} == esperados
    assert cliente.get("/api/produtos", params={"por_pagina": 2}).json()["paginas"] == 3


@pytest.mark.parametrize("filtro", [{"pagina": 0}, {"por_pagina": 1000}, {"ordem": "xyz"}])
def test_filtro_invalido(cliente: TestClient, filtro: dict[str, str | int]) -> None:
    assert cliente.get("/api/produtos", params=filtro).status_code == 422
