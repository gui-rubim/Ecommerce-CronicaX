import { useEffect, useRef } from "react";
import { useLocation } from "react-router";

import {
  ORDENS,
  useCategorias,
  useFiltrosDoCatalogo,
  useProdutos,
  type Ordem,
} from "../logica/catalogo";
import { Aviso } from "./Aviso";
import { ListaDeProdutos } from "./ListaDeProdutos";
import { Paginas } from "./Paginas";

export function Catalogo() {
  const { filtros, mudar } = useFiltrosDoCatalogo();
  const categorias = useCategorias();
  const produtos = useProdutos(filtros);
  const { state, key } = useLocation();
  const busca = useRef<HTMLInputElement>(null);
  const escolhida = categorias.data?.find(({ slug }) => slug === filtros.categoria);

  // O "Buscar" do topo traz para cá com o campo já pronto para digitar.
  useEffect(() => {
    if (state?.buscar) busca.current?.focus();
  }, [state, key]);

  return (
    <>
      <title>{`${escolhida?.nome ?? "Produtos"} | CrônicaX`}</title>
      <div className={`faixa largo tom tom-${filtros.categoria ?? "tudo"}`}>
        <h1>{escolhida?.nome ?? "Produtos"}</h1>
      </div>
      <div className="categorias largo" role="group" aria-label="Categorias">
        {[{ slug: "", nome: "Tudo" }, ...(categorias.data ?? [])].map(({ slug, nome }) => (
          <button
            key={slug}
            className={`tom tom-${slug || "tudo"}`}
            aria-pressed={slug === (filtros.categoria ?? "")}
            onClick={() => mudar({ categoria: slug })}
          >
            {nome}
          </button>
        ))}
      </div>
      <div className="filtros">
        <form
          role="search"
          // Recria o campo quando a busca muda pelo botão voltar do navegador.
          key={filtros.busca}
          onSubmit={(evento) => {
            evento.preventDefault();
            mudar({ busca: String(new FormData(evento.currentTarget).get("busca")).trim() });
          }}
        >
          <label>
            Buscar
            <input
              ref={busca}
              type="search"
              name="busca"
              maxLength={80}
              defaultValue={filtros.busca}
            />
          </label>
          <button>Buscar</button>
        </form>
        <label>
          Ordenar por
          <select
            value={filtros.ordem}
            onChange={(evento) => mudar({ ordem: evento.target.value as Ordem })}
          >
            {Object.entries(ORDENS).map(([valor, nome]) => (
              <option key={valor} value={valor}>
                {nome}
              </option>
            ))}
          </select>
        </label>
        {produtos.data && (
          <p role="status">
            {produtos.data.total === 0
              ? "Nenhum produto encontrado. Tente outra busca ou categoria."
              : `${produtos.data.total} ${produtos.data.total === 1 ? "produto" : "produtos"}`}
          </p>
        )}
      </div>

      <Aviso consulta={produtos} />
      {produtos.data && (
        <>
          <ListaDeProdutos produtos={produtos.data.itens} />
          <Paginas
            pagina={filtros.pagina ?? 1}
            paginas={produtos.data.paginas}
            mudar={(pagina) => mudar({ pagina })}
          />
        </>
      )}
    </>
  );
}
