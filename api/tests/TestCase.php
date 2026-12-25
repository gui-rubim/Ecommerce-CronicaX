<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as TesteDoLaravel;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Apoio\Contrato;

abstract class TestCase extends TesteDoLaravel
{
    protected function refreshApplication(): void
    {
        parent::refreshApplication();
        $banco = config('database.connections.mariadb.database');
        if (! is_string($banco) || ! str_ends_with($banco, '_teste')) {
            throw new RuntimeException('Os testes apagam dados e só rodam em um banco terminado em _teste.');
        }
    }

    /** Toda requisição de teste confere também se a resposta segue o contrato do openapi.json. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null): TestResponse
    {
        // Em produção cada requisição começa do zero. Aqui a aplicação é a mesma, então esquece quem entrou.
        $this->app['auth']->forgetGuards();
        $resposta = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        Contrato::conferir($method, $uri, $content, $resposta);

        return $resposta;
    }
}
