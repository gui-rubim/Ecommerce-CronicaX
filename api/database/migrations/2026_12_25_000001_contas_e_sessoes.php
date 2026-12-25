<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usuarios', function (Blueprint $tabela): void {
            $tabela->integer('id', autoIncrement: true);
            $tabela->string('nome', 120);
            // A comparação de texto ignora maiúsculas, então o índice único também ignora.
            $tabela->string('email', 254)->unique();
            // Vazia nas contas de demonstração, que só entram pelo botão.
            $tabela->string('senha_hash', 200)->nullable();
            $tabela->enum('papel', ['cliente', 'admin']);
            $tabela->dateTime('criado_em')->useCurrent();
        });

        Schema::create('sessoes', function (Blueprint $tabela): void {
            $tabela->integer('id', autoIncrement: true);
            // Só o hash fica no banco. Quem ler a tabela não consegue entrar como ninguém.
            $tabela->char('token_hash', 64)->unique();
            $tabela->integer('usuario_id');
            $tabela->dateTime('expira_em')->index();
            $tabela->foreign('usuario_id')->references('id')->on('usuarios');
        });

        Schema::create('falhas_de_login', function (Blueprint $tabela): void {
            $tabela->integer('id', autoIncrement: true);
            // Hash de e-mail e IP juntos, para não guardar o IP de ninguém.
            $tabela->char('chave', 64)->index();
            $tabela->dateTime('criado_em')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::drop('falhas_de_login');
        Schema::drop('sessoes');
        Schema::drop('usuarios');
    }
};
