<?php

namespace App\Models;

use App\Enums\Papel;
use Illuminate\Foundation\Auth\User;

/**
 * @property int $id
 * @property string $nome
 * @property string $email
 * @property string|null $senha_hash
 * @property Papel $papel
 */
class Usuario extends User
{
    const CREATED_AT = 'criado_em';

    const UPDATED_AT = null;

    protected $table = 'usuarios';

    protected $hidden = ['senha_hash'];

    protected $casts = ['papel' => Papel::class];
}
