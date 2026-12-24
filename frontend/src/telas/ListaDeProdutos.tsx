import { Link } from "react-router";

import { descreverEstoque, type Produto } from "../logica/catalogo";
import { formatarPreco } from "../logica/dinheiro";

export function ListaDeProdutos({ produtos }: { produtos: Produto[] }) {
  return (
    <ul className="grade">
      {produtos.map((produto) => (
        <li key={produto.id} className="cartao">
          <Link to={`/produtos/${produto.slug}`}>
            <img src={produto.imagens[0]?.url} alt="" width={400} height={300} loading="lazy" />
            <strong>{produto.nome}</strong>
          </Link>
          <span>{formatarPreco(produto.preco_centavos)}</span>
          <small>{descreverEstoque(produto.quantidade)}</small>
        </li>
      ))}
    </ul>
  );
}
