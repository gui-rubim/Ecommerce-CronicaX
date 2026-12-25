<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class DocumentacaoController
{
    public function pagina(): BinaryFileResponse
    {
        return response()->file(resource_path('docs.html'), ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public function contrato(): BinaryFileResponse
    {
        return response()->file(base_path('openapi.json'), ['Content-Type' => 'application/json']);
    }
}
