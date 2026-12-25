<?php

namespace Tests\Apoio;

use Illuminate\Testing\TestResponse;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Assert;
use stdClass;

/** O openapi.json descreve a API e gera os tipos do site. Aqui se confere que ele diz a verdade. */
final class Contrato
{
    private const ENDERECO = 'https://loja.example/openapi.json';

    private static ?Validator $validador = null;

    private static ?stdClass $documento = null;

    public static function documento(): stdClass
    {
        return self::$documento ??= json_decode(
            (string) file_get_contents(__DIR__.'/../../openapi.json'),
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /** @param TestResponse<*> $resposta */
    public static function conferir(string $metodo, string $url, ?string $corpo, TestResponse $resposta): void
    {
        $status = $resposta->getStatusCode();
        $caminho = self::caminho((string) parse_url($url, PHP_URL_PATH));
        // Erro 500 não é resposta prevista: só aparece quando o teste provoca uma falha.
        if ($caminho === null || $status >= 500) {
            return;
        }
        $operacao = self::documento()->paths->{$caminho}->{strtolower($metodo)};
        $onde = "{$metodo} {$caminho}";

        // Proteção que vale para qualquer rota.
        if (str_contains((string) $resposta->getContent(), '"origem_invalida"')) {
            return;
        }
        Assert::assertTrue(isset($operacao->responses->{$status}), "{$onde} respondeu {$status}, fora do contrato");
        $base = '#/paths/'.str_replace(['/', '{', '}'], ['~1', '%7B', '%7D'], $caminho).'/'.strtolower($metodo);
        if (isset($operacao->responses->{$status}->content)) {
            self::validar((string) $resposta->getContent(), "{$base}/responses/{$status}", "resposta {$status} de {$onde}");
        }
        if ($status < 300 && isset($operacao->requestBody)) {
            self::validar((string) $corpo, "{$base}/requestBody", "pedido aceito por {$onde}");
        }
    }

    private static function validar(string $json, string $lugar, string $descricao): void
    {
        if (self::$validador === null) {
            self::$validador = new Validator;
            self::$validador->resolver()?->registerRaw(self::documento(), self::ENDERECO);
        }
        $erro = self::$validador->validate(
            json_decode($json),
            self::ENDERECO.$lugar.'/content/application~1json/schema',
        )->error();
        $detalhes = $erro ? json_encode((new ErrorFormatter)->format($erro), JSON_UNESCAPED_UNICODE) : '';
        Assert::assertNull($erro, "{$descricao} não segue o contrato: {$detalhes}");
    }

    private static function caminho(string $url): ?string
    {
        $achado = null;
        foreach (array_keys(get_object_vars(self::documento()->paths)) as $modelo) {
            $modelo = (string) $modelo;
            if ($modelo === $url) {
                return $modelo;
            }
            $padrao = preg_replace('/\\\\\{\w+\\\\\}/', '[^/]+', preg_quote($modelo, '~'));
            if (preg_match("~^{$padrao}$~", $url)) {
                $achado = $modelo;
            }
        }

        return $achado;
    }
}
