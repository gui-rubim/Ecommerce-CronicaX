<?php

namespace Tests\Integracao;

use App\Enums\Papel;
use App\Models\Produto;
use App\Models\Usuario;
use App\Servicos\Contas;
use App\Servicos\Demonstracao;
use Illuminate\Support\Facades\DB;
use Tests\Apoio\Corrida;
use Tests\Apoio\Navegador;

final class DemonstracaoTest extends TesteComBanco
{
    use CompraPelaApi;

    /** Liga o modo sem restaurar a loja, como se alguém tivesse acabado de passar por ela. */
    private function ligar(): void
    {
        config(['loja.modo_demonstracao' => true]);
        DB::table('demonstracao')->update(['ultima_visita' => now()]);
    }

    private function entrarNaDemonstracao(string $papel, ?Navegador $navegador = null): Navegador
    {
        $navegador ??= $this->visitante();
        $navegador->post('/api/demonstracao/entrar', ['papel' => $papel])->assertOk();

        return $navegador;
    }

    public function test_vem_desligada(): void
    {
        $this->assertFalse(config('loja.modo_demonstracao'));
        $this->visitante()->get('/api/demonstracao')->assertExactJson(['ativa' => false]);
        $this->visitante()->post('/api/demonstracao/entrar', ['papel' => 'admin'])->assertNotFound();
    }

    public function test_desligada_nao_apaga_nada(): void
    {
        $this->criarProduto('Meu produto');

        $this->comando('loja:restaurar')->expectsOutputToContain('Nada foi alterado')->assertSuccessful()->execute();
        $this->visitante()->get('/api/produtos')->assertJsonPath('itens.0.nome', 'Meu produto');
    }

    public function test_cada_visitante_tem_a_propria_conta(): void
    {
        $this->ligar();
        $produto = $this->criarProduto(quantidade: 5);
        $um = $this->entrarNaDemonstracao('cliente');
        $outro = $this->entrarNaDemonstracao('cliente');
        $um->get('/api/conta')->assertJsonPath('papel', 'cliente');

        $pedido = $this->pedir($um, [$produto->id => 1])->json('id');

        $outro->get("/api/pedidos/{$pedido}")->assertNotFound();
        $outro->get('/api/painel/resumo')->assertForbidden();
    }

    public function test_administrador_de_demonstracao_nao_ve_endereco(): void
    {
        $this->ligar();
        $produto = $this->criarProduto(quantidade: 5, categoria: 'audio');
        $pedido = $this->pedir($this->entrarNaDemonstracao('cliente'), [$produto->id => 1])->json('id');
        $this->entrarNaDemonstracao('admin');
        $admin = $this->entrarNaDemonstracao('admin');

        $lista = $admin->get('/api/painel/pedidos')->assertJsonPath('0.endereco', null);
        $cancelado = $admin->post("/api/painel/pedidos/{$pedido}/cancelar")->assertOk();

        $this->assertStringNotContainsString('Ana Teste', $lista->getContent().$cancelado->getContent());
        $this->assertSame(1, Usuario::query()->where('papel', Papel::Admin)->count());
        $novo = ['sku' => 'X-1', 'nome' => 'Teste', 'preco_centavos' => 1, 'categoria' => 'audio'];
        $deFora = [...$novo, 'imagem_url' => 'https://outro.example/foto.png'];
        $admin->post('/api/painel/produtos', $deFora)->assertForbidden();
        $admin->post('/api/painel/produtos', $novo)->assertCreated();
    }

    public function test_ninguem_entra_com_senha_na_conta_de_demonstracao(): void
    {
        $this->ligar();
        $this->entrarNaDemonstracao('admin');

        $this->visitante()
            ->post('/api/conta/entrar', ['email' => Contas::EMAIL_DO_ADMIN_DE_DEMONSTRACAO, 'senha' => 'qualquer'])
            ->assertUnauthorized();
    }

    public function test_restaurar_desfaz_a_bagunca_e_preserva_administradores(): void
    {
        $this->ligar();
        $baguncado = $this->criarProduto('Produto do visitante', quantidade: 9);
        $visitante = $this->entrarNaDemonstracao('cliente');
        $this->pedir($visitante, [$baguncado->id => 1])->assertCreated();
        app(Contas::class)->criar('Dona', 'dona@example.com', 'senha-da-dona', Papel::Admin);

        $this->comando('loja:restaurar')->assertSuccessful()->execute();
        $antes = Produto::query()->pluck('id', 'sku')->all();
        $this->comando('loja:restaurar')->assertSuccessful()->execute();

        $visitante->get('/api/conta')->assertUnauthorized();
        $produtos = Produto::query()->pluck('id', 'sku')->all();
        $this->assertSame($antes, $produtos, 'o carrinho salvo no navegador continua valendo');
        $this->assertEqualsCanonicalizing(array_column(Demonstracao::PRODUTOS, 0), array_keys($produtos));
        // 1; 24 sem venda; 8 menos os 2 vendidos; 15 com a venda cancelada devolvida.
        $this->assertSame([1, 24, 6, 15], array_map(
            fn (string $sku) => $this->quantidadeDe($produtos[$sku]),
            ['SP-IP128', 'NB-MBA13', 'NB-MBP14', 'MN-34UW'],
        ));
        $pedidos = $this->entrarNaDemonstracao('admin')->get('/api/painel/pedidos')->json();
        $this->assertSame(
            ['pago', 'pago', 'enviado', 'cancelado', 'entregue', 'entregue'],
            array_column($pedidos, 'status'),
        );
        $this->visitante()
            ->post('/api/conta/entrar', ['email' => 'dona@example.com', 'senha' => 'senha-da-dona'])
            ->assertOk();
    }

    public function test_a_primeira_visita_encontra_a_loja_pronta(): void
    {
        config(['loja.modo_demonstracao' => true]);

        $this->visitante()->get('/api/produtos')->assertJsonPath('total', count(Demonstracao::PRODUTOS));
    }

    public function test_so_restaura_depois_de_uma_hora_sem_visitas(): void
    {
        $this->ligar();
        $visitante = $this->entrarNaDemonstracao('cliente');

        // Duas horas de uso, com uma visita a cada 50 minutos: ninguém perde nada.
        foreach (range(1, 3) as $_) {
            $this->travel(50)->minutes();
            $visitante->get('/api/conta')->assertOk();
        }
        // A verificação de saúde não conta como visita.
        $this->travel(40)->minutes();
        $this->visitante()->get('/api/saude')->assertOk();
        $this->travel(21)->minutes();
        $visitante->get('/api/conta')->assertUnauthorized();
    }

    public function test_visitas_juntas_restauram_uma_vez_so(): void
    {
        config(['loja.modo_demonstracao' => true]);
        $visitar = fn () => $this->withoutExceptionHandling()->visitante()->get('/api/produtos')->json('total');

        $totais = Corrida::disparar(array_fill(0, 8, $visitar));

        $this->assertSame(array_fill(0, 8, count(Demonstracao::PRODUTOS)), $totais);
        // Cada restauração cria 6 pedidos, e o número deles não volta para trás.
        $this->assertSame(6, DB::table('pedidos')->max('id'));
    }

    public function test_todo_produto_tem_foto(): void
    {
        $pasta = __DIR__.'/../../../frontend/public/fotos/';

        foreach (array_column(Demonstracao::PRODUTOS, 0) as $sku) {
            $this->assertFileExists($pasta.strtolower($sku).'.webp');
        }
    }
}
