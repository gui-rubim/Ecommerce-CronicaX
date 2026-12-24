from fastapi import APIRouter

from estoque.banco import SessaoBanco
from estoque.esquemas import CarrinhoEntrada, CarrinhoSaida, LinhaDoCarrinho
from estoque.servicos.carrinho import calcular_frete, montar_linhas
from estoque.servicos.pedidos import liberar_reservas_vencidas

rotas = APIRouter(tags=["carrinho"])


@rotas.post("/carrinho", summary="Calcula o carrinho com preço e estoque atuais")
def calcular(dados: CarrinhoEntrada, sessao: SessaoBanco) -> CarrinhoSaida:
    """Só calcula. Nada é reservado até o pedido ser criado."""
    liberar_reservas_vencidas(sessao)
    linhas = montar_linhas(sessao, {item.produto_id: item.quantidade for item in dados.itens})
    subtotal = sum(linha.total_centavos for linha in linhas)
    frete = calcular_frete(subtotal) if linhas else 0
    return CarrinhoSaida(
        linhas=[
            LinhaDoCarrinho(
                produto_id=linha.produto.id,
                slug=linha.produto.slug,
                nome=linha.produto.nome,
                imagem=linha.produto.imagens[0].url if linha.produto.imagens else None,
                preco_centavos=linha.produto.preco_centavos,
                quantidade=linha.quantidade,
                disponivel=linha.produto.quantidade,
                total_centavos=linha.total_centavos,
            )
            for linha in linhas
        ],
        subtotal_centavos=subtotal,
        frete_centavos=frete,
        total_centavos=subtotal + frete,
        pode_comprar=bool(linhas)
        and all(linha.quantidade <= linha.produto.quantidade for linha in linhas),
    )
