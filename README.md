# CrônicaX

E-commerce full stack com React e Laravel, com controle de estoque em tempo real.

**No ar: [cronicax.unaux.com](https://cronicax.unaux.com)**. Entre com um clique, como cliente ou como administrador.

[![Página inicial da CrônicaX](docs/loja.webp)](https://cronicax.unaux.com)

É um projeto de demonstração: os produtos e o estoque são fictícios, as fotos são ilustrativas e o pagamento é simulado.

## O problema

Resta 1 unidade e duas pessoas compram no mesmo instante. Se o sistema lê o estoque, confere e só depois grava, as duas leem "1" e as duas compram.

## A solução

Conferir e baixar o estoque em um único comando no banco:

```sql
UPDATE produtos
   SET quantidade = quantidade - 1
 WHERE id = 4 AND quantidade >= 1;
```

O MariaDB trava a linha durante o `UPDATE`. A segunda compra espera a primeira, confere de novo com o valor atualizado e é recusada: nenhuma linha muda.

| Situação | Resultado nos testes |
|---|---|
| Versão ingênua, 2 compradores para 1 unidade | vende 2 |
| Versão do projeto, 2 compradores para 1 unidade | vende 1 |
| Versão do projeto, 50 compradores para 10 unidades | 10 pedidos e 40 recusas |

Os testes estão em [`ConcorrenciaTest.php`](api/tests/Integracao/ConcorrenciaTest.php). Cada comprador é um processo com a própria conexão ao MariaDB.

O pedido reserva o estoque por 30 minutos, e o pagamento cobre os casos que costumam dar errado:

- **Resposta repetida do banco:** não muda nada, vale a primeira.
- **Pagamento aprovado depois do prazo:** reserva de novo ou, se o estoque acabou, estorna.
- **Clique duplo em comprar:** gera um pedido só.
- **Erro no meio da compra:** nada fica pela metade.

## Como rodar

Precisa só do Docker.

```bash
docker compose up --build
```

- Loja: http://localhost:8080
- Documentação da API: http://localhost:8080/api/docs

Na página inicial, entre com um clique como cliente ou como administrador. Os dados voltam ao estado inicial quando o ambiente sobe ou depois de uma hora sem visitas.

## Tecnologias

| Parte | Escolha |
|---|---|
| API | PHP 8.4, Laravel 13 |
| Banco | MariaDB 11.8 |
| Site | React, TypeScript, Vite, TanStack Query |
| Testes | PHPUnit, Vitest, Playwright |
| Qualidade | PHPStan, Pint, ESLint, TypeScript estrito |
| Ambiente | Docker Compose e GitHub Actions |

## Organização

```
api/
  openapi.json             contrato da API, conferido pelos testes
  routes/api.php           endereços
  app/Http/                entrada, validação e formato das respostas
  app/Servicos/            regras de estoque, pedido e pagamento
  database/migrations/     histórico do banco
  tests/
docs/                      documentação
publicacao/                envio para a hospedagem
frontend/
  src/logica/              dados e regras, sem visual
  src/telas/               o que aparece na tela
  e2e/                     testes no navegador
```

O site e a API ficam no mesmo endereço. A cada envio para a `main`, o GitHub Actions testa tudo e publica a loja.

## Documentação

- [Arquitetura](docs/arquitetura.md): as partes, o banco e o caminho de uma compra
- [Estoque e pagamento](docs/estoque-e-pagamento.md): como a última unidade é vendida uma vez só, e os testes que provam
- [Decisões](docs/decisoes.md): o que foi escolhido, por quê e o que ficou de fora
- [Rodar e publicar](docs/rodar-e-publicar.md): configuração, testes e publicação
- [API](https://cronicax.unaux.com/api/docs): todos os endereços

## Testes

```bash
# API: estilo, tipos e testes
docker compose --profile testes build testes
docker compose run --rm testes vendor/bin/pint --test
docker compose run --rm testes vendor/bin/phpstan analyse --memory-limit=1G
docker compose run --rm testes
```

Com o ambiente no ar e o Node 24 instalado:

```bash
# Site
cd frontend
npm ci
npm test
npx playwright install chromium
npm run e2e
```
