<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nome
 * @property string $slug
 */
class Categoria extends Model
{
    public $timestamps = false;

    protected $table = 'categorias';
}
