<?php

namespace App\Servicos;

use App\Enums\StatusPedido;
use App\Enums\TipoMovimentacao;
use App\Exceptions\MuitosPedidosAbertos;
use App\Exceptions\NaoEncontrado;
use App\Exceptions\PedidoNaoPermiteAcao;
use App\Models\ItemPedido;
use App\Models\MovimentacaoEstoque;
use App\Models\Pedido;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pedidos e reserva de estoque. O que acontece em uma chamada vale junto ou não vale.
 *
 * Ordem das travas, sempre a mesma para uma compra não travar a outra:
 * usuário, depois pedido, depois produtos em ordem de id.
 */
final class Pedidos
{
    public const MINUTOS_DE_RESERVA = 30;

    // Impede que uma conta prenda o estoque inteiro sem pagar.
    private const MAXIMO_ABERTOS = 3;

    // Se o banco desfizer a transação por causa de outra, tenta de novo.
    public const TENTATIVAS = 3;

    public function __construct(private readonly Estoque $estoque) {}

    /**
     * Reserva o estoque e registra o pedido.
     *
     * @param  array<int, int>  $quantidades  id do produto => quantidade
     * @param  array<string, string>  $endereco
     */
    public function criar(int $usuarioId, string $chave, array $quantidades, array $endereco): Pedido
    {
        return DB::transaction(function () use ($usuarioId, $chave, $quantidades, $endereco): Pedido {
            // A trava no usuário coloca os envios dele em fila: clique duplo vira um pedido só.
            Usuario::query()->whereKey($usuarioId)->lockForUpdate()->value('id');
            $meus = Pedido::query()->where('usuario_id', $usuarioId);
            $repetido = $meus->clone()->where('chave', $chave)->first();
            if ($repetido) {
                return $repetido;
            }
            if ($meus->where('status', StatusPedido::AguardandoPagamento)->count() >= self::MAXIMO_ABERTOS) {
                throw new MuitosPedidosAbertos(
                    'Você tem pedidos demais aguardando pagamento. Pague ou cancele um deles.',
                );
            }

            $itens = [];
            $subtotal = 0;
            ksort($quantidades);
            foreach ($quantidades as $produtoId => $quantidade) {
                $produto = $this->estoque->alterarQuantidade($produtoId, -$quantidade, soAtivo: true);
                $subtotal += $produto->preco_centavos * $quantidade;
                $itens[] = [
                    'produto_id' => $produtoId,
                    'quantidade' => $quantidade,
                    'nome' => $produto->nome,
                    'preco_centavos' => $produto->preco_centavos,
                ];
            }

            $frete = Carrinho::frete($subtotal);
            $pedido = Pedido::query()->create([
                ...$endereco,
                'usuario_id' => $usuarioId,
                'chave' => $chave,
                'status' => StatusPedido::AguardandoPagamento,
                'reserva_expira_em' => now()->addMinutes(self::MINUTOS_DE_RESERVA),
                'subtotal_centavos' => $subtotal,
                'frete_centavos' => $frete,
                'total_centavos' => $subtotal + $frete,
            ]);
            foreach ($pedido->itens()->createMany($itens) as $item) {
                MovimentacaoEstoque::query()->create([
                    'produto_id' => $item->produto_id,
                    'pedido_id' => $pedido->id,
                    'tipo' => TipoMovimentacao::Reserva,
                    'variacao' => -$item->quantidade,
                ]);
            }

            return $pedido;
        }, self::TENTATIVAS);
    }

    /** Pedido de outra pessoa responde igual a pedido que não existe. */
    public function obter(int $usuarioId, int $pedidoId): Pedido
    {
        return Pedido::query()->where('usuario_id', $usuarioId)->find($pedidoId)
            ?? throw new NaoEncontrado('Pedido não encontrado.');
    }

    /** @return Collection<int, Pedido> */
    public function listar(int $usuarioId): Collection
    {
        return Pedido::query()
            ->with(['itens', 'pagamentos'])
            ->where('usuario_id', $usuarioId)
            ->orderByDesc('id')
            ->limit(100)
            ->get();
    }

    /** O status só muda se ainda estiver aguardando, então o estoque volta uma vez só. */
    public function cancelar(int $usuarioId, int $pedidoId): Pedido
    {
        return DB::transaction(function () use ($usuarioId, $pedidoId): Pedido {
            $cancelados = Pedido::query()
                ->whereKey($pedidoId)
                ->where('usuario_id', $usuarioId)
                ->where('status', StatusPedido::AguardandoPagamento)
                ->update(['status' => StatusPedido::Cancelado]);
            $pedido = $this->obter($usuarioId, $pedidoId);
            if ($cancelados === 0) {
                throw new PedidoNaoPermiteAcao('Este pedido não pode mais ser cancelado.');
            }
            $this->devolverEstoque([$pedidoId], 'Pedido cancelado');

            return $pedido;
        }, self::TENTATIVAS);
    }

    /** Expira pedidos não pagos e devolve o estoque. */
    public function liberarReservasVencidas(): int
    {
        return DB::transaction(function (): int {
            /** @var list<int> $ids */
            $ids = Pedido::query()
                ->where('status', StatusPedido::AguardandoPagamento)
                ->where('reserva_expira_em', '<=', now())
                ->limit(50)
                // Se outra requisição já está cuidando de um pedido, esta pula ele.
                ->lock('for update skip locked')
                ->pluck('id')
                ->all();
            if ($ids) {
                Pedido::query()->whereKey($ids)->update(['status' => StatusPedido::Expirado]);
                $this->devolverEstoque($ids, 'Reserva expirada');
            }

            return count($ids);
        }, self::TENTATIVAS);
    }

    /**
     * Quem chama precisa ter acabado de encerrar esses pedidos, na mesma transação.
     *
     * @param  list<int>  $pedidos
     */
    public function devolverEstoque(array $pedidos, string $motivo): void
    {
        $itens = ItemPedido::query()
            ->whereIn('pedido_id', $pedidos)
            ->orderBy('produto_id')
            ->orderBy('pedido_id')
            ->get();
        foreach ($itens as $item) {
            $this->estoque->movimentar(
                $item->produto_id,
                TipoMovimentacao::Devolucao,
                $item->quantidade,
                $motivo,
                $item->pedido_id,
            );
        }
    }

    /** Quem chama precisa ter travado o pedido, já expirado. */
    public function reservarDeNovo(int $pedidoId): void
    {
        DB::transaction(function () use ($pedidoId): void {
            $itens = ItemPedido::query()->where('pedido_id', $pedidoId)->orderBy('produto_id')->get();
            foreach ($itens as $item) {
                $this->estoque->movimentar(
                    $item->produto_id,
                    TipoMovimentacao::Reserva,
                    -$item->quantidade,
                    'Pagamento aprovado depois do prazo',
                    $pedidoId,
                );
            }
        });
    }
}
