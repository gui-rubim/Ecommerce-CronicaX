import { Link } from "react-router";

export function NaoEncontrada() {
  return (
    <>
      <title>Página não encontrada | Almox</title>
      <h1>Página não encontrada</h1>
      <Link to="/produtos">Ver produtos</Link>
    </>
  );
}
