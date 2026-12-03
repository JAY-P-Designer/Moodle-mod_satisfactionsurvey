# Support

This document explains how to request help with SIGAQ Dashboard.

## Maintainer contact

- Maintainer: Joaquim Pascoal Mulima Júnior
- Email: [joaquimmulima.ab@gmail.com](mailto:joaquimmulima.ab@gmail.com)
- Telephone and WhatsApp: [+258 84 200 8122](https://wa.me/258842008122)

For technical support, email is the preferred channel because it preserves the
problem description, logs and follow-up history. Do not send passwords, access
tokens or identifiable survey responses through email or WhatsApp.

## Before requesting support

1. Confirm that the installed plugin release supports your Moodle version.
2. Read the [installation guide](docs/INSTALLATION.md) and the
   [administration guide](docs/ADMINISTRATION.md).
3. Purge Moodle caches.
4. Run Moodle cron and confirm that scheduled tasks are not failing.
5. Reproduce the problem with Moodle debugging enabled on a test environment.
6. Search the public issue tracker for an existing report.

## Information to include

Provide the following information in a support request:

- SIGAQ Dashboard release number;
- Moodle version and build number;
- PHP version;
- database type and version;
- browser and operating system, when the problem affects the interface;
- exact steps required to reproduce the problem;
- expected result and actual result;
- relevant error message and a sanitised stack trace;
- whether the problem also occurs with a standard Moodle theme;
- whether it occurs on a clean installation or only after an upgrade.

## Protect production data

Never include passwords, session identifiers, web service tokens, database
backups, private keys or identifiable survey responses in a public issue.

Replace names, email addresses, course identifiers and response content with
safe test data before attaching logs or screenshots.

## Security vulnerabilities

Do not report a suspected security vulnerability in a public issue. Follow
the private reporting process described in [SECURITY.md](SECURITY.md) and use
the maintainer email when a private repository security channel is unavailable.

## Supported releases

Security and defect fixes are provided for the latest stable plugin release.
When practical, reports from the immediately preceding stable release are
also investigated. Older releases may need to be upgraded before support can
be provided.

## Moodle configuration and custom development

General Moodle administration, server management, theme customisation and
third-party plugin conflicts are outside the standard plugin support scope.
They may still be relevant to diagnosis, but they must be reproduced before
they can be treated as a SIGAQ Dashboard defect.
