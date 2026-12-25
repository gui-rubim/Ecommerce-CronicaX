/**
 * Publica a loja na hospedagem: node publicacao/publicar.mjs <pasta com o site montado>
 *
 * O FTP leva quase 2 segundos por arquivo e a loja tem milhares. Por isso vai um pacote só, que é
 * extraído no servidor. Quem chama a extração é um navegador, porque a hospedagem só atende quem
 * passa por uma verificação em JavaScript.
 */
import { execFileSync, spawnSync } from "node:child_process";
import { createHash, randomBytes } from "node:crypto";
import { mkdtempSync, readFileSync, rmSync, statSync, writeFileSync } from "node:fs";
import { createRequire } from "node:module";
import { tmpdir } from "node:os";
import { join, resolve } from "node:path";

const { chromium } = createRequire(new URL("../frontend/package.json", import.meta.url))(
  "@playwright/test",
);

const SITE = "https://cronicax.unaux.com";
const FTP = "ftpupload.net";
const LIMITE_DA_HOSPEDAGEM = 10_000_000;
const OPCOES_DO_CURL = "-sv --ssl-reqd --ftp-create-dirs --retry 3 --max-time 180".split(" ");

const pasta = resolve(process.argv[2] ?? "");
// Ao colar um segredo é fácil levar junto uma quebra de linha.
const usuario = process.env.HOSPEDAGEM_USUARIO?.trim();
const senha = process.env.HOSPEDAGEM_SENHA?.trim();

// No GitHub, faz o motivo da falha aparecer no resumo, sem precisar abrir o log.
process.on("uncaughtException", (erro) => {
  console.error(erro);
  if (process.env.GITHUB_ACTIONS) console.log(`::error::${erro.message.split("\n")[0]}`);
  process.exit(1);
});

if (!usuario || !senha) throw new Error("Defina HOSPEDAGEM_USUARIO e HOSPEDAGEM_SENHA.");

const temporaria = mkdtempSync(join(tmpdir(), "publicar-"));
const envio = `envio-${randomBytes(12).toString("hex")}`;
const segredo = randomBytes(32).toString("hex");

const texto = (valor) => `"${valor.replace(/["\\$]/g, "\\$&")}"`;

/** O curl lê usuário e senha da entrada, para não aparecerem na lista de processos. */
function enviar(arquivo, nome) {
  const opcoes = [
    `user = ${texto(`${usuario}:${senha}`)}`,
    `upload-file = ${texto(arquivo)}`,
    `url = "ftp://${FTP}/htdocs/${envio}/${nome}"`,
  ];
  const { status, stderr } = spawnSync("curl", [...OPCOES_DO_CURL, "--config", "-"], {
    input: opcoes.join("\n"),
    encoding: "utf8",
  });
  if (status === 0) return;
  // O modo detalhado do curl mostra a senha enviada. Daqui só sai a última resposta do servidor.
  const resposta =
    stderr
      .match(/^< [45]\d\d .*$/gm)
      ?.at(-1)
      ?.slice(2) ?? "sem resposta";
  const formato = /^\w+_\d+$/.test(usuario) ? "" : " O usuário não tem o formato nome_123.";
  throw new Error(
    `Falha ao enviar ${nome} por FTP (curl ${status}): ${resposta.trim()}.${formato}`,
  );
}

function montarPacote() {
  writeFileSync(
    join(pasta, "sistema/.env"),
    [
      `APP_URL=${SITE}`,
      "DB_HOST=sql106.ezyro.com",
      `DB_DATABASE=${usuario}_cronicax`,
      `DB_USERNAME=${usuario}`,
      `DB_PASSWORD=${texto(senha)}`,
      "MODO_DEMONSTRACAO=true",
      "",
    ].join("\n"),
  );
  const pacote = join(temporaria, "pacote.zip");
  execFileSync("zip", ["-qr9", pacote, "."], { cwd: pasta });
  const tamanho = statSync(pacote).size;
  console.log(`Pacote: ${(tamanho / 1e6).toFixed(1)} MB`);
  if (tamanho > LIMITE_DA_HOSPEDAGEM)
    throw new Error("O pacote passou do limite de 10 MB por arquivo.");
  return pacote;
}

