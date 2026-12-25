<?php

namespace App\Servicos;

use App\Enums\TipoMovimentacao;
use App\Exceptions\EstoqueInsuficiente;
use App\Exceptions\NaoEncontrado;
use App\Models\MovimentacaoEstoque;
use App\Models\Produto;
use Illuminate\Support\Facades\DB;

final class Estoque
{
    /**
     * Soma a variação ao estoque e devolve o produto já atualizado.
     *
     * A condição fica dentro do UPDATE, então o banco confere e altera de uma vez só.
     * Se outra compra estiver mexendo no mesmo produto, esta espera e reavalia a condição
     * com o valor novo. Ler antes e gravar depois venderia a mesma unidade duas vezes.
     *
     * Quem chama registra o motivo da mudança, na mesma transação.
     */
    public function alterarQuantidade(int $produtoId, int $variacao, bool $soAtivo = false): Produto
    {
        $alterados = Produto::query()
            ->whereKey($produtoId)
            ->where('quantidade', '>=', -$variacao)
            ->when($soAtivo, fn ($consulta) => $consulta->where('ativo', true))
            ->increment('quantidade', $variacao);

        // A linha continua travada por esta transação, então o que se lê aqui é o que foi gravado.
        $produto = Produto::query()->find($produtoId);
        if ($alterados === 1 && $produto) {
            return $produto;
        }
        if (! $produto || ($soAtivo && ! $produto->ativo)) {
            throw new NaoEncontrado('Produto não encontrado.');
        }
        throw new EstoqueInsuficiente("Estoque insuficiente de {$produto->nome}.");
    }

    /** Muda o estoque e registra o histórico. Devolve a quantidade nova. */
    public function movimentar(
        int $produtoId,
        TipoMovimentacao $tipo,
        int $variacao,
        string $motivo = '',
        ?int $pedidoId = null,
    ): int {
        return DB::transaction(function () use ($produtoId, $tipo, $variacao, $motivo, $pedidoId): int {
            $produto = $this->alterarQuantidade($produtoId, $variacao);
            MovimentacaoEstoque::query()->create([
                'produto_id' => $produtoId,
                'pedido_id' => $pedidoId,
                'tipo' => $tipo,
                'variacao' => $variacao,
                'motivo' => $motivo,
            ]);

            return $produto->quantidade;
        });
    }
}
