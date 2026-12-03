# Moodle Marketplace listing draft

This document provides reusable English copy for the Moodle Marketplace
listing. Final URLs, support contacts, screenshots and commercial terms must be
added when the official repository and vendor profile are available.

## Plugin name

SIGAQ Dashboard

## Component

`mod_satisfactionsurvey`

## Activity name

Survey

## Short description

Create course and institution-wide satisfaction surveys with notifications,
optional pending-access restrictions, analytics, role-based reports and
professional Excel, CSV and PDF exports.

## Full description

SIGAQ Dashboard is a native Moodle activity plugin for institutional quality
and satisfaction surveys. It supports anonymous and identified responses,
course surveys, institution-wide surveys, automatic reminders, configurable
access restrictions and immediate access restoration after completion.

Teachers can build surveys with thirteen question types, including Likert
matrices and course teacher selection. Authorised quality teams can monitor
participation, compare results, open question-level reports and export selected
surveys without receiving permission to create, modify or delete activities.

The plugin integrates with Moodle roles and capabilities, activity completion,
scheduled tasks, backup and restore, Privacy API and events. Its optional web
service is restricted and disabled by default.

## Key features

- Course and institution-wide surveys.
- Anonymous and identified response modes.
- Thirteen question types and a dynamic question builder.
- Individual and bulk creation or duplication.
- Automatic messages, reminders and administrator-defined snooze interval.
- Optional course-level or institution-wide pending-access restrictions.
- Student, teacher, manager and administrator exemption rules.
- Filterable SIGAQ Dashboard with KPIs, charts and comparisons.
- Question-level statistics and response navigation.
- Excel, CSV, PDF and print exports.
- Fine-grained Moodle capabilities and a read-only Quality profile.
- Privacy API, backup, restore, activity completion and scheduled tasks.
- English and Portuguese interfaces.

## Intended users

- higher education institutions;
- schools and training organisations;
- institutional quality departments;
- academic managers;
- course coordinators and teachers.

## Requirements

- Moodle 4.5 to Moodle 5.2.
- PHP and database versions supported by the selected Moodle release.
- Moodle cron running regularly.

## Privacy summary

Anonymous answer content is stored without the respondent's Moodle user id. A
separate completion record is used for pending and access logic. Identified
surveys link the response to the user. The plugin implements Moodle Privacy API
metadata, discovery, export and deletion interfaces.

Deploying institutions remain responsible for lawful basis, survey design,
access rules, retention periods and downloaded report files.

## Limitations

- The plugin does not replace the Moodle gradebook.
- It does not automatically evaluate employees or make decisions.
- It does not use artificial intelligence to interpret free text.
- It does not enforce a minimum anonymous reporting group size.
- It does not provide a native offline Moodle App workflow.
- The official Moodle App provides a native pending-survey area and online
  response form; an active connection is required to load and submit answers.
- A standard server plugin cannot replace the official Moodle App router, so
  access restrictions are enforced on server requests and clearly presented
  in the plugin's App screens, but cannot hide every cached App screen.

## Licence

GNU General Public License, version 3 or later.

## Author and ownership

Developed independently by Joaquim Pascoal Mulima Júnior. Testing or deployment
by an institution does not transfer ownership and does not imply endorsement by
Moodle HQ.

## Maintainer contact

- Email: [joaquimmulima.ab@gmail.com](mailto:joaquimmulima.ab@gmail.com)
- Telephone and WhatsApp: [+258 84 200 8122](https://wa.me/258842008122)

## Repository fields to complete

- Source repository URL: pending.
- Public issue tracker URL: pending.
- Documentation URL: pending.
- Security reporting URL: pending.
- Support email: `joaquimmulima.ab@gmail.com`.
- Support telephone and WhatsApp: `+258 84 200 8122`.
- Commercial listing terms: pending.

## Screenshot plan

Prepare current, anonymised screenshots in English at a consistent desktop
resolution:

1. SIGAQ Dashboard summary and filters.
2. Survey management list.
3. Question builder with the question palette.
4. Likert question response page.
5. Student pending survey notice.
6. Course blocked page.
7. Survey report and question statistics.
8. Excel or PDF export preview.
9. Quality user permission assignment.
10. Message and notification configuration tabs.

Do not include real names, email addresses, student numbers, private course
codes or identifiable answers.
