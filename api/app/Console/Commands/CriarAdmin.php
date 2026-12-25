<?php

namespace App\Console\Commands;

use App\Enums\Papel;
use App\Exceptions\EmailEmUso;
use App\Http\Requests\CadastroRequest;
use App\Servicos\Contas;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

final class CriarAdmin extends Command
{
    protected $signature = 'loja:criar-admin';

    protected $description = 'Cria um administrador. A senha é digitada na hora e não aparece na tela.';

    public function handle(Contas $contas): int
    {
        $dados = [
            'nome' => trim((string) $this->ask('Nome')),
            'email' => trim((string) $this->ask('E-mail')),
            'senha' => (string) $this->secret('Senha (mínimo 8 caracteres)'),
        ];
        $conferencia = Validator::make($dados, (new CadastroRequest)->rules());
        if ($conferencia->fails()) {
            foreach ($conferencia->errors()->all() as $mensagem) {
                $this->error($mensagem);
            }

            return self::FAILURE;
        }
        try {
            $contas->criar($dados['nome'], $dados['email'], $dados['senha'], Papel::Admin);
        } catch (EmailEmUso $erro) {
            $this->error($erro->getMessage());

            return self::FAILURE;
        }
        $this->info('Administrador criado.');

        return self::SUCCESS;
    }
}
