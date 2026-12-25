<?php

namespace App\Exceptions;

final class NaoEncontrado extends ErroDeNegocio
{
    protected int $status = 404;

    protected string $codigo = 'nao_encontrado';
}
