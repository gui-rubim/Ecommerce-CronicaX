// @vitest-environment jsdom
import { afterEach, expect, test, vi } from "vitest";

import { buscarCep } from "./endereco";
import { formatarTempo } from "./pedidos";

afterEach(() => vi.unstubAllGlobals());

test("formata o tempo da reserva", () => {
  expect([1800, 65, 9, 0].map(formatarTempo)).toEqual(["30:00", "1:05", "0:09", "0:00"]);
});

test("CEP encontrado preenche o endereço", async () => {
  const dados = { logradouro: "Praça da Sé", bairro: "Sé", localidade: "São Paulo", uf: "SP" };
  vi.stubGlobal("fetch", vi.fn(async () => Response.json(dados)));
  expect(await buscarCep("01001-000")).toEqual({
    logradouro: "Praça da Sé",
    bairro: "Sé",
    cidade: "São Paulo",
    uf: "SP",
  });
});

test("CEP incompleto, inexistente ou serviço fora do ar não atrapalha", async () => {
  const buscar = vi.fn(async () => Response.json({ erro: true }));
  vi.stubGlobal("fetch", buscar);
  expect(await buscarCep("123")).toBeNull();
  expect(buscar).not.toHaveBeenCalled();
  expect(await buscarCep("99999999")).toBeNull();
  buscar.mockRejectedValueOnce(new Error("sem rede"));
  expect(await buscarCep("01001000")).toBeNull();
});
