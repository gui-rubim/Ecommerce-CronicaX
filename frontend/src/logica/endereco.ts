import type { Esquemas } from "./api/cliente";

export type Endereco = Esquemas["Endereco"];

export const UFS =
  "AC AL AM AP BA CE DF ES GO MA MG MS MT PA PB PE PI PR RJ RN RO RR RS SC SE SP TO".split(" ");

export const soDigitos = (texto: string) => texto.replace(/\D/g, "");

type RespostaViaCep = {
  erro?: boolean | string;
  logradouro?: string;
  bairro?: string;
  localidade?: string;
  uf?: string;
};

/** Devolve `null` se o CEP não existir ou o serviço falhar. A pessoa preenche à mão. */
export async function buscarCep(cep: string) {
  const digitos = soDigitos(cep);
  if (digitos.length !== 8) return null;
  try {
    const resposta = await fetch(`https://viacep.com.br/ws/${digitos}/json/`, {
      signal: AbortSignal.timeout(5_000),
    });
    if (!resposta.ok) return null;
    const dados = (await resposta.json()) as RespostaViaCep;
    if (dados.erro) return null;
    return {
      logradouro: dados.logradouro ?? "",
      bairro: dados.bairro ?? "",
      cidade: dados.localidade ?? "",
      uf: dados.uf ?? "",
    };
  } catch {
    return null;
  }
}
