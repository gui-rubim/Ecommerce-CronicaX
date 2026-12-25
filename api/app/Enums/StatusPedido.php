<?php

namespace App\Enums;

enum StatusPedido: string
{
    case AguardandoPagamento = 'aguardando_pagamento';
    case Pago = 'pago';
    case Enviado = 'enviado';
    case Entregue = 'entregue';
    case Cancelado = 'cancelado';
    case Expirado = 'expirado';

    /** @return list<self> Situações que contam como venda. */
    public static function vendidos(): array
    {
        return [self::Pago, self::Enviado, self::Entregue];
    }
}
