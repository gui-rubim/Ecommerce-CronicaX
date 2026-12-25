<?php

namespace App\Exceptions;

final class EmailEmUso extends ErroDeNegocio
{
    protected string $codigo = 'email_em_uso';
}
