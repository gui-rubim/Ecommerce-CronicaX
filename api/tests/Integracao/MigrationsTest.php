<?php

namespace Tests\Integracao;

use Illuminate\Support\Facades\Schema;

final class MigrationsTest extends TesteComBanco
{
    public function test_migrations_descem_e_sobem_de_novo(): void
    {
        $antes = Schema::getTableListing(schemaQualified: false);

        $this->comando('migrate:reset')->assertSuccessful();
        $this->assertSame(['migrations'], Schema::getTableListing(schemaQualified: false));

        $this->comando('migrate')->assertSuccessful();
        $this->assertSame($antes, Schema::getTableListing(schemaQualified: false));
    }
}
