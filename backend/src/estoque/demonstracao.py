"""Cadastra os produtos de demonstração. Pode rodar várias vezes sem duplicar nada."""

from sqlalchemy import select
from sqlalchemy.orm import Session

from estoque.banco import obter_engine
from estoque.modelos import Categoria, ImagemProduto, Produto, TipoMovimentacao
from estoque.servicos.estoque import movimentar
from estoque.texto import gerar_slug

CATEGORIAS = {
    "notebooks": "Notebooks",
    "smartphones": "Smartphones",
    "monitores": "Monitores",
    "audio": "Áudio e reunião",
    "acessorios": "Acessórios",
}

# sku, nome, descrição, preço em centavos, quantidade, categoria, desenho
PRODUTOS = [
    ("NB-MBA13", "MacBook Air 13 polegadas 16 GB", "Leve e silencioso, para equipes que trabalham fora do escritório.", 999900, 24, "notebooks", "notebook"),
    ("NB-MBP14", "MacBook Pro 14 polegadas 24 GB", "Para times de design, vídeo e desenvolvimento.", 1899900, 8, "notebooks", "notebook"),
    ("NB-TP14", "ThinkPad 14 polegadas 16 GB", "Teclado resistente a respingos e porta de rede, para uso intenso no escritório.", 749900, 40, "notebooks", "notebook"),
    ("SP-IP128", "iPhone 128 GB", "Celular corporativo com gestão remota de aparelhos.", 549900, 1, "smartphones", "celular"),
    ("SP-IPP256", "iPhone Pro 256 GB", "Câmera avançada para equipes de campo e conteúdo.", 899900, 12, "smartphones", "celular"),
    ("MN-27QHD", "Monitor 27 polegadas QHD", "Altura regulável e conexão USB-C com um único cabo.", 189900, 60, "monitores", "monitor"),
    ("MN-34UW", "Monitor ultralargo 34 polegadas", "Duas janelas lado a lado, sem emenda no meio.", 329900, 15, "monitores", "monitor"),
    ("AU-JBLGO", "Caixa de som JBL portátil", "Som para salas pequenas e eventos, com bateria.", 29900, 80, "audio", "caixa"),
    ("AU-JBLCH", "Caixa de som JBL Charge", "Mais potência para treinamentos e áreas abertas.", 99900, 0, "audio", "caixa"),
    ("AU-HEAD", "Headset com cancelamento de ruído", "Microfone que isola o barulho do escritório.", 69900, 100, "audio", "headset"),
    ("AC-DOCK", "Dock USB-C 11 em 1", "Vídeo, rede e energia em uma só conexão.", 84900, 35, "acessorios", "dock"),
    ("AC-TECL", "Kit teclado e mouse sem fio", "Silencioso, com bateria de longa duração.", 32900, 150, "acessorios", "teclado"),
]  # fmt: skip


def cadastrar(sessao: Session) -> int:
    categorias = {c.slug: c for c in sessao.scalars(select(Categoria))}
    for slug, nome in CATEGORIAS.items():
        if slug not in categorias:
            categorias[slug] = Categoria(slug=slug, nome=nome)
            sessao.add(categorias[slug])

    existentes = set(sessao.scalars(select(Produto.sku)))
    novos = 0
    for sku, nome, descricao, preco, quantidade, categoria, desenho in PRODUTOS:
        if sku in existentes:
            continue
        produto = Produto(
            sku=sku,
            slug=gerar_slug(nome),
            nome=nome,
            descricao=descricao,
            preco_centavos=preco,
            categoria=categorias[categoria],
            imagens=[
                ImagemProduto(url=f"/produtos/{desenho}.svg", texto_alternativo=f"Desenho: {nome}")
            ],
        )
        sessao.add(produto)
        sessao.flush()
        if quantidade:
            movimentar(
                sessao,
                produto_id=produto.id,
                tipo=TipoMovimentacao.ENTRADA,
                variacao=quantidade,
                motivo="Estoque inicial",
            )
        novos += 1
    return novos


if __name__ == "__main__":
    with Session(obter_engine()) as sessao, sessao.begin():
        print(f"Produtos de demonstração cadastrados: {cadastrar(sessao)}")
