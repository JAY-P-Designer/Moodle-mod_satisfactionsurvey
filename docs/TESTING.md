# Testing and release verification

SIGAQ Dashboard includes PHPUnit tests, Behat scenarios and a
`moodle-plugin-ci` GitHub Actions workflow.

## Automated coverage areas

- installation lifecycle and generator behaviour;
- repositories and services;
- anonymous and identified submission;
- pending surveys and access restrictions;
- question builder and Likert matrices;
- course teacher selection;
- reports and Excel export;
- external functions and rate limiting;
- Moodle events;
- Privacy API export and deletion;
- backup and restore;
- scheduled state and retention tasks;
- dashboard output.

## Local PHPUnit

Initialise Moodle PHPUnit, then run:

```bash
vendor/bin/phpunit mod/satisfactionsurvey/tests/
```

Privacy and backup tests can be run separately:

```bash
vendor/bin/phpunit mod/satisfactionsurvey/tests/privacy/
vendor/bin/phpunit mod/satisfactionsurvey/tests/backup_restore_test.php
```

## Local Behat

After preparing the Moodle Behat environment, run:

```bash
vendor/bin/behat --tags="@mod_satisfactionsurvey"
```

JavaScript scenarios require a supported Selenium or browser-driver setup.

## CI matrix

The included workflow targets supported Moodle branches with PHP 8.2, 8.3 and
8.4, using MariaDB and PostgreSQL. The release must not be published until all
required matrix jobs are green.

## Manual release checks

- clean installation;
- upgrade from the previous supported release;
- uninstall and reinstall on a test site;
- course backup and restore;
- anonymous and identified submissions;
- one-teacher and multiple-teacher courses;
- course and institution-wide surveys;
- notification, reminder and blocking dates;
- read-only quality role;
- Excel, CSV, PDF and print exports;
- light and dark themes;
- keyboard navigation and visible focus;
- standard Moodle theme reproduction;
- mobile-width browser layout.
- official Moodle App: open, answer and submit course and institution-wide
  surveys, including hidden Site home activities;
- Moodle App: required validation, anonymous completion, one-teacher automatic
  selection and multiple-teacher selection;
- Moodle App: completed, outside-response-window and no-access states.
- Moodle App: compiler-safe template rendering with formatted introductions,
  question descriptions and special characters in labels/placeholders.
- Moodle App: answer-envelope construction for Likert, multiple choice,
  numeric, text and single/multiple teacher questions.
- Moodle App: Pending Surveys home tab, pull-to-refresh, direct opening from
  notifications and immediate pending-state refresh after submission.
- Moodle App: push delivery when Airnotifier is configured, plus e-mail and
  in-app notification fallback when it is not.
- Administrator diagnostic: Airnotifier installed/configured/enabled state,
  registered device count and controlled push test for a selected user.

The Portuguese technical test guide remains available in
[`TESTES.md`](TESTES.md).
