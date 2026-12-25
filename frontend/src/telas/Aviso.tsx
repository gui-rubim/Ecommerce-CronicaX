type Consulta = { isPending: boolean; error: Error | null; refetch: () => unknown };

/** Estados de carregando e erro, iguais em todas as telas. */
export function Aviso({ consulta }: { consulta: Consulta }) {
  if (consulta.error) {
    return (
      <div role="alert" className="aviso">
        <p>{consulta.error.message}</p>
        <button onClick={() => consulta.refetch()}>Tentar de novo</button>
      </div>
    );
  }
  return consulta.isPending ? (
    <p role="status" className="carregando">
      Carregando...
    </p>
  ) : null;
}
