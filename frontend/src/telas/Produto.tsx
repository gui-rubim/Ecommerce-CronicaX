import { useNavigate, useParams } from "react-router";

import { carrinho } from "../logica/carrinho";
import { descreverEstoque, useProduto } from "../logica/catalogo";
import { formatarPreco } from "../logica/dinheiro";
import { Aviso } from "./Aviso";
import { Link } from "./Link";

export function Produto() {
  const { slug = "" } = useParams();
  const navegar = useNavigate();
  const consulta = useProduto(slug);
  const produto = consulta.data;

  if (!produto) return <Aviso consulta={consulta} />;

  return (
    <article className="produto largo">
      <title>{`${produto.nome} | CrônicaX`}</title>
      <div className={`tom tom-${produto.categoria.slug}`}>
        {produto.imagens.map((imagem, posicao) => (
          <img
            key={imagem.url}
            src={imagem.url}
            alt={imagem.texto_alternativo}
            style={{ viewTransitionName: posicao === 0 ? "foto" : undefined }}
          />
        ))}
      </div>
      <div>
        <Link to={`/produtos?categoria=${produto.categoria.slug}`}>{produto.categoria.nome}</Link>
        <h1>{produto.nome}</h1>
        <p>{produto.descricao}</p>
        <p className="preco">{formatarPreco(produto.preco_centavos)}</p>
        <p role="status">{descreverEstoque(produto.quantidade)}</p>
        <button
          disabled={produto.quantidade === 0}
          onClick={() => {
            carrinho.adicionar(produto.id);
            navegar("/carrinho", { viewTransition: true });
          }}
        >
          Adicionar ao carrinho
        </button>
        <small>Código: {produto.sku}</small>
      </div>
    </article>
  );
}
