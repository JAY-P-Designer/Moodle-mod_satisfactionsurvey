# Manual do Administrador

## 1. Visão geral

Como administrador, é responsável por: configurar as definições
institucionais do plugin, monitorizar a participação através do
dashboard, garantir a conformidade com o RGPD e supervisionar
backups/restauros. A gestão de inquéritos individuais é feita por
docentes (ver `MANUAL-DOCENTE.md`).

## 2. Configurações do site

Aceda a **Administração do site → Extensões → Plugins de atividade →
Inquérito de Satisfação**.

### 2.1 Identidade institucional

- **Nome da instituição**: aparece no cabeçalho de todos os PDFs
  exportados e nos relatórios de impressão.
- **Logótipo institucional**: imagem PNG ou JPEG, apresentada no
  cabeçalho dos PDFs. Recomendado: proporção horizontal, fundo
  transparente ou branco.

### 2.2 Contactos de suporte

Em **SIGAQ Dashboard → Gerir Mensagens e Notificações → Suporte** (ou nas
definições gerais do plugin, em **Contactos de suporte**), configure os canais que o estudante deve usar
quando o inquérito não consegue identificar um docente elegível:

- **Telefone de suporte**: cria uma ação direta de chamada.
- **E-mail de suporte**: cria uma nova mensagem para o endereço configurado.
- **WhatsApp de suporte**: abre uma conversa em `wa.me`; use o indicativo do
  país no número (por exemplo, `+258`).

Os campos são opcionais. Apenas os canais preenchidos e válidos aparecem na
página de resposta, imediatamente abaixo do aviso de docente indisponível.

### 2.3 Comportamento

- **Intervalo do lembrete popup** (padrão: 4 horas): tempo mínimo antes
  de o popup automático reaparecer depois de um estudante clicar em
  "Responder mais tarde".
- **Manter bloqueio após encerramento** (padrão: desativado): quando
  ativado, um inquérito que encerre continua a bloquear a disciplina
  para quem nunca respondeu. Por defeito, encerrar um inquérito remove
  o bloqueio - "um inquérito encerrado não pune".
- **Guardar endereço IP do respondente** (padrão: desativado): aplica-se
  apenas a respostas identificadas; nunca é guardado para inquéritos
  anónimos, independentemente desta definição.

### 2.4 Limitação de taxa

Protege submissões, pedidos de dados de relatório e exportações contra
abuso, com uma janela deslizante configurável (padrão: 60 segundos) e
limites por ação (10 submissões, 60 pedidos de relatório, 10
exportações por janela, por defeito).

### 2.5 Auditoria

- **Retenção do registo de auditoria** (padrão: 365 dias): entradas mais
  antigas são purgadas diariamente pela tarefa agendada
  `purge_expired_data`. Defina `0` para desativar a purga.

### 2.6 Mensagens, lembretes e cron

Em **SIGAQ Dashboard → Gerir Mensagens e Notificações**, o administrador
pode configurar a antecedência e o intervalo de repetição dos lembretes. A
tarefa `send_reminders` verifica as condições a cada minuto, mas só envia uma
nova mensagem quando o intervalo guardado para o estudante tiver terminado.
O cron do Moodle deve, por isso, executar `admin/cli/cron.php` a cada minuto;
uma configuração menos frequente atrasa proporcionalmente as transições e os
avisos, sem os duplicar.

### 2.7 Criação individual e em massa

Na área **Gestão de inquéritos** existem dois fluxos de criação:

- **Criar inquérito**: cria uma única atividade. No campo **Destino do
  inquérito**, escolha **Uma disciplina** para selecionar exatamente uma
  disciplina ou **Página inicial - Site geral** para criar o inquérito
  institucional. O formulário inclui o construtor de perguntas, descrição,
  datas, anonimato, rascunhos e regras de participação.
- **Criar em massa**: cria cópias independentes em várias disciplinas, numa
  categoria inteira ou na Página inicial para o inquérito institucional.

Nos dois fluxos, **Carregar ficheiro → Ficheiro CSV** aceita tanto o modelo
compacto descarregado no formulário como o CSV completo exportado pelo próprio
plugin. Campos entre aspas podem conter vírgulas, ponto e vírgula e várias
linhas. Nas matrizes Likert são preservados os valores e rótulos da escala, o
título da secção e o identificador que agrupa as afirmações na mesma matriz.

### 2.8 Inquérito institucional para todo o site

Em **SIGAQ Dashboard → Gestão de inquéritos**, abra **Criar inquérito** ou
**Criar em massa** e escolha **Página inicial - Site geral** no campo
**Destino do inquérito**. O plugin cria uma única atividade na Página inicial
e mantém disponíveis o mesmo construtor de perguntas, as datas, o anonimato e
os relatórios.

