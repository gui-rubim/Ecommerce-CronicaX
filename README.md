# CrônicaX

Loja online com controle de estoque que não vende o que não tem.

É um projeto de demonstração: os produtos e o estoque são fictícios, as fotos são ilustrativas e o pagamento é simulado.

## O problema

Resta 1 unidade e duas pessoas compram no mesmo instante. Se o sistema lê o estoque, confere e só depois grava, as duas leem "1" e as duas compram.

## A solução

Conferir e baixar o estoque em um único comando no banco:

```sql
UPDATE produtos
   SET quantidade = quantidade - 1
 WHERE id = 4 AND quantidade - 1 >= 0
RETURNING quantidade;
```

O PostgreSQL trava a linha durante o `UPDATE`. A segunda compra espera a primeira, confere de novo com o valor atualizado e é recusada.

| Situação | Resultado nos testes |
|---|---|
| Versão ingênua, 2 compradores para 1 unidade | vende 2 |
| Versão do projeto, 2 compradores para 1 unidade | vende 1 |
| Versão do projeto, 50 compradores para 10 unidades | 10 pedidos e 40 recusas |

Os testes estão em [`test_concorrencia.py`](backend/tests/integracao/test_concorrencia.py) e usam conexões reais com o PostgreSQL.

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

Na página inicial, entre com um clique como cliente ou como administrador. Os dados voltam ao estado inicial sempre que a API sobe.

## Tecnologias

| Parte | Escolha |
|---|---|
| API | Python 3.12, FastAPI, SQLAlchemy, Alembic |
| Banco | PostgreSQL 17 |
| Site | React, TypeScript, Vite, TanStack Query |
| Testes | pytest, Vitest, Playwright |
| Ambiente | Docker Compose e GitHub Actions |

## Organização

```
backend/
  src/estoque/rotas/       endereços da API
  src/estoque/servicos/    regras de estoque, pedido e pagamento
  migrations/              histórico do banco
  tests/
frontend/
  src/logica/              dados e regras, sem visual
  src/telas/               o que aparece na tela
  e2e/                     testes no navegador
```

## Testes

Com o ambiente no ar, [uv](https://docs.astral.sh/uv/) e Node 24 instalados:

```bash
# API
cd backend
uv run pytest

# Site, a partir da raiz
cd frontend
npm ci
npm test
npx playwright install chromium
npm run e2e
```
