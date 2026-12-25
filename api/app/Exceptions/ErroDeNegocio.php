<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Uma regra da loja foi violada. Vira uma resposta HTTP com código estável. */
abstract class ErroDeNegocio extends RuntimeException implements ShouldntReport
{
    protected int $status = 409;

    protected string $codigo;

    public function render(): JsonResponse
    {
        return new JsonResponse(['detail' => $this->getMessage(), 'codigo' => $this->codigo], $this->status);
    }
}
