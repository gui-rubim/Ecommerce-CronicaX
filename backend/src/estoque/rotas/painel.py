from collections.abc import Sequence
from enum import StrEnum
from math import ceil
from typing import Annotated

from fastapi import APIRouter, Depends, Query, status

from estoque.banco import SessaoBanco
from estoque.erros import SemPermissao
from estoque.esquemas import (
    Endereco,
    Erro,
    EstoqueBaixo,
    MovimentacaoEntrada,
    MovimentacaoSaida,
    PaginaDoPainel,
    PedidoBase,
    PedidoDoPainel,
    ProdutoAlterado,
    ProdutoDoPainel,
    ProdutoNovo,
    Resumo,
)
from estoque.modelos import MovimentacaoEstoque, Pedido, Produto, StatusPedido, Usuario
from estoque.seguranca import exigir_administrador
from estoque.servicos import painel
from estoque.servicos.contas import EMAIL_DO_ADMIN_DE_DEMONSTRACAO
from estoque.servicos.estoque import movimentar
from estoque.servicos.pedidos import liberar_reservas_vencidas

rotas = APIRouter(
    prefix="/painel",
    tags=["painel"],
    # Vale para todas as rotas deste arquivo. Rota nova já nasce protegida.
    dependencies=[Depends(exigir_administrador)],
    responses={codigo: {"model": Erro} for codigo in (401, 403, 404, 409)},
)


class Acao(StrEnum):
    ENVIAR = "enviar"
    ENTREGAR = "entregar"
    CANCELAR = "cancelar"


ETAPAS = {
    Acao.ENVIAR: ({StatusPedido.PAGO}, StatusPedido.ENVIADO),
    Acao.ENTREGAR: ({StatusPedido.ENVIADO}, StatusPedido.ENTREGUE),
    Acao.CANCELAR: (
        {StatusPedido.AGUARDANDO_PAGAMENTO, StatusPedido.PAGO},
        StatusPedido.CANCELADO,
    ),
}


def visitante_no_painel(
    usuario: Annotated[Usuario, Depends(exigir_administrador)],
) -> bool:
    """No painel de demonstração entra qualquer pessoa da internet."""
    return usuario.email == EMAIL_DO_ADMIN_DE_DEMONSTRACAO


VisitanteNoPainel = Annotated[bool, Depends(visitante_no_painel)]


def mostrar_pedido(pedido: Pedido, *, ocultar_endereco: bool) -> PedidoDoPainel:
    return PedidoDoPainel(
        **PedidoBase.model_validate(pedido).model_dump(exclude={"segundos_para_pagar"}),
        endereco=None if ocultar_endereco else Endereco.model_validate(pedido),
    )


@rotas.get("/resumo", summary="Vendas, pedidos a enviar e estoque baixo")
def resumir(sessao: SessaoBanco) -> Resumo:
    liberar_reservas_vencidas(sessao)
    return Resumo(
        vendas_centavos=painel.somar_vendas(sessao),
        pedidos_a_enviar=painel.contar_pedidos(sessao, StatusPedido.PAGO),
        pedidos_aguardando_pagamento=painel.contar_pedidos(
            sessao, StatusPedido.AGUARDANDO_PAGAMENTO
        ),
        estoque_baixo=[EstoqueBaixo.model_validate(p) for p in painel.listar_estoque_baixo(sessao)],
    )


@rotas.get("/produtos", summary="Lista todos os produtos, inclusive desativados")
def listar_produtos(
    sessao: SessaoBanco,
    busca: Annotated[str | None, Query(max_length=80)] = None,
    pagina: Annotated[int, Query(ge=1, le=10_000)] = 1,
) -> PaginaDoPainel:
    produtos, total = painel.listar_produtos(
        sessao, busca=busca.strip() if busca else None, pagina=pagina, por_pagina=20
    )
    return PaginaDoPainel(
        itens=[ProdutoDoPainel.model_validate(produto) for produto in produtos],
        total=total,
        pagina=pagina,
        paginas=ceil(total / 20),
    )


@rotas.post(
    "/produtos",
    response_model=ProdutoDoPainel,
    status_code=status.HTTP_201_CREATED,
    summary="Cadastra um produto, com estoque zero",
)
def criar_produto(dados: ProdutoNovo, sessao: SessaoBanco, visitante: VisitanteNoPainel) -> Produto:
    if visitante and not dados.imagem_url.startswith("/"):
        raise SemPermissao("Na demonstração, a imagem não pode vir de outro site.")
    produto = painel.criar_produto(sessao, dados)
    sessao.commit()
    return produto


@rotas.get("/produtos/{produto_id}", response_model=ProdutoDoPainel, summary="Mostra um produto")
def obter_produto(produto_id: int, sessao: SessaoBanco) -> Produto:
    return painel.obter_produto(sessao, produto_id)


@rotas.patch("/produtos/{produto_id}", response_model=ProdutoDoPainel, summary="Altera um produto")
def alterar_produto(produto_id: int, dados: ProdutoAlterado, sessao: SessaoBanco) -> Produto:
    produto = painel.alterar_produto(sessao, produto_id, dados.model_dump(exclude_none=True))
    sessao.commit()
    return produto


@rotas.get(
    "/produtos/{produto_id}/movimentacoes",
    response_model=list[MovimentacaoSaida],
    summary="Histórico de estoque do produto",
)
def listar_movimentacoes(produto_id: int, sessao: SessaoBanco) -> Sequence[MovimentacaoEstoque]:
    return painel.listar_movimentacoes(sessao, produto_id)


@rotas.post(
    "/produtos/{produto_id}/movimentacoes",
    response_model=ProdutoDoPainel,
    status_code=status.HTTP_201_CREATED,
    summary="Registra uma entrada ou um ajuste de estoque",
)
def movimentar_estoque(produto_id: int, dados: MovimentacaoEntrada, sessao: SessaoBanco) -> Produto:
    movimentar(
        sessao,
        produto_id=produto_id,
        tipo=dados.tipo,
        variacao=dados.variacao,
        motivo=dados.motivo,
    )
    sessao.commit()
    return painel.obter_produto(sessao, produto_id)


@rotas.get("/pedidos", summary="Lista os últimos 100 pedidos")
def listar_pedidos(
    sessao: SessaoBanco,
    visitante: VisitanteNoPainel,
    situacao: Annotated[StatusPedido | None, Query(alias="status")] = None,
) -> list[PedidoDoPainel]:
    liberar_reservas_vencidas(sessao)
    return [
        mostrar_pedido(pedido, ocultar_endereco=visitante)
        for pedido in painel.listar_pedidos(sessao, situacao)
    ]


@rotas.post(
    "/pedidos/{pedido_id}/{acao}",
    summary="Marca como enviado ou entregue, ou cancela antes do envio",
)
def avancar_pedido(
    pedido_id: int, acao: Acao, sessao: SessaoBanco, visitante: VisitanteNoPainel
) -> PedidoDoPainel:
    de, para = ETAPAS[acao]
    pedido = painel.avancar_pedido(sessao, pedido_id, de=de, para=para)
    sessao.commit()
    return mostrar_pedido(pedido, ocultar_endereco=visitante)
