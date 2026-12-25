<?php

namespace App\Exceptions;

final class PedidoNaoPermiteAcao extends ErroDeNegocio
{
    protected string $codigo = 'pedido_nao_permite';
}
