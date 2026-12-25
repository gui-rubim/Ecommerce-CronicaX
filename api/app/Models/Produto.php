<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $sku
 * @property string $slug
 * @property string $nome
 * @property string $descricao
 * @property int $preco_centavos
 * @property int $quantidade Só muda por App\Servicos\Estoque, que registra a movimentação junto.
 * @property bool $ativo
 * @property int $categoria_id
 * @property-read Categoria $categoria
 * @property-read Collection<int, ImagemProduto> $imagens
 */
class Produto extends Model
{
    const CREATED_AT = 'criado_em';

    const UPDATED_AT = 'atualizado_em';

    protected $table = 'produtos';

    protected $attributes = ['descricao' => '', 'quantidade' => 0, 'ativo' => true];

    protected $casts = ['ativo' => 'boolean'];

    /** @return BelongsTo<Categoria, $this> */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    /** @return HasMany<ImagemProduto, $this> */
    public function imagens(): HasMany
    {
        return $this->hasMany(ImagemProduto::class)->orderBy('ordem');
    }
}
