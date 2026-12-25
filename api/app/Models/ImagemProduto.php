<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $produto_id
 * @property string $url
 * @property string $texto_alternativo
 * @property int $ordem
 */
class ImagemProduto extends Model
{
    public $timestamps = false;

    protected $table = 'imagens_produto';
}
