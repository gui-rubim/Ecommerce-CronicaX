// @vitest-environment jsdom
import { expect, test } from "vitest";

import { etapaDoPagamento, recadoDoPagamento } from "./pagamento";
import type { Pedido } from "./pedidos";

type Situacao = Pick<Pedido, "status" | "pagamento">;

const caso = (
  status: Pedido["status"],
  pagamento?: NonNullable<Pedido["pagamento"]>["status"],
): Situacao => ({
  status,
  pagamento: pagamento ? { id: 1, status: pagamento, valor_centavos: 100 } : null,
});

test("mostra a etapa certa em cada situação", () => {
  expect(etapaDoPagamento(caso("aguardando_pagamento"))).toBe("iniciar");
  expect(etapaDoPagamento(caso("aguardando_pagamento", "recusado"))).toBe("iniciar");
  expect(etapaDoPagamento(caso("aguardando_pagamento", "pendente"))).toBe("responder");
  expect(etapaDoPagamento(caso("expirado", "pendente"))).toBe("atrasado");
  expect(etapaDoPagamento(caso("expirado"))).toBe("nada");
  expect(etapaDoPagamento(caso("cancelado", "pendente"))).toBe("nada");
  expect(etapaDoPagamento(caso("pago", "aprovado"))).toBe("nada");
});

test("explica recusa e estorno, e não diz nada quando deu certo", () => {
  expect(recadoDoPagamento(caso("aguardando_pagamento", "recusado"))).toContain("tente de novo");
  expect(recadoDoPagamento(caso("expirado", "recusado"))).not.toContain("tente de novo");
  expect(recadoDoPagamento(caso("expirado", "estornado"))).toContain("depois do prazo");
  expect(recadoDoPagamento(caso("cancelado", "estornado"))).toContain("cancelado");
  expect(recadoDoPagamento(caso("pago", "aprovado"))).toBeNull();
});
