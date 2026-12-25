<?php

return [
    'default' => 'mariadb',

    'connections' => [
        'mariadb' => [
            'driver' => 'mariadb',
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'cronicax'),
            'username' => env('DB_USERNAME', 'cronicax'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'engine' => 'InnoDB',
            'timezone' => '+00:00',
            // A hospedagem vem com o modo estrito desligado e aceitaria dado inválido calada.
            'strict' => true,
            // Cada comando enxerga o que as outras compras já confirmaram.
            'isolation_level' => 'READ COMMITTED',
            'options' => [PDO::ATTR_TIMEOUT => 5],
        ],
    ],

    'migrations' => ['table' => 'migrations', 'update_date_on_publish' => false],
];
