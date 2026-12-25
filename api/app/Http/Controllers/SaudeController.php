<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use PDOException;

final class SaudeController
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
        } catch (PDOException $erro) {
            report($erro);

            return response()->json(['detail' => 'Banco de dados indisponível'], 503);
        }

        return response()->json(['status' => 'ok']);
    }
}
