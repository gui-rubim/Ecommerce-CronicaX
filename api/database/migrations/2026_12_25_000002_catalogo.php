<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias', function (Blueprint $tabela): void {
            $tabela->integer('id', autoIncrement: true);
            $tabela->string('nome', 80);
            $tabela->string('slug', 80)->unique();
        });

        Schema::create('produtos', function (Blueprint $tabela): void {
            $tabela->integer('id', autoIncrement: true);
            $tabela->string('sku', 40)->unique();
            $tabela->string('slug', 160)->unique();
            $tabela->string('nome', 160);
            $tabela->text('descricao');
            $tabela->integer('preco_centavos');
            $tabela->integer('quantidade')->default(0);
            $tabela->boolean('ativo')->default(true);
            $tabela->integer('categoria_id');
            $tabela->dateTime('criado_em')->useCurrent();
            $tabela->dateTime('atualizado_em')->useCurrent();
            $tabela->foreign('categoria_id')->references('id')->on('categorias');
        });
        // Segunda barreira: mesmo que o código erre, o banco não aceita vender o que não tem.
        DB::statement('ALTER TABLE produtos ADD CONSTRAINT produtos_quantidade_nao_negativa CHECK (quantidade >= 0)');
        DB::statement('ALTER TABLE produtos ADD CONSTRAINT produtos_preco_nao_negativo CHECK (preco_centavos >= 0)');

        Schema::create('imagens_produto', function (Blueprint $tabela): void {
            $tabela->integer('id', autoIncrement: true);
            $tabela->integer('produto_id');
            $tabela->string('url', 500);
            $tabela->string('texto_alternativo', 200);
            $tabela->integer('ordem')->default(0);
            $tabela->unique(['produto_id', 'ordem']);
            $tabela->foreign('produto_id')->references('id')->on('produtos');
        });
    }

    public function down(): void
    {
        Schema::drop('imagens_produto');
        Schema::drop('produtos');
        Schema::drop('categorias');
    }
};
