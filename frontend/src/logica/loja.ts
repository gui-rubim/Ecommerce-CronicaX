import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useEffect, useState } from "react";

import { api, extrair } from "./api/cliente";

export const NOME_DA_LOJA = "CrônicaX";

const PACIENCIA_MS = 3_000;

/**
 * Verdadeiro quando a API demora a responder na primeira visita.
 * A hospedagem grátis desliga a API sem uso, e ela leva cerca de 1 minuto para voltar.
 */
export function useLojaAcordando(): boolean {
  const consultas = useQueryClient();
  const [demorou, definirDemorou] = useState(false);
  const { isSuccess, failureCount } = useQuery({
    queryKey: ["saude"],
    queryFn: () => extrair(api.GET("/api/saude")),
    retry: 40,
    retryDelay: 3_000,
    staleTime: Infinity,
  });

  useEffect(() => {
    if (isSuccess) return;
    const relogio = setTimeout(() => definirDemorou(true), PACIENCIA_MS);
    return () => clearTimeout(relogio);
  }, [isSuccess]);

  useEffect(() => {
    // O que falhou enquanto a API dormia é buscado de novo quando ela acorda.
    if (isSuccess) {
      void consultas.refetchQueries({ predicate: (consulta) => consulta.state.status === "error" });
    }
  }, [isSuccess, consultas]);

  return !isSuccess && (demorou || failureCount > 0);
}
