<?php

namespace Tests\Integracao;

use App\Enums\Papel;
use App\Enums\StatusPedido;
use App\Enums\TipoMovimentacao;
use App\Models\Categoria;
use App\Models\MovimentacaoEstoque;
use App\Models\Pedido;
use App\Models\Produto;
use App\Models\Usuario;
use App\Servicos\Contas;
use App\Servicos\Estoque;
use App\Servicos\Pedidos;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Tests\Apoio\Navegador;
use Tests\TestCase;

/** Usa o MariaDB de verdade. As tabelas são esvaziadas antes de cada teste. */
abstract class TesteComBanco extends TestCase
{
    use DatabaseTruncation;

    protected const ENDERECO = [
        'destinatario' => 'Ana Teste',
        'cep' => '01001000',
        'logradouro' => 'Praça da Sé',
        'numero' => '1',
        'complemento' => '',
        'bairro' => 'Sé',
        'cidade' => 'São Paulo',
        'uf' => 'SP',
    ];

    /** @var list<string> Tem uma linha fixa, criada pela migration. */
    protected array $exceptTables = ['demonstracao'];

    private int $produtosCriados = 0;

    protected function afterTruncatingDatabase(): void
    {
        DB::table('demonstracao')->update(['ultima_visita' => null]);
    }

    protected function criarProduto(
        ?string $nome = null,
        int $quantidade = 0,
        int $preco = 1000,
        string $categoria = 'geral',
        bool $ativo = true,
    ): Produto {
        $numero = ++$this->produtosCriados;
        $dona = Categoria::query()->firstOrCreate(['slug' => $categoria], ['nome' => ucfirst($categoria)]);
        $produto = Produto::query()->create([
            'sku' => "SKU-{$numero}",
            'slug' => "produto-{$numero}",
            'nome' => $nome ?? "Produto {$numero}",
            'preco_centavos' => $preco,
            'ativo' => $ativo,
            'categoria_id' => $dona->id,
        ]);
        if ($quantidade > 0) {
            app(Estoque::class)->movimentar($produto->id, TipoMovimentacao::Entrada, $quantidade);
        }

        return $produto->refresh();
    }

    /** @return list<int> Sem senha, porque gerar o hash é lento de propósito. */
    protected function criarUsuarios(int $quantos): array
    {
        return array_map(
            fn (int $numero) => app(Contas::class)->criar("Cliente {$numero}", Str::uuid().'@example.com', null)->id,
            range(1, $quantos),
        );
    }

    /** @param array<int, int> $quantidades */
    protected function comprar(int $usuarioId, array $quantidades, ?string $chave = null): int
    {
        return app(Pedidos::class)
            ->criar($usuarioId, $chave ?? (string) Str::uuid(), $quantidades, self::ENDERECO)
            ->id;
    }

    protected function visitante(): Navegador
    {
        return new Navegador($this);
    }

    protected function cadastrado(): Navegador
    {
        $navegador = $this->visitante();
        $navegador->post('/api/conta', [
            'nome' => 'Ana', 'email' => Str::uuid().'@example.com', 'senha' => 'senha-de-teste',
        ])->assertCreated();

        return $navegador;
    }

    protected function entrarComo(Papel $papel): Navegador
    {
        $contas = app(Contas::class);
        $usuario = $contas->criar('Teste', Str::uuid().'@example.com', null, $papel);

        return new Navegador($this, $contas->abrirSessao($usuario));
    }

    /** @param array<string, mixed> $argumentos */
    protected function comando(string $nome, array $argumentos = []): PendingCommand
    {
        $comando = $this->artisan($nome, $argumentos);
        assert($comando instanceof PendingCommand);

        return $comando;
    }

    /** Lê o estoque e confere que ele bate com o histórico. */
    protected function quantidadeDe(int $produtoId): int
    {
        $quantidade = Produto::query()->findOrFail($produtoId)->quantidade;
        $historico = MovimentacaoEstoque::query()->where('produto_id', $produtoId)->sum('variacao');
        $this->assertEquals($quantidade, $historico, 'o estoque não bate com as movimentações');

        return $quantidade;
    }

    protected function contarPedidos(?StatusPedido $status = null): int
    {
        return Pedido::query()->when($status, fn ($consulta) => $consulta->where('status', $status))->count();
    }

    protected function primeiroUsuario(): Usuario
    {
        return Usuario::query()->firstOrFail();
    }
}
