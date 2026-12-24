const reais = new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" });

export function formatarPreco(centavos: number): string {
  return reais.format(centavos / 100);
}

/** "1.234,5" vira 123450. Devolve `null` se não for um valor válido. */
export function lerPreco(texto: string): number | null {
  const limpo = texto.replace(/R\$|\s/g, "");
  const partes = /^(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/.exec(limpo);
  if (!partes) return null;
  return Number(partes[1]!.replaceAll(".", "")) * 100 + Number((partes[2] ?? "").padEnd(2, "0"));
}
