import { useRef, useState } from "react";
import { Link, useNavigate } from "react-router";

import { useCarrinhoCalculado, useItensDoCarrinho } from "../logica/carrinho";
import { ENDERECO_FICTICIO } from "../logica/demonstracao";
import { formatarPreco } from "../logica/dinheiro";
import { buscarCep, soDigitos, UFS } from "../logica/endereco";
import { useCriarPedido } from "../logica/pedidos";
import { Aviso } from "./Aviso";

export function Checkout() {
  const itens = useItensDoCarrinho();
  const calculado = useCarrinhoCalculado();
  const criar = useCriarPedido();
  const navegar = useNavigate();
  const formulario = useRef<HTMLFormElement>(null);
  const [avisoDoCep, definirAvisoDoCep] = useState("");

  async function preencherPeloCep(cep: string) {
    if (soDigitos(cep).length !== 8) return;
    definirAvisoDoCep("Buscando endereço...");
    const achado = await buscarCep(cep);
    definirAvisoDoCep(achado ? "" : "CEP não encontrado. Preencha o endereço.");
    if (achado) preencher(achado);
  }

  function preencher(dados: Partial<typeof ENDERECO_FICTICIO>) {
    for (const [nome, valor] of Object.entries(dados)) {
      const campo = formulario.current?.elements.namedItem(nome);
      if (valor && (campo instanceof HTMLInputElement || campo instanceof HTMLSelectElement)) {
        campo.value = valor;
      }
    }
  }

  if (itens.length === 0 && !criar.isSuccess) {
    return (
      <>
        <h1>Finalizar pedido</h1>
        <p>Seu carrinho está vazio.</p>
        <Link to="/produtos">Ver produtos</Link>
      </>
    );
  }
  if (!calculado.data) return <Aviso consulta={calculado} />;

  return (
    <form
      ref={formulario}
      className="formulario"
      onSubmit={(evento) => {
        evento.preventDefault();
        const campos = new FormData(evento.currentTarget);
        const campo = (nome: string) => String(campos.get(nome) ?? "");
        criar.mutate(
          {
            destinatario: campo("destinatario"),
            cep: soDigitos(campo("cep")),
            logradouro: campo("logradouro"),
            numero: campo("numero"),
            complemento: campo("complemento"),
            bairro: campo("bairro"),
            cidade: campo("cidade"),
            uf: campo("uf"),
          },
          { onSuccess: (pedido) => navegar(`/pedidos/${pedido.id}`, { replace: true }) },
        );
      }}
    >
      <title>Finalizar pedido | Almox</title>
      <h1>Finalizar pedido</h1>
      <p>Esta loja é uma demonstração. Não use dados reais.</p>
      <button type="button" onClick={() => preencher(ENDERECO_FICTICIO)}>
        Preencher com endereço fictício
      </button>
      <label>
        Destinatário
        <input name="destinatario" autoComplete="name" minLength={2} maxLength={120} required />
      </label>
      <label>
        CEP
        <input
          name="cep"
          inputMode="numeric"
          autoComplete="postal-code"
          pattern="\d{5}-?\d{3}"
          title="8 números"
          required
          onBlur={(evento) => void preencherPeloCep(evento.target.value)}
        />
      </label>
      <p role="status">{avisoDoCep}</p>
      <label>
        Rua
        <input name="logradouro" autoComplete="address-line1" maxLength={160} required />
      </label>
      <label>
        Número
        <input name="numero" maxLength={20} required />
      </label>
      <label>
        Complemento (opcional)
        <input name="complemento" autoComplete="address-line2" maxLength={80} />
      </label>
      <label>
        Bairro
        <input name="bairro" maxLength={80} required />
      </label>
      <label>
        Cidade
        <input name="cidade" autoComplete="address-level2" maxLength={80} required />
      </label>
      <label>
        Estado
        <select name="uf" autoComplete="address-level1" required defaultValue="">
          <option value="" disabled>
            Escolha
          </option>
          {UFS.map((uf) => (
            <option key={uf}>{uf}</option>
          ))}
        </select>
      </label>
      <p>
        Total: <strong>{formatarPreco(calculado.data.total_centavos)}</strong>
      </p>
      {criar.error && (
        <p role="alert">
          {criar.error.message} <Link to="/carrinho">Rever o carrinho</Link>
        </p>
      )}
      <button disabled={criar.isPending || criar.isSuccess}>
        {criar.isPending ? "Reservando..." : "Reservar e ir para o pagamento"}
      </button>
    </form>
  );
}
