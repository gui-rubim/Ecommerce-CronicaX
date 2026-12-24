import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { api, ErroDaApi, extrair, type Esquemas } from "./api/cliente";

export type Conta = Esquemas["ContaSaida"];

const CHAVE = ["conta"];

/** `data` é a conta, ou `null` quando ninguém está logado. */
export function useConta() {
  return useQuery({
    queryKey: CHAVE,
    queryFn: async (): Promise<Conta | null> => {
      try {
        return await extrair(api.GET("/api/conta"));
      } catch (erro) {
        if (erro instanceof ErroDaApi && erro.status === 401) return null;
        throw erro;
      }
    },
    staleTime: 60_000,
  });
}

export function useEntrar() {
  const consultas = useQueryClient();
  return useMutation({
    mutationFn: (dados: Esquemas["LoginEntrada"]) =>
      extrair(api.POST("/api/conta/entrar", { body: dados })),
    onSuccess: (conta) => consultas.setQueryData(CHAVE, conta),
  });
}

export function useCriarConta() {
  const consultas = useQueryClient();
  return useMutation({
    mutationFn: (dados: Esquemas["CadastroEntrada"]) =>
      extrair(api.POST("/api/conta", { body: dados })),
    onSuccess: (conta) => consultas.setQueryData(CHAVE, conta),
  });
}

export function useSair() {
  const consultas = useQueryClient();
  return useMutation({
    mutationFn: () => extrair(api.POST("/api/conta/sair")),
    onSuccess: () => {
      // Nada da conta anterior pode sobrar na tela.
      consultas.clear();
      consultas.setQueryData(CHAVE, null);
    },
  });
}

/** Para onde ir depois do login. Só aceita caminhos desta loja. */
export function destinoSeguro(voltar: string | null): string {
  return voltar && /^\/(?![/\\])/.test(voltar) ? voltar : "/";
}
