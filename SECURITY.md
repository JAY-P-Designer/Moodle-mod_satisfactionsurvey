# Security Policy

SIGAQ Dashboard handles survey responses, participation records and access
restrictions. Security reports are treated as confidential until a fix is
available.

## Supported version

Security fixes target the latest stable release. Administrators should keep
both Moodle and SIGAQ Dashboard updated and should test upgrades in a staging
environment before production deployment.

## Reporting a vulnerability

Report vulnerabilities privately to the maintainer through the private
security reporting channel of the official source repository.

If that channel is not available, email
[joaquimmulima.ab@gmail.com](mailto:joaquimmulima.ab@gmail.com) with the subject
`SIGAQ security report`. Do not create a public issue or use WhatsApp for
technical vulnerability details that could enable exploitation.

Include:

- affected plugin and Moodle versions;
- vulnerability type and affected capability or role;
- reproducible steps using test data;
- proof of concept, when safe;
- expected security boundary;
- possible impact;
- any suggested mitigation.

Do not access, modify or download data belonging to other users while testing.

## Coordinated disclosure

The maintainer will acknowledge a valid report, investigate it and coordinate
a release before public disclosure. Exact response and remediation times
depend on severity, reproducibility and release complexity.

Reporters are asked to allow reasonable time for a patch and supported upgrade
path to become available.

## Administrator security guidance

- Grant dashboard, report and export capabilities only to trusted roles.
- Keep survey management and report viewing capabilities separate where
  responsibilities require it.
- Leave IP storage disabled unless there is a documented lawful and operational
  need.
- Use HTTPS for all authenticated access.
- Keep the optional external service disabled unless it is required.
- Restrict web service users and rotate tokens regularly.
- Configure Moodle cron and review task failures.
- Protect database backups because they may contain identified responses.
- Review the audit log and data retention settings.
- Never use production responses in development or public support reports.

## Security design

The plugin uses Moodle capabilities and contexts, session key validation for
state-changing browser operations, parameter validation, prepared database
queries, rate limiting for sensitive operations and the Moodle File API.

Security controls must still be validated on every supported Moodle release
as part of the release process.
