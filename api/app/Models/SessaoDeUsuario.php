<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $token_hash
 * @property int $usuario_id
 * @property CarbonImmutable $expira_em
 */
class SessaoDeUsuario extends Model
{
    public $timestamps = false;

    protected $table = 'sessoes';

    protected $casts = ['expira_em' => 'immutable_datetime'];
}
