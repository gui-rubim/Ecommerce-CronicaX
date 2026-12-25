import { Link } from "react-router";

type Props = { titulo: string; texto?: string; foto: string; tom: string };

/** Tela sem conteúdo, sempre com um caminho de volta para os produtos. */
export function Vazio({ titulo, texto, foto, tom }: Props) {
  return (
    <section className={`vazio largo tom tom-${tom}`}>
      <title>{`${titulo} | CrônicaX`}</title>
      <h1>{titulo}</h1>
      {texto && <p>{texto}</p>}
      <Link className="botao" to="/produtos">
        Ver produtos
      </Link>
      <img src={`/produtos/${foto}.webp`} alt="" />
    </section>
  );
}
