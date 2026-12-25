import { quaseAcabando, useProdutos, VITRINE, type Produto } from "../logica/catalogo";
import { useConta } from "../logica/conta";
import { useDemonstracaoAtiva } from "../logica/demonstracao";
import { formatarPreco } from "../logica/dinheiro";
import { BotoesDeDemonstracao } from "./Demonstracao";
import { FotoDoProduto } from "./FotoDoProduto";
import { Link } from "./Link";

type Painel = { slug: string; nome: string; foto: string; peso: number };

// Fixos na tela para a abertura aparecer inteira mesmo antes de a API responder.
const COLUNAS: { peso: number; paineis: Painel[] }[] = [
  {
    peso: 1.3,
    paineis: [
      { slug: "notebooks", nome: "Notebooks", foto: "nb-mbp14", peso: 1.05 },
      { slug: "monitores", nome: "Monitores", foto: "mn-27qhd", peso: 1.3 },
    ],
  },
  {
    peso: 0.8,
    paineis: [
      { slug: "audio", nome: "Áudio", foto: "au-head", peso: 1.7 },
      { slug: "smartphones", nome: "Celulares", foto: "sp-ip128", peso: 1.05 },
    ],
  },
];
const ACESSORIOS: Painel = { slug: "acessorios", nome: "Acessórios", foto: "ac-tecl", peso: 1 };

export function Inicio() {
  const produtos = useProdutos(VITRINE).data?.itens ?? [];
  const acabando = quaseAcabando(produtos);

  return (
    <>
      <title>CrônicaX</title>
      <div className="mosaico largo">
        <div className="coluna" style={{ "--peso": 1.42 }}>
          <Abertura />
          <PainelDaCategoria painel={ACESSORIOS} produtos={produtos} />
        </div>
        {COLUNAS.map(({ peso, paineis }) => (
          <div key={peso} className="coluna" style={{ "--peso": peso }}>
            {paineis.map((painel) => (
              <PainelDaCategoria key={painel.slug} painel={painel} produtos={produtos} />
            ))}
          </div>
        ))}
      </div>
      {acabando.length > 0 && (
        <section className="acabando">
          <h2>Quase acabando</h2>
          <ul>
            {acabando.map((produto) => (
              <li key={produto.id} className="tom">
                <strong>
                  {produto.quantidade === 1 ? "Última unidade" : `Restam ${produto.quantidade}`}
                </strong>
                <FotoDoProduto produto={produto} />
                <Link className="cobre" to={`/produtos/${produto.slug}`}>
                  {produto.nome}
                </Link>
                <span>{formatarPreco(produto.preco_centavos)}</span>
              </li>
            ))}
          </ul>
        </section>
      )}
    </>
  );
}

function Abertura() {
  const conta = useConta();
  const demonstracao = useDemonstracaoAtiva();
  const carregando = conta.data === undefined || demonstracao === undefined;

  return (
    <section className="painel abertura" style={{ "--peso": 1.75 }}>
      <h1>Monte o escritório</h1>
      <p>Do notebook ao teclado. Teste a loja sem cadastro, nenhuma venda é real.</p>
      <div className="entrada">
        {!carregando &&
          (conta.data === null && demonstracao ? (
            <BotoesDeDemonstracao />
          ) : (
            <Link className="botao" to="/produtos">
              Ver produtos
            </Link>
          ))}
      </div>
    </section>
  );
}

function PainelDaCategoria({ painel, produtos }: { painel: Painel; produtos: Produto[] }) {
  const { slug, nome, foto, peso } = painel;

  return (
    <section className={`painel categoria tom tom-${slug}`} style={{ "--peso": peso }}>
      <h2>
        <Link className="cobre" to={`/produtos?categoria=${slug}`}>
          {nome}
        </Link>
      </h2>
      <img src={`/fotos/${foto}.webp`} alt="" />
      <ul>
        {produtos
          .filter(({ categoria }) => categoria.slug === slug)
          .slice(0, 4)
          .map((produto) => (
            <li key={produto.id}>
              <Link to={`/produtos/${produto.slug}`}>
                {produto.nome} <span>{formatarPreco(produto.preco_centavos)}</span>
              </Link>
            </li>
          ))}
      </ul>
    </section>
  );
}
