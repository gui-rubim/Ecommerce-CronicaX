<?php

return [
    // Desligue só para rodar localmente, sem HTTPS.
    'cookie_seguro' => (bool) env('COOKIE_SEGURO', true),

    // Libera a entrada sem senha e APAGA pedidos, produtos e clientes de tempos em tempos.
    'modo_demonstracao' => (bool) env('MODO_DEMONSTRACAO', false),
];
