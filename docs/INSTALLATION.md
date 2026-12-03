# Installation and upgrade

## Requirements

- Moodle 4.5 to Moodle 5.2.
- PHP 8.2 or later, within the requirements of the selected Moodle release.
- MariaDB or PostgreSQL supported by the selected Moodle release.
- Moodle cron running at least once per minute.
- Permission to install activity modules and complete Moodle upgrades.

Always test installation and upgrades in a staging environment before changing
a production site.

## Install from an archive

1. Back up the Moodle database, dataroot and application code.
2. Sign in as a site administrator.
3. Open **Site administration > Plugins > Install plugins**.
4. Upload the release archive.
5. Confirm that Moodle detects `mod_satisfactionsurvey` and that the archive
   contains one top-level directory named `satisfactionsurvey`.
6. Continue to **Site administration > Notifications**.
7. Review the environment checks and complete the database upgrade.
8. Purge Moodle caches.

## Install from the command line

Extract the directory to:

```text
{moodleroot}/mod/satisfactionsurvey
```

Then run:

```bash
php admin/cli/upgrade.php --non-interactive
php admin/cli/purge_caches.php
php admin/cli/cron.php
```

The web server must be able to read the plugin files. Follow the ownership and
permission policy already used by the Moodle installation.

## Initial configuration

### Datas e calendário (2.24.75)

- Na disciplina, active a opção nativa **Mostrar datas das actividades** para
  mostrar a abertura e a data limite por baixo do nome do inquérito, como nas
  outras actividades do Moodle. A data limite corresponde ao encerramento.
- Dentro do inquérito, as datas são apresentadas mesmo que a disciplina tenha
  essa opção desactivada. Quando as respostas ainda não abriram ou já encerraram,
  as datas acompanham o aviso de indisponibilidade.
- A data de bloqueio não é incluída nessas datas nem nos eventos do calendário;
  as regras administrativas de bloqueio continuam a funcionar.
- Depois da actualização, execute o cron para processar a tarefa de actualização
  dos eventos do calendário e incluir os inquéritos já existentes. Os eventos
  são apresentados nos dias de abertura e encerramento configurados.
- A edição 1.0.7 usa o build 2026110900, superior aos das edições anteriores, incluindo a 1.0.6 e a 2.24.79.

Open **Site administration > Plugins > Activity modules > Survey** and review:

- institution name and logo;
- public support phone, email and WhatsApp details;
- survey date timezone;
- behaviour after a survey closes;
- optional IP storage;
- submission, report and export rate limits;
- audit retention and optional audit IP storage.

Next, open **SIGAQ Dashboard > Manage messages and notifications** and review:

- new survey notification;
- pending survey reminder;
- blocked access notification;
- pending survey screen notice;
- blocked activity page;
- the **Answer later** interval.

## Scheduled tasks

Confirm that the following tasks are enabled and run successfully:

- survey state updates;
- pending survey reminders;
- expired temporary data purge.

The exact names are visible under **Site administration > Server > Tasks >
Scheduled tasks**. The task log must be reviewed after installation.

## Upgrade

1. Read `CHANGELOG.md` and the release notes.
2. Back up the site.
3. Put the site in maintenance mode when required by the local deployment
   process.
4. Replace the existing plugin directory with the new release. Do not merge
   files from different versions.
5. Run Moodle's upgrade process.
6. Purge caches and run cron.
7. Verify the dashboard, one course survey, one report and one export.
8. Disable maintenance mode.

Command-line example:

```bash
php admin/cli/maintenance.php --enable
php admin/cli/upgrade.php --non-interactive
php admin/cli/purge_caches.php
php admin/cli/cron.php
php admin/cli/maintenance.php --disable
```

## Post-installation verification

- Add a Survey activity to a test course.
- Add at least one question and submit a test response.
- Confirm activity completion when enabled.
- Confirm that a teacher can view reports but a student cannot.
- Generate an Excel or CSV export.
- Run cron and review the scheduled task logs.
- Create and restore a course backup containing the activity.
- Verify both anonymous and identified survey modes using test accounts.
- Confirm that dashboard access follows the assigned Moodle capabilities.

## Optional external service

The plugin's external service is disabled and restricted by default. It is not
required for ordinary Moodle operation.

When an approved integration requires it:

1. Enable Moodle web services and the required protocol.
2. Enable the SIGAQ service.
3. Add only dedicated, authorised service users.
4. Grant the minimum required capabilities.
5. Issue revocable tokens and store them securely.
6. Use HTTPS and monitor service activity.

## Uninstallation

Uninstalling the plugin removes its Moodle database tables and stored plugin
data. Export any legally required reports and complete a verified backup
before uninstalling.

Use **Site administration > Plugins > Plugins overview**, uninstall the
activity module and remove the `mod/satisfactionsurvey` directory only after
Moodle completes the uninstall process.

## Troubleshooting

### The activity does not appear in the activity chooser

- Confirm that installation completed without errors.
- Check that the activity module is enabled.
- Purge Moodle caches.
- Verify the user's `mod/satisfactionsurvey:addinstance` capability.

### Notifications or state changes are delayed

- Confirm that Moodle cron runs every minute.
- Check scheduled task logs.
- Confirm the configured timezone and survey dates.

### Dashboard access is denied

- Confirm the `mod/satisfactionsurvey:viewdashboard` capability in the system
  context.
- Confirm that a prohibited capability is not inherited from another role.

### Reports open but export is unavailable

- Confirm both `mod/satisfactionsurvey:viewreports` and
  `mod/satisfactionsurvey:export` in the relevant context.
- Check rate-limit settings and recent task or server errors.


### Revisão da pesquisa (1.0.3, build 2026102205)

Esta revisão substitui a função antiga de nomes pela API core_user\fields e
activa a pesquisa automática na consulta da situação do estudante e nas permissões individuais.
O Moodle deve concluir a actualização do plugin para renovar os módulos AMD
e os templates. Os dados e as configurações existentes são preservados.

### Nome da área (1.0.3, build 2026102206)

A área antes chamada «Simular estudante» passa a **Situação do estudante**
no painel, no título da página e nas configurações de comunicação.

### Publicação 1.0.4 (build 2026102209)

Inclui a definição de data e hora de abertura em massa da última revisão 1.0.3.
A versão pública e o build interno são incrementados em cada nova entrega.
A actualização desta revisão não altera tabelas, dados ou permissões.

### Publicação 1.0.5 (build 2026102210)

A operação «Definir datas» permite alterar abertura, bloqueio e fecho em massa.
Conclua a actualização no Moodle para renovar o formulário, os textos e o AMD.
Não há alteração de esquema; respostas e configurações existentes são mantidas.

### Publicação 1.0.6 (build 2026102700)

Corrige a análise de escalas guardadas como opções textuais. Conclua a
actualização no Moodle e abra o relatório: os indicadores são recalculados
sobre as respostas existentes. O cache anterior é reconhecido como obsoleto.
Não há alteração de esquema nem reescrita de respostas históricas.
