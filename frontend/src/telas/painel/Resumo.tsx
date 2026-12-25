import { Link } from "react-router";

import { formatarPreco } from "../../logica/dinheiro";
import { useResumo } from "../../logica/painel";
import { Aviso } from "../Aviso";

export function Resumo() {
  const resumo = useResumo();
  const dados = resumo.data;

  return (
    <>
      <h1>Resumo</h1>
      <Aviso consulta={resumo} />
      {dados && (
        <>
          <dl className="numeros largo">
            <div className="tom tom-notebooks">
              <dt>Vendas</dt>
              <dd>{formatarPreco(dados.vendas_centavos)}</dd>
            </div>
            <div className="tom tom-monitores">
              <dt>Pedidos a enviar</dt>
              <dd>{dados.pedidos_a_enviar}</dd>
            </div>
            <div className="tom tom-audio">
              <dt>Aguardando pagamento</dt>
              <dd>{dados.pedidos_aguardando_pagamento}</dd>
            </div>
          </dl>
          <h2>Estoque baixo</h2>
          {dados.estoque_baixo.length === 0 && <p>Nenhum produto com estoque baixo.</p>}
          <ul className="linhas">
            {dados.estoque_baixo.map((produto) => (
              <li key={produto.id}>
                <Link to={`/painel/produtos/${produto.id}`}>{produto.nome}</Link>
                <strong>{produto.quantidade}</strong>
              </li>
            ))}
          </ul>
        </>
      )}
    </>
  );
}
