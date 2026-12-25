<?php

namespace App\Servicos;

use App\Enums\Papel;
use App\Exceptions\EmailEmUso;
use App\Exceptions\MuitasTentativas;
use App\Exceptions\NaoAutenticado;
use App\Models\FalhaDeLogin;
use App\Models\SessaoDeUsuario;
use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;

final class Contas
{
    public const DIAS_DE_SESSAO = 7;

    private const MINUTOS_DE_BLOQUEIO = 15;

    private const MAXIMO_DE_FALHAS = 5;

    // O domínio .example é reservado e nunca pertence a alguém.
    public const EMAIL_DO_ADMIN_DE_DEMONSTRACAO = 'administracao@cronicax.example';

    // Conferido quando o e-mail não existe, para a resposta demorar o mesmo tempo.
    private const HASH_FALSO = '$argon2id$v=19$m=65536,t=4,p=1$c1R5ZUpxRmdNWnpwdnNiaA$KPunMlNpnsdg7LCaEFbWAhogj257wJ+ObDHzyTdjwHo';

    public function criar(string $nome, string $email, ?string $senha, Papel $papel = Papel::Cliente): Usuario
    {
        try {
            return Usuario::query()->create([
                'nome' => $nome,
                'email' => mb_strtolower($email),
                'senha_hash' => $senha === null ? null : Hash::make($senha),
                'papel' => $papel,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new EmailEmUso('Já existe uma conta com este e-mail.');
        }
    }

    /** O administrador é um só. Cada cliente é novo, para ninguém ver o pedido do outro. */
    public function obterDeDemonstracao(Papel $papel): Usuario
    {
        if ($papel === Papel::Cliente) {
            return $this->criar('Visitante', 'visitante-'.bin2hex(random_bytes(8)).'@cronicax.example', null);
        }

        return Usuario::query()->firstOrCreate(
            ['email' => self::EMAIL_DO_ADMIN_DE_DEMONSTRACAO, 'papel' => Papel::Admin],
            ['nome' => 'Administração', 'senha_hash' => null],
        );
    }

    /** Confere a senha. Em caso de falha, grava a tentativa antes de recusar. */
    public function autenticar(string $email, string $senha, string $ip): Usuario
    {
        $email = mb_strtolower($email);
        $chave = hash('sha256', "{$email}|{$ip}");
        FalhaDeLogin::query()->where('criado_em', '<', now()->subMinutes(self::MINUTOS_DE_BLOQUEIO))->delete();
        if (FalhaDeLogin::query()->where('chave', $chave)->count() >= self::MAXIMO_DE_FALHAS) {
            throw new MuitasTentativas('Muitas tentativas. Espere 15 minutos e tente de novo.');
        }

        $usuario = Usuario::query()->where('email', $email)->first();
        $confere = Hash::check($senha, $usuario->senha_hash ?? self::HASH_FALSO);
        if (! $usuario?->senha_hash || ! $confere) {
            FalhaDeLogin::query()->create(['chave' => $chave]);
            throw new NaoAutenticado('E-mail ou senha incorretos.');
        }
        FalhaDeLogin::query()->where('chave', $chave)->delete();

        return $usuario;
    }

    /** Devolve o token que vai no cookie. */
    public function abrirSessao(Usuario $usuario): string
    {
        SessaoDeUsuario::query()->where('expira_em', '<', now())->delete();
        $token = bin2hex(random_bytes(32));
        SessaoDeUsuario::query()->create([
            'token_hash' => hash('sha256', $token),
            'usuario_id' => $usuario->id,
            'expira_em' => now()->addDays(self::DIAS_DE_SESSAO),
        ]);

        return $token;
    }

    public function fecharSessao(string $token): void
    {
        SessaoDeUsuario::query()->where('token_hash', hash('sha256', $token))->delete();
    }

    public function usuarioDaSessao(string $token): ?Usuario
    {
        return Usuario::query()
            ->whereIn('id', SessaoDeUsuario::query()
                ->select('usuario_id')
                ->where('token_hash', hash('sha256', $token))
                ->where('expira_em', '>', now()))
            ->first();
    }
}
