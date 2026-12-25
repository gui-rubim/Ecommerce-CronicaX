<?php

use App\Http\ErrosEmJson;
use App\Http\Middleware\ManterDemonstracao;
use App\Http\Middleware\RecusarOutrosSites;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Middleware\HandleCors;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(api: __DIR__.'/../routes/api.php')
    ->withCommands([__DIR__.'/../app/Console/Commands'])
    ->withMiddleware(function (Middleware $camadas): void {
        // O site e a API ficam no mesmo endereço, então nenhum outro site precisa de acesso.
        $camadas->remove(HandleCors::class);
        // Cada formulário diz o que aparar. Senha com espaço no fim, por exemplo, não muda.
        $camadas->remove([TrimStrings::class, ConvertEmptyStringsToNull::class]);
        $camadas->api(prepend: [RecusarOutrosSites::class, ManterDemonstracao::class]);
        $camadas->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $erros): void {
        $erros->render(ErrosEmJson::responder(...));
    })
    ->create();
