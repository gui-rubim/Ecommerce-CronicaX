import { Link } from "react-router";

import { useProdutos } from "../logica/catalogo";
import { Aviso } from "./Aviso";
import { ListaDeProdutos } from "./ListaDeProdutos";

export function Inicio() {
  const destaques = useProdutos({ por_pagina: 4 });

  return (
    <>
      <title>Almox</title>
      <h1>Equipamentos para a sua empresa</h1>
      <p>Notebooks, celulares, monitores e áudio, com estoque de verdade.</p>
      <p>
        <Link to="/produtos">Ver todos os produtos</Link>
      </p>
      <h2>Destaques</h2>
      <Aviso consulta={destaques} />
      {destaques.data && <ListaDeProdutos produtos={destaques.data.itens} />}
    </>
  );
}
