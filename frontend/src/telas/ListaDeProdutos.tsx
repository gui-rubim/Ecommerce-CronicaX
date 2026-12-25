import { descreverEstoque, type Produto } from "../logica/catalogo";
import { formatarPreco } from "../logica/dinheiro";
import { FotoDoProduto } from "./FotoDoProduto";
import { Link } from "./Link";

export function ListaDeProdutos({ produtos }: { produtos: Produto[] }) {
  return (
    <ul className="vitrine largo">
      {produtos.map((produto) => (
        <li
          key={produto.id}
          className={`tom tom-${produto.categoria.slug}`}
          data-esgotado={produto.quantidade === 0 || undefined}
        >
          <FotoDoProduto produto={produto} />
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
