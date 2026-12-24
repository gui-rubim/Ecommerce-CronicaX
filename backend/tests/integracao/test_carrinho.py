from typing import Any

from fastapi.testclient import TestClient

from .conftest import CriarProduto


def calcular(cliente: TestClient, *itens: tuple[int, int]) -> dict[str, Any]:
    corpo = {"itens": [{"produto_id": id_, "quantidade": qtd} for id_, qtd in itens]}
    resposta = cliente.post("/api/carrinho", json=corpo)
    assert resposta.status_code == 200, resposta.text
    dados: dict[str, Any] = resposta.json()
    return dados


def test_calcula_total_com_frete(cliente: TestClient, criar_produto: CriarProduto) -> None:
    barato = criar_produto(preco_centavos=1_000, quantidade=5)
    caro = criar_produto(preco_centavos=198_000, quantidade=5)

    com_frete = calcular(cliente, (barato.id, 2))
    gratis = calcular(cliente, (barato.id, 2), (caro.id, 1))

    assert (com_frete["frete_centavos"], com_frete["total_centavos"]) == (4_900, 6_900)
    assert (gratis["frete_centavos"], gratis["total_centavos"]) == (0, 200_000)
    assert gratis["pode_comprar"] is True


def test_avisa_quando_nao_ha_estoque(cliente: TestClient, criar_produto: CriarProduto) -> None:
    produto = criar_produto(quantidade=1)

    carrinho = calcular(cliente, (produto.id, 2))

    assert carrinho["pode_comprar"] is False
    assert carrinho["linhas"][0]["disponivel"] == 1


def test_produto_desativado_some(cliente: TestClient, criar_produto: CriarProduto) -> None:
    inativo = criar_produto(quantidade=1, ativo=False)

    carrinho = calcular(cliente, (inativo.id, 1), (999, 1))

    assert carrinho["linhas"] == []
    assert (carrinho["total_centavos"], carrinho["pode_comprar"]) == (0, False)


def test_produto_repetido_e_invalido(cliente: TestClient) -> None:
    item = {"produto_id": 1, "quantidade": 1}

    assert cliente.post("/api/carrinho", json={"itens": [item, item]}).status_code == 422
