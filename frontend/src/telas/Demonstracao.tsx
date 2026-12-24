import { useDemonstracaoAtiva, useEntrarNaDemonstracao } from "../logica/demonstracao";

/** Entrada com um clique, para conhecer a loja sem criar conta. */
export function Demonstracao({ destino = "/produtos" }: { destino?: string }) {
  const ativa = useDemonstracaoAtiva();
  const entrar = useEntrarNaDemonstracao();
  const ocupado = entrar.isPending || entrar.isSuccess;
  if (!ativa) return null;

  return (
    <section className="demonstracao" aria-labelledby="titulo-demonstracao">
      <h2 id="titulo-demonstracao">Teste sem cadastro</h2>
      <p>Compre como cliente ou veja o outro lado, com estoque e pedidos. Os dados são fictícios.</p>
      <div className="acoes">
        <button disabled={ocupado} onClick={() => entrar.mutate({ papel: "cliente", destino })}>
          Entrar como cliente
        </button>
        <button
          disabled={ocupado}
          onClick={() => entrar.mutate({ papel: "admin", destino: "/painel" })}
        >
          Entrar como administrador
        </button>
      </div>
      {entrar.error && <p role="alert">{entrar.error.message}</p>}
    </section>
  );
}
