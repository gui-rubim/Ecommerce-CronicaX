<?php

use App\Models\Usuario;

return [
    // O guarda "sessao" é registrado em AppServiceProvider.
    'defaults' => ['guard' => 'sessao', 'passwords' => null],
    'guards' => ['sessao' => ['driver' => 'sessao']],
    'providers' => ['users' => ['driver' => 'eloquent', 'model' => Usuario::class]],
];
