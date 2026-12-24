import { QueryClient } from "@tanstack/react-query";

import { ErroDaApi } from "./api/cliente";

export const consultas = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 15_000,
      // Repetir só ajuda em falha de rede ou do servidor, não em "não encontrado".
      retry: (tentativas, erro) =>
        tentativas < 2 && (!(erro instanceof ErroDaApi) || erro.status === 0 || erro.status >= 500),
    },
  },
});
