import { useViewTransitionState } from "react-router";

import type { Produto } from "../logica/catalogo";

/** Foto na lista. Ao abrir o produto, ela desliza até o lugar da foto grande. */
export function FotoDoProduto({ produto }: { produto: Produto }) {
  const abrindo = useViewTransitionState(`/produtos/${produto.slug}`);

  return (
    <img
      src={produto.imagens[0]?.url}
      alt=""
      loading="lazy"
      style={{ viewTransitionName: abrindo ? "foto" : undefined }}
    />
  );
}
