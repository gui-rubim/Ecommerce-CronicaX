# Estoque e pagamento

Este é o ponto central do projeto: vender só o que existe, mesmo com várias pessoas comprando ao mesmo tempo e com o pagamento chegando atrasado.

## O problema da última unidade

Resta 1 unidade. Ana e Bia compram no mesmo instante, e o código faz o que parece natural: lê o estoque, confere e grava.

| Momento | Ana | Bia | Estoque |
|---|---|---|---|
| 1 | lê 1 | | 1 |
| 2 | | lê 1 | 1 |
| 3 | tem estoque, grava 0 | | 0 |
| 4 | | tem estoque, grava 0 | 0 |

As duas compraram e o banco não acusou erro nenhum. O defeito quase nunca aparece testando sozinho, só quando a loja está cheia.

## A solução

A conferência e a baixa acontecem em um comando só:

```sql
UPDATE produtos
   SET quantidade = quantidade - 1
 WHERE id = 4 AND ativo = 1 AND quantidade >= 1;
```

O MariaDB trava a linha do produto enquanto a transação da Ana não termina. A Bia espera. Quando chega a vez dela, o banco avalia o `WHERE` com o valor já atualizado, não encontra estoque e altera zero linhas. O código vê o zero e recusa a compra.

Se a compra da Ana falhar no meio, a transação é desfeita, a unidade volta e a Bia consegue comprar.

No código, isso está em [`Estoque::alterarQuantidade`](../api/app/Servicos/Estoque.php).

## Criar o pedido

[`Pedidos::criar`](../api/app/Servicos/Pedidos.php) faz tudo em uma transação:

1. Trava o usuário. Os envios da mesma pessoa entram em fila.
2. Se já existe um pedido com a mesma chave, devolve esse pedido. O site gera a chave uma vez por tela de checkout, então um clique duplo ou uma nova tentativa depois de uma queda de rede não cria outro pedido.
3. Recusa se a pessoa já tem 3 pedidos sem pagar. Sem esse limite, uma conta prenderia o estoque inteiro de graça.
4. Baixa o estoque de cada produto.
5. Grava o pedido, os itens e as movimentações.

Qualquer erro desfaz tudo.

### Por que os produtos vão em ordem

Se uma compra trava o produto A e depois o B, e outra trava o B e depois o A, cada uma espera pela outra e nenhuma termina. É a trava cruzada, ou *deadlock*.

O pedido sempre percorre os produtos em ordem de id. Assim, quem chega depois espera no primeiro produto em comum, e a fila anda. A ordem geral das travas é sempre a mesma: usuário, pedido, produtos.

Mesmo com essa ordem o banco pode desfazer uma transação por causa de outra. Nesse caso o Laravel tenta de novo, até 3 vezes.

## A reserva

O pagamento demora e depende de outra empresa. Por isso o estoque sai da vitrine quando o pedido é criado, e volta se o pagamento não chegar em 30 minutos.

```mermaid
stateDiagram-v2
    state "aguardando pagamento" as aguardando
    [*] --> aguardando : estoque reservado
    aguardando --> pago : pagamento aprovado
    aguardando --> expirado : 30 minutos, estoque volta
    aguardando --> cancelado : estoque volta
    expirado --> pago : pagamento atrasado, se ainda há estoque
    pago --> enviado
    pago --> cancelado : pela loja, estoque volta e o valor é estornado
    enviado --> entregue
```

A hospedagem gratuita não tem tarefa agendada. Quem libera as reservas vencidas são as próprias visitas: antes de mostrar o catálogo, calcular o carrinho ou criar um pedido, a API devolve o que já venceu. Se duas visitas fizerem isso juntas, o `SKIP LOCKED` faz cada uma cuidar de pedidos diferentes.

Cancelar e expirar podem acontecer ao mesmo tempo. O status só muda se o pedido ainda estiver aguardando, e o estoque só volta para quem conseguiu mudar o status. Por isso ele volta uma vez só.

## O pagamento

O banco é simulado: a própria pessoa escolhe se ele aprova, recusa ou responde atrasado. Iniciar a cobrança e receber a resposta são passos separados, como em um provedor real, porque é nesse intervalo que os problemas aparecem.

| Situação | O que acontece |
|---|---|
| Aprovado no prazo | Pedido pago. O estoque já estava reservado |
| Recusado | O pedido continua reservado e dá para tentar de novo |
| A mesma resposta chega duas vezes | Nada muda, vale a primeira |
| Chega "recusado" depois de "aprovado" | Nada muda, vale a primeira |
| Aprovado depois de a reserva vencer, com estoque | Reserva de novo e marca como pago |
| Aprovado depois de a reserva vencer, sem estoque | Estorna. O pedido continua expirado |
| Aprovado depois de o cliente cancelar | Estorna. O pedido continua cancelado |

Todas as funções de [`Pagamentos`](../api/app/Servicos/Pagamentos.php) travam o pedido antes de olhar o pagamento, então duas respostas simultâneas são tratadas uma de cada vez. Além disso, um índice único no banco aceita no máximo uma cobrança pendente e uma aprovada por pedido.

## Como isso é testado

Os testes usam um MariaDB de verdade. Em [`ConcorrenciaTest.php`](../api/tests/Integracao/ConcorrenciaTest.php), cada comprador é um processo separado, com a própria conexão ao banco, e todos largam juntos.

| Teste | O que prova |
|---|---|
| Versão ingênua | O problema existe: 2 vendas com 1 unidade |
| Última unidade, pela API | Uma compra aceita (201) e outra recusada (409) |
| Segunda compra espera a primeira | A espera acontece mesmo: o teste pergunta ao banco se há alguém na fila |
| 50 compradores para 10 unidades | 10 pedidos, 40 recusas, estoque zero |
| Produtos em ordem trocada | 40 compras cruzadas sem trava |
| Clique duplo | 5 envios com a mesma chave, 1 pedido |
| Cancelar e expirar juntos | O estoque volta uma vez |
| Aprovar, recusar e vencer juntos | Pedido, pagamento e estoque terminam combinando |

Os casos de pagamento atrasado, repetido e estornado estão em [`PagamentosTest.php`](../api/tests/Integracao/PagamentosTest.php). Um erro forçado depois da baixa, em [`PedidosTest.php`](../api/tests/Integracao/PedidosTest.php), confirma que nada fica pela metade.

Para saber se os testes pegam o defeito, a compra foi trocada de propósito pela versão ingênua: 4 testes de concorrência falharam.

## Veja você mesmo

Na [loja publicada](https://cronicax.unaux.com):

1. Abra uma janela normal e uma anônima, e entre como cliente em cada uma.
2. Coloque o iPhone 128 GB, que tem 1 unidade, nos dois carrinhos.
3. Finalize nas duas. Só uma consegue.
4. Na que conseguiu, clique em *Pagar*, *Deixar a reserva vencer* e *Aprovar com atraso*. O estoque volta e é reservado de novo.

Se o iPhone estiver esgotado, alguém passou por aqui antes. Entre como administrador e dê entrada de uma unidade.
