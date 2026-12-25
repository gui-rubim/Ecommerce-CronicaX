<?php

namespace Tests\Integracao;

use App\Enums\Papel;
use App\Models\SessaoDeUsuario;
use App\Models\Usuario;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Apoio\Navegador;

final class ContasTest extends TesteComBanco
{
    private const ANA = ['nome' => 'Ana', 'email' => 'Ana@Example.com', 'senha' => 'senha-da-ana'];

    private function entrar(
        Navegador $navegador,
        string $senha = self::ANA['senha'],
        string $email = self::ANA['email'],
    ): int {
        return $navegador->post('/api/conta/entrar', ['email' => $email, 'senha' => $senha])->status();
    }

    public function test_criar_conta_sair_e_entrar(): void
    {
        $navegador = $this->visitante();
        $navegador->get('/api/conta')->assertUnauthorized()->assertJsonPath('codigo', 'nao_autenticado');

        $criada = $navegador->post('/api/conta', self::ANA)
            ->assertCreated()
            ->assertExactJson(['nome' => 'Ana', 'email' => 'ana@example.com', 'papel' => 'cliente']);
        $cookie = strtolower((string) $criada->headers->get('set-cookie'));
        foreach (['httponly', 'secure', 'samesite=lax'] as $parte) {
            $this->assertStringContainsString($parte, $cookie);
        }
        $navegador->get('/api/conta')->assertJsonPath('nome', 'Ana');

        $antigo = $navegador->sessao;
        $navegador->post('/api/conta/sair')->assertNoContent();
        $this->assertNull($navegador->sessao);
        // O token antigo deixa de valer no servidor, não só no navegador.
        (new Navegador($this, $antigo))->get('/api/conta')->assertUnauthorized();

        $this->assertSame(200, $this->entrar($navegador));
        $navegador->get('/api/conta')->assertOk();
    }

    public function test_senha_e_token_nao_ficam_legiveis_no_banco(): void
    {
        $navegador = $this->visitante();
        $navegador->post('/api/conta', self::ANA);

        $this->assertStringStartsWith('$argon2id$', (string) $this->primeiroUsuario()->senha_hash);
        $this->assertNotSame($navegador->sessao, SessaoDeUsuario::query()->firstOrFail()->token_hash);
    }

    public function test_ninguem_se_cadastra_como_administrador(): void
    {
        $this->visitante()->post('/api/conta', [...self::ANA, 'papel' => 'admin'])->assertCreated();

        $this->assertSame(Papel::Cliente, $this->primeiroUsuario()->papel);
    }

    public function test_email_repetido_mesmo_com_maiusculas(): void
    {
        $this->visitante()->post('/api/conta', self::ANA);

        $this->visitante()->post('/api/conta', [...self::ANA, 'email' => 'ANA@example.COM'])
            ->assertConflict()
            ->assertJsonPath('codigo', 'email_em_uso');
        $this->assertSame(1, Usuario::query()->count());
    }

    public function test_bloqueia_depois_de_cinco_senhas_erradas(): void
    {
        $navegador = $this->visitante();
        $navegador->post('/api/conta', self::ANA);

        $respostas = array_map(fn () => $this->entrar($navegador, 'errada'), range(1, 6));

        $this->assertSame([401, 401, 401, 401, 401, 429], $respostas);
        $this->assertSame(429, $this->entrar($navegador));
        // O bloqueio é daquele e-mail, não da loja inteira.
        $this->assertSame(401, $this->entrar($navegador, email: 'outra@example.com'));

        $this->travel(16)->minutes();
        $this->assertSame(200, $this->entrar($navegador));
    }

    public function test_sessao_vencida_nao_vale(): void
    {
        $navegador = $this->cadastrado();
        $navegador->get('/api/conta')->assertOk();

        $this->travel(8)->days();

        $navegador->get('/api/conta')->assertUnauthorized();
    }

    #[TestWith([['senha' => 'curta']])]
    #[TestWith([['email' => 'invalido']])]
    #[TestWith([['nome' => ' ']])]
    public function test_cadastro_invalido(array $campo): void
    {
        $this->visitante()->post('/api/conta', [...self::ANA, ...$campo])
            ->assertUnprocessable()
            ->assertJsonPath('detail.0.loc', ['body', array_key_first($campo)]);
    }

    public function test_espaco_no_fim_da_senha_faz_parte_dela(): void
    {
        $navegador = $this->visitante();
        $navegador->post('/api/conta', [...self::ANA, 'senha' => 'com espaço ']);

        $this->assertSame(401, $this->entrar($navegador, 'com espaço'));
        $this->assertSame(200, $this->entrar($navegador, 'com espaço '));
    }

    public function test_recusa_alteracao_vinda_de_outro_site(): void
    {
        $de = fn (string $origem) => $this->visitante()->enviar('POST', '/api/conta', self::ANA, ['Origin' => $origem]);

        $de('https://malicioso.example')->assertForbidden()->assertJsonPath('codigo', 'origem_invalida');
        $de('https://loja.example')->assertCreated();
    }

    public function test_cria_administrador_pelo_terminal(): void
    {
        $responder = fn (string $senha) => $this->comando('loja:criar-admin')
            ->expectsQuestion('Nome', 'Dona')
            ->expectsQuestion('E-mail', 'dona@example.com')
            ->expectsQuestion('Senha (mínimo 8 caracteres)', $senha);

        $responder('curta')->assertFailed()->execute();
        $this->assertSame(0, Usuario::query()->count());

        $responder('senha-da-dona')->assertSuccessful()->execute();
        $this->assertSame(Papel::Admin, $this->primeiroUsuario()->papel);
    }
}
