<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedidos', function (Blueprint $tabela): void {
            $tabela->integer('id', autoIncrement: true);
            $tabela->integer('usuario_id');
            // Gerada pelo site. Repetir o envio com a mesma chave devolve o mesmo pedido.
            $tabela->uuid('chave');
            $tabela->enum('status', ['aguardando_pagamento', 'pago', 'enviado', 'entregue', 'cancelado', 'expirado']);
            $tabela->dateTime('reserva_expira_em');
            $tabela->bigInteger('subtotal_centavos');
            $tabela->bigInteger('frete_centavos');
            $tabela->bigInteger('total_centavos');
            $tabela->dateTime('criado_em')->useCurrent();
            $tabela->string('destinatario', 120);
            $tabela->char('cep', 8);
            $tabela->string('logradouro', 160);
            $tabela->string('numero', 20);
            $tabela->string('complemento', 80);
            $tabela->string('bairro', 80);
            $tabela->string('cidade', 80);
            $tabela->char('uf', 2);
            $tabela->unique(['usuario_id', 'chave']);
            // Para achar as reservas vencidas sem ler a tabela inteira.
            $tabela->index(['status', 'reserva_expira_em']);
            $tabela->foreign('usuario_id')->references('id')->on('usuarios');
        });
        DB::statement(
            'ALTER TABLE pedidos ADD CONSTRAINT pedidos_total_confere'
            .' CHECK (total_centavos = subtotal_centavos + frete_centavos)',
        );

        Schema::create('itens_pedido', function (Blueprint $tabela): void {
            $tabela->integer('id', autoIncrement: true);
            $tabela->integer('pedido_id');
            $tabela->integer('produto_id');
            $tabela->integer('quantidade');
            // Nome e preço do momento da compra. Mudar o produto não altera pedidos antigos.
            $tabela->string('nome', 160);
            $tabela->integer('preco_centavos');
            $tabela->unique(['pedido_id', 'produto_id']);
            $tabela->foreign('pedido_id')->references('id')->on('pedidos');
            $tabela->foreign('produto_id')->references('id')->on('produtos');
        });
        DB::statement('ALTER TABLE itens_pedido ADD CONSTRAINT itens_pedido_quantidade_positiva CHECK (quantidade > 0)');

        Schema::create('movimentacoes_estoque', function (Blueprint $tabela): void {
            $tabela->integer('id', autoIncrement: true);
            $tabela->integer('produto_id');
            $tabela->integer('pedido_id')->nullable();
            $tabela->enum('tipo', ['entrada', 'ajuste', 'reserva', 'devolucao']);
            $tabela->integer('variacao');
            $tabela->string('motivo', 200);
            $tabela->dateTime('criado_em')->useCurrent();
            $tabela->foreign('produto_id')->references('id')->on('produtos');
            $tabela->foreign('pedido_id')->references('id')->on('pedidos');
        });
        DB::statement(
            'ALTER TABLE movimentacoes_estoque ADD CONSTRAINT movimentacoes_variacao_diferente_de_zero'
            .' CHECK (variacao <> 0)',
        );
    }

    public function down(): void
    {
        Schema::drop('movimentacoes_estoque');
        Schema::drop('itens_pedido');
        Schema::drop('pedidos');
    }
};
