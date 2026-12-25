<?php

namespace App\Providers;

use App\Servicos\Contas;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public const COOKIE = 'sessao';

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        JsonResource::withoutWrapping();
        // Só dados já validados chegam aos modelos.
        Model::unguard();
        // Fora de produção, consulta dentro de laço (N+1) vira erro em vez de lentidão.
        Model::shouldBeStrict(! $this->app->isProduction());

        Auth::viaRequest('sessao', function (Request $requisicao) {
            $token = $requisicao->cookie(self::COOKIE);

            return is_string($token) ? app(Contas::class)->usuarioDaSessao($token) : null;
        });
    }
}
