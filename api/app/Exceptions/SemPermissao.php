<?php

namespace App\Exceptions;

final class SemPermissao extends ErroDeNegocio
{
    protected int $status = 403;

    protected string $codigo = 'sem_permissao';
}
