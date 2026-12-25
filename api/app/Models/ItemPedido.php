<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $pedido_id
 * @property int $produto_id
 * @property int $quantidade
 * @property string $nome
 * @property int $preco_centavos
 */
class ItemPedido extends Model
{
    public $timestamps = false;

    protected $table = 'itens_pedido';
}
