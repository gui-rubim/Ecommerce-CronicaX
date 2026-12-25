import { Link } from "react-router";

import {
  carrinho,
  QUANTIDADE_MAXIMA,
  useCarrinhoCalculado,
  useItensDoCarrinho,
} from "../logica/carrinho";
import { formatarPreco } from "../logica/dinheiro";
import { Aviso } from "./Aviso";
import { Totais } from "./Totais";
import { Vazio } from "./Vazio";

export function Carrinho() {
  const itens = useItensDoCarrinho();
  const calculado = useCarrinhoCalculado();
  const dados = calculado.data;

  if (itens.length === 0) {
    return <Vazio titulo="Carrinho" texto="Seu carrinho está vazio." foto="au-jblgo" tom="audio" />;
  }
  if (!dados) return <Aviso consulta={calculado} />;

  const retirados = itens.filter(
    (item) => !dados.linhas.some((linha) => linha.produto_id === item.produto_id),
  );

  return (
    <div className="duas">
      <title>Carrinho | CrônicaX</title>
      <h1>Carrinho</h1>
      <div>
        <Aviso consulta={calculado} />
        <ul className="itens">
          {dados.linhas.map((linha) => (
            <li key={linha.produto_id}>
              <img src={linha.imagem ?? undefined} alt="" />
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
              <strong>{formatarPreco(linha.total_centavos)}</strong>
              <button
                className="texto"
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
                    {linha.disponivel === 0
                      ? "Tirar do carrinho"
                      : `Mudar para ${linha.disponivel}`}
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
      </div>
      <section className="quadro tom tom-monitores" aria-label="Total do carrinho">
        <Totais
          subtotal={dados.subtotal_centavos}
          frete={dados.frete_centavos}
          total={dados.total_centavos}
        />
        {dados.pode_comprar ? (
          <Link className="botao" to="/checkout">
            Finalizar pedido
          </Link>
        ) : (
          <p>Ajuste o carrinho para finalizar.</p>
        )}
      </section>
    </div>
  );
}
