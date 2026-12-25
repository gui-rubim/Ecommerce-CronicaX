<?php

namespace App\Exceptions;

final class EstoqueInsuficiente extends ErroDeNegocio
{
    protected string $codigo = 'estoque_insuficiente';
}
