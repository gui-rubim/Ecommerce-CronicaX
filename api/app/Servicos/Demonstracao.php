<?php

namespace App\Servicos;

use App\Enums\AcaoNoPedido;
use App\Enums\Papel;
use App\Enums\StatusPedido;
use App\Enums\TipoMovimentacao;
use App\Models\Categoria;
use App\Models\FalhaDeLogin;
use App\Models\ImagemProduto;
use App\Models\ItemPedido;
use App\Models\MovimentacaoEstoque;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\Produto;
use App\Models\SessaoDeUsuario;
use App\Models\Usuario;
use App\Texto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Deixa a loja de demonstração no estado inicial: produtos, estoque e alguns pedidos.
 *
 * APAGA pedidos, produtos e clientes. Administradores criados por comando continuam existindo.
 */
final class Demonstracao
{
    /** Sem ninguém na loja por este tempo, a próxima visita encontra tudo como no começo. */
    public const MINUTOS_PARADA = 60;

    private const CATEGORIAS = [
        'notebooks' => 'Notebooks',
        'smartphones' => 'Smartphones',
        'monitores' => 'Monitores',
        'audio' => 'Áudio e reunião',
        'acessorios' => 'Acessórios',
    ];

    /** sku, nome, descrição, preço em centavos, quantidade, categoria, texto alternativo da foto */
    public const PRODUTOS = [
        ['NB-MBA13', 'MacBook Air 13 polegadas 16 GB', 'Leve e silencioso, para equipes que trabalham fora do escritório.', 999900, 24, 'notebooks', 'Notebook prateado fino, aberto, com fundo de tela em tons de vinho e laranja'],
        ['NB-MBP14', 'MacBook Pro 14 polegadas 24 GB', 'Para times de design, vídeo e desenvolvimento.', 1899900, 8, 'notebooks', 'Notebook cinza-escuro aberto, com alto-falantes ao lado do teclado'],
        ['NB-TP14', 'ThinkPad 14 polegadas 16 GB', 'Teclado resistente a respingos e porta de rede, para uso intenso no escritório.', 749900, 40, 'notebooks', 'Notebook preto fosco aberto, com botão vermelho no meio do teclado'],
        ['SP-IP128', 'iPhone 128 GB', 'Celular corporativo com gestão remota de aparelhos.', 549900, 1, 'smartphones', 'Celular branco de frente e de costas, com duas câmeras'],
        ['SP-IPP256', 'iPhone Pro 256 GB', 'Câmera avançada para equipes de campo e conteúdo.', 899900, 12, 'smartphones', 'Celular grafite de frente e de costas, com três câmeras'],
        ['MN-27QHD', 'Monitor 27 polegadas QHD', 'Altura regulável e conexão USB-C com um único cabo.', 189900, 60, 'monitores', 'Monitor plano de bordas finas em suporte prateado'],
        ['MN-34UW', 'Monitor ultralargo 34 polegadas', 'Duas janelas lado a lado, sem emenda no meio.', 329900, 15, 'monitores', 'Monitor ultralargo de tela curva em suporte cinza-escuro'],
        ['AU-JBLGO', 'Caixa de som JBL portátil', 'Som para salas pequenas e eventos, com bateria.', 29900, 80, 'audio', 'Caixa de som pequena cor de vinho, com alça laranja'],
        ['AU-JBLCH', 'Caixa de som JBL Charge', 'Mais potência para treinamentos e áreas abertas.', 99900, 0, 'audio', 'Caixa de som cilíndrica preta, com lateral cor de vinho'],
        ['AU-HEAD', 'Headset com cancelamento de ruído', 'Microfone que isola o barulho do escritório.', 69900, 100, 'audio', 'Headset preto com microfone de haste'],
        ['AC-DOCK', 'Dock USB-C 11 em 1', 'Vídeo, rede e energia em uma só conexão.', 84900, 35, 'acessorios', 'Dock de alumínio cinza com fileira de portas e cabo USB-C'],
        ['AC-TECL', 'Kit teclado e mouse sem fio', 'Silencioso, com bateria de longa duração.', 32900, 150, 'acessorios', 'Teclado e mouse brancos sem fio'],
    ];

    /** dias atrás, situação final, [sku => quantidade] */
    private const PEDIDOS = [
        [12, StatusPedido::Entregue, ['NB-TP14' => 3, 'AC-DOCK' => 3]],
        [8, StatusPedido::Entregue, ['AU-HEAD' => 10]],
        [5, StatusPedido::Cancelado, ['MN-34UW' => 1]],
        [3, StatusPedido::Enviado, ['MN-27QHD' => 4, 'AC-TECL' => 4]],
        [1, StatusPedido::Pago, ['NB-MBP14' => 2]],
        [0, StatusPedido::Pago, ['AU-JBLGO' => 2, 'AC-TECL' => 1]],
    ];

    private const ENDERECO_FICTICIO = [
        'destinatario' => 'Empresa Fictícia',
        'cep' => '01001000',
        'logradouro' => 'Praça da Sé',
        'numero' => '100',
        'complemento' => '',
        'bairro' => 'Sé',
        'cidade' => 'São Paulo',
        'uf' => 'SP',
    ];

