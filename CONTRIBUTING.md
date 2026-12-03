# Contributing to SIGAQ Dashboard

Contributions are welcome through the official source repository.

## Before starting

- Search existing issues and pull requests.
- Open an issue for a significant behavioural, database or interface change.
- Keep changes focused on one problem.
- Do not include production data or credentials.

## Development requirements

- A supported Moodle development environment.
- A PHP version supported by the target Moodle branch.
- Composer dependencies required by Moodle development tools.
- Node.js and Grunt for Moodle JavaScript and style checks.
- A test database isolated from production data.

## Coding standards

Contributions must follow Moodle coding, PHPDoc, Mustache, JavaScript,
accessibility, privacy and security standards.

Use the component name `mod_satisfactionsurvey` in namespaces, language
components, capabilities and database APIs. Public branding changes must not
rename the technical component or its database tables.

## Tests

New behaviour must include appropriate automated tests. Depending on the
change, this may include:

- PHPUnit tests for services, repositories, privacy and backup behaviour;
- Behat scenarios for complete user workflows;
- tests for MariaDB and PostgreSQL;
- tests for anonymous and identified survey modes;
- capability tests for administrator, quality, teacher and student roles;
- accessibility checks for keyboard and assistive technology use.

Run the plugin CI checks before opening a pull request:

```bash
moodle-plugin-ci phplint
moodle-plugin-ci phpcs --max-warnings 0
moodle-plugin-ci phpdoc --max-warnings 0
moodle-plugin-ci validate
moodle-plugin-ci savepoints
moodle-plugin-ci mustache
moodle-plugin-ci grunt --max-lint-warnings 0
moodle-plugin-ci phpunit --fail-on-warning
moodle-plugin-ci behat --profile chrome
```

## Database changes

- Update `db/install.xml` for new installations.
- Add an idempotent upgrade step to `db/upgrade.php`.
- Use a new integer version in `version.php`.
- Finish the step with the correct upgrade savepoint.
- Test both a clean installation and an upgrade from the previous release.
- Use Moodle database APIs and portable SQL.

## Language strings

User-facing text must use Moodle language strings. Add the English string to
`lang/en/satisfactionsurvey.php` and update the Portuguese translation when
the same interface is available in Portuguese.

## Pull request checklist

- The change has a clear issue or purpose.
- Moodle coding checks pass without warnings.
- Relevant PHPUnit and Behat tests pass.
- Upgrade and backup behaviour remain valid.
- Privacy metadata and export or deletion logic are updated when necessary.
- Documentation and `CHANGELOG.md` are updated.
- No secrets, generated test data or unrelated files are included.

## Licence

By contributing, you agree that your contribution is licensed under the GNU
General Public License, version 3 or later.
