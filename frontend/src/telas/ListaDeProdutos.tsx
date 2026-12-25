import { Link } from "react-router";

import { descreverEstoque, type Produto } from "../logica/catalogo";
import { formatarPreco } from "../logica/dinheiro";

export function ListaDeProdutos({ produtos }: { produtos: Produto[] }) {
  return (
    <ul className="vitrine largo">
      {produtos.map((produto) => (
        <li
          key={produto.id}
          className={`tom tom-${produto.categoria.slug}`}
          data-esgotado={produto.quantidade === 0 || undefined}
        >
          <img src={produto.imagens[0]?.url} alt="" loading="lazy" />
          <Link className="cobre" to={`/produtos/${produto.slug}`}>
            {produto.nome}
          </Link>
          <span>{formatarPreco(produto.preco_centavos)}</span>
          <span>{descreverEstoque(produto.quantidade)}</span>
        </li>
      ))}
    </ul>
  );
}
