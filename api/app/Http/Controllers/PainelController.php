<?php

namespace App\Http\Controllers;

use App\Enums\AcaoNoPedido;
use App\Enums\StatusPedido;
use App\Enums\TipoMovimentacao;
use App\Exceptions\SemPermissao;
use App\Http\Requests\MovimentacaoRequest;
use App\Http\Requests\PedidosDoPainelRequest;
use App\Http\Requests\ProdutoAlteradoRequest;
use App\Http\Requests\ProdutoNovoRequest;
use App\Http\Requests\ProdutosDoPainelRequest;
use App\Http\Resources\MovimentacaoResource;
use App\Http\Resources\PedidoDoPainelResource;
use App\Http\Resources\ProdutoDoPainelResource;
use App\Models\Usuario;
use App\Servicos\Contas;
use App\Servicos\Estoque;
use App\Servicos\Painel;
use App\Servicos\Pedidos;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

final class PainelController
{
    use RespondeProdutos;

    public function __construct(
        private readonly Painel $painel,
        private readonly Pedidos $pedidos,
    ) {}

    public function resumir(): JsonResponse
    {
        $this->pedidos->liberarReservasVencidas();

        return response()->json($this->painel->resumo());
    }

    public function listarProdutos(ProdutosDoPainelRequest $filtros): JsonResponse
    {
        return $this->pagina(
            $this->painel->produtos($filtros->validated('busca'), $filtros->integer('pagina', 1)),
            ProdutoDoPainelResource::class,
        );
    }

    /** Cadastra um produto, com estoque zero. */
    public function criarProduto(ProdutoNovoRequest $dados, #[CurrentUser] Usuario $usuario): JsonResponse
    {
        $produto = $dados->produto();
        // No painel de demonstração entra qualquer pessoa da internet.
        $visitante = $usuario->email === Contas::EMAIL_DO_ADMIN_DE_DEMONSTRACAO;
        if ($visitante && ! str_starts_with($produto['imagem_url'], '/')) {
            throw new SemPermissao('Na demonstração, a imagem não pode vir de outro site.');
        }

        return response()->json(new ProdutoDoPainelResource($this->painel->criarProduto($produto)), 201);
    }

    public function obterProduto(int $produto): JsonResponse
    {
        return response()->json(new ProdutoDoPainelResource($this->painel->produto($produto)));
    }

    public function alterarProduto(int $produto, ProdutoAlteradoRequest $dados): JsonResponse
    {
        return response()->json(
            new ProdutoDoPainelResource($this->painel->alterarProduto($produto, $dados->mudancas())),
        );
    }

    public function listarMovimentacoes(int $produto): JsonResponse
    {
        return response()->json(MovimentacaoResource::collection($this->painel->movimentacoes($produto)));
    }

    public function movimentarEstoque(int $produto, MovimentacaoRequest $dados, Estoque $estoque): JsonResponse
    {
        $estoque->movimentar(
            $produto,
            TipoMovimentacao::from((string) $dados->string('tipo')),
            $dados->integer('variacao'),
            (string) $dados->string('motivo'),
        );

        return response()->json(new ProdutoDoPainelResource($this->painel->produto($produto)), 201);
    }

    public function listarPedidos(PedidosDoPainelRequest $filtros): JsonResponse
    {
        $this->pedidos->liberarReservasVencidas();

        return response()->json(PedidoDoPainelResource::collection(
            $this->painel->listarPedidos($filtros->enum('status', StatusPedido::class)),
        ));
    }

    public function avancarPedido(int $pedido, AcaoNoPedido $acao): JsonResponse
    {
        return response()->json(new PedidoDoPainelResource($this->painel->avancarPedido($pedido, $acao)));
    }
}
