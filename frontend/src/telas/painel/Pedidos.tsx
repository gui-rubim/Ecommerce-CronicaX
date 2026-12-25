import { useState } from "react";

import { formatarPreco } from "../../logica/dinheiro";
import { ACOES, useAvancarPedido, usePedidosDoPainel } from "../../logica/painel";
import { NOMES_DO_STATUS, type Pedido } from "../../logica/pedidos";
import { Aviso } from "../Aviso";

export function PedidosDoPainel() {
  const [status, definirStatus] = useState<Pedido["status"]>();
  const pedidos = usePedidosDoPainel(status);
  const avancar = useAvancarPedido();

  return (
    <>
      <h1>Pedidos</h1>
      <label className="campo">
        Situação
        <select
          value={status ?? ""}
          onChange={(evento) =>
            definirStatus((evento.target.value || undefined) as Pedido["status"] | undefined)
          }
        >
          <option value="">Todas</option>
          {Object.entries(NOMES_DO_STATUS).map(([valor, nome]) => (
            <option key={valor} value={valor}>
              {nome}
            </option>
          ))}
        </select>
      </label>
      <Aviso consulta={pedidos} />
      {avancar.error && <p role="alert">{avancar.error.message}</p>}
      {pedidos.data?.length === 0 && <p>Nenhum pedido nesta situação.</p>}
      <ul className="linhas">
        {pedidos.data?.map((pedido) => {
          const { endereco } = pedido;
          return (
            <li key={pedido.id}>
              <details>
                <summary>
                  Pedido {pedido.id}: {NOMES_DO_STATUS[pedido.status]},{" "}
                  {formatarPreco(pedido.total_centavos)}
                </summary>
                <ul>
                  {pedido.itens.map((item) => (
                    <li key={item.produto_id}>
                      {item.quantidade} x {item.nome}
                    </li>
                  ))}
                </ul>
                <address>
                  {endereco
                    ? `${endereco.destinatario}, ${endereco.logradouro}, ${endereco.numero} ${endereco.complemento}, ${endereco.bairro}, ${endereco.cidade} - ${endereco.uf}, CEP ${endereco.cep}`
                    : "Nome e endereço ficam ocultos na demonstração."}
                </address>
              </details>
              <div className="acoes">
                {" "}
                {ACOES[pedido.status]?.map(({ acao, nome }) => (
                  <button
                    key={acao}
                    className={acao === "cancelar" ? "contorno" : undefined}
                    disabled={avancar.isPending}
                    onClick={() => avancar.mutate({ id: pedido.id, acao })}
                  >
                    {nome}
                  </button>
                ))}
              </div>{" "}
            </li>
          );
        })}
      </ul>
    </>
  );
}
