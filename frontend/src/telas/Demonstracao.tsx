import { useDemonstracaoAtiva, useEntrarNaDemonstracao } from "../logica/demonstracao";

/** Entrada com um clique, para conhecer a loja sem criar conta. */
export function BotoesDeDemonstracao({ destino = "/produtos" }: { destino?: string }) {
  const entrar = useEntrarNaDemonstracao();
  const ocupado = entrar.isPending || entrar.isSuccess;

  return (
    <>
      <div className="acoes">
        <button disabled={ocupado} onClick={() => entrar.mutate({ papel: "cliente", destino })}>
          Entrar como cliente
        </button>
        <button
          className="contorno"
          aria-label="Entrar como administrador"
          disabled={ocupado}
          onClick={() => entrar.mutate({ papel: "admin", destino: "/painel" })}
        >
          Como administrador
        </button>
      </div>
      {entrar.error && <p role="alert">{entrar.error.message}</p>}
    </>
  );
}

export function Demonstracao({ destino }: { destino: string }) {
  if (!useDemonstracaoAtiva()) return null;

  return (
    <section className="quadro tom tom-notebooks" aria-labelledby="titulo-demonstracao">
      <h2 id="titulo-demonstracao">Teste sem cadastro</h2>
      <p>
        Compre como cliente ou veja o outro lado, com estoque e pedidos. Os dados são fictícios.
      </p>
      <BotoesDeDemonstracao destino={destino} />
    </section>
  );
}
