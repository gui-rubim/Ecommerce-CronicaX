<?php

namespace App\Http\Resources;

use App\Models\ItemPedido;
use App\Models\Pedido;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * O pedido como o dono dele vê.
 *
 * @mixin Pedido
 */
class PedidoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [...$this->resumo(), ...$this->endereco()];
    }

    /** @return array<string, mixed> */
    protected function resumo(): array
    {
        // A tentativa de pagamento mais recente.
        $pagamento = $this->pagamentos->last();

        return [
            'id' => $this->id,
            'status' => $this->status,
            'itens' => $this->itens->map(fn (ItemPedido $item) => [
                'produto_id' => $item->produto_id,
                'nome' => $item->nome,
                'quantidade' => $item->quantidade,
                'preco_centavos' => $item->preco_centavos,
            ]),
            'subtotal_centavos' => $this->subtotal_centavos,
            'frete_centavos' => $this->frete_centavos,
            'total_centavos' => $this->total_centavos,
            'criado_em' => $this->criado_em,
            'reserva_expira_em' => $this->reserva_expira_em,
            'segundos_para_pagar' => $this->segundosParaPagar(),
            'pagamento' => $pagamento ? [
                'id' => $pagamento->id,
                'status' => $pagamento->status,
                'valor_centavos' => $pagamento->valor_centavos,
            ] : null,
        ];
    }

    /** @return array<string, string> */
    protected function endereco(): array
    {
        return [
            'destinatario' => $this->destinatario,
            'cep' => $this->cep,
            'logradouro' => $this->logradouro,
            'numero' => $this->numero,
            'complemento' => $this->complemento,
            'bairro' => $this->bairro,
            'cidade' => $this->cidade,
            'uf' => $this->uf,
        ];
    }
}
