<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagamentos', function (Blueprint $tabela): void {
            $tabela->integer('id', autoIncrement: true);
            $tabela->integer('pedido_id');
            $tabela->enum('status', ['pendente', 'aprovado', 'recusado', 'estornado']);
            $tabela->bigInteger('valor_centavos');
            $tabela->dateTime('criado_em')->useCurrent();
            // Segunda barreira contra cobrança dupla: um pedido tem no máximo uma cobrança pendente
            // e uma aprovada. Fica nula nas outras, e o índice único ignora valores nulos.
            $tabela->tinyInteger('cobranca_unica')
                ->virtualAs("CASE status WHEN 'pendente' THEN 1 WHEN 'aprovado' THEN 2 END");
            $tabela->unique(['pedido_id', 'cobranca_unica']);
            $tabela->foreign('pedido_id')->references('id')->on('pedidos');
        });
        DB::statement('ALTER TABLE pagamentos ADD CONSTRAINT pagamentos_valor_nao_negativo CHECK (valor_centavos >= 0)');
    }

    public function down(): void
    {
        Schema::drop('pagamentos');
    }
};
