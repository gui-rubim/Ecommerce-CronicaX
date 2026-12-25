<?php

namespace App\Models;

use App\Enums\StatusPagamento;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $pedido_id
 * @property StatusPagamento $status
 * @property int $valor_centavos
 */
class Pagamento extends Model
{
    const CREATED_AT = 'criado_em';

    const UPDATED_AT = null;

    protected $table = 'pagamentos';

    protected $casts = ['status' => StatusPagamento::class];
}
