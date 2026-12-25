<?php

namespace App;

use Illuminate\Support\Str;

final class Texto
{
    /** 'Áudio e Reunião' vira 'audio-e-reuniao'. */
    public static function slug(string $texto): string
    {
        return (string) Str::of($texto)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '-')->trim('-');
    }

    /** Prepara o texto digitado para um LIKE, em que % e _ seriam curingas. */
    public static function contem(string $busca): string
    {
        return '%'.addcslashes($busca, '\\%_').'%';
    }
}
