import createClient from "openapi-fetch";

import type { components, paths } from "./esquema";

export type Esquemas = components["schemas"];

export const api = createClient<paths>({ baseUrl: window.location.origin });

/** Erro que pode ser mostrado ao cliente. */
export class ErroDaApi extends Error {
  constructor(
    mensagem: string,
    readonly status: number,
    readonly codigo?: string,
  ) {
    super(mensagem);
  }
}

type Resposta<T> = { data?: T; error?: unknown; response: Response };

/** Devolve os dados ou lança um ErroDaApi com uma mensagem legível. */
export async function extrair<T>(chamada: Promise<Resposta<T>>): Promise<T> {
  let resposta: Resposta<T>;
  try {
    resposta = await chamada;
  } catch {
    throw new ErroDaApi("Sem conexão com a loja. Tente de novo.", 0);
  }
  if (resposta.response.ok) return resposta.data as T;

  const erro = (resposta.error ?? {}) as { detail?: unknown; codigo?: string };
  const mensagem =
    typeof erro.detail === "string" ? erro.detail : "Algo deu errado. Confira os dados.";
  throw new ErroDaApi(mensagem, resposta.response.status, erro.codigo);
}
