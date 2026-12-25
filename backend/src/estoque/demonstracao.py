"""Deixa a loja de demonstração no estado inicial: produtos, estoque e alguns pedidos.

Roda sempre que a API sobe, e só faz algo com MODO_DEMONSTRACAO=true, porque apaga
pedidos, produtos e clientes. Administradores criados por comando continuam existindo.
"""

import secrets
from datetime import UTC, datetime, timedelta
from uuid import uuid4

from sqlalchemy import delete, select, text, update
from sqlalchemy.orm import Session

from estoque.banco import obter_engine
from estoque.config import obter_configuracao
from estoque.modelos import (
    Categoria,
    ImagemProduto,
    MovimentacaoEstoque,
    Papel,
    Pedido,
    Produto,
    SessaoDeUsuario,
    StatusPedido,
    TipoMovimentacao,
    Usuario,
)
from estoque.servicos.contas import criar_usuario, obter_conta_de_demonstracao
from estoque.servicos.estoque import movimentar
from estoque.servicos.pagamentos import iniciar_pagamento, receber_resposta
from estoque.servicos.painel import avancar_pedido
from estoque.servicos.pedidos import cancelar_pedido, criar_pedido
from estoque.texto import gerar_slug

CATEGORIAS = {
    "notebooks": "Notebooks",
    "smartphones": "Smartphones",
    "monitores": "Monitores",
    "audio": "Áudio e reunião",
    "acessorios": "Acessórios",
}

# sku, nome, descrição, preço em centavos, quantidade, categoria, texto alternativo da foto
PRODUTOS = [
    ("NB-MBA13", "MacBook Air 13 polegadas 16 GB", "Leve e silencioso, para equipes que trabalham fora do escritório.", 999900, 24, "notebooks", "Notebook prateado fino, aberto, com fundo de tela em tons de vinho e laranja"),
    ("NB-MBP14", "MacBook Pro 14 polegadas 24 GB", "Para times de design, vídeo e desenvolvimento.", 1899900, 8, "notebooks", "Notebook cinza-escuro aberto, com alto-falantes ao lado do teclado"),
    ("NB-TP14", "ThinkPad 14 polegadas 16 GB", "Teclado resistente a respingos e porta de rede, para uso intenso no escritório.", 749900, 40, "notebooks", "Notebook preto fosco aberto, com botão vermelho no meio do teclado"),
    ("SP-IP128", "iPhone 128 GB", "Celular corporativo com gestão remota de aparelhos.", 549900, 1, "smartphones", "Celular branco de frente e de costas, com duas câmeras"),
    ("SP-IPP256", "iPhone Pro 256 GB", "Câmera avançada para equipes de campo e conteúdo.", 899900, 12, "smartphones", "Celular grafite de frente e de costas, com três câmeras"),
    ("MN-27QHD", "Monitor 27 polegadas QHD", "Altura regulável e conexão USB-C com um único cabo.", 189900, 60, "monitores", "Monitor plano de bordas finas em suporte prateado"),
    ("MN-34UW", "Monitor ultralargo 34 polegadas", "Duas janelas lado a lado, sem emenda no meio.", 329900, 15, "monitores", "Monitor ultralargo de tela curva em suporte cinza-escuro"),
    ("AU-JBLGO", "Caixa de som JBL portátil", "Som para salas pequenas e eventos, com bateria.", 29900, 80, "audio", "Caixa de som pequena cor de vinho, com alça laranja"),
    ("AU-JBLCH", "Caixa de som JBL Charge", "Mais potência para treinamentos e áreas abertas.", 99900, 0, "audio", "Caixa de som cilíndrica preta, com lateral cor de vinho"),
    ("AU-HEAD", "Headset com cancelamento de ruído", "Microfone que isola o barulho do escritório.", 69900, 100, "audio", "Headset preto com microfone de haste"),
    ("AC-DOCK", "Dock USB-C 11 em 1", "Vídeo, rede e energia em uma só conexão.", 84900, 35, "acessorios", "Dock de alumínio cinza com fileira de portas e cabo USB-C"),
    ("AC-TECL", "Kit teclado e mouse sem fio", "Silencioso, com bateria de longa duração.", 32900, 150, "acessorios", "Teclado e mouse brancos sem fio"),
]  # fmt: skip


# dias atrás, situação final, {sku: quantidade}
PEDIDOS = [
    (12, StatusPedido.ENTREGUE, {"NB-TP14": 3, "AC-DOCK": 3}),
    (8, StatusPedido.ENTREGUE, {"AU-HEAD": 10}),
    (5, StatusPedido.CANCELADO, {"MN-34UW": 1}),
    (3, StatusPedido.ENVIADO, {"MN-27QHD": 4, "AC-TECL": 4}),
    (1, StatusPedido.PAGO, {"NB-MBP14": 2}),
    (0, StatusPedido.PAGO, {"AU-JBLGO": 2, "AC-TECL": 1}),
]

