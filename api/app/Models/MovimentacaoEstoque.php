<?php

namespace App\Models;

use App\Enums\TipoMovimentacao;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $produto_id
 * @property int|null $pedido_id
 * @property TipoMovimentacao $tipo
 * @property int $variacao
 * @property string $motivo
 * @property CarbonImmutable $criado_em
 */
class MovimentacaoEstoque extends Model
{
    const CREATED_AT = 'criado_em';

    const UPDATED_AT = null;

    protected $table = 'movimentacoes_estoque';

    protected $attributes = ['motivo' => ''];

    protected $casts = ['tipo' => TipoMovimentacao::class];
}
