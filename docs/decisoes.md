# Decisões

O que foi escolhido, por quê e o que se perde com cada escolha.

## API em PHP, depois de uma versão em Python

A primeira versão da API era em Python com PostgreSQL. A hospedagem gratuita escolhida só roda PHP e MySQL ou MariaDB, então a API foi reescrita em Laravel.

A versão antiga serviu de gabarito. As mesmas 155 requisições foram enviadas às duas, e 152 respostas foram iguais. As outras 3 eram pedidos inválidos em que só mudava o campo apontado no erro. O site continuou o mesmo.

A troca também exigiu adaptar o banco:

- O MariaDB não tem índice único parcial. A regra de uma cobrança pendente e uma aprovada por pedido virou uma coluna calculada com índice único.
- A hospedagem deixa o modo estrito desligado e aceitaria dado inválido sem avisar. A conexão liga o modo estrito.

## Conferir e baixar em um `UPDATE` só

| Alternativa | Por que não |
|---|---|
| Ler com `SELECT ... FOR UPDATE` e depois gravar | Também funciona, mas são dois comandos, e esquecer a trava em um lugar traz o defeito de volta |
| Número de versão na linha | Quem perde a disputa precisa tentar de novo, mesmo havendo estoque |
| Fila de compras | Mais um serviço para manter, sem ganho neste tamanho |

**O que se perde:** compras do mesmo produto passam uma de cada vez. Para um produto muito disputado, com milhares de compras por segundo, seria preciso dividir o estoque ou usar uma fila.

## Isolamento `READ COMMITTED`

O padrão do MariaDB é `REPEATABLE READ`, em que uma transação enxerga uma foto de quando começou. Aqui cada comando precisa enxergar o que as outras compras já confirmaram. O `READ COMMITTED` faz isso e trava menos linhas.

## Reservar ao criar o pedido

Reservar no carrinho deixaria o estoque preso por quem só está olhando. Baixar só depois do pagamento permitiria cobrar por algo que acabou. Reservar ao criar o pedido, por tempo limitado, fica no meio.

**O que se perde:** por até 30 minutos, um produto pode parecer esgotado por causa de alguém que não vai pagar. O limite de 3 pedidos abertos por conta reduz esse efeito.

## Sessão no banco

Um token como JWT vale até vencer, mesmo depois de a pessoa sair, a não ser que se guarde uma lista de tokens cancelados. Com a sessão no banco, sair apaga a linha e o acesso acaba na hora.

**O que se perde:** uma consulta a mais em cada requisição que precisa de login.

## Pagamento simulado

Quem avalia o projeto consegue testar aprovação, recusa, atraso e estorno com um clique, sem conta nem cartão de teste. As regras difíceis são as mesmas de um provedor real.

**O que se perde:** não há integração com um provedor. Em uma loja de verdade, a resposta viria do servidor do provedor, com assinatura conferida, e nunca do navegador do cliente.

## Contrato escrito à mão e conferido

O `openapi.json` é editado à mão, e os testes comparam as respostas da API com ele. Gerar o arquivo a partir do código daria menos trabalho, mas uma mudança sem querer passaria direto para o contrato.

## Hospedagem gratuita e publicação em pacote

A hospedagem não custa nada, mas não tem terminal, tarefa agendada nem pasta fora da área pública. O FTP leva quase 2 segundos por arquivo, e o Laravel tem milhares. Cada limite pediu uma saída:

| Limite | Saída |
|---|---|
| FTP lento | Um pacote único, extraído no servidor em partes |
| Sem terminal | Um script temporário roda as migrations e depois se apaga |
| Verificação por JavaScript antes de cada acesso | Um navegador automático comanda a publicação |
| Tudo na área pública | O código da API fica em uma pasta trancada, e a publicação confere se ela está mesmo fechada |
| Sem tarefa agendada | As visitas liberam reservas vencidas e restauram a demonstração |

**O que se perde:** não há garantia de disponibilidade, e a primeira visita passa pela verificação da hospedagem.

## Site rápido em hospedagem lenta

Cada resposta da API leva cerca de meio segundo na hospedagem. Para a navegação não parar a cada clique:

- a tela inicial já traz a vitrine, e o site usa esses dados para abrir produto e categoria na hora, enquanto busca os atuais;
- as fontes baixam junto com a página, e a logo aparece até elas chegarem;
- fontes, código e fotos ficam guardados no navegador entre as visitas.

O estoque mostrado pode ficar alguns segundos desatualizado. Quem decide a compra é sempre o banco.

## O que ficou de fora

Vendas reais, cálculo de frete por endereço, nota fiscal, cupons, envio de e-mail e recuperação de senha. São necessários em uma loja de verdade, mas não ajudam a mostrar o problema que este projeto resolve.
