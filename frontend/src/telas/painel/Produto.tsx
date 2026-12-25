import { useState } from "react";
import { useParams } from "react-router";

import { formatarPreco, lerPreco } from "../../logica/dinheiro";
import {
  NOMES_DAS_MOVIMENTACOES,
  useAlterarProduto,
  useMovimentacoes,
  useMovimentarEstoque,
  useProdutoDoPainel,
  type ProdutoDoPainel,
} from "../../logica/painel";
import { Aviso } from "../Aviso";
import { Link } from "../Link";

function Edicao({ produto }: { produto: ProdutoDoPainel }) {
  const alterar = useAlterarProduto(produto.id);
  const [precoInvalido, definirPrecoInvalido] = useState(false);

  return (
    <form
      className="formulario"
      onSubmit={(evento) => {
        evento.preventDefault();
        const campos = new FormData(evento.currentTarget);
        const preco = lerPreco(String(campos.get("preco")));
        definirPrecoInvalido(preco === null);
        if (preco === null) return;
        alterar.mutate({
          nome: String(campos.get("nome")),
          descricao: String(campos.get("descricao")),
          preco_centavos: preco,
          ativo: campos.get("ativo") === "on",
        });
      }}
    >
      <h2>Dados</h2>
      <label>
        Nome
        <input name="nome" defaultValue={produto.nome} minLength={2} maxLength={160} required />
      </label>
      <label>
        Preço em reais
        <input
          name="preco"
          inputMode="decimal"
          defaultValue={formatarPreco(produto.preco_centavos).replace(/[^\d.,]/g, "")}
          required
        />
      </label>
      {precoInvalido && <p role="alert">Preço inválido. Use o formato 1.234,56.</p>}
      <label>
        Descrição
        <textarea name="descricao" rows={4} maxLength={5000} defaultValue={produto.descricao} />
      </label>
      <div>
        <label className="marcar">
          <input type="checkbox" name="ativo" defaultChecked={produto.ativo} /> À venda
        </label>
      </div>
      {alterar.error && <p role="alert">{alterar.error.message}</p>}
      {alterar.isSuccess && <p role="status">Alterações salvas.</p>}
      <button disabled={alterar.isPending}>Salvar</button>
    </form>
  );
}

function Estoque({ produto }: { produto: ProdutoDoPainel }) {
  const movimentar = useMovimentarEstoque(produto.id);
  const historico = useMovimentacoes(produto.id);

  return (
    <section>
      <h2>Estoque: {produto.quantidade}</h2>
      <form
        className="formulario"
        onSubmit={(evento) => {
          evento.preventDefault();
          const formulario = evento.currentTarget;
          const campos = new FormData(formulario);
          movimentar.mutate(
            {
              tipo: campos.get("tipo") === "ajuste" ? "ajuste" : "entrada",
              variacao: Number(campos.get("variacao")),
              motivo: String(campos.get("motivo")),
            },
            { onSuccess: () => formulario.reset() },
          );
        }}
      >
        <label>
          Tipo
          <select name="tipo">
            <option value="entrada">Entrada</option>
            <option value="ajuste">Ajuste (use número negativo para tirar)</option>
          </select>
        </label>
        <label>
          Unidades
          <input name="variacao" type="number" min={-100000} max={100000} step={1} required />
        </label>
        <label>
          Motivo
          <input name="motivo" minLength={3} maxLength={200} required />
        </label>
        {movimentar.error && <p role="alert">{movimentar.error.message}</p>}
        <button disabled={movimentar.isPending}>Registrar</button>
      </form>
      <h3>Histórico</h3>
      <Aviso consulta={historico} />
      <div className="tabela">
        <table>
          <thead>
            <tr>
              <th>Data</th>
              <th>Tipo</th>
              <th>Unidades</th>
              <th>Motivo</th>
            </tr>
          </thead>
          <tbody>
            {historico.data?.map((linha) => (
              <tr key={linha.id}>
                <td>{new Date(linha.criado_em).toLocaleString("pt-BR")}</td>
                <td>{NOMES_DAS_MOVIMENTACOES[linha.tipo]}</td>
                <td>{linha.variacao > 0 ? `+${linha.variacao}` : linha.variacao}</td>
                <td>
                  {linha.pedido_id ? `Pedido ${linha.pedido_id}. ` : ""}
                  {linha.motivo}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  );
}

export function ProdutoNoPainel() {
  const consulta = useProdutoDoPainel(Number(useParams().id) || 0);
  const produto = consulta.data;

  if (!produto) return <Aviso consulta={consulta} />;

  return (
    <>
      <p>
        <Link to="/painel/produtos">Todos os produtos</Link>
      </p>
      <h1>{produto.nome}</h1>
      <p>Código: {produto.sku}</p>
      <div className="metades">
        <Edicao produto={produto} />
        <Estoque produto={produto} />
      </div>
    </>
  );
}
