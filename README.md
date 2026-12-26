# Ordens de serviço

Controle de ordens de serviço para assistência técnica ou oficina
pequena — celular, notebook, impressora, eletrodoméstico. É o caderno
de papelada da bancada virando sistema: o equipamento entra, o cliente
relata o defeito, você abre, diagnostica, passa o orçamento, ele aprova
(ou não), conserta, avisa que ficou pronto e entrega com garantia.

O que mais se perde no caderno é o meio do caminho: equipamento parado
esperando aprovação que ninguém cobrou, previsão que passou e o cliente
ligando para saber, e a dúvida de "esse aparelho ainda está na garantia?".
A tela inicial mostra justamente isso: quantas ordens em cada etapa,
quais estão atrasadas e quais estão prontas esperando retirada.

É um projeto de estudo/portfólio, em PHP puro com MySQL, sem framework.

## O que ele faz

- Fluxo com regra: recebida → em análise → aguardando aprovação →
  em reparo → pronta → entregue. Não pula etapa, e cancelar exige motivo
  (cliente não aprovou, sem conserto...) — nada some da lista sem explicação
- Orçamento obrigatório antes de pedir aprovação; valor final pode ser
  ajustado na retirada (desconto, peça mais barata que o previsto)
- Previsão de entrega com alerta de atrasada no painel e na lista
- Alerta de ordem parada: aberta há 2+ dias no mesmo status, contando
  desde a última troca registrada no histórico (não desde a entrada do
  aparelho), com seção no painel, coluna na lista e filtro "só paradas"
- Garantia calculada a partir da entrega: a ordem entregue mostra até
  quando vale e se ainda está na garantia
- Histórico completo de cada ordem: cada troca de status fica gravada
  com data, hora e o usuário que fez a troca — se o cliente reclamar
  da demora, dá para mostrar quanto tempo a ordem ficou em cada etapa
  e quem mexeu nela
- Busca por cliente, equipamento ou telefone; filtro por status e
  só atrasadas
- Login com `password_hash`, proteção CSRF, prepared statements e
  validação no servidor

## Como rodar

Precisa de PHP 8 e MySQL ou MariaDB (XAMPP serve).

1. Crie o banco e importe a estrutura com os exemplos:

   ```sql
   CREATE DATABASE ordens_servico CHARACTER SET utf8mb4;
   ```

   ```bash
   mysql -u root -p ordens_servico < database.sql
   ```

2. Copie `config.example.php` para `config.php` e ajuste usuário e senha
   do seu MySQL.

3. Suba o servidor embutido do PHP apontando para a pasta `public`:

   ```bash
   php -S localhost:8000 -t public
   ```

4. Abra http://localhost:8000 e entre com o usuário de teste:
   **dono@exemplo.com** / **os123456**

Os exemplos já vêm em cada etapa do fluxo (um recebido, um aguardando
aprovação, um em reparo, um pronto, um entregue na garantia e um
atrasado), com datas relativas ao dia da importação. Importar o
`database.sql` de novo não duplica nada.

## Estrutura

```
public/         páginas (a raiz do servidor aponta para cá)
src/Ordens.php  regras: fluxo de status, orçamento, garantia
src/conexao.php conexão PDO e funções de apoio
database.sql    tabelas + exemplos
```

## Limitações

- Um único usuário (o dono/técnico). Não tem cadastro de usuários nem
  página para o cliente acompanhar a ordem pelo celular.
- Não emite nota nem recibo impresso, e não controla estoque de peças.
- Não manda aviso automático no WhatsApp quando fica pronto — o telefone
  fica na ordem, mas o aviso ainda é manual.
- Testado com PHP 8.3 e MariaDB 10.11.
