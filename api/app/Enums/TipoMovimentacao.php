<?php

namespace App\Enums;

enum TipoMovimentacao: string
{
    case Entrada = 'entrada';
    case Ajuste = 'ajuste';
    case Reserva = 'reserva';
    case Devolucao = 'devolucao';
}
