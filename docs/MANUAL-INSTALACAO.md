# Manual de Instalação, Atualização e Migração

## 1. Instalação

### 1.1 Requisitos

| Requisito | Mínimo |
|---|---|
| Moodle | 4.5 (build 2024100700) |
| PHP | 8.2 |
| MySQL | 8.0 |
| MariaDB | 10.6 |
| PostgreSQL | 13 |

### 1.2 Procedimento

1. Copie a pasta `satisfactionsurvey` para `{moodleroot}/mod/`.
2. Como administrador, aceda a **Administração do site → Notificações**.
3. O Moodle deteta o novo plugin e apresenta o ecrã de instalação com a
   descrição "Inquérito de Satisfação". Clique em **Atualizar a base de
   dados agora**.
4. Aguarde a criação das 11 tabelas (`db/install.xml`) e a aplicação dos
   valores por defeito (`db/install.php`).
5. Confirme em **Administração do site → Extensões → Plugins de
   atividade → Gerir atividades** que "Inquérito de Satisfação" aparece
   ativo.

### 1.3 Verificação pós-instalação

- **Administração do site → Desenvolvimento → XMLDB Editor**: abra
  `mod/satisfactionsurvey/db` e confirme "Check indexes" e "Check foreign
  keys" sem erros.
- Num curso de teste, **Ativar edição → Adicionar uma atividade** deve
  listar "Inquérito de Satisfação".
- Execute `php admin/cli/checks.php` (Moodle 4.5+) e confirme que não há
  avisos relacionados com o componente `mod_satisfactionsurvey`.

### 1.4 Instalação via linha de comandos (ambientes automatizados)

```bash
php admin/cli/upgrade.php --non-interactive
```

## 2. Configuração inicial

Aceda a **Administração do site → Extensões → Plugins de atividade →
Inquérito de Satisfação** e configure:

| Secção | Definições |
|---|---|
| Identidade institucional | Nome da instituição, logótipo (PNG/JPEG, usado nos PDFs) |
| Comportamento | Fuso horário, manter bloqueio após encerramento, guardar IP das respostas |
| Limitação de taxa | Janela (segundos) e limites de submissões/relatórios/exportações |
| Auditoria | Dias de retenção e recolha opcional do IP no registo de auditoria |

Consulte `docs/MANUAL-ADMINISTRADOR.md` para o detalhe de cada opção.

### 2.1 Serviço web opcional

O serviço `mod_satisfactionsurvey_ws` é instalado **desativado** e com
acesso limitado a utilizadores explicitamente autorizados. Só é necessário
ativá-lo quando existir uma integração externa; as funcionalidades AJAX da
interface do plugin não dependem da ativação deste serviço nomeado.

Para configurar uma integração externa:

1. Ative os serviços web e apenas o protocolo exigido pela integração em
   **Administração do site → Servidor → Serviços Web**.
2. Ative o serviço `mod_satisfactionsurvey_ws`.
3. Adicione ao serviço somente as contas técnicas ou utilizadores que devem
   efetivamente consumi-lo.
4. Atribua a essas contas apenas as capabilities necessárias às funções que
   irão executar.
5. Emita tokens exclusivamente para os utilizadores autorizados e aplique
   restrições de IP e validade sempre que forem adequadas ao ambiente.

Não utilize contas de administrador geral em integrações. Remova imediatamente
do serviço e revogue o token de qualquer conta que deixe de necessitar de
acesso.

## 3. Atualização entre versões

1. Substitua os ficheiros da pasta `mod/satisfactionsurvey` pela nova
   versão (nunca copie por cima do diretório sem antes remover ficheiros
   obsoletos, se o `CHANGELOG.md` da nova versão o indicar).
2. Aceda a **Administração do site → Notificações**; o Moodle compara
   `version.php` com o valor gravado em `config_plugins` e apresenta os
   passos de `db/upgrade.php` pendentes.
3. Cada passo de upgrade segue o padrão savepoint documentado no próprio
   ficheiro - não interrompa o processo a meio.
   A versão `2026092800` aumenta de forma portátil a capacidade do nome da
   unidade curricular e elimina índices redundantes; não requer intervenção
   manual nem altera respostas existentes.
4. Após o upgrade, purgue as caches: **Administração do site →
   Desenvolvimento → Purgar todas as caches** (ou `php admin/cli/purge_caches.php`).
5. Verifique o `CHANGELOG.md` da versão instalada para eventuais ações
   manuais assinaladas (nenhuma prevista na versão 1.0.0, a primeira).

