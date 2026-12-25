import { Outlet, ScrollRestoration, useNavigate } from "react-router";

import { useItensDoCarrinho } from "../logica/carrinho";
import { useConta, useSair } from "../logica/conta";
import { useLojaDemorando } from "../logica/loja";
import { Logo } from "./Logo";
import { Link, NavLink } from "./Link";

export function Estrutura() {
  const conta = useConta();
  const sair = useSair();
  const navegar = useNavigate();
  const demorando = useLojaDemorando();
  const unidades = useItensDoCarrinho().reduce((soma, item) => soma + item.quantidade, 0);

  return (
    <>
      <header className="topo">
        <Link to="/" className="marca">
          <Logo />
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
                onClick={() =>
                  sair.mutate(undefined, {
                    onSuccess: () => navegar("/", { viewTransition: true }),
                  })
                }
              >
                Sair
              </button>
            </>
          )}
        </nav>
        <NavLink to="/carrinho">Carrinho ({unidades})</NavLink>
      </header>
      {demorando && (
        <p role="status" className="demorando">
          A loja está demorando para responder. Estamos tentando de novo.
        </p>
      )}
      <main>
        <Outlet />
      </main>
      <footer>
        <Logo />
        <p>Loja de demonstração. Nenhuma venda é real. Use dados fictícios.</p>
        <p>
          Feito por Guilherme Rubim ·{" "}
          <a href="https://github.com/gui-rubim" target="_blank" rel="noopener">
            GitHub
          </a>
        </p>
      </footer>
      <ScrollRestoration />
    </>
  );
}
