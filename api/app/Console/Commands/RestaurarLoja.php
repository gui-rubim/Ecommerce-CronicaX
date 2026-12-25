<?php

namespace App\Console\Commands;

use App\Servicos\Demonstracao;
use Illuminate\Console\Command;

final class RestaurarLoja extends Command
{
    protected $signature = 'loja:restaurar';

    protected $description = 'Devolve a loja de demonstração ao estado inicial. APAGA pedidos, produtos e clientes.';

    public function handle(Demonstracao $demonstracao): int
    {
        if (config('loja.modo_demonstracao') !== true) {
            $this->info('Modo de demonstração desligado. Nada foi alterado.');

            return self::SUCCESS;
        }
        $demonstracao->restaurar();
        $this->info('Loja de demonstração restaurada.');

        return self::SUCCESS;
    }
}
