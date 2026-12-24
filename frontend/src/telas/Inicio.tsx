import { NOME_DA_LOJA } from "../logica/loja";
import { useSaude } from "../logica/saude";

export function Inicio() {
  const saude = useSaude();

  return (
    <main>
      <h1>{NOME_DA_LOJA}</h1>
      <p role="status">
        {saude.isPending && "Conectando à loja..."}
        {saude.isError && saude.error.message}
        {saude.isSuccess && "API e banco de dados funcionando."}
      </p>
    </main>
  );
}
