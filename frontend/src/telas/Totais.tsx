import { formatarPreco } from "../logica/dinheiro";

type Props = { subtotal?: number; frete: number; total: number };

export function Totais({ subtotal, frete, total }: Props) {
  return (
    <dl className="totais">
      {subtotal !== undefined && (
        <div>
          <dt>Subtotal</dt>
          <dd>{formatarPreco(subtotal)}</dd>
        </div>
      )}
      <div>
        <dt>Frete</dt>
        <dd>{frete ? formatarPreco(frete) : "Grátis"}</dd>
      </div>
      <div>
        <dt>Total</dt>
        <dd>{formatarPreco(total)}</dd>
      </div>
    </dl>
  );
}
