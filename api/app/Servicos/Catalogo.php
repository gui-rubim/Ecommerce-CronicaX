<?php

namespace App\Servicos;

use App\Enums\Ordem;
use App\Exceptions\NaoEncontrado;
use App\Models\Categoria;
use App\Models\Produto;
use App\Texto;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class Catalogo
{
    /** @return Collection<int, Categoria> */
    public function categorias(): Collection
    {
        return Categoria::query()->orderBy('nome')->get();
    }

    /** @return LengthAwarePaginator<int, Produto> */
    public function produtos(
        ?string $busca,
        ?string $categoria,
        Ordem $ordem,
        int $pagina,
        int $porPagina,
    ): LengthAwarePaginator {
        return Produto::query()
            ->with(['categoria', 'imagens'])
            ->where('ativo', true)
            ->when($busca, fn (Builder $consulta, string $texto) => $consulta->whereAny(
                ['nome', 'descricao'], 'like', Texto::contem($texto),
            ))
            ->when($categoria, fn (Builder $consulta, string $slug) => $consulta->whereRelation(
                'categoria', 'slug', $slug,
            ))
            ->orderBy($ordem->coluna(), $ordem->direcao())
            // O id desempata, para um produto não aparecer em duas páginas.
            ->orderBy('id')
            ->paginate($porPagina, page: $pagina);
    }

    public function produto(string $slug): Produto
    {
        return Produto::query()->where('slug', $slug)->where('ativo', true)->first()
            ?? throw new NaoEncontrado('Produto não encontrado.');
    }
}
