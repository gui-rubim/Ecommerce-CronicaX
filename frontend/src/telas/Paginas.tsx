type Props = { pagina: number; paginas: number; mudar: (pagina: number) => void };

export function Paginas({ pagina, paginas, mudar }: Props) {
  if (paginas <= 1) return null;

  return (
    <nav aria-label="Páginas" className="paginas">
      <button className="contorno" disabled={pagina <= 1} onClick={() => mudar(pagina - 1)}>
        Anterior
      </button>
      <span>
        Página {pagina} de {paginas}
      </span>
      <button className="contorno" disabled={pagina >= paginas} onClick={() => mudar(pagina + 1)}>
        Próxima
      </button>
    </nav>
  );
}