async function abrirSite(caminho) {
  const pagina = await navegador.newPage();
  await pagina.goto(SITE + caminho);
  // A verificação da hospedagem recarrega a página. Só depois disso as chamadas funcionam.
  await pagina.waitForFunction(() => document.cookie.includes("__test"), null, { timeout: 30_000 });
  await pagina.waitForLoadState("networkidle");
  return pagina;
}

async function publicar(pagina) {
  const chamar = async (passo, extra = {}) => {
    const { status, corpo } = await pagina.evaluate(
      async ([url, dados]) => {
        const resposta = await fetch(url, { method: "POST", body: new URLSearchParams(dados) });
        return { status: resposta.status, corpo: await resposta.text() };
      },
      [`/${envio}/extrair.php`, { segredo, passo, ...extra }],
    );
    if (status !== 200)
      throw new Error(`O passo "${passo}" respondeu ${status}: ${corpo.slice(0, 500)}`);
    return JSON.parse(corpo);
  };

  for (let de = 0, total = 1; de < total;) {
    ({ proximo: de, total } = await chamar("extrair", { de }));
    console.log(`Extraídos ${de} de ${total}`);
  }
  const { codigo, saida } = await chamar("migrar");
  console.log(saida.trim());
  if (codigo !== 0) throw new Error("A mudança no banco falhou. O site antigo continua no ar.");
  await chamar("trocar");
  while (!(await chamar("limpar")).terminou);
}

/** Olha o site publicado como um visitante olharia. */
async function conferir() {
  const pagina = await abrirSite("/");
  const publicado = await pagina.evaluate(async () => {
    const buscar = (url) => fetch(url, { cache: "no-store" });
    const status = (url) =>
      buscar(url).then(
        (r) => r.status,
        () => "recusado",
      );
    return {
      pagina: await (await buscar("/")).text(),
      saude: (await (await buscar("/api/saude")).json()).status,
      produtos: (await (await buscar("/api/produtos")).json()).total,
      codigo: await status("/sistema/composer.json"),
      senhas: await status("/sistema/.env"),
    };
  });
  const esperado = readFileSync(join(pasta, "index.html"), "utf8");
  const problemas = [
    publicado.pagina !== esperado && "a página publicada não é a desta versão",
    publicado.saude !== "ok" && "a API não alcança o banco",
    !publicado.produtos && "o catálogo está vazio",
    publicado.codigo !== 403 && `o código da API está exposto (${publicado.codigo})`,
    ![403, "recusado"].includes(publicado.senhas) && `o .env está exposto (${publicado.senhas})`,
  ].filter(Boolean);
  if (problemas.length) throw new Error(`Publicado com problema: ${problemas.join("; ")}`);
  console.log(`No ar em ${SITE}, com ${publicado.produtos} produtos.`);
}

const navegador = await chromium.launch();
try {
  const pacote = montarPacote();
  const extrator = join(temporaria, "extrair.php");
  const hash = createHash("sha256").update(segredo).digest("hex");
  writeFileSync(
    extrator,
    readFileSync(join(import.meta.dirname, "extrair.php"), "utf8").replace("@@HASH@@", hash),
  );
  // O pacote tem a senha do banco: a pasta é trancada antes de ele chegar.
  const tranca = join(temporaria, "htaccess");
  writeFileSync(tranca, "RewriteEngine On\nRewriteRule !^extrair\\.php$ - [F,L]\n");
  enviar(tranca, ".htaccess");
  enviar(extrator, "extrair.php");
  const pagina = await abrirSite(`/${envio}/extrair.php`);
  const teste = await pagina.evaluate(
    (url) => fetch(url).then((r) => r.status),
    `/${envio}/pacote.zip`,
  );
  if (teste !== 403) throw new Error(`A pasta de envio não ficou trancada (${teste}).`);
  enviar(pacote, "pacote.zip");
  await publicar(pagina);
  await conferir();
} finally {
  await navegador.close();
  rmSync(temporaria, { recursive: true, force: true });
  rmSync(join(pasta, "sistema/.env"), { force: true });
}
