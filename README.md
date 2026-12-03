# SIGAQ Dashboard for Moodle

## Edição 1.0.7

Na pergunta «Docente da disciplina», um estudante sem grupo vê os docentes
sem grupo inscritos e elegíveis na própria disciplina. Se a disciplina não
utiliza grupos, ficam disponíveis todos os seus docentes elegíveis. Um só
docente é identificado automaticamente; com vários, o estudante escolhe.
Aplica-se no navegador e na app Moodle.

Cada nova entrega incrementa a versão pública e o build interno do Moodle.

A análise reconhece automaticamente as escalas textuais de cinco níveis em
escolha única, lista e Likert, incluindo «Mau» a «Excelente». Calcula média,
desvio padrão, ranking e maior/menor satisfação também para respostas antigas,
sem modificar os textos submetidos. Os resultados são recalculados ao abrir
ou actualizar o relatório após uma nova submissão.

Na lista de inquéritos, seleccione várias actividades e use «Definir datas».
Para abertura, bloqueio e fecho, escolha manter a data existente, definir uma
nova data/hora ou remover a data. As alterações usam o fuso horário do plugin
e validam toda a selecção antes de guardar. Mantém-se o ajuste por dias.

Diagnóstico organizado por verificações, regras de acesso e situação do estudante,
com estados legíveis, filtros, tabelas adaptadas e detalhes técnicos expansíveis.
Barra de acções das mensagens com alinhamento e espaçamento próprios para
temas Moodle baseados em Bootstrap 4 ou 5.

Pesquisa automática por nome, número de estudante ou ID na consulta da situação do estudante e nas
permissões individuais, com compatibilidade de nomes Moodle 4.5. O botão
«Voltar ao painel» regressa directamente ao SIGAQ Dashboard.

No Dashboard, o botão «Desactivar SIGAQ na navbar» oculta o atalho globalmente.
O botão passa a «Activar SIGAQ na navbar» para o repor. A mesma opção está nas
definições do plugin; exige a capacidade de configurar e preserva o acesso
por URL e as permissões existentes. A alteração pelo botão é auditada.

Gestores atribuídos no contexto do sistema têm acesso à gestão completa do
plugin, incluindo auditoria, permissões, definições e diagnóstico. Em Permissões →
Permissões individuais, seleccione uma conta e marque as funções a retirar.
As restrições usam papéis Moodle dedicados com CAP_PROHIBIT, são auditadas
e não alteram o papel Gestor partilhado. Desmarcar repõe a herança normal.
Administradores gerais mantêm o acesso nativo de recuperação.

Edição baseada na 2.24.79, com todas as suas funcionalidades e correcções.
Pré-visualização dos textos Web/App/push nas configurações de comunicação,
incluindo edições ainda não guardadas e variáveis de exemplo.
A opção «Situação do estudante» no Dashboard permite consultar pendências, avisos
e bloqueios actuais de uma conta, sem impersonação ou alteração de dados.

Revisão: mensagens Web/App partilham as configurações de comunicação;
a App consulta o texto actual ao abrir os avisos e a área de inquéritos.
Descrição e aviso de anonimato partilham a mesma área e os mesmos
limites, preservando a formatação HTML da descrição.
Mantém o componente `mod_satisfactionsurvey` e usa o build interno `2026110900`,
superior aos das edições anteriores, incluindo a 1.0.6 e a 2.24.79.
As futuras actualizações da linha 2.24.x destinadas a esta instalação devem
usar um build superior a `2026110900`.

SIGAQ Dashboard is a native Moodle activity plugin for creating, delivering
and analysing institutional and course satisfaction surveys.

The plugin component is `mod_satisfactionsurvey`. In the Moodle activity
chooser it is displayed as **Survey** in English and **Inquérito** in
Portuguese. The cross-course administration and analytics area is displayed
as **SIGAQ Dashboard**.

SIGAQ Dashboard is independently developed by Joaquim Pascoal Mulima Júnior.
It is not an official Moodle HQ product and is not owned by, or tied to, any
institution in which it is tested or deployed.

## Main features

- Dashboard **Visibilidade** controls mirror Moodle's native activity visibility:
  **Ocultar** hides a survey and excludes it from reminders/access restrictions;
  **Disponibilizar** shows it again, keeping its existing response dates and activation.

- Course surveys and institution-wide surveys published on Site home.
- Native course activity dates and calendar events for survey opening/deadline;
  the administrative blocking date is not displayed in those public dates.
- Optional Dashboard activity links for existing site surveys, showing only
  the activity icon and survey name. This compact shortcut omits dates and descriptions;
  students see opening/deadline dates on the course activity and survey page.
- Anonymous or identified responses.
- Thirteen question types, including Likert matrices, rating scales,
  multiple choice, free text, numeric answers and course teacher selection.
- Dynamic question builder with duplication, ordering and JSON, CSV or Moodle Feedback XML import.
- Automatic notifications and configurable reminders.
- Optional access restriction for students with overdue mandatory surveys.
- Immediate access restoration after all required surveys are completed.
- Exemption rules for teachers, managers and other authorised roles.
- Cross-course dashboard with filters, KPIs, charts and comparisons.
- Survey reports with question statistics and response navigation.
- Excel, CSV, PDF and print exports.
- Individual and bulk survey creation and duplication.
- Moodle capabilities for read-only quality teams and custom roles.
- Permission-controlled survey preview that never stores a response.
- Native online response form in the official Moodle App, covering all
  supported question types and the same server-side validation as the web UI.
- Native **Pending Surveys** App home tab with progress, deadlines, blocking
  status and immediate refresh after submission.
