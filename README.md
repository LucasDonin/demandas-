# Demandas

Sistema web para acompanhar as demandas da planilha "Sprint de Marketing". Ele lê a planilha do Google, transforma cada tarefa em uma demanda e deixa você registrar, em cada uma, status, prazo, progresso, anotações, comentários, checklist e histórico de alterações, no estilo do SigA.

A planilha continua sendo a fonte do planejamento semanal. O sistema é onde fica o acompanhamento, e nada do que você escreve nele é apagado quando a planilha muda.

![Painel](docs/tela-painel.png)

![Página da demanda](docs/tela-demanda.png)

_As telas usam dados de teste._

## Sumário

- [Como funciona, em resumo](#como-funciona-em-resumo)
- [Requisitos](#requisitos)
- [Instalação](#instalação)
- [Configuração](#configuração)
- [Login](#login)
- [Usando o sistema](#usando-o-sistema)
- [Importação da planilha](#importação-da-planilha)
- [Estrutura dos arquivos](#estrutura-dos-arquivos)
- [Backup](#backup)
- [Problemas comuns](#problemas-comuns)

## Como funciona, em resumo

1. A planilha tem uma aba por mês e, em cada aba, blocos "SPRINT SEMANAL" com uma linha por responsável e uma coluna por dia (segunda a sexta, mais "Recorrente").
2. O sistema baixa a planilha em `.xlsx` (pelo link ou por upload), lê cada célula e a cor de fundo dela.
3. Cada tarefa vira uma **demanda**, identificada por responsável + texto. Se a tarefa aparece em vários dias, é uma demanda só, com várias datas.
4. A cor da célula é comparada com a legenda MARCADORES da planilha para saber o marcador: Padrão, Não prevista, Prioridade I, Prioridade II, Postergado ou Outros.
5. Você acompanha tudo pelo navegador. Novas importações só atualizam datas e marcador; o resto é seu.

Tecnologia: PHP puro + SQLite. Não precisa de MySQL, Composer nem bibliotecas externas. O leitor de `.xlsx` é próprio (usa a extensão `zip` do PHP).

## Requisitos

- PHP 8.1 ou mais novo.
- Extensões `pdo_sqlite`, `zip`, `simplexml`, `mbstring` e `curl` (costumam vir ativas em hospedagens comuns).
- Permissão de escrita na pasta `data/`, onde fica o banco `data/demandas.sqlite`. O banco e as tabelas são criados sozinhos no primeiro acesso.

## Instalação

### Em uma hospedagem (Apache ou Nginx)

1. Copie a pasta do projeto para o servidor.
2. Defina a senha e o link da planilha (veja [Configuração](#configuração)).
3. Garanta que a pasta `data/` tem permissão de escrita pelo PHP.
4. Acesse o endereço pelo navegador e entre com a senha.

Em Apache, os arquivos `.htaccess` de `data/` e `lib/` já bloqueiam o acesso direto a essas pastas. Em Nginx, negue o acesso a `/data` e `/lib` na configuração do site.

### No próprio computador

    cd demandas-
    cp config.local.exemplo.php config.local.php   # e preencha a senha e o link
    php -S localhost:8080

Abra http://localhost:8080. Use esse modo só localmente: o servidor embutido do PHP não lê `.htaccess`, então não bloqueia a pasta `data/`.

## Configuração

As opções gerais ficam em `config.php`. Dados sensíveis (senha, token e link da planilha) **não** ficam no código nem no Git. Defina-os de um destes jeitos:

- **Arquivo local**: copie `config.local.exemplo.php` para `config.local.php` e preencha. Esse arquivo está no `.gitignore`. Qualquer chave de `config.php` pode ser sobrescrita nele.
- **Variáveis de ambiente**: útil em hospedagens como Render, Railway ou Docker.

| Opção em `config.php` | Variável de ambiente | Para que serve |
|---|---|---|
| `senha` | `DEMANDAS_SENHA` | Senha de login (obrigatória). |
| `planilha_url` | `DEMANDAS_PLANILHA_URL` | Link da planilha do Google, usado na sincronização. |
| `sync_token` | `DEMANDAS_SYNC_TOKEN` | Token para chamar `sync.php` pela web (opcional). |
| `meu_nome` | | Seu nome exatamente como aparece na coluna "Responsável". Define o que é "Minhas demandas". |
| `auto_sync_horas` | | De quantas em quantas horas o painel sincroniza sozinho ao ser aberto. `0` desliga. |
| `marcadores` | | Nomes da legenda e uma cor reserva. A cor real vem da planilha. |
| `ausencias` | | Textos que não viram demanda, como "Feriado" e "Atestado". Aparecem só como ausência na agenda. |
| `timezone` | | Fuso horário (padrão `America/Sao_Paulo`). |
| `db` | | Caminho do banco SQLite. |

Exemplo de `config.local.php`:

```php
<?php
return [
    'senha'        => '$2y$10$...',            // hash gerado com password_hash
    'planilha_url' => 'https://docs.google.com/spreadsheets/d/SEU_ID/edit',
    'sync_token'   => 'um-texto-longo-e-aleatorio',
];
```

## Login

O sistema sempre pede senha. Há uma senha única, sem cadastro de usuários.

- A senha pode ser o texto puro ou, melhor, um hash. Para gerar o hash:

      php -r 'echo password_hash("sua-senha", PASSWORD_DEFAULT), PHP_EOL;'

- Enquanto nenhuma senha estiver definida, a tela de login mostra um aviso e ninguém entra.
- Depois de entrar, a sessão fica ativa no navegador. Para sair, use **Sair** no menu lateral.
- Todos os formulários usam proteção contra CSRF.

## Usando o sistema

O menu lateral leva a todas as telas e mostra quando foi a última importação.

### Painel

A tela inicial (`index.php`) mostra o seu dia:

- **Resumo da semana**: quantas demandas estão em aberto, em andamento, aguardando e quanto da semana já foi concluído.
- **Para hoje**: o que a planilha marca para hoje para você. Se hoje for uma ausência (feriado, atestado), aparece o aviso.
- **Prioridades e não previstas**: demandas em aberto com marcador Prioridade I, Prioridade II ou Não prevista.
- **Ficaram para trás**: demandas em aberto cuja última data na planilha (ou o prazo) já passou.
- **Últimas alterações**: o que mudou recentemente, vindo da planilha ou de você.

Ao abrir o painel, o sistema sincroniza com a planilha se a última busca tiver mais de `auto_sync_horas` horas.

### Minhas demandas e Todas as demandas

A lista (`demandas.php`) mostra suas demandas ou as de toda a equipe. Dá para:

- Filtrar por status (em aberto, a fazer, em andamento, aguardando, concluída, cancelada ou todos), por marcador e por pessoa.
- Ver só as atrasadas.
- Buscar um texto no título, na descrição, nas anotações e nos comentários.
- Ordenar por data na planilha, alteração recente, prazo ou título.

### Página da demanda

Clique em uma demanda para abrir a página dela (`demanda.php`):

- **Status rápido**: botões no topo para mudar entre A fazer, Em andamento, Aguardando, Concluída e Cancelada.
- **Descrição**: contexto, objetivo, links, o que foi combinado.
- **Anotações**: blocos de notas com título opcional. Dá para editar, excluir e fixar no topo.
- **Checklist**: itens que você marca como feitos. O contador mostra quantos já foram.
- **Comentários**: registros com data, para retornos de alguém, decisões e conversas.
- **Acompanhamento**: título, marcador, status, sua prioridade (alta, média, baixa), prazo e progresso de 0 a 100%.
- **Na planilha**: em que dias a tarefa aparece na planilha, e se ela saiu de lá.
- **Histórico de alterações**: tudo o que mudou na demanda, com data e origem (você ou a planilha).

Só as demandas criadas à mão podem ser excluídas. As que vêm da planilha ficam guardadas.

### Agenda da semana

A agenda (`agenda.php`) mostra a sprint da semana do jeito que está na planilha: uma coluna por dia, mais "Recorrente", com a cor do marcador em cada demanda. Use as setas para ir a outras semanas, "Esta semana" para voltar, e escolha uma pessoa ou "Todos". As ausências aparecem no dia em que caem.

### Nova demanda

Para o que chega por fora da planilha (`nova.php`): informe título, responsável, marcador, prazo e descrição. Essa demanda existe só no sistema, e a importação nunca mexe nela.

### Importar planilha

A tela `importar.php` tem:

- **Sincronizar agora**: busca a planilha pelo link configurado.
- **Enviar arquivo**: upload do `.xlsx` (ou `.csv`) baixado do Google Sheets.
- **Últimas importações**: quando, de onde e o resultado de cada importação (demandas novas, com mudanças, número de semanas lidas).

O botão **Sincronizar**, no menu lateral, faz o mesmo que "Sincronizar agora".

## Importação da planilha

### Três jeitos de importar

- **Automático**: ao abrir o painel, se a última busca tiver mais de `auto_sync_horas` horas. Exige a planilha compartilhada como "qualquer pessoa com o link pode ver".
- **Manual**: botão Sincronizar ou "Sincronizar agora".
- **Upload**: no Google Sheets, Arquivo > Fazer download > Microsoft Excel (.xlsx), e envie em Importar planilha. O `.csv` também funciona, mas sem as cores, ou seja, sem marcadores.

### Agendar a sincronização

Para manter o sistema atualizado sem depender de abri-lo, agende `sync.php`.

Por cron, no servidor (de hora em hora, das 7h às 19h, de segunda a sexta):

    0 7-19 * * 1-5 php /caminho/demandas-/sync.php

Ou por um agendador web, com o token definido:

    https://seu-site/demandas-/sync.php?token=SEU_TOKEN

Sem token configurado, a chamada pela web é recusada.

### O que a importação muda e o que preserva

- Atualiza só as datas e o marcador que vêm da planilha. Cada mudança entra no histórico da demanda.
- Nunca mexe em status, prazo, progresso, prioridade, descrição, anotações, comentários e checklist.
- Se uma tarefa sumir da planilha, a demanda continua no sistema, marcada como "Fora da planilha".
- Se o texto da tarefa mudar na planilha, ela entra como demanda nova, e a antiga fica como "Fora da planilha", com tudo o que foi anotado.
- Textos da lista `ausencias` ("Feriado", "Atestado", "Férias" etc.) não viram demanda e aparecem só como ausência na agenda.

## Estrutura dos arquivos

```
demandas-/
├── index.php                 Painel (tela inicial)
├── demandas.php              Lista de demandas, com filtros e busca
├── demanda.php               Página de uma demanda
├── agenda.php                Agenda da semana
├── nova.php                  Criar demanda manual
├── importar.php              Importar ou sincronizar a planilha
├── acao.php                  Recebe os formulários da página da demanda (status, notas, comentários, checklist...)
├── login.php                 Entrar e sair
├── sync.php                  Sincronização por cron ou agendador web
├── config.php                Configurações gerais (sem dados sensíveis)
├── config.local.exemplo.php  Modelo do config.local.php
├── lib/
│   ├── bootstrap.php         Sessão, login, banco SQLite (criação das tabelas) e funções comuns
│   ├── importer.php          Lê os blocos semanais, marcadores e ausências e grava as demandas
│   ├── xlsx.php              Leitor de .xlsx próprio (texto e cor de fundo das células)
│   └── layout.php            Menu lateral, cabeçalho, rodapé e ícones
├── assets/
│   ├── style.css             Visual (tema escuro com verde-limão)
│   └── app.js                Pequenas interações (confirmações, edição de notas, campos que crescem)
├── data/                     Banco demandas.sqlite (fora do Git, bloqueado para acesso web)
└── docs/                     Prints usados neste README
```

### Banco de dados

O arquivo `data/demandas.sqlite` tem estas tabelas:

| Tabela | Guarda |
|---|---|
| `demandas` | Cada demanda: responsável, título, status, prazo, progresso, marcador, origem (planilha ou manual) |
| `ocorrencias` | Em que datas cada demanda aparece na planilha |
| `ausencias` | Feriados, atestados e similares por pessoa e dia |
| `notas` | Anotações |
| `comentarios` | Comentários |
| `checklist` | Itens do checklist |
| `historico` | Histórico de alterações |
| `marcadores` | Cores lidas da legenda da planilha |
| `importacoes` | Registro de cada importação |

## Backup

Copie o arquivo `data/demandas.sqlite`. É ele que guarda tudo o que foi feito no sistema. Se o servidor for perdido, basta reinstalar, colocar esse arquivo de volta em `data/` e reimportar a planilha.

## Problemas comuns

- **A tela de login diz que não há senha**: defina `senha` em `config.local.php` ou a variável `DEMANDAS_SENHA`.
- **A sincronização falha**: confira o link em `planilha_url` / `DEMANDAS_PLANILHA_URL` e se a planilha está compartilhada como "qualquer pessoa com o link pode ver". Se não puder abrir o compartilhamento, use o upload do `.xlsx`.
- **As demandas vêm sem marcador**: provavelmente foi importado um `.csv`. Importe o `.xlsx`.
- **"Minhas demandas" está vazio**: `meu_nome` precisa ser igual ao nome na coluna "Responsável" da planilha.
- **Erro ao gravar**: a pasta `data/` precisa de permissão de escrita.
