<?php

namespace Tests\Apoio;

use App\Exceptions\ErroDeNegocio;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Várias pessoas fazendo algo no mesmo instante.
 *
 * Cada uma é um processo com a própria conexão ao banco, como acontece no servidor.
 */
final class Corrida
{
    private const LIMITE_EM_SEGUNDOS = 20;

    /** @var array<int, resource> processo => canal de conversa com ele */
    private array $canais = [];

    /** @var array<int, int> processo => posição na largada */
    private array $posicoes = [];

    /**
     * Alinha todas as ações na largada, dispara juntas e devolve o resultado de cada uma.
     * Um erro de negócio é um resultado. Qualquer outro erro derruba o teste.
     *
     * Cada ação recebe uma função que espera todas as outras chegarem ao mesmo ponto.
     *
     * @param  list<Closure>  $acoes
     * @return list<mixed>
     */
    public static function disparar(array $acoes): array
    {
        $corrida = new self($acoes);

        return $corrida->resultados();
    }

    /** @param list<Closure> $acoes */
    public function __construct(array $acoes)
    {
        foreach ($acoes as $posicao => $acao) {
            $par = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0) ?: throw new RuntimeException('Sem canal.');
            $processo = pcntl_fork();
            if ($processo === 0) {
                self::correr($acao, $par[1]);
            }
            fclose($par[1]);
            stream_set_timeout($par[0], self::LIMITE_EM_SEGUNDOS);
            $this->canais[$processo] = $par[0];
            $this->posicoes[$processo] = $posicao;
        }
        $this->liberarQuandoTodosChegarem();
    }

    /** @return list<mixed> */
    public function resultados(): array
    {
        $resultados = [];
        while ($this->canais) {
            foreach ($this->canais as $processo => $canal) {
                $linha = $this->ouvir($canal);
                if ($linha === 'cheguei') {
                    continue;
                }
                fclose($canal);
                pcntl_waitpid($processo, $situacao);
                unset($this->canais[$processo]);
                $resultado = unserialize((string) base64_decode($linha));
                if (is_array($resultado) && isset($resultado['falha'])) {
                    throw new RuntimeException($resultado['falha']);
                }
                if (is_array($resultado) && isset($resultado['classe'])) {
                    $resultado = new $resultado['classe']($resultado['mensagem']);
                }
                $resultados[$this->posicoes[$processo]] = $resultado;
            }
            $this->liberar();
        }
        ksort($resultados);

        return array_values($resultados);
    }

    private function liberarQuandoTodosChegarem(): void
    {
        foreach ($this->canais as $canal) {
            $this->ouvir($canal);
        }
        $this->liberar();
    }

    private function liberar(): void
    {
        foreach ($this->canais as $canal) {
            fwrite($canal, "vai\n");
        }
    }

    /** @param resource $canal */
    private function ouvir($canal): string
    {
        $linha = fgets($canal);

        return $linha === false ? throw new RuntimeException('Um dos participantes não respondeu a tempo.') : trim($linha);
    }

    /** @param resource $canal */
    private static function correr(Closure $acao, $canal): never
    {
        // A conexão herdada fica guardada. Se este processo a fechasse, derrubaria a do teste.
        $herdada = DB::connection()->getRawPdo();
        DB::purge();
        $esperarTodos = function () use ($canal): void {
            fwrite($canal, "cheguei\n");
            fgets($canal);
        };
        try {
            DB::connection()->getPdo();
            $esperarTodos();
            $resultado = $herdada ? $acao($esperarTodos) : throw new RuntimeException('Sem banco.');
        } catch (ErroDeNegocio $erro) {
            $resultado = ['classe' => $erro::class, 'mensagem' => $erro->getMessage()];
        } catch (Throwable $erro) {
            $resultado = ['falha' => $erro::class.': '.$erro->getMessage()];
        }
        fwrite($canal, base64_encode(serialize($resultado))."\n");
        fflush($canal);
        // Sai sem rodar o encerramento do PHPUnit, que pertence ao processo principal.
        posix_kill(posix_getpid(), SIGKILL);
        exit;
    }
}