O público é composto por utilizadores autenticados, confirmados, ativos e com
a capability de sistema `mod/satisfactionsurvey:submitglobal`. Esta capability
é atribuída por predefinição ao papel **Utilizador autenticado** e pode ser
retirada ou concedida através das permissões normais do Moodle. Docentes,
docentes sem edição, gestores e administradores principais do site são sempre
excluídos dos inquéritos institucionais. A identificação usa os arquétipos dos
papéis padrão do Moodle, pelo que continua a funcionar quando o nome ou o nome
abreviado de um papel é alterado. Quem tiver um papel docente ou de gestão em
qualquer contexto não recebe avisos, não aparece como pendente, não é bloqueado
e não entra no denominador dos relatórios institucionais.

Quando a data de bloqueio é atingida, todas as páginas normais do Moodle são
substituídas pela página do inquérito institucional. **Responder** abre o
inquérito diretamente; **Cancelar** termina a sessão. Depois de concluir todos
os inquéritos institucionais que estejam efetivamente a bloquear, o acesso é
restaurado imediatamente. Outros inquéritos gerais com bloqueio futuro
continuam visíveis na lista de pendências, sem serem exigidos antecipadamente.
Por segurança, um inquérito institucional encerrado nunca mantém o site
bloqueado, mesmo quando a opção de manter bloqueios de disciplinas após o
encerramento estiver ativa.

Os textos desta experiência podem ser alterados em **Gerir Mensagens e
Notificações → Bloqueio geral**.

## 3. Dashboard administrativo

Aceda via `/mod/satisfactionsurvey/dashboard.php` (requer a capability
`mod/satisfactionsurvey:viewdashboard`, atribuída por defeito ao papel
de gestor).

### 3.1 Indicadores (KPIs)

| KPI | Significado |
|---|---|
| Inquéritos | Total de inquéritos que correspondem aos filtros ativos |
| Cursos | Cursos distintos com pelo menos um inquérito |
| Unidades Curriculares | UCs distintas configuradas |
| Participação | % de respondentes sobre convidados |
| Pendentes | Respostas em falta nos inquéritos abertos/em bloqueio |
| Respondidos | Total de participações registadas |
| Utilizadores bloqueados | Utilizadores atualmente impedidos de aceder a uma disciplina |
| Utilizadores desbloqueados | Utilizadores que já completaram inquéritos anteriormente bloqueantes |

### 3.2 Filtros

Período, categoria, disciplina, inquérito, docente, estado e datas. Os filtros
são dependentes: a disciplina apresenta apenas destinos com inquéritos e o
inquérito é limitado pela seleção anterior. Ao selecionar um inquérito, o
dashboard disponibiliza atalhos para a análise completa, perguntas e respostas
na própria plataforma. As seleções persistem entre sessões até serem repostas.

### 3.3 Gráficos de comparação

Comparação por disciplina, inquérito, docente ou ano, usando satisfação média,
participação, respostas ou quantidade de inquéritos. O utilizador pode ordenar,
limitar o ranking e abrir diretamente o relatório de um inquérito.

> **Nota de desempenho:** para conjuntos de filtros muito amplos, o
> cálculo dos KPIs por utilizador (bloqueados/desbloqueados) e das
> comparações está limitado a 500 e 200 inquéritos respetivamente, para
> garantir que o dashboard nunca fica indisponível. Refine os filtros
> para análises exaustivas de grandes volumes.

### 3.4 Permissões e equipa de Qualidade

Os utilizadores com o papel **Gestor no contexto do sistema** têm acesso de
gestão ao plugin por predefinição, incluindo auditoria, permissões e diagnóstico.
A página **SIGAQ Dashboard → Gerir permissões** exige a capacidade
`mod/satisfactionsurvey:managepermissions`.

Para limitar apenas uma pessoa, abra **Permissões individuais**, pesquise a
conta e marque as funções a retirar. A restrição aplica-se apenas à conta
seleccionada, mesmo que conserve o papel Gestor. Desmarcar uma função repõe a
herança normal dos papéis, sem conceder permissões adicionais. Os restantes
gestores mantêm o seu acesso e a alteração fica registada na auditoria.
Administradores gerais preservam o acesso nativo de recuperação.

As permissões usam o sistema nativo de papéis do Moodle. O administrador pode
usar o papel de sistema **Qualidade**, criado automaticamente pelo
plugin, ou selecionar qualquer papel Moodle existente e configurar as
funcionalidades do SIGAQ Dashboard sem sair desta página.

Para a equipa do Departamento de Qualidade:

1. Abra a aba **Utilizadores da Qualidade** e pesquise uma ou várias pessoas
   no seletor **Pesquisar e selecionar
   utilizadores**.
2. Clique em **Criar e atribuir perfil Qualidade**. O perfil permite abrir o
   painel, visualizar os inquéritos e relatórios e exportar Excel, CSV, PDF ou
   impressão.
