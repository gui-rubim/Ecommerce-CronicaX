<?php

namespace App\Models;

use App\Enums\StatusPedido;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $usuario_id
 * @property string $chave
 * @property StatusPedido $status
 * @property CarbonImmutable $reserva_expira_em
 * @property int $subtotal_centavos
 * @property int $frete_centavos
 * @property int $total_centavos
 * @property CarbonImmutable $criado_em
 * @property string $destinatario
 * @property string $cep
 * @property string $logradouro
 * @property string $numero
 * @property string $complemento
 * @property string $bairro
 * @property string $cidade
 * @property string $uf
 * @property-read Collection<int, ItemPedido> $itens
 * @property-read Collection<int, Pagamento> $pagamentos
 */
class Pedido extends Model
{
    const CREATED_AT = 'criado_em';

    const UPDATED_AT = null;

    protected $table = 'pedidos';

    protected $casts = ['status' => StatusPedido::class, 'reserva_expira_em' => 'immutable_datetime'];

    /** @return HasMany<ItemPedido, $this> */
    public function itens(): HasMany
    {
        return $this->hasMany(ItemPedido::class)->orderBy('id');
    }

    /** @return HasMany<Pagamento, $this> */
    public function pagamentos(): HasMany
    {
        return $this->hasMany(Pagamento::class)->orderBy('id');
    }

    /** Calculado aqui para não depender do relógio do cliente. */
    public function segundosParaPagar(): int
    {
        if ($this->status !== StatusPedido::AguardandoPagamento) {
            return 0;
        }

        return max(0, (int) now()->diffInSeconds($this->reserva_expira_em));
    }
}
