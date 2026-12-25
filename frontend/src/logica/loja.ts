import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useEffect, useState } from "react";

import { api, extrair } from "./api/cliente";

export const NOME_DA_LOJA = "CrônicaX";

const PACIENCIA_MS = 3_000;

/** Verdadeiro enquanto a API demora ou falha na primeira visita. Continua tentando sozinha. */
export function useLojaDemorando(): boolean {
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
    // O que falhou enquanto a API estava fora é buscado de novo quando ela volta.
    if (isSuccess) {
      void consultas.refetchQueries({ predicate: (consulta) => consulta.state.status === "error" });
    }
  }, [isSuccess, consultas]);

  return !isSuccess && (demorou || failureCount > 0);
}
