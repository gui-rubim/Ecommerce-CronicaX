import { Link, useParams } from "react-router";

import { formatarPreco } from "../logica/dinheiro";
import {
  formatarTempo,
  NOMES_DO_STATUS,
  useCancelarPedido,
  usePedido,
  usePedidos,
  useTempoRestante,
  type Pedido,
} from "../logica/pedidos";
import { Aviso } from "./Aviso";
import { Pagamento } from "./Pagamento";

export function MeusPedidos() {
  const pedidos = usePedidos();

  return (
    <>
      <title>Meus pedidos | Almox</title>
      <h1>Meus pedidos</h1>
      <Aviso consulta={pedidos} />
      {pedidos.data?.length === 0 && (
        <p>
          Você ainda não fez pedidos. <Link to="/produtos">Ver produtos</Link>
        </p>
      )}
      <ul className="linhas">
        {pedidos.data?.map((pedido) => (
          <li key={pedido.id}>
            <Link to={`/pedidos/${pedido.id}`}>Pedido {pedido.id}</Link>
            <span>{new Date(pedido.criado_em).toLocaleDateString("pt-BR")}</span>
            <span>{NOMES_DO_STATUS[pedido.status]}</span>
            <span>{formatarPreco(pedido.total_centavos)}</span>
          </li>
        ))}
      </ul>
    </>
  );
}

function Reserva({ pedido, recebidoEm }: { pedido: Pedido; recebidoEm: number }) {
  const restante = useTempoRestante(pedido.segundos_para_pagar, recebidoEm);
  const cancelar = useCancelarPedido(pedido.id);

  return (
    <section>
      <p>
        Estoque reservado por <strong role="timer">{formatarTempo(restante)}</strong>
      </p>
      {cancelar.error && <p role="alert">{cancelar.error.message}</p>}
      <button disabled={cancelar.isPending} onClick={() => cancelar.mutate()}>
        Cancelar pedido
      </button>
    </section>
  );
}

export function DetalheDoPedido() {
  const { id = "" } = useParams();
  const consulta = usePedido(Number(id) || 0);
  const pedido = consulta.data;

  if (!pedido) return <Aviso consulta={consulta} />;

  return (
    <>
      <title>{`Pedido ${pedido.id} | Almox`}</title>
      <h1>Pedido {pedido.id}</h1>
      <p role="status">{NOMES_DO_STATUS[pedido.status]}</p>
      {pedido.status === "aguardando_pagamento" && (
        <Reserva pedido={pedido} recebidoEm={consulta.dataUpdatedAt} />
      )}
      <Pagamento pedido={pedido} />
      <ul>
        {pedido.itens.map((item) => (
          <li key={item.produto_id}>
            {item.quantidade} x {item.nome}: {formatarPreco(item.preco_centavos * item.quantidade)}
          </li>
        ))}
      </ul>
      <dl className="totais">
        <dt>Frete</dt>
        <dd>{pedido.frete_centavos ? formatarPreco(pedido.frete_centavos) : "Grátis"}</dd>
        <dt>Total</dt>
        <dd>
          <strong>{formatarPreco(pedido.total_centavos)}</strong>
        </dd>
      </dl>
      <h2>Entrega</h2>
      <address>
        {pedido.destinatario}
        <br />
        {pedido.logradouro}, {pedido.numero} {pedido.complemento}
        <br />
        {pedido.bairro}, {pedido.cidade} - {pedido.uf}, CEP {pedido.cep}
      </address>
      <p>
        <Link to="/pedidos">Todos os meus pedidos</Link>
      </p>
    </>
  );
}
