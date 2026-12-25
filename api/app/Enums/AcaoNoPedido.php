<?php

namespace App\Enums;

/** O que o administrador faz com um pedido. */
enum AcaoNoPedido: string
{
    case Enviar = 'enviar';
    case Entregar = 'entregar';
    case Cancelar = 'cancelar';

    /** @return list<StatusPedido> Etapas em que a ação é permitida. */
    public function de(): array
    {
        return match ($this) {
            self::Enviar => [StatusPedido::Pago],
            self::Entregar => [StatusPedido::Enviado],
            self::Cancelar => [StatusPedido::AguardandoPagamento, StatusPedido::Pago],
        };
    }

    public function para(): StatusPedido
    {
        return match ($this) {
            self::Enviar => StatusPedido::Enviado,
            self::Entregar => StatusPedido::Entregue,
            self::Cancelar => StatusPedido::Cancelado,
        };
    }
}
