# Rodar e publicar

## Rodar

Precisa só do Docker.

```bash
docker compose up --build
```

A loja abre em http://localhost:8080 e a documentação da API em http://localhost:8080/api/docs.

> O ambiente local usa o modo de demonstração: **pedidos, produtos e clientes são apagados** e recriados sempre que ele sobe ou depois de uma hora sem visitas.

Para parar, `docker compose down`. Com `-v`, o banco também é apagado.

### Configuração

Tudo tem valor padrão. Para mudar, copie `.env.example` para `.env`.

| Variável | Padrão | Para quê |
|---|---|---|
| `PORTA` | `8080` | Porta da loja no computador |
| `DB_PASSWORD` | `cronicax` | Senha do banco local. O banco guarda a senha da primeira vez que sobe |

A API lê ainda estas variáveis, definidas no `compose.yaml` e, na hospedagem, pelo script de publicação:

| Variável | Padrão | Para quê |
|---|---|---|
| `MODO_DEMONSTRACAO` | `false` | Entrada sem senha e dados que se restauram. **Apaga dados**, nunca ligue em uma loja real |
| `COOKIE_SEGURO` | `true` | Só envia a sessão por HTTPS. Fica desligado no ambiente local |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` | | Conexão com o banco |

### Criar um administrador

```bash
docker compose exec loja php sistema/artisan loja:criar-admin
```

O comando pede nome, e-mail e senha. Essa conta não é apagada quando a demonstração se restaura.

## Desenvolver o site

Com o ambiente no ar e o Node 24 instalado:

```bash
cd frontend
npm ci
npm run dev
```

O Vite mostra o endereço, atualiza a tela a cada mudança e repassa `/api` para o Docker.

Se a API mudar, ajuste o `api/openapi.json` e gere os tipos de novo com `npm run tipos`.

## Testar

A API é testada em um banco separado, que fica na memória e some no fim:

```bash
docker compose --profile testes build testes
docker compose run --rm testes vendor/bin/pint --test
docker compose run --rm testes vendor/bin/phpstan analyse --memory-limit=1G
docker compose run --rm testes
```

Só os de concorrência:

```bash
docker compose run --rm testes vendor/bin/phpunit --filter ConcorrenciaTest
```

Os testes apagam dados. Por segurança, só rodam em um banco com nome terminado em `_teste`.

O site tem testes de lógica e testes no navegador. Os do navegador usam a loja em http://localhost:8080:

```bash
cd frontend
npm run lint
npm test
npx playwright install chromium
npm run e2e
```

Os testes no navegador cobrem a compra completa, o painel, a acessibilidade e o celular.

## Publicar

A cada envio para a `main`, o [GitHub Actions](../.github/workflows/ci.yml) testa a API, o site e a compra no navegador. Se tudo passar, publica sozinho. Se algo falhar, a loja continua na versão anterior.

```mermaid
flowchart LR
    envio[Envio para a main] --> api[Testes da API]
    envio --> site[Testes do site]
    envio --> nav[Testes no navegador]
    api --> pub[Publicação]
    site --> pub
    nav --> pub
    pub --> ar[Loja no ar]
```

O [`publicar.mjs`](../publicacao/publicar.mjs) segue estes passos:

1. Monta um pacote com o site e a API e o envia por FTP criptografado para uma pasta temporária e trancada.
2. Extrai o pacote no servidor, em partes.
3. Roda as migrations. Se falharem, para aqui e o site antigo continua no ar.
4. Troca os arquivos antigos pelos novos e apaga a pasta temporária.
5. Abre o site publicado e confere a página, a API, o catálogo e se o código e as senhas estão fechados.

Como as migrations rodam antes da troca, a versão antiga funciona por alguns segundos com o banco já atualizado. Uma mudança que quebre a versão antiga, como apagar uma coluna em uso, precisa ser dividida em duas publicações.

### Preparar a hospedagem

Só na primeira vez:

1. Crie o site e um banco chamado `cronicax` no painel da hospedagem.
2. No GitHub, em *Settings > Secrets and variables > Actions*, crie `HOSPEDAGEM_USUARIO` e `HOSPEDAGEM_SENHA` com os dados de FTP, que são os mesmos do banco.
3. Para publicar em outro endereço, mude `SITE`, `FTP` e `DB_HOST` no `publicar.mjs`.

### Publicar sem o GitHub

Precisa do Node 24, do `curl` e do `zip`:

```bash
(cd frontend && npm ci && npx playwright install chromium)
docker compose build loja
docker create --name pacote cronicax-loja
docker cp pacote:/var/www/html ./pacote
docker rm pacote
read -r HOSPEDAGEM_USUARIO
read -rs HOSPEDAGEM_SENHA
export HOSPEDAGEM_USUARIO HOSPEDAGEM_SENHA
node publicacao/publicar.mjs pacote
rm -rf pacote
```

O `read` espera você digitar o usuário e depois a senha, que não aparece na tela nem fica no histórico do terminal.

### Quando a publicação falha

O motivo aparece no resumo da execução, no GitHub.

| Mensagem | O que fazer |
|---|---|
| `530 Login authentication failed` | O usuário ou a senha dos segredos está errado. Grave os dois de novo |
| `O pacote passou do limite de 10 MB` | A hospedagem não aceita arquivos maiores. Tire dependências que não são usadas |
| `A mudança no banco falhou` | O site antigo continua no ar. A saída da migration está no log da execução |
| `Publicado com problema` | A versão nova está no ar, mas algo não passou na conferência. A mensagem diz o quê |
