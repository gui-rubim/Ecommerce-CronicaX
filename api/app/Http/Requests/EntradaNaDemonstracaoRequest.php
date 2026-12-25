<?php

namespace App\Http\Requests;

use App\Enums\Papel;
use Illuminate\Validation\Rule;

final class EntradaNaDemonstracaoRequest extends Dados
{
    public function rules(): array
    {
        return ['papel' => ['required', Rule::enum(Papel::class)]];
    }
}
