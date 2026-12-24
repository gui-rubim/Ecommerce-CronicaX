import { useQuery } from "@tanstack/react-query";

import { api } from "./api/cliente";

export function useSaude() {
  return useQuery({
    queryKey: ["saude"],
    queryFn: async () => {
      const { data } = await api.GET("/api/saude");
      if (!data) throw new Error("A loja está fora do ar no momento.");
      return data;
    },
  });
}
