# Ordens de serviço

[![CI](https://github.com/0lucasf/ordens-servico/actions/workflows/ci.yml/badge.svg)](https://github.com/0lucasf/ordens-servico/actions/workflows/ci.yml)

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


## Telas

Capturas reais do sistema rodando localmente, com os dados fictícios de exemplo do `database.sql`:

![Painel com ordens por etapa, atrasadas e paradas](docs/screenshots/painel.png)
![Lista de ordens com status e previsão](docs/screenshots/ordens.png)

## O que ele faz

- Fluxo com regra: recebida → em análise → aguardando aprovação →
  em reparo → pronta → entregue. Não pula etapa, e cancelar exige motivo
  (cliente não aprovou, sem conserto...) — nada some da lista sem explicação
- Orçamento obrigatório antes de pedir aprovação; valor final pode ser
  ajustado na retirada (desconto, peça mais barata que o previsto)
- Previsão de entrega com alerta de atrasada no painel e na lista
- Alerta de ordem parada com prazo por etapa: recebida 1 dia, em
  análise 2, aguardando aprovação 5, em reparo 3 e pronta 7 — quem
  espera o cliente pode esperar mais do que um reparo travado. O tempo
  conta desde a última troca registrada no histórico (não desde a
  entrada do aparelho), com seção no painel, coluna na lista e filtro
  "só paradas". Os prazos ficam em `DIAS_PARADA_POR_STATUS`, em
  `src/Ordens.php`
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

## Modelagem do banco

![Diagrama entidade-relacionamento das ordens de serviço: cada registro de histórico pertence a exatamente uma ordem e uma ordem pode ter zero ou muitos registros; o campo usuario do histórico é texto livre que pode ser NULL, não é chave estrangeira; usuarios é tabela isolada, só de login.](docs/diagrams/modelo-de-dados.svg)

[Ampliar diagrama](docs/diagrams/modelo-de-dados.svg)

Leitura do diagrama: a cardinalidade foi conferida no `database.sql` — FK marcada `NULL` é opcional (0..1) e campo sem marca é `NOT NULL`. O quadro inferior separa o que o **banco** garante (FK, `CHECK`, trigger, `ENUM`) do que a **aplicação** garante (regra no PHP). Fonte editável (Mermaid): [docs/diagrams/modelo-de-dados.mmd](docs/diagrams/modelo-de-dados.mmd).

## Regras de negócio e exemplo

- **Fluxo sem pular etapa**: recebida → em análise → aguardando
  aprovação → em reparo → pronta → entregue. Cancelar exige motivo e a
  ordem não some da lista.
- **Orçamento antes da aprovação**: não pede aprovação do cliente sem
  valor; o valor final pode ser ajustado na retirada.
- **Atrasada × parada**: atrasada é previsão de entrega vencida; parada é
  tempo demais na mesma etapa, contando da última troca no histórico
  (não da entrada do aparelho), com prazo diferente por etapa —
  aguardando aprovação (5 dias) espera mais do que em reparo (3 dias),
  porque quem demora ali é o cliente, não a loja. As duas aparecem no
  painel e como filtro.
- **Garantia**: contada da entrega (`entregue_em + garantia_dias`); a
  ordem entregue mostra até quando vale. Exemplo: entregue em 10/12 com
  90 dias de garantia cobre até 10/03 do ano seguinte.
- Cada troca de status grava histórico com data, hora e usuário.

## Segurança e erros

- **Login com limite de tentativas:** 10 falhas em 15 minutos para o
  mesmo par conta + IP bloqueiam novas tentativas até a janela passar
  (HTTP 429 com `Retry-After`); acerto limpa o contador e o bloqueio
  não se estende sozinho. O contador fica num arquivo no diretório
  temporário do servidor — em hospedagem com vários servidores, o
  limite vale por servidor.
- **Headers de segurança** em todas as páginas: CSP (`script-src`
  só do próprio site), `X-Content-Type-Options`, `X-Frame-Options`,
  `Referrer-Policy`, `Permissions-Policy` e HSTS quando a requisição
  já é HTTPS (o cookie de sessão também ganha `Secure` em HTTPS).
- **Credencial de demonstração só em localhost:** a conta de exemplo
  do `database.sql` e a senha de banco padrão (vazia ou `masterkey`)
  são recusadas fora de localhost. Para publicar, troque a senha do
  usuário no banco e a do banco no `config.php`; para uma demonstração
  pública consciente, declare `'permitir_credencial_demo' => true`
  no `config.php`.

- Login com `password_verify` sobre hash bcrypt; a senha de exemplo do
  `database.sql` é pública de propósito (dado fictício de estudo) e
  **precisa ser trocada** antes de qualquer uso real.
- Sessão com cookie `httponly`/`samesite=Lax`, regeneração do ID no login
  e token CSRF nos formulários que gravam dados.
- Consultas com prepared statements do PDO e saída escapada com
  `htmlspecialchars` (sem brecha de XSS pelos campos de texto).
- O `config.php` fica fora do Git pelo `.gitignore`. Para uso real, crie
  um usuário MySQL/MariaDB próprio, só com acesso a este banco, em vez de
  usar o `root` — em instalações Debian/Ubuntu o `root` do MariaDB usa
  autenticação pelo socket do sistema e a conexão do PHP com
  `root`/senha vazia é recusada (`Access denied for user 'root'@'localhost'`).
- Validação é feita no servidor; quando uma regra recusa a operação, a
  tela mostra o motivo e mantém o que foi digitado.

## Backup e atualização de um banco existente

O `database.sql` cria tabelas com `IF NOT EXISTS` e os exemplos só entram
se ainda não existirem, então importar de novo não duplica os dados de
exemplo — mas ele **não é ferramenta de migração**: mudança de estrutura
num banco com dados reais deve ser um script de `ALTER TABLE` separado,
testado antes numa cópia.

Backup e restauração com as ferramentas oficiais:

```bash
# usuário numa variável de ambiente temporária; a senha o próprio
# cliente pede no prompt (-p sem valor), sem eco e sem ir para o histórico
read -r -p 'Usuário do MySQL: ' DB_USER
export DB_USER
mysqldump -u "$DB_USER" -p ordens_servico > backup-AAAA-MM-DD.sql
mysql -u "$DB_USER" -p ordens_servico < backup-AAAA-MM-DD.sql   # restaura por cima: confira o banco alvo antes
unset DB_USER
```

Antes de qualquer atualização de estrutura: backup, teste do script numa
cópia restaurada, e só então aplicação no banco em uso.

## Testes

Suíte de integração em `tests/integracao.php` (17 casos), rodada no CI
contra um **MariaDB 10.11 real**: o workflow importa o `database.sql`
duas vezes (reimportar não duplica os exemplos), roda os testes
(funcional, permissões/login de exemplo, precisão monetária,
transação/rollback e concorrência com dois processos disputando o
mesmo registro) e faz backup com `mysqldump` restaurando num banco
novo e comparando as contagens. Também confere a sintaxe PHP
(`php -l`) em PHP 8.2 e 8.3.

Para rodar local, com um banco descartável criado pelo `database.sql`:

```bash
TEST_DSN='mysql:host=127.0.0.1;dbname=ordens_servico;charset=utf8mb4' \
TEST_USER=root TEST_PASS=... php tests/integracao.php
```

Os testes usam dados fictícios com prefixo `TESTE-` e apagam tudo no
fim. Roteiro manual rápido, com os exemplos recém-importados:

1. Entrar com o usuário de exemplo: ordens em cada etapa e atrasadas.
2. Tentar pular uma etapa do fluxo: recusado.
3. Avançar uma ordem com orçamento e conferir o histórico com usuário.
4. Abrir a ordem entregue do exemplo e conferir a garantia.

O alerta de parada por etapa tem suíte própria em
`tests/parada_por_etapa.php` (34 casos, unidade + integração), também
rodada no CI contra o MariaDB.

Há ainda a suíte de segurança de login em `tests/seguranca.php`
(19 casos, sem banco): limite de tentativas por conta + IP,
credencial de demonstração só em localhost e senha de banco
padrão recusada fora de localhost e página genérica de erro interno sem vazar detalhe. Ela roda no CI em PHP 8.2 e
8.3 (`php tests/seguranca.php` para rodar local). Somando as
suítes, o projeto tem 70 casos de teste.

## Licença e autoria

Feito por Lucas França como projeto de estudo/portfólio. Licença MIT —
veja o arquivo [LICENSE](LICENSE).
