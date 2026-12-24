import {
  ORDENS,
  useCategorias,
  useFiltrosDoCatalogo,
  useProdutos,
  type Ordem,
} from "../logica/catalogo";
import { Aviso } from "./Aviso";
import { ListaDeProdutos } from "./ListaDeProdutos";

export function Catalogo() {
  const { filtros, mudar } = useFiltrosDoCatalogo();
  const categorias = useCategorias();
  const produtos = useProdutos(filtros);
  const pagina = filtros.pagina ?? 1;

  return (
    <>
      <title>Produtos | Almox</title>
      <h1>Produtos</h1>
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
            <input type="search" name="busca" maxLength={80} defaultValue={filtros.busca} />
          </label>
          <button>Buscar</button>
        </form>
        <label>
          Categoria
          <select
            value={filtros.categoria ?? ""}
            onChange={(evento) => mudar({ categoria: evento.target.value })}
          >
            <option value="">Todas</option>
            {categorias.data?.map((categoria) => (
              <option key={categoria.slug} value={categoria.slug}>
                {categoria.nome}
              </option>
            ))}
          </select>
        </label>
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
      </div>

      <Aviso consulta={produtos} />
      {produtos.data && (
        <>
          <p role="status">
            {produtos.data.total === 0
              ? "Nenhum produto encontrado. Tente outra busca ou categoria."
              : `${produtos.data.total} produto(s)`}
          </p>
          <ListaDeProdutos produtos={produtos.data.itens} />
          {produtos.data.paginas > 1 && (
            <nav aria-label="Páginas" className="paginas">
              <button disabled={pagina <= 1} onClick={() => mudar({ pagina: pagina - 1 })}>
                Anterior
              </button>
              <span>
                Página {pagina} de {produtos.data.paginas}
              </span>
              <button
                disabled={pagina >= produtos.data.paginas}
                onClick={() => mudar({ pagina: pagina + 1 })}
              >
                Próxima
              </button>
            </nav>
          )}
        </>
      )}
    </>
  );
}
