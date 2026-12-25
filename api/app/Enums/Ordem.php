<?php

namespace App\Enums;

enum Ordem: string
{
    case Novidades = 'novidades';
    case MenorPreco = 'menor_preco';
    case MaiorPreco = 'maior_preco';
    case Nome = 'nome';

    public function coluna(): string
    {
        return match ($this) {
            self::Novidades => 'criado_em',
            self::MenorPreco, self::MaiorPreco => 'preco_centavos',
            self::Nome => 'nome',
        };
    }

    /** @return 'asc'|'desc' */
    public function direcao(): string
    {
        return match ($this) {
            self::Novidades, self::MaiorPreco => 'desc',
            self::MenorPreco, self::Nome => 'asc',
        };
    }
}
