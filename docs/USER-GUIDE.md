# User guide

## For survey managers and teachers

### Create a course survey

1. Open a course and turn editing on.
2. Select **Add an activity or resource > Survey**.
3. Enter the survey name and description.
4. Configure the response mode, dates, audience and completion rule.
5. Save the activity.
6. Open the question builder and add or import questions.
7. Review the survey with a test account before making it available.

### Question types

SIGAQ Dashboard supports:

- five-point and ten-point scales;
- Likert matrices;
- yes or no;
- single choice;
- multiple choice;
- dropdown lists;
- star ratings;
- short text;
- long text;
- comments;
- numeric answers;
- course teacher selection.

Question availability can depend on the survey destination and configuration.

### Import questions

Use the question builder import function with one of these formats:

- JSON or CSV exported by SIGAQ Dashboard;
- XML exported from a standard Moodle Feedback activity.

Moodle Feedback rating scales are converted to Likert matrices. Yes/no,
single-choice, multiple-choice, dropdown, short-text, long-text and numeric
items are mapped to the equivalent SIGAQ question type. Non-answerable labels
and page breaks are skipped; short labels are retained as section headings.

When importing CSV data, preserve the exact delimiter and quoting rules.
Fields containing semicolons, commas or line breaks must be quoted correctly.

Always review the preview count and question types before publishing imported
questions.

### View results

Open the activity and select **Reports**. Depending on permissions, the report
provides participation indicators, question statistics, charts, response
navigation and exports.

For anonymous surveys, do not combine filters or question content in a way
that attempts to re-identify respondents.

## For quality staff

Users with dashboard permission can open **SIGAQ Dashboard** from Moodle's
primary navigation.

The dashboard allows authorised quality staff to:

- filter surveys by institutional structure and dates;
- preview the full respondent form without saving an answer;
- compare participation and satisfaction indicators;
- open a selected survey report;
- export selected surveys;
- review course coverage.

Read-only quality access does not grant survey creation, editing, duplication,
movement, blocking or deletion unless the administrator explicitly grants the
corresponding capabilities.

The preview action validates required questions, but it does not store answers,
mark completion, change pending access or create a learner activity-view event.

## For respondents

### Open a survey

A survey may be opened from:

- the course page;
- the Moodle dashboard;
- a notification;
- the pending surveys page;
- a blocked course notice;
- an institution-wide survey notice.

When the respondent is already inside a blocked course, the response button
opens the pending survey for that course directly.

The official Moodle App provides a native online response form rather than an
"Open in browser" fallback. It supports the same question types and delegates
final validation and storage to the same server-side services as the web form.
The App home also includes a **Pending Surveys** tab showing progress,
deadlines and active restrictions. After submission it reloads the current
pending state immediately.

### Save and submit

Complete every required question and select **Submit response**. A successful
submission records completion and immediately recalculates pending access.

The **Cancel** action does not submit answers. For an institution-wide block,
leaving the required survey may return the user to the restricted flow or sign
the user out according to the configured action.

### Answer later

Before the blocking date, the pending notice may offer **Answer later**.
The next reminder time is configured by the site administrator and is not
shown to the respondent.

### Anonymous surveys

When the survey is anonymous, the plugin stores the answer content without the
Moodle user id. It separately stores that the user completed the survey so that
pending notices and access restrictions can be resolved.

Do not enter your name, email address, student number or other identifying
information in free-text answers unless the survey explicitly requires it.

### Need help?

Use the support contacts displayed in the survey interface. If an expected
teacher is missing, contact support instead of selecting an unrelated person.
