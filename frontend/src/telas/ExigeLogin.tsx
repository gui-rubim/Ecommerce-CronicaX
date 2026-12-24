import { Navigate, Outlet, useLocation } from "react-router";

import { useConta } from "../logica/conta";
import { Aviso } from "./Aviso";

export function ExigeLogin() {
  const conta = useConta();
  const { pathname, search } = useLocation();

  if (conta.data) return <Outlet />;
  if (conta.data === null) {
    return <Navigate to={`/entrar?voltar=${encodeURIComponent(pathname + search)}`} replace />;
  }
  return <Aviso consulta={conta} />;
}
