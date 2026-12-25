const FONTES = ['900 1em "Anybody Variable"', '500 1em "Familjen Grotesk Variable"'];
const ESPERA_MAXIMA = 2_500;

/**
 * Tira a abertura do `index.html` quando as fontes chegam, para o texto não trocar de letra na
 * frente da pessoa. Com a rede ruim, a loja aparece mesmo sem elas.
 */
export async function fecharAbertura() {
  await Promise.race([
    // A letra escolhe o arquivo: sem ela, viriam também os de outros idiomas.
    Promise.allSettled(FONTES.map((fonte) => document.fonts.load(fonte, "a"))),
    new Promise((seguir) => setTimeout(seguir, ESPERA_MAXIMA)),
  ]);
  document.getElementById("abertura")?.classList.add("saindo");
}
