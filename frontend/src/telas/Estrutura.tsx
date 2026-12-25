import { Link, NavLink, Outlet, useNavigate } from "react-router";

import { useItensDoCarrinho } from "../logica/carrinho";
import { useConta, useSair } from "../logica/conta";
import { NOME_DA_LOJA, useLojaAcordando } from "../logica/loja";

export function Estrutura() {
  const conta = useConta();
  const sair = useSair();
  const navegar = useNavigate();
  const acordando = useLojaAcordando();
  const unidades = useItensDoCarrinho().reduce((soma, item) => soma + item.quantidade, 0);

  return (
    <>
      <header className="topo">
        <Link to="/" className="marca">
          {NOME_DA_LOJA}
        </Link>
        <nav aria-label="Principal">
          <NavLink to="/produtos">Produtos</NavLink>
          {conta.data && <NavLink to="/pedidos">Meus pedidos</NavLink>}
          {conta.data?.papel === "admin" && <NavLink to="/painel">Painel</NavLink>}
          <span className="espaco" />
          <Link to="/produtos" state={{ buscar: true }}>
            Buscar
          </Link>
          {conta.data === null && <NavLink to="/entrar">Entrar</NavLink>}
          {conta.data && (
            <>
              <span className="ola">Olá, {conta.data.nome}</span>
              <button
                className="texto"
                disabled={sair.isPending}
                onClick={() => sair.mutate(undefined, { onSuccess: () => navegar("/") })}
              >
                Sair
              </button>
            </>
          )}
        </nav>
        <NavLink to="/carrinho">Carrinho ({unidades})</NavLink>
      </header>
      {acordando && (
        <p role="status" className="acordando">
          A loja estava sem visitas e está acordando. Isso leva cerca de 1 minuto.
        </p>
      )}
      <main>
        <Outlet />
      </main>
      <footer>
        <span className="marca">{NOME_DA_LOJA}</span>
        <p>Loja de demonstração. Nenhuma venda é real. Use dados fictícios.</p>
      </footer>
    </>
  );
}
