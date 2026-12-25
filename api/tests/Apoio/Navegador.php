<?php

namespace Tests\Apoio;

use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Uma pessoa usando o site: guarda o próprio cookie, separado do das outras. */
final class Navegador
{
    public function __construct(private readonly TestCase $teste, public ?string $sessao = null) {}

    /**
     * @param  array<string, mixed>  $dados
     * @param  array<string, string>  $cabecalhos
     * @return TestResponse<Response>
     */
    public function enviar(string $metodo, string $url, ?array $dados = null, array $cabecalhos = []): TestResponse
    {
        $servidor = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
        foreach ($cabecalhos as $nome => $valor) {
            $servidor['HTTP_'.strtoupper($nome)] = $valor;
        }
        $resposta = $this->teste->call(
            $metodo,
            $url,
            cookies: $this->sessao === null ? [] : ['sessao' => $this->sessao],
            server: $servidor,
            content: $dados === null ? null : json_encode($dados, JSON_THROW_ON_ERROR),
        );
        $cookie = $resposta->getCookie('sessao', decrypt: false);
        if ($cookie) {
            $this->sessao = $cookie->isCleared() ? null : $cookie->getValue();
        }

        return $resposta;
    }

    /**
     * @param  array<string, string|int>  $filtros
     * @return TestResponse<Response>
     */
    public function get(string $url, array $filtros = []): TestResponse
    {
        return $this->enviar('GET', $filtros ? $url.'?'.http_build_query($filtros) : $url);
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return TestResponse<Response>
     */
    public function post(string $url, array $dados = []): TestResponse
    {
        return $this->enviar('POST', $url, $dados);
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return TestResponse<Response>
     */
    public function patch(string $url, array $dados): TestResponse
    {
        return $this->enviar('PATCH', $url, $dados);
    }
}
