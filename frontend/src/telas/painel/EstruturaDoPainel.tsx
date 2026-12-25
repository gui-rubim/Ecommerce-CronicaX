import { Outlet } from "react-router";

import { useConta } from "../../logica/conta";
import { NaoEncontrada } from "../NaoEncontrada";
import { NavLink } from "../Link";

/** Esconde as telas de quem não é administrador. Quem protege os dados é a API. */
export function EstruturaDoPainel() {
  const conta = useConta();
  if (conta.data?.papel !== "admin") return <NaoEncontrada />;

  return (
    <>
      <title>Painel | CrônicaX</title>
      <nav aria-label="Painel" className="abas largo">
        <NavLink to="/painel" end>
          Resumo
        </NavLink>
        <NavLink to="/painel/produtos">Produtos e estoque</NavLink>
        <NavLink to="/painel/pedidos">Pedidos</NavLink>
      </nav>
      <Outlet />
    </>
  );
}
