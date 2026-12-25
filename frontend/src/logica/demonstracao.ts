import { useMutation, useQuery } from "@tanstack/react-query";

import { api, extrair, type Esquemas } from "./api/cliente";
import type { Endereco } from "./endereco";

export type PapelDeDemonstracao = Esquemas["Papel"];

export const ENDERECO_FICTICIO: Endereco = {
  destinatario: "Empresa Fictícia",
  cep: "01001-000",
  logradouro: "Praça da Sé",
  numero: "100",
  complemento: "",
  bairro: "Sé",
  cidade: "São Paulo",
  uf: "SP",
};

/** Diz se a API aceita entrar sem cadastro. Fica indefinido até ela responder. */
export function useDemonstracaoAtiva(): boolean | undefined {
  const consulta = useQuery({
    queryKey: ["demonstracao"],
    queryFn: () => extrair(api.GET("/api/demonstracao")),
    staleTime: Infinity,
  });
  return consulta.data?.ativa;
}

export function useEntrarNaDemonstracao() {
  return useMutation({
    mutationFn: ({ papel }: { papel: PapelDeDemonstracao; destino: string }) =>
      extrair(api.POST("/api/demonstracao/entrar", { body: { papel } })),
    // Abre uma página nova: nada da conta anterior sobra na memória, e o
    // redirecionamento da tela de login não disputa com este.
    onSuccess: (_, { destino }) => window.location.assign(destino),
  });
}
