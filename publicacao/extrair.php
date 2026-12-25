<?php

use Illuminate\Contracts\Console\Kernel;

/**
 * Roda na hospedagem, que não tem terminal. O publicar.mjs envia este arquivo junto com o pacote,
 * chama cada passo e no fim ele apaga a própria pasta.
 */
const HASH_DO_SEGREDO = '@@HASH@@';
const SEGUNDOS_POR_CHAMADA = 5;

header('Content-Type: application/json');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    exit('{}');
}
if (! hash_equals(HASH_DO_SEGREDO, hash('sha256', $_POST['segredo'] ?? ''))) {
    http_response_code(403);
    exit('{}');
}

$envio = __DIR__;
$raiz = dirname($envio);
$novo = "{$envio}/novo";
$velho = "{$envio}/velho";

function responder(mixed $dados): never
{
    exit(json_encode($dados, JSON_UNESCAPED_UNICODE));
}

/** Apaga por alguns segundos. Devolve false se ainda faltar. */
function apagar(string $pasta): bool
{
    $limite = microtime(true) + SEGUNDOS_POR_CHAMADA;
    $itens = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($itens as $item) {
        $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        if (microtime(true) > $limite) {
            return false;
        }
    }

    return rmdir($pasta);
}

switch ($_POST['passo'] ?? '') {
    // Extrair tudo de uma vez derruba a conexão, então vai em partes.
    case 'extrair':
        $zip = new ZipArchive;
        if ($zip->open("{$envio}/pacote.zip") !== true) {
            throw new RuntimeException('Pacote inválido.');
        }
        $limite = microtime(true) + SEGUNDOS_POR_CHAMADA;
        for ($i = (int) $_POST['de']; $i < $zip->numFiles && microtime(true) < $limite; $i++) {
            if (! $zip->extractTo($novo, $zip->getNameIndex($i))) {
                throw new RuntimeException('Falha ao extrair '.$zip->getNameIndex($i));
            }
        }
        responder(['proximo' => $i, 'total' => $zip->numFiles]);

        // Se a mudança no banco falhar, o site antigo continua no ar.
    case 'migrar':
        require "{$novo}/sistema/vendor/autoload.php";
        $app = require "{$novo}/sistema/bootstrap/app.php";
        $terminal = $app->make(Kernel::class);
        $codigo = $terminal->call('migrate', ['--force' => true]);
        responder(['codigo' => $codigo, 'saida' => $terminal->output()]);

    case 'trocar':
        is_dir($velho) || mkdir($velho);
        foreach (array_diff(scandir($novo), ['.', '..']) as $nome) {
            if (file_exists("{$raiz}/{$nome}") && ! rename("{$raiz}/{$nome}", "{$velho}/{$nome}")) {
                throw new RuntimeException("Falha ao guardar {$nome}");
            }
            if (! rename("{$novo}/{$nome}", "{$raiz}/{$nome}")) {
                throw new RuntimeException("Falha ao trocar {$nome}");
            }
        }
        responder(['trocado' => true]);

    case 'limpar':
        foreach ([$velho, $novo] as $pasta) {
            if (is_dir($pasta) && ! apagar($pasta)) {
                responder(['terminou' => false]);
            }
        }
        apagar($envio);
        responder(['terminou' => true]);
}
