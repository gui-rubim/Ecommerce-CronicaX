<?php

namespace App\Servicos;

use App\Models\Produto;

final class Carrinho
{
    private const FRETE_CENTAVOS = 4_900;

    private const FRETE_GRATIS_A_PARTIR_DE = 200_000;

    public static function frete(int $subtotalCentavos): int
    {
        return $subtotalCentavos >= self::FRETE_GRATIS_A_PARTIR_DE ? 0 : self::FRETE_CENTAVOS;
    }

    /**
     * Junta o que está no carrinho com nome, preço e estoque atuais.
     *
     * Produto apagado ou desativado some do resultado. Nada é reservado.
     *
     * @param  array<int, int>  $quantidades  id do produto => quantidade
     * @return array<string, mixed>
     */
    public function calcular(array $quantidades): array
    {
        $produtos = Produto::query()
            ->with('imagens')
            ->whereKey(array_keys($quantidades))
            ->where('ativo', true)
            ->get()
            ->keyBy('id');

        $linhas = [];
        $subtotal = 0;
        $podeComprar = true;
        foreach ($quantidades as $id => $quantidade) {
            $produto = $produtos->get($id);
            if (! $produto) {
                continue;
            }
            $total = $produto->preco_centavos * $quantidade;
            $subtotal += $total;
            $podeComprar = $podeComprar && $quantidade <= $produto->quantidade;
            $linhas[] = [
                'produto_id' => $produto->id,
                'slug' => $produto->slug,
                'nome' => $produto->nome,
                'imagem' => $produto->imagens->first()?->url,
                'preco_centavos' => $produto->preco_centavos,
                'quantidade' => $quantidade,
                'disponivel' => $produto->quantidade,
                'total_centavos' => $total,
            ];
        }
        $frete = $linhas ? self::frete($subtotal) : 0;

        return [
            'linhas' => $linhas,
            'subtotal_centavos' => $subtotal,
            'frete_centavos' => $frete,
            'total_centavos' => $subtotal + $frete,
            'pode_comprar' => $linhas && $podeComprar,
        ];
    }
}
