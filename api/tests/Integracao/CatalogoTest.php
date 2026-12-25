<?php

namespace Tests\Integracao;

use PHPUnit\Framework\Attributes\TestWith;

final class CatalogoTest extends TesteComBanco
{
    /**
     * @param  array<string, string|int>  $filtros
     * @return list<string>
     */
    private function nomes(array $filtros = []): array
    {
        return array_column($this->visitante()->get('/api/produtos', $filtros)->assertOk()->json('itens'), 'nome');
    }

    public function test_mostra_so_produtos_ativos(): void
    {
        $ativo = $this->criarProduto('Monitor', quantidade: 3);
        $inativo = $this->criarProduto('Antigo', ativo: false);

        $this->assertSame(['Monitor'], $this->nomes());
        $this->visitante()->get("/api/produtos/{$ativo->slug}")->assertJsonPath('quantidade', 3);
        $this->visitante()->get("/api/produtos/{$inativo->slug}")
            ->assertNotFound()
            ->assertJsonPath('codigo', 'nao_encontrado');
    }

    public function test_busca_categoria_e_ordem(): void
    {
        $this->criarProduto('Monitor grande', preco: 300, categoria: 'monitores');
        $this->criarProduto('Monitor pequeno', preco: 100, categoria: 'monitores');
        $this->criarProduto('Cabo', preco: 200, categoria: 'acessorios');

        $this->assertSame(['Monitor pequeno', 'Cabo', 'Monitor grande'], $this->nomes(['ordem' => 'menor_preco']));
        $this->assertSame(
            ['Monitor grande', 'Monitor pequeno'],
            $this->nomes(['busca' => ' MONITOR ', 'ordem' => 'nome']),
        );
        $this->assertSame(['Cabo'], $this->nomes(['categoria' => 'acessorios']));
        $this->assertSame([], $this->nomes(['categoria' => 'nao-existe']));
        $this->assertCount(2, $this->visitante()->get('/api/categorias')->assertOk()->json());
    }

    public function test_busca_trata_curingas_como_texto(): void
    {
        $this->criarProduto('Cabo');
        $this->criarProduto('Desconto de 10%');

        $this->assertSame(['Desconto de 10%'], $this->nomes(['busca' => '%']));
        $this->assertSame([], $this->nomes(['busca' => '_']));
        $this->assertSame([], $this->nomes(['busca' => '\\']));
    }

    public function test_paginas_nao_repetem_nem_pulam(): void
    {
        $esperados = array_map(fn () => $this->criarProduto(preco: 500)->nome, range(1, 5));

        $paginas = array_map(
            fn (int $pagina) => $this->nomes(['ordem' => 'menor_preco', 'por_pagina' => 2, 'pagina' => $pagina]),
            [1, 2, 3],
        );

        $this->assertSame([2, 2, 1], array_map(count(...), $paginas));
        $this->assertEqualsCanonicalizing($esperados, array_merge(...$paginas));
        $this->visitante()->get('/api/produtos', ['por_pagina' => 2])->assertJsonPath('paginas', 3);
    }

    #[TestWith([['pagina' => 0]])]
    #[TestWith([['por_pagina' => 1000]])]
    #[TestWith([['ordem' => 'xyz']])]
    public function test_filtro_invalido(array $filtro): void
    {
        $this->visitante()->get('/api/produtos', $filtro)->assertUnprocessable();
    }
}
