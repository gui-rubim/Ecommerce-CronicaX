<?php

namespace Tests\Unitarios;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Rotas;
use Tests\Apoio\Contrato;
use Tests\TestCase;

final class ContratoTest extends TestCase
{
    public function test_toda_rota_esta_no_contrato_e_todo_contrato_tem_rota(): void
    {
        $semNomes = fn (string $caminho) => preg_replace('/\{\w+\}/', '{}', $caminho);
        $rotas = collect(Rotas::getRoutes()->getRoutes())
            ->reject(fn (Route $rota) => in_array($rota->uri(), ['api/docs', 'api/openapi.json'], true))
            ->map(fn (Route $rota) => $rota->methods()[0].' '.$semNomes('/'.$rota->uri()));
        $contrato = [];
        foreach (get_object_vars(Contrato::documento()->paths) as $caminho => $metodos) {
            foreach (array_keys(get_object_vars($metodos)) as $metodo) {
                $contrato[] = strtoupper($metodo).' '.$semNomes($caminho);
            }
        }

        $this->assertEqualsCanonicalizing($contrato, $rotas->values()->all());
    }

    public function test_documentacao_abre(): void
    {
        $this->get('/api/docs')->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $this->get('/api/openapi.json')->assertOk()->assertHeader('Content-Type', 'application/json');
    }

    public function test_endereco_desconhecido_responde_404_em_json(): void
    {
        $this->get('/api/nao-existe')->assertNotFound()->assertExactJson(['detail' => 'Not Found']);
    }
}
