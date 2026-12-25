# Arquitetura

A CrônicaX tem três partes: um site em React, uma API em Laravel e um banco MariaDB. O site e a API ficam no mesmo endereço, servidos pelo mesmo servidor web.

```mermaid
flowchart LR
    pessoa([Navegador]) --> web[Servidor web]
    web -->|"/"| site[Site em React<br>arquivos prontos]
    web -->|"/api"| api[API em Laravel]
    api --> banco[(MariaDB)]
```

Ficar no mesmo endereço simplifica a segurança: o cookie de sessão não precisa atravessar domínios, e a API pode recusar alterações vindas de qualquer outro site.

## Onde fica cada coisa

| Pasta | Conteúdo |
|---|---|
| [`api/routes/api.php`](../api/routes/api.php) | Todos os endereços da API |
| [`api/app/Http`](../api/app/Http) | Validação da entrada, permissões e formato das respostas |
| [`api/app/Servicos`](../api/app/Servicos) | As regras da loja: estoque, pedidos, pagamentos, contas |
| [`api/database/migrations`](../api/database/migrations) | Criação das tabelas |
| [`api/openapi.json`](../api/openapi.json) | Contrato da API |
| [`frontend/src/logica`](../frontend/src/logica) | Chamadas à API, carrinho e sessão, sem nada visual |
| [`frontend/src/telas`](../frontend/src/telas) | O que aparece na tela |
| [`publicacao`](../publicacao) | Envio para a hospedagem |

Duas separações orientam o código:

- **Na API, a regra não conhece HTTP.** Os controllers traduzem a requisição e chamam um serviço. Por isso os testes de concorrência chamam as mesmas funções que a API usa.
- **No site, a lógica não conhece as telas.** O ESLint recusa um arquivo de `logica/` que importe algo de `telas/`. Foi o que permitiu trocar o visual inteiro sem mexer nas regras.

## O caminho de uma compra

```mermaid
sequenceDiagram
    actor Cliente
    participant Site
    participant API
    participant Banco as MariaDB

    Cliente->>Site: Reservar e ir para o pagamento
    Site->>API: POST /api/pedidos (chave, itens, endereço)
    API->>Banco: abre a transação e trava o usuário
    loop cada produto, em ordem de id
        API->>Banco: UPDATE ... WHERE quantidade >= pedida
    end
    API->>Banco: grava pedido, itens e movimentações
    API->>Banco: confirma tudo
    API-->>Site: 201, reservado por 30 minutos
    Cliente->>Site: Pagar
    Site->>API: POST /api/pedidos/{id}/pagamentos
    API-->>Site: cobrança pendente
    Note over Site,API: O banco simulado responde
    Site->>API: POST .../pagamentos/{id}/resposta
    API->>Banco: trava o pedido, aprova e marca como pago
    API-->>Site: pedido pago
```

Se um produto não tiver estoque, a transação inteira é desfeita e a API responde 409. O carrinho do navegador guarda só o produto e a quantidade: preço, frete e total são sempre calculados no servidor.

Os detalhes da reserva e do pagamento estão em [Estoque e pagamento](estoque-e-pagamento.md).

## Banco de dados

```mermaid
erDiagram
    usuarios ||--o{ sessoes : abre
    usuarios ||--o{ pedidos : faz
    categorias ||--o{ produtos : agrupa
    produtos ||--o{ imagens_produto : tem
    pedidos ||--|{ itens_pedido : "contém"
    produtos ||--o{ itens_pedido : "aparece em"
    pedidos ||--o{ pagamentos : recebe
    produtos ||--o{ movimentacoes_estoque : registra
    pedidos |o--o{ movimentacoes_estoque : causa

    produtos {
        string sku UK
        int preco_centavos
        int quantidade "nunca negativa"
        bool ativo
    }
    pedidos {
        uuid chave "única por usuário"
        enum status
        datetime reserva_expira_em
        bigint total_centavos
    }
    itens_pedido {
        int quantidade
        string nome "do momento da compra"
        int preco_centavos "do momento da compra"
    }
    pagamentos {
        enum status
        bigint valor_centavos
    }
    movimentacoes_estoque {
        enum tipo
        int variacao
        string motivo
    }
```

O diagrama mostra só as colunas mais importantes. Há ainda `falhas_de_login`, que limita tentativas de senha, e `demonstracao`, uma linha única com o horário da última visita.

Algumas regras valem para o banco todo:

- **Dinheiro é número inteiro, em centavos.** Não há arredondamento para dar errado.
- **Toda mudança de estoque deixa rastro.** A `quantidade` de um produto é sempre a soma das `variacao` em `movimentacoes_estoque`, e os testes conferem isso.
- **O pedido guarda nome e preço da hora da compra.** Mudar o produto depois não altera pedidos antigos.
- **Produto não é apagado, só desativado.**
- **Os limites existem também no banco.** Mesmo com um erro no código, o MariaDB recusa estoque negativo, total que não fecha e duas cobranças aprovadas para o mesmo pedido.

## Contrato entre a API e o site

O [`openapi.json`](../api/openapi.json) descreve cada endereço, o que ele recebe e o que devolve. Ele é usado em três lugares:

1. Os testes da API conferem as respostas contra ele.
2. Os tipos em TypeScript do site são gerados a partir dele.
3. A página [`/api/docs`](https://cronicax.unaux.com/api/docs) é montada com ele.

Se a API mudar e o contrato não, os testes falham. Se o contrato mudar e o site não, a CI ou a compilação falha.

## Segurança

| Risco | Proteção |
|---|---|
| Roubo de sessão por script | Cookie `HttpOnly`, `Secure` e `SameSite=Lax` |
| Vazamento do banco | Senhas em Argon2id; das sessões, só o hash do token |
| Outro site agindo em nome do cliente | Alterações com origem diferente são recusadas |
| Adivinhar senha | 5 erros bloqueiam o par e-mail e IP por 15 minutos |
| Descobrir quem tem conta pelo login | E-mail inexistente e senha errada têm a mesma mensagem e fazem o mesmo cálculo |
| Ver pedido de outra pessoa | Responde 404, igual a um pedido que não existe |
| Entrar no painel | Todas as rotas ficam em um grupo que exige administrador |

O modo de demonstração deixa qualquer pessoa entrar como administrador. Por isso esse administrador não vê o endereço dos pedidos nem pode usar imagens de outros sites. O modo vem desligado, e só o ambiente local e a loja publicada o ligam.
