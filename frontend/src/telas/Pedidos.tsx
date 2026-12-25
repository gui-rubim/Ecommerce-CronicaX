import { useParams } from "react-router";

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
import { Totais } from "./Totais";
import { Vazio } from "./Vazio";
import { Link } from "./Link";

export function MeusPedidos() {
  const pedidos = usePedidos();

  if (pedidos.data?.length === 0) {
    return (
      <Vazio
        titulo="Meus pedidos"
        texto="Você ainda não fez pedidos."
        foto="ac-tecl"
        tom="acessorios"
      />
    );
  }

  return (
    <>
      <title>Meus pedidos | CrônicaX</title>
      <h1>Meus pedidos</h1>
      <Aviso consulta={pedidos} />
      <ul className="linhas">
        {pedidos.data?.map((pedido) => (
          <li key={pedido.id}>
            <Link to={`/pedidos/${pedido.id}`}>Pedido {pedido.id}</Link>
            <span>{new Date(pedido.criado_em).toLocaleDateString("pt-BR")}</span>
            <span className="situacao" data-status={pedido.status}>
              {NOMES_DO_STATUS[pedido.status]}
            </span>
            <strong>{formatarPreco(pedido.total_centavos)}</strong>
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
    <section className="reserva">
      <p>Estoque reservado por</p>
      <strong role="timer">{formatarTempo(restante)}</strong>
      {cancelar.error && <p role="alert">{cancelar.error.message}</p>}
      <button className="texto" disabled={cancelar.isPending} onClick={() => cancelar.mutate()}>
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
    <div className="duas">
      <title>{`Pedido ${pedido.id} | CrônicaX`}</title>
      <h1>Pedido {pedido.id}</h1>
      <div className="andamento">
        <p role="status" className="situacao" data-status={pedido.status}>
          {NOMES_DO_STATUS[pedido.status]}
        </p>
        {pedido.status === "aguardando_pagamento" && (
          <Reserva pedido={pedido} recebidoEm={consulta.dataUpdatedAt} />
        )}
        <Pagamento pedido={pedido} />
        <p>
          <Link to="/pedidos">Todos os meus pedidos</Link>
        </p>
      </div>
      <section className="quadro tom tom-monitores" aria-label="Resumo do pedido">
        <ul>
          {pedido.itens.map((item) => (
            <li key={item.produto_id}>
              {item.quantidade} x {item.nome}:{" "}
              {formatarPreco(item.preco_centavos * item.quantidade)}
            </li>
          ))}
        </ul>
        <Totais frete={pedido.frete_centavos} total={pedido.total_centavos} />
        <h2>Entrega</h2>
        <address>
          {pedido.destinatario}
          <br />
          {pedido.logradouro}, {pedido.numero} {pedido.complemento}
          <br />
          {pedido.bairro}, {pedido.cidade} - {pedido.uf}, CEP {pedido.cep}
        </address>
      </section>
    </div>
  );
}
