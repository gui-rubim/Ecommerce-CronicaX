<?php

namespace App\Servicos;

use App\Enums\AcaoNoPedido;
use App\Enums\StatusPedido;
use App\Exceptions\NaoEncontrado;
use App\Exceptions\PedidoNaoPermiteAcao;
use App\Exceptions\SkuEmUso;
use App\Models\Categoria;
use App\Models\MovimentacaoEstoque;
use App\Models\Pedido;
use App\Models\Produto;
use App\Texto;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** O que o administrador vê e faz. A permissão é conferida nas rotas. */
final class Painel
{
    private const ESTOQUE_BAIXO = 5;

    private const PRODUTOS_POR_PAGINA = 20;

    public function __construct(
        private readonly Pedidos $pedidos,
        private readonly Pagamentos $pagamentos,
    ) {}

    /** @return array<string, mixed> */
    public function resumo(): array
    {
        return [
            'vendas_centavos' => (int) Pedido::query()
                ->whereIn('status', StatusPedido::vendidos())
                ->sum('total_centavos'),
            'pedidos_a_enviar' => Pedido::query()->where('status', StatusPedido::Pago)->count(),
            'pedidos_aguardando_pagamento' => Pedido::query()
                ->where('status', StatusPedido::AguardandoPagamento)
                ->count(),
            'estoque_baixo' => Produto::query()
                ->where('ativo', true)
                ->where('quantidade', '<=', self::ESTOQUE_BAIXO)
                ->orderBy('quantidade')
                ->orderBy('nome')
                ->limit(20)
                ->get(['id', 'nome', 'quantidade']),
        ];
    }

    /** @return LengthAwarePaginator<int, Produto> */
    public function produtos(?string $busca, int $pagina): LengthAwarePaginator
    {
        return Produto::query()
            ->with(['categoria', 'imagens'])
            ->when($busca, fn (Builder $consulta, string $texto) => $consulta->whereAny(
                ['nome', 'sku'], 'like', Texto::contem($texto),
            ))
            ->orderBy('nome')
            ->orderBy('id')
            ->paginate(self::PRODUTOS_POR_PAGINA, page: $pagina);
    }

    public function produto(int $produtoId): Produto
    {
        return Produto::query()->find($produtoId) ?? throw new NaoEncontrado('Produto não encontrado.');
    }

    /** @param array{sku: string, nome: string, descricao: string, preco_centavos: int, categoria: string, imagem_url: string} $dados */
    public function criarProduto(array $dados): Produto
    {
        $categoria = Categoria::query()->where('slug', $dados['categoria'])->first()
            ?? throw new NaoEncontrado('Categoria não encontrada.');
        try {
            return DB::transaction(function () use ($dados, $categoria): Produto {
                $produto = Produto::query()->create([
                    'sku' => $dados['sku'],
                    // O SKU no fim evita que dois produtos de mesmo nome disputem o endereço.
                    'slug' => substr(Texto::slug($dados['nome']), 0, 110).'-'.strtolower($dados['sku']),
                    'nome' => $dados['nome'],
                    'descricao' => $dados['descricao'],
                    'preco_centavos' => $dados['preco_centavos'],
                    'categoria_id' => $categoria->id,
                ]);
                $produto->imagens()->create(['url' => $dados['imagem_url'], 'texto_alternativo' => $dados['nome']]);

                return $produto;
            });
        } catch (UniqueConstraintViolationException) {
            throw new SkuEmUso("Já existe um produto com o código {$dados['sku']}.");
        }
    }

    /** @param array<string, mixed> $mudancas */
    public function alterarProduto(int $produtoId, array $mudancas): Produto
    {
        $produto = $this->produto($produtoId);
        $produto->update($mudancas);

        return $produto;
    }

    /** @return Collection<int, MovimentacaoEstoque> */
    public function movimentacoes(int $produtoId): Collection
    {
        $this->produto($produtoId);

        return MovimentacaoEstoque::query()
            ->where('produto_id', $produtoId)
            ->orderByDesc('id')
            ->limit(100)
            ->get();
    }

    /** @return Collection<int, Pedido> */
    public function listarPedidos(?StatusPedido $status): Collection
    {
        return Pedido::query()
            ->with(['itens', 'pagamentos'])
            ->when($status, fn (Builder $consulta, StatusPedido $situacao) => $consulta->where('status', $situacao))
            ->orderByDesc('id')
            ->limit(100)
            ->get();
    }

    /** Muda o status só se o pedido ainda estiver na etapa esperada. */
    public function avancarPedido(int $pedidoId, AcaoNoPedido $acao): Pedido
    {
        return DB::transaction(function () use ($pedidoId, $acao): Pedido {
            $alterados = Pedido::query()
                ->whereKey($pedidoId)
                ->whereIn('status', $acao->de())
                ->update(['status' => $acao->para()]);
            $pedido = Pedido::query()->find($pedidoId) ?? throw new NaoEncontrado('Pedido não encontrado.');
            if ($alterados === 0) {
                throw new PedidoNaoPermiteAcao('O pedido não está na etapa certa para essa ação.');
            }
            if ($acao === AcaoNoPedido::Cancelar) {
                $this->pagamentos->estornar($pedidoId);
                $this->pedidos->devolverEstoque([$pedidoId], 'Cancelado pela loja');
            }

            return $pedido;
        }, Pedidos::TENTATIVAS);
    }
}
