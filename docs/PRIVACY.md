# Privacy and data handling

This document describes the plugin's technical data handling. It is not a
replacement for the privacy notice, lawful basis, retention schedule or data
protection assessment required by the deploying institution.

## Data categories

Depending on configuration, SIGAQ Dashboard may store:

- survey definitions and the user who modified them;
- identified response headers;
- anonymous response headers without a Moodle user id;
- answer content;
- completion records used for pending and blocking logic;
- response drafts;
- popup dismissal times;
- rate-limit counters;
- audit records;
- selected course teacher identifiers;
- temporary chart images used during export;
- user preferences for dashboard filters and reminders.

## Anonymous surveys

For an anonymous survey, the response content is stored with `userid = 0`.
The answer record is therefore not linked to the respondent's Moodle account.

A separate completion record stores the real user id and survey id. This is
required to prevent repeated submissions, stop reminders and restore access.
The completion record does not contain the answers.

Anonymous survey content cannot be exported or deleted as the personal data of
a specific respondent because the plugin does not retain that link.

Anonymity can still be weakened by survey design. Administrators must avoid
unnecessary identity questions, unique combinations of demographic fields and
free-text requests that invite identifying information.

## Identified surveys

For an identified survey, the response header contains the respondent's Moodle
user id. The answers are connected to that response and are personal data.

Optional response IP storage is disabled by default. If enabled, the deploying
institution must document why it is necessary and how long it is retained.

## Teacher selection questions

A teacher answer stores the selected teacher's Moodle user id and may store the
teaching modality. This is personal data about the selected teacher even when
the respondent's survey is anonymous.

## Moodle Privacy API

The plugin implements metadata, context discovery, user discovery, data export,
user deletion, bulk deletion and user preference export interfaces.

Standard Moodle privacy tools can therefore process identified response data,
completion data, drafts, preferences and other linked records.

## Audit records

Audit records support accountability and security. When a user deletion request
is processed, audit information is pseudonymised where retention is required
for integrity rather than silently rewriting historical activity.

Administrators must configure an appropriate audit retention period.

## Reports and exports

Report access is controlled by Moodle capabilities. Export permission is
separate from report viewing permission.

Downloaded Excel, CSV and PDF files are outside Moodle's direct control. The
recipient is responsible for secure storage, authorised sharing and deletion.

## Backups

Moodle backups may include personal data and responses when user data is
included. Backup files must be protected, retained and destroyed according to
the institution's backup and privacy policies.

## Recommended governance decisions

Before production use, define:

- the lawful basis and purpose of each survey;
- whether responses are anonymous or identified;
- who can create surveys;
- who can view and export results;
- the minimum group size for reporting anonymous results;
- how long responses, completion records, audit logs and exports are kept;
- how data subject requests are handled;
- how incidents and accidental disclosure are reported;
- when access blocking is appropriate and how emergency access is restored.

## Data minimisation

- Collect only information needed for the documented survey purpose.
- Prefer anonymous surveys when identity is unnecessary.
- Avoid IP storage unless it is justified.
- Avoid unnecessary free-text identity fields.
- Limit export permission.
- Delete obsolete exports and test data.
- Never copy production responses into development environments.

