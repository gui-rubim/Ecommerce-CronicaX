import { Link } from "react-router";

import {
  carrinho,
  QUANTIDADE_MAXIMA,
  useCarrinhoCalculado,
  useItensDoCarrinho,
} from "../logica/carrinho";
import { formatarPreco } from "../logica/dinheiro";
import { Aviso } from "./Aviso";

export function Carrinho() {
  const itens = useItensDoCarrinho();
  const calculado = useCarrinhoCalculado();
  const dados = calculado.data;

  if (itens.length === 0) {
    return (
      <>
        <title>Carrinho | Almox</title>
        <h1>Carrinho</h1>
        <p>Seu carrinho está vazio.</p>
        <Link to="/produtos">Ver produtos</Link>
      </>
    );
  }
  if (!dados) return <Aviso consulta={calculado} />;

  const retirados = itens.filter(
    (item) => !dados.linhas.some((linha) => linha.produto_id === item.produto_id),
  );

  return (
    <>
      <title>Carrinho | Almox</title>
      <h1>Carrinho</h1>
      <Aviso consulta={calculado} />
      <ul className="linhas">
        {dados.linhas.map((linha) => (
          <li key={linha.produto_id}>
            <Link to={`/produtos/${linha.slug}`}>{linha.nome}</Link>
            <label>
              Quantidade
              <input
                type="number"
                min={1}
                max={QUANTIDADE_MAXIMA}
                // Recria o campo quando a quantidade muda por fora, como em outra aba.
                key={linha.quantidade}
                defaultValue={linha.quantidade}
                onBlur={(evento) =>
                  carrinho.definir(
                    linha.produto_id,
                    evento.target.valueAsNumber || linha.quantidade,
                  )
                }
              />
            </label>
            <span>{formatarPreco(linha.total_centavos)}</span>
            <button
              aria-label={`Remover ${linha.nome}`}
              onClick={() => carrinho.definir(linha.produto_id, 0)}
            >
              Remover
            </button>
            {linha.quantidade > linha.disponivel && (
              <p role="alert">
                {linha.disponivel === 0
                  ? "Este produto esgotou. "
                  : `Só temos ${linha.disponivel}. `}
                <button onClick={() => carrinho.definir(linha.produto_id, linha.disponivel)}>
                  {linha.disponivel === 0 ? "Tirar do carrinho" : `Mudar para ${linha.disponivel}`}
                </button>
              </p>
            )}
          </li>
        ))}
      </ul>
      {retirados.length > 0 && !calculado.isPlaceholderData && (
        <p role="alert">
          {retirados.length} produto(s) saíram de linha.{" "}
          <button
            onClick={() => retirados.forEach((item) => carrinho.definir(item.produto_id, 0))}
          >
            Tirar do carrinho
          </button>
        </p>
      )}
      <dl className="totais">
        <dt>Subtotal</dt>
        <dd>{formatarPreco(dados.subtotal_centavos)}</dd>
        <dt>Frete</dt>
        <dd>{dados.frete_centavos ? formatarPreco(dados.frete_centavos) : "Grátis"}</dd>
        <dt>Total</dt>
        <dd>
          <strong>{formatarPreco(dados.total_centavos)}</strong>
        </dd>
      </dl>
      {dados.pode_comprar ? (
        <Link to="/checkout">Finalizar pedido</Link>
      ) : (
        <p>Ajuste o carrinho para finalizar.</p>
      )}
    </>
  );
}
