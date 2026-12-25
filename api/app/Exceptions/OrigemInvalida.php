<?php

namespace App\Exceptions;

final class OrigemInvalida extends ErroDeNegocio
{
    protected int $status = 403;

    protected string $codigo = 'origem_invalida';
}
