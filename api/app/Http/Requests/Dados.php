<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Base dos formulários. A permissão é conferida nas rotas. */
abstract class Dados extends FormRequest
{
    /** @var list<string> Campos em que os espaços das pontas não contam. */
    protected array $aparar = [];

    /** @var array<string, mixed> Valor de quem não foi enviado. */
    protected array $padroes = [];

    /** @return array<string, mixed> */
    abstract public function rules(): array;

    protected function prepareForValidation(): void
    {
        $dados = $this->all();
        foreach ($this->padroes as $campo => $valor) {
            Arr::has($dados, $campo) || Arr::set($dados, $campo, $valor);
        }
        foreach ($this->aparar as $campo) {
            $valor = Arr::get($dados, $campo);
            is_string($valor) && Arr::set($dados, $campo, Str::trim($valor));
        }
        $this->replace($dados);
    }
}
