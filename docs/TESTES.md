# Guia de Testes

## 1. PHPUnit

### 1.1 Preparação (uma vez por ambiente)

```bash
cd {moodleroot}
php admin/tool/phpunit/cli/init.php
```

Isto cria a base de dados de testes (prefixo configurado em
`config.php` → `$CFG->phpunit_prefix`) e regista os plugins, incluindo
`mod_satisfactionsurvey`.

### 1.2 Correr toda a suite do plugin

```bash
vendor/bin/phpunit --testsuite mod_satisfactionsurvey_testsuite
```

Ou, diretamente por diretório:

```bash
vendor/bin/phpunit mod/satisfactionsurvey/tests/
```

### 1.3 Correr uma camada específica

```bash
# Apenas os testes de domínio e value objects
vendor/bin/phpunit mod/satisfactionsurvey/tests/entity/

# Apenas os repositórios
vendor/bin/phpunit mod/satisfactionsurvey/tests/repository/

# Apenas os services (inclui submission_service_test - anonimato)
vendor/bin/phpunit mod/satisfactionsurvey/tests/service/

# Apenas o Privacy provider (RGPD)
vendor/bin/phpunit mod/satisfactionsurvey/tests/privacy/

# Apenas backup/restore
vendor/bin/phpunit mod/satisfactionsurvey/tests/backup_restore_test.php
```

### 1.4 Cobertura de código

```bash
vendor/bin/phpunit --coverage-html /tmp/coverage-satisfactionsurvey \
    mod/satisfactionsurvey/tests/
```

### 1.5 Inventário de testes (31 classes)

| Ficheiro | Foco |
|---|---|
| `generator_test.php` | O próprio gerador de dados de teste |
| `lib_test.php` | Callbacks obrigatórios do tipo `mod` |
| `lifecycle_test.php` | Valores de instalação e limpeza segura de preferências/caches na desinstalação |
| `custom_completion_test.php` | Regra de conclusão personalizada |
| `entity/value_objects_test.php` | `survey_status`, `question_type`, `date_window`, `audience` |
| `repository/survey_repository_test.php` | CRUD, grupos, cascata de delete |
| `repository/question_repository_test.php` | Reorder, propriedade, opções e limpeza da pergunta nos rascunhos |
| `repository/response_repository_test.php` | Anonimato ao nível dos dados |
| `repository/completion_repository_test.php` | Participação, idempotência |
| `service/submission_service_test.php` | **Crítico**: validação, anonimato, resposta única, audiência |
| `service/pending_service_test.php` | **Crítico**: cálculo de pendências/bloqueio, cache, isenções |
| `service/blocking_service_test.php` | Interceção, allowlist, desbloqueio |
| `service/statistics_service_test.php` | Agregação Welford, ranking, payload de gráficos |
| `service/rate_limiter_test.php` | Janela deslizante, limites por ação/utilizador |
| `service/survey_manager_test.php` | Transições, idempotência e nomes extensos de disciplina |
| `service/question_builder_test.php` | Duplicar, importar/exportar JSON e CSV, importar XML Moodle Feedback e rejeitar XML inseguro |
| `external/get_pending_surveys_test.php` | WS do popup |
| `external/submit_response_test.php` | WS de submissão externa |
| `external/question_ws_test.php` | WS do construtor (delete/duplicate/reorder) |
| `external/upload_chart_images_test.php` | Validação de imagens PNG para os relatórios PDF |
| `event/events_test.php` | **Crítico**: `response_submitted` nunca expõe conteúdo anónimo no log |
| `local/notification_helper_test.php` | Produtores de mensagens e exclusão de inscrições suspensas |
| `export/excel_exporter_test.php` | Estrutura e conteúdo da exportação Excel |
| `service/course_teacher_service_test.php` | Docentes elegíveis por disciplina e turma |
| `service/draft_service_test.php` | Rascunhos no servidor, validação e limites |
| `service/likert_matrix_test.php` | Validação e persistência da matriz Likert |
| `service/survey_bulk_service_test.php` | Criação e duplicação em massa |
| `task/update_survey_states_test.php` | Transições + filas de abertura e bloqueio |
| `task/purge_expired_data_test.php` | Retenção das capturas temporárias de gráficos |
| `privacy/provider_test.php` | **Crítico**: exportação/eliminação respeitando anonimato |
| `backup_restore_test.php` | **Crítico**: round-trip preserva estrutura e anonimato |

## 2. Behat

### 2.1 Preparação (uma vez por ambiente)

```bash
php admin/tool/behat/cli/init.php
```

### 2.2 Correr os cenários do plugin

```bash
vendor/bin/behat --config /path/to/behatconfig.yml \
    --tags="@mod_satisfactionsurvey"
```

### 2.3 Correr um ficheiro específico

```bash
vendor/bin/behat mod/satisfactionsurvey/tests/behat/course_blocking.feature
```

### 2.4 Inventário de cenários (7 ficheiros)

| Ficheiro | Cobre |
|---|---|
| `create_survey.feature` | Criação da atividade via interface |
| `question_builder.feature` | Adicionar, duplicar, eliminar perguntas |
| `student_response.feature` | Submissão de resposta, resposta única |
| `pending_popup.feature` | Popup automático e "Responder mais tarde" |
| `course_blocking.feature` | Bloqueio, isenção de docentes, desbloqueio sem logout |
| `dashboard.feature` | KPIs e filtros do dashboard administrativo |
| `reports_export.feature` | Gráficos e exportação CSV |

Os passos específicos do plugin (`satisfaction survey "..." is "..."`,
`I should see the satisfaction survey blocked notice`, `I should see the
pending surveys popup`) estão definidos em
`tests/behat/behat_mod_satisfactionsurvey.php` e permitem forçar o
estado do inquérito sem esperar tempo real nem depender do cron.

## 3. Limitações conhecidas desta entrega

Os testes foram escritos e validados sintaticamente (`php -l` em todos
os ficheiros) e a estrutura Gherkin dos `.feature` foi validada
programaticamente (tabelas com colunas consistentes, presença de
`Feature`/`Scenario`). **A execução real contra uma instância Moodle
viva** (com base de dados, Selenium/Chromedriver para os cenários
`@javascript`) deve ser feita no seu ambiente de CI antes de qualquer
deployment em produção.

## 4. Integração contínua

O repositório inclui `.github/workflows/ci.yml`, baseado no fluxo oficial do
`moodle-plugin-ci` 4. O GitHub Actions executa automaticamente, em cada push e
pull request:

- PHP lint, PHP Mess Detector, Moodle Code Checker e PHPDoc;
- validação estrutural, savepoints, Mustache, JavaScript e CSS;
- toda a suite PHPUnit e os sete cenários Behat;
- Moodle 4.5, 5.0, 5.1 e 5.2;
- PHP 8.2, 8.3 e 8.4;
- MariaDB e PostgreSQL.

Quando um cenário Behat falha, as capturas e o relatório de falha ficam
disponíveis como artefacto da execução durante sete dias.