3. Consulte a lista apresentada na mesma página e use **Remover perfil** para
   retirar o acesso quando necessário.

O perfil recomendado não permite criar, editar, mover, copiar, ativar,
bloquear ou apagar inquéritos, nem consultar a auditoria, gerir mensagens ou
alterar permissões. Na aba **Papéis existentes**, selecione um papel e clique
em **Carregar papel**. Em cada funcionalidade escolha **Atribuir**, **Remover
atribuição** ou **Bloquear**, e depois guarde as alterações.

No fim da página, a tabela **Papéis com permissões do SIGAQ Dashboard** mostra todos
os papéis configurados, separando as permissões atribuídas das bloqueadas. As
listas podem ser expandidas e o botão **Configurar** abre diretamente o papel.

> **Atenção:** ao configurar um papel existente, a alteração aplica-se a todos
> os utilizadores que possuam esse papel nos contextos em que as permissões
> sejam herdadas. O SIGAQ Dashboard apresenta este aviso antes da matriz e regista as
> mudanças na auditoria.

A lista **Utilizadores com o perfil Qualidade** apresenta exclusivamente as
pessoas atribuídas diretamente pelo SIGAQ Dashboard e as funcionalidades permitidas
nesse perfil. As permissões que outros utilizadores recebem através dos seus
papéis normais do Moodle não são misturadas nesta lista administrativa.

## 4. Privacidade e RGPD

O plugin implementa a Privacy API do Moodle. Em **Administração do site
→ Utilizadores → Privacidade e políticas → Registo de privacidade de
dados dos utilizadores**, o componente `mod_satisfactionsurvey` aparece
com a descrição completa dos dados armazenados.

### 4.1 Princípio de anonimato

- Respostas a inquéritos **anónimos** nunca são exportadas nem eliminadas
  "para um utilizador" - não existe ligação a exportar ou eliminar.
- A tabela de participação (`satisfactionsurvey_completed`) **é sempre**
  dado pessoal, mesmo em inquéritos anónimos, porque prova que um
  utilizador respondeu (necessário para a lógica de pendências/bloqueio)
  sem revelar o que respondeu. É exportada e eliminada como qualquer
  outro dado pessoal.
- Um pedido de eliminação nunca remove a definição do inquérito nem as
  perguntas - apenas os dados pessoais do utilizador requerente.
- A seleção feita numa pergunta **Docente** é também dado sobre o docente
  selecionado. É exportada sem identificar o estudante e removida de forma
  seletiva tanto das respostas como dos rascunhos.
- As capturas de gráficos usadas para gerar PDF pertencem ao utilizador que
  as enviou, são apagadas após a geração e entram na exportação/eliminação
  da Privacy API caso um pedido seja interrompido.
- Os registos de auditoria de segurança são **pseudonimizados** (o
  `userid` é definido como 0 e o IP/referência direta ao utilizador são
  removidos) em vez de eliminados, preservando a integridade da trilha de
  auditoria sem manter a identificação pessoal.

### 4.2 Processar um pedido de acesso ou eliminação

Use o fluxo standard do Moodle em **Administração do site →
Utilizadores → Privacidade e políticas → Pedidos de dados**. Nenhuma
ação manual específica deste plugin é necessária.

## 5. Backup e Restore

1. **Administração do curso → Cópia de segurança**, selecione a
   atividade ou o curso completo.
2. Na secção de definições, mantenha ou desative "Incluir informação de
   utilizadores" conforme o objetivo (auditoria interna vs. modelo de
   inquérito reutilizável sem dados pessoais).
3. Restaure via **Administração do curso → Restaurar**, escolhendo o
   curso de destino.
4. Após o restauro, os inquéritos aparecem imediatamente na lista de
   atividades; questões e opções são sempre restauradas; respostas e
   registos de participação só são restaurados se "Incluir informação de
   utilizadores" tiver sido ativado no backup.

## 6. Manutenção

### 6.1 Tarefas agendadas

| Tarefa | Frequência | Função |
|---|---|---|
| `update_survey_states` | A cada minuto | Materializa transições de estado |
| `send_reminders` | Diariamente às 08:00 | Lembretes a utilizadores com pendências |
| `purge_expired_data` | Diariamente às 03:30 | Purga auditoria, limitadores, rascunhos e capturas expiradas |

Verifique em **Administração do site → Servidor → Tarefas → Tarefas
agendadas** que estão ativas e a correr sem erros.

### 6.2 Ferramentas de linha de comandos

```bash
# Purgar cache de pendências de um utilizador específico
php mod/satisfactionsurvey/cli/recalculate_pending.php --userid=123

# Purgar cache de pendências de todos os utilizadores
php mod/satisfactionsurvey/cli/recalculate_pending.php

# Forçar todas as transições de estado devidas, imediatamente
php mod/satisfactionsurvey/cli/close_expired.php
```