### 3.1 Compatibilidade entre versões do Moodle

O `version.php` declara `$plugin->supported = [405, 502]`. Antes de
atualizar o **Moodle em si** para uma versão fora deste intervalo,
confirme a existência de uma versão mais recente do plugin compatível.

## 4. Migração entre SGBD (MySQL/MariaDB ↔ PostgreSQL)

O plugin foi desenhado desde a Parte 3 para ser neutro em relação ao
SGBD (sem `ENUM`, sem `UNSIGNED`, agregações estatísticas com fallback
PHP). Para migrar:

1. Utilize a ferramenta oficial de migração de dados do Moodle
   (`admin/tool/dbtransfer`) ou um processo de dump/restore ao nível do
   servidor de base de dados, seguindo a documentação geral do Moodle
   para migração de SGBD - este plugin não introduz passos adicionais.
2. Após a migração, execute em CLI:
   ```bash
   php mod/satisfactionsurvey/cli/recalculate_pending.php
   ```
   para purgar qualquer cache de pendências que possa ter sobrevivido à
   migração com chaves inconsistentes.
3. Valide uma amostra de estatísticas (`statistics_service`) num
   inquérito com respostas antigas para confirmar que médias e desvios
   padrão coincidem antes e depois da migração (o algoritmo de Welford em
   PHP garante paridade, mas a validação amostral é boa prática).

## 5. Backup e Restore

- **Backup de curso completo ou de atividade individual**: use os
  mecanismos standard do Moodle (**Administração do curso → Cópia de
  segurança**). O plugin integra-se via `backup/moodle2/`.
- **Dados de utilizador**: ao configurar o backup, a opção "Incluir
  informação de utilizadores" determina se respostas, registos de
  participação e rascunhos guardados no servidor são incluídos. Perguntas e
  configuração do inquérito são sempre incluídas (não são dados pessoais).
- **Referências remapeadas:** utilizadores, grupos, perguntas e docentes
  selecionados dentro de respostas/rascunhos são convertidos para os ids do
  destino; referências sem correspondência são descartadas em segurança.
- **Metadados do destino:** categoria, unidade curricular e docente
  responsável são resolvidos a partir da disciplina de destino. O docente é
  selecionado pela capacidade `mod/satisfactionsurvey:bereviewed`, pelo que
  funções Moodle personalizadas também são suportadas sem reutilizar ligações
  inválidas à disciplina de origem.
- **Anonimato preservado no restore:** uma resposta anónima restaura
  sempre com um novo identificador aleatório interno, nunca com o valor
  gravado no ficheiro de backup - mesmo que o `.mbz` tenha sido alterado
  manualmente, o restore nunca reconstrói uma ligação entre utilizador e
  conteúdo de resposta anónima.
- Consulte `docs/MANUAL-ADMINISTRADOR.md §5` para o procedimento completo
  de backup/restore a partir da interface.

## 6. Desinstalação

**Administração do site → Extensões → Plugins → Gerir plugins de
atividade → Inquérito de Satisfação → Desinstalar.**

O Moodle remove as 11 tabelas, capabilities, eventos, tarefas e
ficheiros do componente. O plugin remove adicionalmente (via
`db/uninstall.php`) todas as preferências com o seu prefixo próprio e purga
as três caches MUC (`pendingblock`, `surveystats` e `pendinglist`).
**A desinstalação é irreversível** - faça backup
antes se pretender reinstalar mais tarde com os dados preservados.

## 7. Resolução de problemas comuns

| Sintoma | Causa provável | Ação |
|---|---|---|
| "Inquérito de Satisfação" não aparece em "Adicionar atividade" | Capability `mod/satisfactionsurvey:addinstance` não atribuída ao seu papel | Verifique **Administração → Utilizadores → Permissões** |
| Popup não aparece nunca | Cache de página muito agressiva, ou utilizador com capability `exempt` | Purgar caches; confirmar papel do utilizador |
| Bloqueio não desaparece após responder | Cache `pendingblock` desatualizada | `php mod/satisfactionsurvey/cli/recalculate_pending.php --userid=N` |
| Erro ao exportar PDF sem gráficos | Snapshot de gráficos não foi carregado antes do clique | O PDF é gerado com fallback tabular; recarregue a página de relatórios e tente novamente |
| Estados não transitam automaticamente ou avisos agendados não chegam | Cron do Moodle não está a correr | Configure `admin/cli/cron.php` para executar a cada minuto e confirme o resultado em **Administração do site → Servidor → Tarefas → Registos de tarefas** |