    public function __construct(
        private readonly Contas $contas,
        private readonly Estoque $estoque,
        private readonly Pedidos $pedidos,
        private readonly Pagamentos $pagamentos,
        private readonly Painel $painel,
    ) {}

    /** Chamado a cada visita. A hospedagem não tem tarefa agendada, então é a visita que restaura. */
    public function restaurarSeParada(): void
    {
        $ultima = DB::table('demonstracao')->where('id', 1)->value('ultima_visita');
        if ($ultima === null || $ultima <= now()->subMinutes(self::MINUTOS_PARADA)->toDateTimeString()) {
            $this->restaurar(soSeParada: true);
        } elseif ($ultima <= now()->subMinute()->toDateTimeString()) {
            // Uma vez por minuto basta, para não gravar em toda requisição.
            DB::table('demonstracao')->where('id', 1)->update(['ultima_visita' => now()]);
        }
    }

    public function restaurar(bool $soSeParada = false): void
    {
        DB::transaction(function () use ($soSeParada): void {
            // Duas visitas juntas: a segunda espera aqui e descobre que a primeira já restaurou.
            $ultima = DB::table('demonstracao')->where('id', 1)->lockForUpdate()->value('ultima_visita');
            $limite = now()->subMinutes(self::MINUTOS_PARADA)->toDateTimeString();
            if ($soSeParada && $ultima !== null && $ultima > $limite) {
                return;
            }
            $this->limpar();
            $this->cadastrarProdutos();
            $this->criarPedidos();
            $this->contas->obterDeDemonstracao(Papel::Admin);
            DB::table('demonstracao')->where('id', 1)->update(['ultima_visita' => now()]);
        }, Pedidos::TENTATIVAS);
    }

    private function limpar(): void
    {
        // TRUNCATE confirmaria a transação no meio. Com DELETE, quem está lendo só vê a loja pronta.
        foreach ([
            Pagamento::class, MovimentacaoEstoque::class, ItemPedido::class, Pedido::class,
            ImagemProduto::class, Produto::class, Categoria::class, FalhaDeLogin::class,
        ] as $modelo) {
            $modelo::query()->delete();
        }
        $clientes = Usuario::query()->select('id')->where('papel', Papel::Cliente);
        SessaoDeUsuario::query()->whereIn('usuario_id', $clientes)->delete();
        Usuario::query()->where('papel', Papel::Cliente)->delete();
    }

    private function cadastrarProdutos(): void
    {
        $quando = now()->subDays(30);
        $categorias = [];
        foreach (self::CATEGORIAS as $slug => $nome) {
            $categorias[$slug] = Categoria::query()->create(['slug' => $slug, 'nome' => $nome])->id;
        }
        foreach (self::PRODUTOS as $posicao => [$sku, $nome, $descricao, $preco, $quantidade, $categoria, $foto]) {
            $produto = Produto::query()->create([
                // O id não muda ao restaurar, então o carrinho salvo no navegador continua valendo.
                'id' => $posicao + 1,
                'sku' => $sku,
                'slug' => Texto::slug($nome),
                'nome' => $nome,
                'descricao' => $descricao,
                'preco_centavos' => $preco,
                'categoria_id' => $categorias[$categoria],
                'criado_em' => $quando,
            ]);
            $produto->imagens()->create([
                'url' => '/fotos/'.strtolower($sku).'.webp',
                'texto_alternativo' => $foto,
            ]);
            if ($quantidade > 0) {
                $this->estoque->movimentar($produto->id, TipoMovimentacao::Entrada, $quantidade, 'Estoque inicial');
            }
        }
        // O estoque inicial precisa ser mais antigo que as vendas.
        MovimentacaoEstoque::query()->update(['criado_em' => $quando]);
    }

    /** Passa pelas mesmas funções de uma compra de verdade, então o estoque bate. */
    private function criarPedidos(): void
    {
        $ids = array_flip(array_column(self::PRODUTOS, 0));
        $cliente = $this->contas->criar('Empresa Fictícia', 'compras@cronicax.example', null)->id;
        foreach (self::PEDIDOS as [$dias, $situacao, $itens]) {
            $quantidades = [];
            foreach ($itens as $sku => $quantidade) {
                $quantidades[$ids[$sku] + 1] = $quantidade;
            }
            $pedido = $this->pedidos->criar($cliente, (string) Str::uuid(), $quantidades, self::ENDERECO_FICTICIO);
            if ($situacao === StatusPedido::Cancelado) {
                $this->pedidos->cancelar($cliente, $pedido->id);
            } else {
                $cobranca = $this->pagamentos->iniciar($cliente, $pedido->id)->pagamentos->firstOrFail();
                $this->pagamentos->receberResposta($cliente, $pedido->id, $cobranca->id, aprovado: true);
            }
            if ($situacao === StatusPedido::Enviado || $situacao === StatusPedido::Entregue) {
                $this->painel->avancarPedido($pedido->id, AcaoNoPedido::Enviar);
            }
            if ($situacao === StatusPedido::Entregue) {
                $this->painel->avancarPedido($pedido->id, AcaoNoPedido::Entregar);
            }
            $quando = now()->subDays($dias)->subHour();
            Pedido::query()->whereKey($pedido->id)->update(['criado_em' => $quando]);
            MovimentacaoEstoque::query()->where('pedido_id', $pedido->id)->update(['criado_em' => $quando]);
        }
    }
}
