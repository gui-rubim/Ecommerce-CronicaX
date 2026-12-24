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
          <NavLink to="/carrinho">Carrinho ({unidades})</NavLink>
          {conta.data && <NavLink to="/pedidos">Meus pedidos</NavLink>}
          {conta.data?.papel === "admin" && <NavLink to="/painel">Painel</NavLink>}
          {conta.data === null && <NavLink to="/entrar">Entrar</NavLink>}
        </nav>
        {conta.data && (
          <span>
            Olá, {conta.data.nome}{" "}
            <button
              disabled={sair.isPending}
              onClick={() => sair.mutate(undefined, { onSuccess: () => navegar("/") })}
            >
              Sair
            </button>
          </span>
        )}
      </header>
      {acordando && (
        <p role="status" className="acordando">
          A loja estava sem visitas e está acordando. Isso leva cerca de 1 minuto.
        </p>
      )}
      <main>
        <Outlet />
      </main>
      <footer>Loja de demonstração. Nenhuma venda é real. Use dados fictícios.</footer>
    </>
  );
}
