<?php

namespace App\Http;

use App\Exceptions\NaoAutenticado;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Todo erro sai em JSON, com a explicação em "detail". */
final class ErrosEmJson
{
    public static function responder(Throwable $erro, Request $requisicao): ?JsonResponse
    {
        return match (true) {
            $erro instanceof AuthenticationException => new NaoAutenticado('Entre na sua conta para continuar.')->render(),
            $erro instanceof ValidationException => self::dadosInvalidos($erro, $requisicao),
            $erro instanceof HttpExceptionInterface => new JsonResponse(
                ['detail' => JsonResponse::$statusTexts[$erro->getStatusCode()] ?? 'Erro'],
                $erro->getStatusCode(),
                $erro->getHeaders(),
            ),
            // Com o modo de depuração ligado, o Laravel mostra o erro completo.
            config('app.debug') === true => null,
            default => new JsonResponse(['detail' => 'Erro interno. Tente de novo em instantes.'], 500),
        };
    }

    private static function dadosInvalidos(ValidationException $erro, Request $requisicao): JsonResponse
    {
        $lugar = $requisicao->isMethodSafe() ? 'query' : 'body';
        $regras = $erro->validator->failed();
        $campos = [];
        foreach ($erro->errors() as $campo => $mensagens) {
            $caminho = array_map(fn (string $parte) => ctype_digit($parte) ? (int) $parte : $parte, explode('.', $campo));
            $campos[] = [
                'loc' => [$lugar, ...$caminho],
                'msg' => $mensagens[0],
                'type' => Str::snake((string) array_key_first($regras[$campo] ?? ['invalido' => []])),
            ];
        }

        return new JsonResponse(['detail' => $campos], 422);
    }
}