- Push-ready Moodle notifications that open the relevant survey directly.
- Configurable institutional identity and support contacts.
- Activity completion, backup and restore support.
- Moodle Privacy API implementation for data discovery, export and deletion.
- Scheduled tasks for status transitions, reminders and temporary data purge.
- Optional restricted web service for approved integrations.

## Requirements

- Moodle 4.5 to Moodle 5.2.
- PHP 8.2 or later, subject to the requirements of the selected Moodle version.
- A database supported by the selected Moodle version. The plugin CI matrix
  targets MariaDB and PostgreSQL.
- Moodle cron configured to run at least once per minute.

## Installation

1. Download a release archive.
2. Confirm that the archive contains one top-level directory named
   `satisfactionsurvey`.
3. Install it from **Site administration > Plugins > Install plugins**, or
   copy the directory to `{moodleroot}/mod/satisfactionsurvey`.
4. Open **Site administration > Notifications** and complete the upgrade.
5. Review the plugin settings under **Site administration > Plugins >
   Activity modules > Survey**.
6. Confirm that Moodle cron is running.

Detailed instructions are available in [Installation](docs/INSTALLATION.md).

## Quick start

1. Turn editing on inside a course.
2. Select **Add an activity or resource > Survey**.
3. Configure the opening, blocking and closing dates.
4. Choose whether responses are anonymous and whether the survey is mandatory.
5. Save the activity and open the question builder.
6. Add or import questions, then publish the survey.
7. Open **Reports** to monitor participation and analyse results.

Site administrators and authorised quality staff can use **SIGAQ Dashboard**
to work across courses.

## Documentation

- [Documentation index](docs/README.md)
- [Installation and upgrade](docs/INSTALLATION.md)
- [Administration](docs/ADMINISTRATION.md)
- [User guide](docs/USER-GUIDE.md)
- [Privacy and data handling](docs/PRIVACY.md)
- [Support](SUPPORT.md)
- [Security policy](SECURITY.md)
- [Contributing](CONTRIBUTING.md)
- [Changelog](CHANGELOG.md)

Portuguese documentation is also included in the `docs/` directory.

## Privacy and anonymity

For anonymous surveys, answer content is stored without the respondent's user
id. A separate completion record is kept so that Moodle can determine whether
the user still has a pending mandatory survey. This record does not contain
the answers.

For identified surveys, the response is linked to the Moodle user. Optional IP
storage is disabled by default. Administrators should define a lawful basis,
retention period and access policy before collecting personal data.

See [Privacy and data handling](docs/PRIVACY.md) for details.

## Access control

SIGAQ Dashboard uses Moodle capabilities. Administrators can grant a role
access to the dashboard, reports or exports without granting permission to
create, edit, duplicate, move or delete surveys.

Users with the plugin's managepermissions capability (system managers by default) can manage permission profiles from the
SIGAQ permission management page.

## Optional web service

The bundled external service is disabled and restricted to explicitly
authorised users by default. Normal Moodle use, including the dashboard,
student submissions and scheduled notifications, does not require this
external service.

The official Moodle App uses Moodle's own mobile service to display the native
Pending Surveys area and submit its native response form. This is separate
from the optional bundled integration service and does not expose report or
management functions to the app. Push delivery uses Moodle's Airnotifier
message output and therefore requires that output to be configured by the
site administrator.

The native response form keeps administrator-authored formatted HTML outside
the App's Angular template compiler and binds each response to a stable scalar
property. This design follows the official remote-plugin form pattern and
supports Likert, choice, text, numeric and teacher/modality questions without
opening an embedded browser.

If push notifications do not arrive, open
`/mod/satisfactionsurvey/diagnose.php` with the plugin diagnose capability and enter the
student's user ID. The diagnostic verifies the Airnotifier installation and
access key, whether the Mobile output is enabled, and whether that account has
an active registered device. It can also queue a controlled test notification.
The student's App and operating-system notification preferences, the Moodle
App plan device limit, outbound HTTPS access and a working Moodle cron remain
site-level requirements outside the activity plugin.

Enable it only when an approved external integration requires it. Use
dedicated service accounts, HTTPS and short-lived or revocable tokens.

## Scope and limitations

SIGAQ Dashboard:

- does not replace the Moodle gradebook or academic assessment workflows;
- does not automatically evaluate staff or make institutional decisions;
- does not interpret free-text answers using artificial intelligence;
- does not provide a native offline workflow in the Moodle App;
- cannot globally replace the official App router or hide every cached native
  App page during a block; it enforces server requests, shows the blocking
  state and directs the student to the required survey;
- does not guarantee anonymity if administrators request identifying data
  inside the survey questions;
- displays anonymous aggregated results without enforcing a minimum response
  threshold, so institutions should define their own reporting policy.

## Support and issue reporting

Use the public issue tracker associated with the official source repository.
Do not publish passwords, access tokens, personal information or unredacted
production data in an issue.

See [SUPPORT.md](SUPPORT.md) for the information required in a support request.
Security vulnerabilities must be reported privately as described in
[SECURITY.md](SECURITY.md).

## Licence

SIGAQ Dashboard is licensed under the GNU General Public License, version 3 or
later. See [LICENSE](LICENSE).

Chart.js is bundled under the MIT licence. See
[THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md) and
[thirdpartylibs.xml](thirdpartylibs.xml).

## Author

Copyright 2026 Joaquim Pascoal Mulima Júnior.

## Maintainer contact

- Email: [joaquimmulima.ab@gmail.com](mailto:joaquimmulima.ab@gmail.com)
- Telephone and WhatsApp: [+258 84 200 8122](https://wa.me/258842008122)

These are the public product-maintainer contacts. Each Moodle installation can
configure its own institutional support contacts for students and staff.
