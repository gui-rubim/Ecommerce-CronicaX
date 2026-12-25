import {
  Link as LinkDoRoteador,
  NavLink as NavLinkDoRoteador,
  type LinkProps,
  type NavLinkProps,
} from "react-router";

/** Os links da loja. Trocam de tela com a transição definida no fim de `estilo.css`. */
export function Link(props: LinkProps) {
  return <LinkDoRoteador viewTransition {...props} />;
}

export function NavLink(props: NavLinkProps) {
  return <NavLinkDoRoteador viewTransition {...props} />;
}
