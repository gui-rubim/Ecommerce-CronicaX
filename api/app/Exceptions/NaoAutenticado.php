<?php

namespace App\Exceptions;

final class NaoAutenticado extends ErroDeNegocio
{
    protected int $status = 401;

    protected string $codigo = 'nao_autenticado';
}