## Atalho SIGAQ Dashboard na barra de navegação

Na barra de acções do SIGAQ Dashboard, use **Desactivar SIGAQ na navbar**
para ocultar o atalho em todo o site. Use **Activar SIGAQ na navbar** para
o disponibilizar novamente aos utilizadores autorizados. A mudança aplica-se
ao carregar as páginas seguintes; não altera as permissões nem os inquéritos
no Painel do utilizador.

A mesma configuração encontra-se nas definições do plugin, em
**Mostrar SIGAQ Dashboard na barra de navegação**. Só contas com a capacidade
`mod/satisfactionsurvey:configure` podem alterá-la. O painel continua acessível
pelo endereço `/mod/satisfactionsurvey/dashboard.php` e pela ligação em
Administração do site → Relatórios. Alterações feitas pelo botão são auditadas.

## Pesquisa de estudantes

Em **Situação do estudante**, escreva pelo menos dois caracteres do nome ou número
de estudante, ou um ID numérico. Os resultados surgem após uma breve pausa
na escrita, sem carregar Enter. Seleccione uma conta para consultar a situação
actual. O botão **Voltar ao painel** regressa ao SIGAQ Dashboard.
A mesma pesquisa automática está disponível em **Permissões individuais**.
Com JavaScript desactivado, o botão **Pesquisar** mantém a pesquisa manual.

## Diagnóstico do SIGAQ

A área de diagnóstico reúne o estado das comunicações, a última execução
das tarefas, as regras dos inquéritos e a situação de um utilizador.
Os filtros permitem consultar uma disciplina por ID ou todos os inquéritos.
Ao indicar um utilizador, são apresentados os dispositivos, os bloqueios e as
últimas notificações. A consulta não envia mensagens nem altera respostas.

O botão **Enviar teste ao utilizador** cria uma notificação real apenas após
ser accionado. Configuração local correcta não confirma a validade da chave
junto do Airnotifier nem a recepção no telemóvel. O resultado do envio é
apresentado separadamente. Horários, callbacks e OPcache ficam em
**Detalhes técnicos e horários**; a reposição do cache exige envio de formulário.

## Definir as datas de vários inquéritos

Na lista de inquéritos, marque as actividades e clique em **Definir datas**.
Para **abertura**, **bloqueio** e **fecho**, escolha uma operação:

- **Manter data existente** preserva a data própria de cada inquérito.
- **Definir data e hora** aplica a mesma data e hora a todos os seleccionados.
- **Remover data** limpa explicitamente essa data nos seleccionados.

Por omissão, as três datas são mantidas. Confirme em **Aplicar aos seleccionados**.
O formulário identifica o fuso horário usado e exige pelo menos uma alteração.
Remover o bloqueio elimina essa data de restrição; remover o fecho deixa o
inquérito sem essa data limite. A abertura continua a seguir as regras de
publicação do plugin, pelo que deve ser definida para iniciar as respostas.

As datas finais devem respeitar abertura ≤ bloqueio ≤ fecho, quando definidas.
A validação considera também as datas que escolheu manter. Se houver conflito
ou faltar permissão num dos inquéritos, a selecção inteira fica inalterada.
A operação é auditada e sincroniza calendário, estado e cache. Não altera as
respostas nem as restantes configurações. O ajuste por dias continua disponível.

## Análise automática de satisfação

O relatório é calculado ao abrir ou actualizar a página. Média, desvio padrão,
ranking e maior/menor satisfação incluem as respostas pontuáveis de escalas,
Likert, escolhas únicas e listas. Excel, PDF e impressão usam os mesmos
indicadores. As respostas históricas também são analisadas, sem as alterar.

Nas escalas textuais completas «Mau, Razoável, Bom, Muito bom, Excelente»,
a pontuação é 1, 2, 3, 4 e 5, independentemente da ordem das opções ou dos seus
identificadores. Também são reconhecidas escalas completas de satisfação e
concordância em português e inglês. Pesos numéricos já configurados em Likert
mantêm o seu significado, incluindo escalas invertidas.

Texto livre, categorias sem escala e opções como «Não se aplica» ou «Sem opinião»
não recebem pontuação automática. Continuam visíveis nas respostas e nas
respectivas distribuições. «Sem dados» continua correcto quando não existem
respostas pontuáveis; a participação e a contagem de submissões são independentes.

A média global usa todas as respostas pontuáveis, ponderando as perguntas pelo
número de respostas válidas. O desvio padrão é amostral e inclui a variação
entre perguntas. As médias mantêm as unidades de cada escala: na comparação,
convém usar a mesma escala nas perguntas que se pretende comparar.
