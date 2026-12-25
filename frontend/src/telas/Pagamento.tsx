import { formatarPreco } from "../logica/dinheiro";
import {
  etapaDoPagamento,
  recadoDoPagamento,
  useIniciarPagamento,
  useResponderPagamento,
  useVencerReserva,
} from "../logica/pagamento";
import type { Pedido } from "../logica/pedidos";

export function Pagamento({ pedido }: { pedido: Pedido }) {
  const etapa = etapaDoPagamento(pedido);
  const recado = recadoDoPagamento(pedido);
  const iniciar = useIniciarPagamento(pedido.id);

  return (
    <>
      {recado && (
        <p role="status" className="recado">
          {recado}
        </p>
      )}
      {etapa === "iniciar" && (
        <>
          {iniciar.error && <p role="alert">{iniciar.error.message}</p>}
          <button disabled={iniciar.isPending} onClick={() => iniciar.mutate()}>
            Pagar {formatarPreco(pedido.total_centavos)}
          </button>
        </>
      )}
      {pedido.pagamento && (etapa === "responder" || etapa === "atrasado") && (
        <Banco pedido={pedido} pagamentoId={pedido.pagamento.id} atrasado={etapa === "atrasado"} />
      )}
    </>
  );
}

type PropsDoBanco = { pedido: Pedido; pagamentoId: number; atrasado: boolean };

function Banco({ pedido, pagamentoId, atrasado }: PropsDoBanco) {
  const responder = useResponderPagamento(pedido.id, pagamentoId);
  const vencer = useVencerReserva(pedido.id);
  const ocupado = responder.isPending || vencer.isPending;
  const erro = responder.error ?? vencer.error;

  return (
    <section className="quadro tom tom-audio" aria-labelledby="titulo-banco">
      <h2 id="titulo-banco">Banco simulado</h2>
      <p>
        {atrasado
          ? "A reserva venceu e o estoque voltou para a loja, mas o banco ainda não respondeu. O que acontece se ele aprovar agora?"
          : "Nenhum dinheiro é cobrado. Escolha o que o banco responde."}
      </p>
      <div className="acoes">
        <button disabled={ocupado} onClick={() => responder.mutate("aprovado")}>
          {atrasado ? "Aprovar com atraso" : "Aprovar"}
        </button>
        <button
          className="contorno"
          disabled={ocupado}
          onClick={() => responder.mutate("recusado")}
        >
          Recusar
        </button>
        {!atrasado && (
          <button className="contorno" disabled={ocupado} onClick={() => vencer.mutate()}>
            Deixar a reserva vencer
          </button>
        )}
      </div>
      {erro && <p role="alert">{erro.message}</p>}
    </section>
  );
}
