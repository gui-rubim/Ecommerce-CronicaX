<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Uma linha só: serve de relógio e de trava para restaurar a loja de demonstração.
        Schema::create('demonstracao', function (Blueprint $tabela): void {
            $tabela->tinyInteger('id')->primary();
            $tabela->dateTime('ultima_visita')->nullable();
        });
        DB::table('demonstracao')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::drop('demonstracao');
    }
};
