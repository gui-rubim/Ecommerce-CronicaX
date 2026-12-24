import { Link, useNavigate, useParams } from "react-router";

import { carrinho } from "../logica/carrinho";
import { descreverEstoque, useProduto } from "../logica/catalogo";
import { formatarPreco } from "../logica/dinheiro";
import { Aviso } from "./Aviso";

export function Produto() {
  const { slug = "" } = useParams();
  const navegar = useNavigate();
  const consulta = useProduto(slug);
  const produto = consulta.data;

  if (!produto) return <Aviso consulta={consulta} />;

  return (
    <article className="produto">
      <title>{`${produto.nome} | Almox`}</title>
      <div>
        {produto.imagens.map((imagem) => (
          <img
            key={imagem.url}
            src={imagem.url}
            alt={imagem.texto_alternativo}
            width={400}
            height={300}
          />
        ))}
      </div>
      <div>
        <Link to={`/produtos?categoria=${produto.categoria.slug}`}>{produto.categoria.nome}</Link>
        <h1>{produto.nome}</h1>
        <p className="preco">{formatarPreco(produto.preco_centavos)}</p>
        <p role="status">{descreverEstoque(produto.quantidade)}</p>
        <button
          disabled={produto.quantidade === 0}
          onClick={() => {
            carrinho.adicionar(produto.id);
            navegar("/carrinho");
          }}
        >
          Adicionar ao carrinho
        </button>
        <p>{produto.descricao}</p>
        <small>Código: {produto.sku}</small>
      </div>
    </article>
  );
}
