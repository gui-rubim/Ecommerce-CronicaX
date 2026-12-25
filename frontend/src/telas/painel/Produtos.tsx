import { useState } from "react";
import { useNavigate } from "react-router";

import { useCategorias } from "../../logica/catalogo";
import { formatarPreco, lerPreco } from "../../logica/dinheiro";
import { useCadastrarProduto, useProdutosDoPainel } from "../../logica/painel";
import { Aviso } from "../Aviso";
import { Paginas } from "../Paginas";
import { Link } from "../Link";

export function ProdutosDoPainel() {
  const [busca, definirBusca] = useState("");
  const [pagina, definirPagina] = useState(1);
  const produtos = useProdutosDoPainel(busca, pagina);

  return (
    <>
      <h1>Produtos e estoque</h1>
      <div className="filtros">
        <label>
          Buscar por nome ou código
          <input
            type="search"
            maxLength={80}
            value={busca}
            onChange={(evento) => {
              definirBusca(evento.target.value);
              definirPagina(1);
            }}
          />
        </label>
        <Link className="botao" to="/painel/produtos/novo">
          Cadastrar produto
        </Link>
      </div>
      <Aviso consulta={produtos} />
      {produtos.data && (
        <div className="tabela">
          <table>
            <thead>
              <tr>
                <th>Produto</th>
                <th>Código</th>
                <th>Preço</th>
                <th>Estoque</th>
                <th>Situação</th>
              </tr>
            </thead>
            <tbody>
              {produtos.data.itens.map((produto) => (
                <tr key={produto.id}>
                  <td>
                    <Link to={`/painel/produtos/${produto.id}`}>{produto.nome}</Link>
                  </td>
                  <td className="codigo">{produto.sku}</td>
                  <td>{formatarPreco(produto.preco_centavos)}</td>
                  <td>{produto.quantidade}</td>
                  <td>{produto.ativo ? "À venda" : "Desativado"}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {produtos.data?.total === 0 && <p>Nenhum produto encontrado.</p>}
      {produtos.data && (
        <Paginas pagina={pagina} paginas={produtos.data.paginas} mudar={definirPagina} />
      )}
    </>
  );
}

export function NovoProduto() {
  const categorias = useCategorias();
  const cadastrar = useCadastrarProduto();
  const navegar = useNavigate();
  const [precoInvalido, definirPrecoInvalido] = useState(false);

  return (
    <>
      <h1>Cadastrar produto</h1>
      <form
        className="formulario"
        onSubmit={(evento) => {
          evento.preventDefault();
          const campos = new FormData(evento.currentTarget);
          const campo = (nome: string) => String(campos.get(nome) ?? "").trim();
          const preco = lerPreco(campo("preco"));
          definirPrecoInvalido(preco === null);
          if (preco === null) return;
          cadastrar.mutate(
            {
              sku: campo("sku"),
              nome: campo("nome"),
              descricao: campo("descricao"),
              preco_centavos: preco,
              categoria: campo("categoria"),
              ...(campo("imagem") && { imagem_url: campo("imagem") }),
            },
            {
              onSuccess: (produto) =>
                navegar(`/painel/produtos/${produto.id}`, { viewTransition: true }),
            },
          );
        }}
      >
        <label>
          Nome
          <input name="nome" minLength={2} maxLength={160} required />
        </label>
        <label>
          Código (letras, números e hífen)
          <input name="sku" pattern="[A-Za-z0-9\-]{2,40}" required />
        </label>
        <label>
          Categoria
          <select name="categoria" required defaultValue="">
            <option value="" disabled>
              Escolha
            </option>
            {categorias.data?.map((categoria) => (
              <option key={categoria.slug} value={categoria.slug}>
                {categoria.nome}
              </option>
            ))}
          </select>
        </label>
        <label>
          Preço em reais
          <input name="preco" inputMode="decimal" placeholder="1.234,56" required />
        </label>
        {precoInvalido && <p role="alert">Preço inválido. Use o formato 1.234,56.</p>}
        <label>
          Endereço da imagem (opcional)
          <input name="imagem" type="url" pattern="https://.*" maxLength={500} />
        </label>
        <label>
          Descrição
          <textarea name="descricao" rows={4} maxLength={5000} />
        </label>
        {cadastrar.error && <p role="alert">{cadastrar.error.message}</p>}
        <button disabled={cadastrar.isPending}>Cadastrar</button>
      </form>
    </>
  );
}
