<?php

namespace App\Exceptions;

final class MuitasTentativas extends ErroDeNegocio
{
    protected int $status = 429;

    protected string $codigo = 'muitas_tentativas';
}
