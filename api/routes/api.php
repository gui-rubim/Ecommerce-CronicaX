<?php

use App\Http\Controllers\CarrinhoController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\ContaController;
use App\Http\Controllers\DemonstracaoController;
use App\Http\Controllers\DocumentacaoController;
use App\Http\Controllers\PagamentoController;
use App\Http\Controllers\PainelController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\SaudeController;
use App\Http\Middleware\ExigirAdministrador;
use App\Http\Middleware\ManterDemonstracao;
use Illuminate\Support\Facades\Route;

// Até 9 algarismos, para sempre caber em um inteiro do banco.
Route::pattern('produto', '[0-9]{1,9}');
Route::pattern('pedido', '[0-9]{1,9}');
Route::pattern('pagamento', '[0-9]{1,9}');

Route::withoutMiddleware(ManterDemonstracao::class)->group(function (): void {
    Route::get('/saude', SaudeController::class);
    Route::get('/docs', [DocumentacaoController::class, 'pagina']);
    Route::get('/openapi.json', [DocumentacaoController::class, 'contrato']);
});

Route::get('/categorias', [CatalogoController::class, 'categorias']);
Route::get('/produtos', [CatalogoController::class, 'produtos']);
Route::get('/produtos/{slug}', [CatalogoController::class, 'produto']);
Route::post('/carrinho', CarrinhoController::class);

Route::post('/conta', [ContaController::class, 'criar']);
Route::post('/conta/entrar', [ContaController::class, 'entrar']);
Route::post('/conta/sair', [ContaController::class, 'sair']);
Route::get('/demonstracao', [DemonstracaoController::class, 'mostrar']);
Route::post('/demonstracao/entrar', [DemonstracaoController::class, 'entrar']);

Route::middleware('auth')->group(function (): void {
    Route::get('/conta', [ContaController::class, 'mostrar']);

    Route::prefix('/pedidos')->group(function (): void {
        Route::get('/', [PedidoController::class, 'listar']);
        Route::post('/', [PedidoController::class, 'criar']);
        Route::get('/{pedido}', [PedidoController::class, 'obter']);
        Route::post('/{pedido}/cancelamento', [PedidoController::class, 'cancelar']);
        Route::post('/{pedido}/pagamentos', [PagamentoController::class, 'iniciar']);
        Route::post('/{pedido}/pagamentos/{pagamento}/resposta', [PagamentoController::class, 'responder']);
        Route::post('/{pedido}/vencimento', [PagamentoController::class, 'vencer']);
    });

    // Rota nova do painel entra aqui dentro e já nasce protegida.
    Route::prefix('/painel')->middleware(ExigirAdministrador::class)->group(function (): void {
        Route::get('/resumo', [PainelController::class, 'resumir']);
        Route::get('/produtos', [PainelController::class, 'listarProdutos']);
        Route::post('/produtos', [PainelController::class, 'criarProduto']);
        Route::get('/produtos/{produto}', [PainelController::class, 'obterProduto']);
        Route::patch('/produtos/{produto}', [PainelController::class, 'alterarProduto']);
        Route::get('/produtos/{produto}/movimentacoes', [PainelController::class, 'listarMovimentacoes']);
        Route::post('/produtos/{produto}/movimentacoes', [PainelController::class, 'movimentarEstoque']);
        Route::get('/pedidos', [PainelController::class, 'listarPedidos']);
        Route::post('/pedidos/{pedido}/{acao}', [PainelController::class, 'avancarPedido']);
    });
});
