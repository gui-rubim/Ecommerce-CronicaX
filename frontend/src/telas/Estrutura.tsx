import { Link, NavLink, Outlet } from "react-router";

import { NOME_DA_LOJA } from "../logica/loja";

export function Estrutura() {
  return (
    <>
      <header className="topo">
        <Link to="/" className="marca">
          {NOME_DA_LOJA}
        </Link>
        <nav aria-label="Principal">
          <NavLink to="/produtos">Produtos</NavLink>
        </nav>
      </header>
      <main>
        <Outlet />
      </main>
      <footer>Loja de demonstração. Nenhuma venda é real.</footer>
    </>
  );
}
