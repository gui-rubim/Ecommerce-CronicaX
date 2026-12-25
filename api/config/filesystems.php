<?php

return [
    // O Laravel abriria a rota /storage por conta própria. A loja não guarda arquivos.
    'disks' => ['local' => ['driver' => 'local', 'root' => storage_path('app'), 'serve' => false]],
];