ENDERECO_FICTICIO = {
    "destinatario": "Empresa Fictícia",
    "cep": "01001000",
    "logradouro": "Praça da Sé",
    "numero": "100",
    "complemento": "",
    "bairro": "Sé",
    "cidade": "São Paulo",
    "uf": "SP",
}


def limpar(sessao: Session) -> None:
    # O TRUNCATE não avisa a sessão, que guardaria produtos que não existem mais.
    sessao.expunge_all()
    sessao.execute(
        text(
            "TRUNCATE pagamentos, itens_pedido, movimentacoes_estoque, pedidos,"
            " imagens_produto, produtos, categorias, falhas_de_login RESTART IDENTITY"
        )
    )
    clientes = select(Usuario.id).where(Usuario.papel == Papel.CLIENTE)
    sessao.execute(delete(SessaoDeUsuario).where(SessaoDeUsuario.usuario_id.in_(clientes)))
    sessao.execute(delete(Usuario).where(Usuario.papel == Papel.CLIENTE))


def cadastrar_produtos(sessao: Session) -> dict[str, int]:
    """Devolve o id de cada SKU."""
    categorias = {slug: Categoria(slug=slug, nome=nome) for slug, nome in CATEGORIAS.items()}
    sessao.add_all(categorias.values())
    ids = {}
    for sku, nome, descricao, preco, quantidade, categoria, foto in PRODUTOS:
        produto = Produto(
            sku=sku,
            slug=gerar_slug(nome),
            nome=nome,
            descricao=descricao,
            preco_centavos=preco,
            categoria=categorias[categoria],
            imagens=[ImagemProduto(url=f"/produtos/{sku.lower()}.webp", texto_alternativo=foto)],
        )
        sessao.add(produto)
        sessao.flush()
        ids[sku] = produto.id
        if quantidade:
            movimentar(
                sessao,
                produto_id=produto.id,
                tipo=TipoMovimentacao.ENTRADA,
                variacao=quantidade,
                motivo="Estoque inicial",
            )
    return ids


def criar_pedidos(sessao: Session, produtos: dict[str, int]) -> None:
    """Passa pelas mesmas funções de uma compra de verdade, então o estoque bate."""
    cliente = criar_usuario(
        sessao,
        nome="Empresa Fictícia",
        email="compras@cronicax.example",
        senha=secrets.token_urlsafe(),
    ).id
    agora = datetime.now(UTC)
    # O estoque inicial precisa ser mais antigo que as vendas.
    sessao.execute(update(MovimentacaoEstoque).values(criado_em=agora - timedelta(days=30)))
    for dias, situacao, itens in PEDIDOS:
        pedido = criar_pedido(
            sessao,
            usuario_id=cliente,
            chave=uuid4(),
            quantidades={produtos[sku]: quantidade for sku, quantidade in itens.items()},
            endereco=ENDERECO_FICTICIO,
        )
        if situacao is StatusPedido.CANCELADO:
            cancelar_pedido(sessao, usuario_id=cliente, pedido_id=pedido.id)
        else:
            iniciar_pagamento(sessao, usuario_id=cliente, pedido_id=pedido.id)
            sessao.refresh(pedido)
            assert pedido.pagamento
            receber_resposta(
                sessao,
                usuario_id=cliente,
                pedido_id=pedido.id,
                pagamento_id=pedido.pagamento.id,
                aprovado=True,
            )
        etapas = (
            (StatusPedido.PAGO, StatusPedido.ENVIADO),
            (StatusPedido.ENVIADO, StatusPedido.ENTREGUE),
        )
        for de, para in etapas:
            if situacao is StatusPedido.ENTREGUE or para is situacao:
                avancar_pedido(sessao, pedido.id, de={de}, para=para)
        quando = agora - timedelta(days=dias, hours=1)
        sessao.execute(update(Pedido).where(Pedido.id == pedido.id).values(criado_em=quando))
        sessao.execute(
            update(MovimentacaoEstoque)
            .where(MovimentacaoEstoque.pedido_id == pedido.id)
            .values(criado_em=quando)
        )


def restaurar(sessao: Session) -> None:
    limpar(sessao)
    criar_pedidos(sessao, cadastrar_produtos(sessao))
    obter_conta_de_demonstracao(sessao, Papel.ADMIN)


def principal() -> str:
    if not obter_configuracao().modo_demonstracao:
        return "Modo de demonstração desligado. Nada foi alterado."
    with Session(obter_engine()) as sessao, sessao.begin():
        restaurar(sessao)
    return "Loja de demonstração restaurada."


if __name__ == "__main__":
    print(principal())
