# Administration guide

## Purpose

SIGAQ Dashboard provides course and institution-wide satisfaction surveys,
central monitoring, reports, exports, notifications and optional access
restrictions for pending mandatory surveys.

The plugin should be governed by an institutional policy that defines survey
owners, eligible audiences, access to results, anonymity, retention and the
actions that may be taken from survey findings.

## Roles and capabilities

Access is controlled through Moodle capabilities. The main capabilities are:

| Capability | Purpose |
|---|---|
| `mod/satisfactionsurvey:addinstance` | Add a survey activity to a course |
| `mod/satisfactionsurvey:view` | View a survey activity |
| `mod/satisfactionsurvey:preview` | Preview the complete survey without saving a response |
| `mod/satisfactionsurvey:viewquestions` | Inspect survey questions without editing them |
| `mod/satisfactionsurvey:submit` | Submit a course survey response |
| `mod/satisfactionsurvey:submitglobal` | Submit an institution-wide survey |
| `mod/satisfactionsurvey:bereviewed` | Appear in the course teacher question |
| `mod/satisfactionsurvey:manage` | Manage survey settings |
| `mod/satisfactionsurvey:managequestions` | Manage survey questions |
| `mod/satisfactionsurvey:viewreports` | View survey reports |
| `mod/satisfactionsurvey:export` | Export report data |
| `mod/satisfactionsurvey:viewdashboard` | Open SIGAQ Dashboard |
| `mod/satisfactionsurvey:createfromdashboard` | Create individual or bulk surveys centrally |
| `mod/satisfactionsurvey:quickedit` | Use Quick edit |
| `mod/satisfactionsurvey:duplicatesurveys` | Duplicate surveys to courses or categories |
| `mod/satisfactionsurvey:sendreminders` | Preview and resend pending reminders |
| `mod/satisfactionsurvey:manageavailability` | Activate or deactivate surveys |
| `mod/satisfactionsurvey:manageblocking` | Force blocking or unblocking |
| `mod/satisfactionsurvey:managedates` | Shift survey dates in bulk |
| `mod/satisfactionsurvey:deletesurveys` | Permanently delete surveys |
| `mod/satisfactionsurvey:managenotifications` | Configure messages and notification timing |
| `mod/satisfactionsurvey:viewaudit` | View the SIGAQ audit log |
| `mod/satisfactionsurvey:exempt` | Remain exempt from course blocking |

Use separate roles when staff must analyse and export results without creating,
editing, moving, duplicating or deleting surveys.

Only site administrators can use the SIGAQ permission management page to
assign the dedicated Quality role or configure supported Moodle roles.

## Survey lifecycle

A survey normally moves through draft, active, blocked or closed states based
on its configuration and dates. Scheduled tasks update due states.

- **Draft:** prepared but not available for normal response.
- **Active:** open for eligible users.
- **Blocked:** mandatory and past its blocking date for pending users.
- **Closed:** no longer accepting responses.

If the site setting keeps restrictions after closing, pending users remain
restricted until they complete the required survey. Test this policy carefully
before enabling it in production.

## Course surveys

Course surveys are attached to a normal Moodle course. The eligible audience
is calculated from enrolment, status, role and optional group configuration.

When a course has one eligible teacher, the teacher question selects that
teacher automatically. When multiple eligible teachers exist, the respondent
can select the appropriate teacher or teachers according to the question
configuration and shared group rules.

## Institution-wide surveys

An institution-wide survey is created on Site home but can be opened directly
even when the normal Site home page is not used as the site's landing page.

Its optional restriction applies to eligible learners across normal Moodle
navigation. Teachers, managers, administrators and roles with the exemption
capability are excluded.

Use institution-wide blocking only after testing with representative accounts
and documenting an emergency disable procedure.

## Messages and reminders

Each communication type has its own configurable content and save action. The
administrator can configure notification timing, repetition and the interval
for **Answer later**.

Empty message fields use the plugin default. Administrators should review all
messages in both installed languages before production use.

## Dashboard and reports

The dashboard provides:

- active surveys, audience, responses, pending users and participation;
- status and participation charts;
- response trends;
- comparisons by course, survey, teacher or year;
- filters by period, category, course, survey, teacher, state and dates;
- a central survey list and audit history.

Reports provide question-level statistics, charts, response navigation and
exports. Access to dashboards, reports, exports and management actions is
independently controlled.

## Exports

Available output formats include Excel, CSV, PDF and print. Exported files may
contain personal or sensitive institutional data. Apply the same storage,
sharing and retention controls used for data downloaded from Moodle.

## Support contacts

Administrators can publish a telephone number, email address and WhatsApp
contact. These details are shown when a respondent cannot find an expected
teacher or needs help with a survey.

Use a monitored institutional support channel rather than a personal account
whenever possible.

## Privacy operations

The plugin implements Moodle's Privacy API. Moodle administrators can discover,
export and delete user data through the standard privacy tools.

Anonymous response content has no user id and is not returned as personal data
for a specific respondent. The completion record is personal data and remains
subject to export and deletion.

See [Privacy and data handling](PRIVACY.md).

## Backup and restore

Course backup can include the survey definition, questions, options and,
according to Moodle backup settings, user response data. Restores remap course,
group, question and user references where applicable.

Treat backups containing responses as sensitive data and protect them with
appropriate access controls and retention periods.

## Operational maintenance

Administrators should regularly review:

- failed scheduled tasks;
- audit activity and retention;
- rate-limit events;
- open surveys with invalid or outdated dates;
- support contacts;
- custom role permissions;
- old exports stored outside Moodle;
- plugin and Moodle security updates.
