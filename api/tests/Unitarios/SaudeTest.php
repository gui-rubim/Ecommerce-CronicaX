<?php

namespace Tests\Unitarios;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SaudeTest extends TestCase
{
    public function test_responde_503_quando_o_banco_esta_fora(): void
    {
        // A porta 1 não tem nenhum banco escutando.
        config(['database.connections.mariadb.host' => '127.0.0.1', 'database.connections.mariadb.port' => 1]);
        DB::purge();

        $this->get('/api/saude')
            ->assertServiceUnavailable()
            ->assertExactJson(['detail' => 'Banco de dados indisponível']);
    }
}
