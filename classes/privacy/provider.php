<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace mod_satisfactionsurvey\privacy;

use context;
use context_module;
use context_user;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_satisfactionsurvey\question\teacher as teacher_question;
use stdClass;

/**
 * Privacy provider for mod_satisfactionsurvey.
 *
 * Anonymity contract, respected throughout this provider: a response whose
 * survey is anonymous is stored with userid = 0 and is therefore never
 * personal data of an identifiable user - it is not exported or deleted "for
 * a user" because it carries no link to one. The satisfactionsurvey_completed
 * table is different: it always stores a real userid (that is its entire
 * purpose - proving participation for the pending/blocking logic without
 * exposing content) and IS personal data that must be exported and deleted
 * like any other.
 *
 * Two kinds of context hold personal data for this plugin:
 * - CONTEXT_MODULE: identified responses, answers, completion records,
 *   teachers selected in answers and temporary chart snapshots of one survey.
 * - CONTEXT_USER: data not tied to any single activity - popup dismissals,
 *   rate-limit counters and site-wide user preferences.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider,
    core_userlist_provider {
    /**
     * Describe the personal data stored by this plugin.
     *
     * @param collection $collection The collection to add metadata to.
     * @return collection The updated collection.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('satisfactionsurvey', [
            'teacherid' => 'privacy:metadata:survey:teacherid',
            'usermodified' => 'privacy:metadata:survey:usermodified',
            'timemodified' => 'privacy:metadata:survey:timemodified',
        ], 'privacy:metadata:survey');

        $collection->add_database_table('satisfactionsurvey_response', [
            'surveyid' => 'privacy:metadata:response:surveyid',
            'userid' => 'privacy:metadata:response:userid',
            'anonhash' => 'privacy:metadata:response:anonhash',
            'ip' => 'privacy:metadata:response:ip',
            'timecreated' => 'privacy:metadata:response:timecreated',
        ], 'privacy:metadata:response');

        $collection->add_database_table('satisfactionsurvey_answer', [
            'responseid' => 'privacy:metadata:answer:responseid',
            'questionid' => 'privacy:metadata:answer:questionid',
            'value' => 'privacy:metadata:answer:value',
            'numericvalue' => 'privacy:metadata:answer:numericvalue',
        ], 'privacy:metadata:answer');

        $collection->add_database_table('satisfactionsurvey_completed', [
            'surveyid' => 'privacy:metadata:completed:surveyid',
            'userid' => 'privacy:metadata:completed:userid',
            'timecompleted' => 'privacy:metadata:completed:timecompleted',
        ], 'privacy:metadata:completed');

        $collection->add_database_table('satisfactionsurvey_draft', [
            'surveyid' => 'privacy:metadata:draft:surveyid',
            'userid' => 'privacy:metadata:draft:userid',
            'data' => 'privacy:metadata:draft:data',
            'timecreated' => 'privacy:metadata:draft:timecreated',
            'timemodified' => 'privacy:metadata:draft:timemodified',
        ], 'privacy:metadata:draft');

        $collection->add_database_table('satisfactionsurvey_dismissal', [
            'userid' => 'privacy:metadata:dismissal:userid',
            'timedismissed' => 'privacy:metadata:dismissal:timedismissed',
        ], 'privacy:metadata:dismissal');

        $collection->add_database_table('satisfactionsurvey_ratelimit', [
            'userid' => 'privacy:metadata:ratelimit:userid',
            'action' => 'privacy:metadata:ratelimit:action',
            'windowstart' => 'privacy:metadata:ratelimit:windowstart',
            'requests' => 'privacy:metadata:ratelimit:requests',
        ], 'privacy:metadata:ratelimit');

        $collection->add_database_table('satisfactionsurvey_audit', [
            'userid' => 'privacy:metadata:audit:userid',
            'action' => 'privacy:metadata:audit:action',
            'objecttype' => 'privacy:metadata:audit:objecttype',
            'objectid' => 'privacy:metadata:audit:objectid',
            'details' => 'privacy:metadata:audit:details',
            'ip' => 'privacy:metadata:audit:ip',
            'timecreated' => 'privacy:metadata:audit:timecreated',
        ], 'privacy:metadata:audit');

        $collection->add_subsystem_link(
            'core_files',
            [],
            'privacy:metadata:core_files'
        );

        $collection->add_user_preference(
            'mod_satisfactionsurvey_lastreminder',
            'privacy:metadata:preference:lastreminder'
        );
        $collection->add_user_preference(
            'mod_satisfactionsurvey_dashboardfilters',
            'privacy:metadata:preference:dashboardfilters'
        );
        $collection->add_user_preference(
            'mod_satisfactionsurvey_pending_lastcheck',
            'privacy:metadata:preference:pendinglastcheck'
        );

        return $collection;
    }

    // ------------------------------------------------------------------
    // Get_contexts_for_userid.
    // ------------------------------------------------------------------.

    /**
     * Every context holding personal data of one user.
     *
     * @param int $userid The user id.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();

        // Module contexts: identified responses, completion records, or the
        // user is the survey's responsible teacher or owns chart snapshots.
        $sql = "SELECT ctx.id
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'satisfactionsurvey'
                  JOIN {satisfactionsurvey} s ON s.id = cm.instance
                  JOIN {context} ctx ON ctx.instanceid = cm.id
                       AND ctx.contextlevel = :contextmodule
                 WHERE s.teacherid = :teacherid1
                    OR s.usermodified = :usermodified
                    OR EXISTS (SELECT 1 FROM {satisfactionsurvey_response} r
                                WHERE r.surveyid = s.id AND r.userid = :responseuserid)
                    OR EXISTS (SELECT 1 FROM {satisfactionsurvey_completed} c
                                WHERE c.surveyid = s.id AND c.userid = :completeduserid)
                    OR EXISTS (SELECT 1 FROM {satisfactionsurvey_draft} d
                                WHERE d.surveyid = s.id AND d.userid = :draftuserid)
                    OR EXISTS (SELECT 1 FROM {files} f
                                WHERE f.contextid = ctx.id
                                  AND f.component = :filecomponent
                                  AND f.filearea = :filearea
                                  AND f.itemid = :fileuserid)";
        $contextlist->add_from_sql($sql, [
            'contextmodule' => CONTEXT_MODULE,
            'teacherid1' => $userid,
            'usermodified' => $userid,
            'responseuserid' => $userid,
            'completeduserid' => $userid,
            'draftuserid' => $userid,
            'filecomponent' => 'mod_satisfactionsurvey',
            'filearea' => 'chartimages',
            'fileuserid' => $userid,
        ]);

        // A teacher selected inside a dynamic Teacher answer is personal
        // data about that teacher, even when the respondent is anonymous.
        // Canonical values are compact JSON; the second comparison preserves
        // discovery of the legacy single-id representation.
        $teachermatch = $DB->sql_like('a.value', ':teacherpattern', false)
            . ' OR ' . $DB->sql_like('a.value', ':legacyteacher', false);
        $teacherneedle = $DB->sql_like_escape('"teacherid":' . $userid . ',');
        $contextlist->add_from_sql(
            "SELECT DISTINCT ctx.id
               FROM {satisfactionsurvey_answer} a
               JOIN {satisfactionsurvey_question} q ON q.id = a.questionid
               JOIN {satisfactionsurvey} s ON s.id = q.surveyid
               JOIN {course_modules} cm ON cm.instance = s.id
               JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
               JOIN {context} ctx ON ctx.instanceid = cm.id
                    AND ctx.contextlevel = :teachercontextmodule
              WHERE q.qtype = :teacherqtype
                AND ($teachermatch)",
            [
                'teacherpattern' => '%' . $teacherneedle . '%',
                'legacyteacher' => $DB->sql_like_escape((string) $userid),
                'modulename' => 'satisfactionsurvey',
                'teachercontextmodule' => CONTEXT_MODULE,
                'teacherqtype' => 'teacher',
            ]
        );
        $draftteachermatch = $DB->sql_like('d.data', ':draftteacherpattern', false);
        // Draft data stores the Teacher answer as a JSON string inside JSON,
        // so its quotes are preceded by a literal backslash. LIKE treats a
        // single backslash as the escape character, so it must be doubled.
        $draftteacherneedle = $DB->sql_like_escape('\\\\"teacherid\\\\":' . $userid . ',');
        $contextlist->add_from_sql(
            "SELECT DISTINCT ctx.id
               FROM {satisfactionsurvey_draft} d
               JOIN {satisfactionsurvey} s ON s.id = d.surveyid
               JOIN {course_modules} cm ON cm.instance = s.id
               JOIN {modules} m ON m.id = cm.module AND m.name = :draftmodulename
               JOIN {context} ctx ON ctx.instanceid = cm.id
                    AND ctx.contextlevel = :draftcontextmodule
              WHERE $draftteachermatch",
            [
                'draftteacherpattern' => '%' . $draftteacherneedle . '%',
                'draftmodulename' => 'satisfactionsurvey',
                'draftcontextmodule' => CONTEXT_MODULE,
            ]
        );

        // User context: dismissals, rate-limit counters, preferences. Only
        // added when at least one such record actually exists.
        $hasuserdata = $DB->record_exists(
            'satisfactionsurvey_dismissal',
            ['userid' => $userid]
        )
            || $DB->record_exists('satisfactionsurvey_ratelimit', ['userid' => $userid])
            || $DB->record_exists('satisfactionsurvey_audit', ['userid' => $userid])
            || $DB->record_exists('satisfactionsurvey_audit', [
                'objecttype' => 'user', 'objectid' => $userid,
            ])
            || get_user_preferences('mod_satisfactionsurvey_lastreminder', false, $userid) !== false
            || get_user_preferences('mod_satisfactionsurvey_dashboardfilters', false, $userid) !== false
            || get_user_preferences('mod_satisfactionsurvey_pending_lastcheck', false, $userid) !== false;
        if ($hasuserdata) {
            $contextlist->add_user_context($userid);
        }

        return $contextlist;
    }

    // ------------------------------------------------------------------
    // Get_users_in_context.
    // ------------------------------------------------------------------.

    /**
     * Every user with personal data in one context.
     *
     * @param userlist $userlist The userlist to add users to.
     */
    public static function get_users_in_context(userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();

        if ($context instanceof context_module) {
            $cm = get_coursemodule_from_id('satisfactionsurvey', $context->instanceid);
            if (!$cm) {
                return;
            }
            $params = ['surveyid' => $cm->instance];

            $userlist->add_from_sql(
                'userid',
                "SELECT teacherid FROM {satisfactionsurvey}
                  WHERE id = :surveyid AND teacherid IS NOT NULL",
                $params
            );
            $userlist->add_from_sql(
                'userid',
                "SELECT usermodified FROM {satisfactionsurvey}
                  WHERE id = :surveyid AND usermodified > 0",
                $params
            );
            $userlist->add_from_sql(
                'userid',
                "SELECT userid FROM {satisfactionsurvey_response}
                  WHERE surveyid = :surveyid AND userid > 0",
                $params
            );
            $userlist->add_from_sql(
                'userid',
                "SELECT userid FROM {satisfactionsurvey_completed}
                  WHERE surveyid = :surveyid",
                $params
            );
            $userlist->add_from_sql(
                'userid',
                "SELECT userid FROM {satisfactionsurvey_draft}
                  WHERE surveyid = :surveyid",
                $params
            );
            $userlist->add_from_sql(
                'userid',
                "SELECT DISTINCT itemid AS userid
                   FROM {files}
                  WHERE contextid = :contextid
                    AND component = :component
                    AND filearea = :filearea
                    AND itemid > 0",
                [
                    'contextid' => $context->id,
                    'component' => 'mod_satisfactionsurvey',
                    'filearea' => 'chartimages',
                ]
            );

            // Teacher ids are stored inside the canonical JSON value, so
            // they are decoded rather than extracted with database-specific
            // JSON functions. This keeps the provider portable across every
            // database supported by Moodle.
            $teachervalues = $DB->get_fieldset_sql(
                "SELECT a.value
                   FROM {satisfactionsurvey_answer} a
                   JOIN {satisfactionsurvey_question} q ON q.id = a.questionid
                  WHERE q.surveyid = :teachersurveyid
                    AND q.qtype = :teacherqtype",
                ['teachersurveyid' => $cm->instance, 'teacherqtype' => 'teacher']
            );
            $teacherids = [];
            foreach ($teachervalues as $value) {
                foreach (teacher_question::decode_value($value) as $selection) {
                    $teacherids[(int) $selection['teacherid']] = true;
                }
            }
            foreach (array_keys($teacherids) as $teacherid) {
                $userlist->add_user($teacherid);
            }

            $teacherquestionids = $DB->get_fieldset_select(
                'satisfactionsurvey_question',
                'id',
                'surveyid = :surveyid AND qtype = :qtype',
                [
                    'surveyid' => $cm->instance,
                    'qtype' => 'teacher',
                ]
            );
            if ($teacherquestionids) {
                $draftvalues = $DB->get_fieldset_select(
                    'satisfactionsurvey_draft',
                    'data',
                    'surveyid = :surveyid',
                    ['surveyid' => $cm->instance]
                );
                foreach ($draftvalues as $draftvalue) {
                    foreach (
                        self::decode_teacher_draft(
                            (string) $draftvalue,
                            $teacherquestionids
                        ) as $selection
                    ) {
                        $userlist->add_user((int) $selection['teacherid']);
                    }
                }
            }
            return;
        }

        if ($context instanceof context_user) {
            $userid = $context->instanceid;
            if (
                $DB->record_exists('satisfactionsurvey_dismissal', ['userid' => $userid])
                    || $DB->record_exists('satisfactionsurvey_ratelimit', ['userid' => $userid])
                    || $DB->record_exists('satisfactionsurvey_audit', ['userid' => $userid])
                    || $DB->record_exists('satisfactionsurvey_audit', [
                        'objecttype' => 'user', 'objectid' => $userid,
                    ])
                    || get_user_preferences('mod_satisfactionsurvey_lastreminder', false, $userid) !== false
                    || get_user_preferences('mod_satisfactionsurvey_dashboardfilters', false, $userid) !== false
                    || get_user_preferences('mod_satisfactionsurvey_pending_lastcheck', false, $userid) !== false
            ) {
                $userlist->add_user($userid);
            }
        }
    }

    // ------------------------------------------------------------------
    // Export_user_data.
    // ------------------------------------------------------------------.

    /**
     * Export all personal data for the approved contexts of one user.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_module) {
                self::export_module_context($context, $userid);
            } else if (
                $context instanceof context_user
                    && $context->instanceid == $userid
            ) {
                self::export_user_context($userid);
            }
        }
    }

    /**
     * Export the survey-scoped personal data of one user in one module context.
     *
     * @param context_module $context The module context.
     * @param int $userid The user id.
     */
    private static function export_module_context(context_module $context, int $userid): void {
        global $DB;
        $cm = get_coursemodule_from_id('satisfactionsurvey', $context->instanceid);
        if (!$cm) {
            return;
        }
        $survey = $DB->get_record('satisfactionsurvey', ['id' => $cm->instance]);
        if (!$survey) {
            return;
        }
        $subcontext = [get_string('pluginname', 'mod_satisfactionsurvey'),
            format_string($survey->name)];

        if ((int) $survey->teacherid === $userid) {
            writer::with_context($context)->export_data(
                array_merge($subcontext, [get_string('privacy:role', 'mod_satisfactionsurvey')]),
                (object) ['role' => get_string('teacherid', 'mod_satisfactionsurvey')]
            );
        }
        if ((int) $survey->usermodified === $userid) {
            writer::with_context($context)->export_data(
                array_merge($subcontext, [get_string('privacy:lastmodifier', 'mod_satisfactionsurvey')]),
                (object) ['userid' => $userid,
                'timemodified' => transform::datetime((int) $survey->timemodified)]
            );
        }

        // Identified responses only: anonymous responses (userid = 0) carry
        // no link to this or any user and are therefore never exported here.
        $responses = $DB->get_records(
            'satisfactionsurvey_response',
            ['surveyid' => $survey->id, 'userid' => $userid]
        );
        foreach ($responses as $response) {
            $answers = $DB->get_records_sql(
                "SELECT a.*, q.name AS questionname
                   FROM {satisfactionsurvey_answer} a
                   JOIN {satisfactionsurvey_question} q ON q.id = a.questionid
                  WHERE a.responseid = :responseid",
                ['responseid' => $response->id]
            );
            $answerdata = [];
            foreach ($answers as $answer) {
                $answerdata[] = (object) [
                    'question' => format_string($answer->questionname),
                    'value' => $answer->value,
                ];
            }
            writer::with_context($context)->export_data(
                array_merge($subcontext, [get_string('privacy:responses', 'mod_satisfactionsurvey'),
                    (string) $response->id]),
                (object) [
                    'timecreated' => transform::datetime((int) $response->timecreated),
                    'ip' => $response->ip,
                    'answers' => $answerdata,
                ]
            );
        }

        $completed = $DB->get_record(
            'satisfactionsurvey_completed',
            ['surveyid' => $survey->id, 'userid' => $userid]
        );
        if ($completed) {
            writer::with_context($context)->export_data(
                array_merge($subcontext, [get_string('privacy:completion', 'mod_satisfactionsurvey')]),
                (object) ['timecompleted' =>
                transform::datetime((int) $completed->timecompleted)]
            );
        }

        $draft = $DB->get_record(
            'satisfactionsurvey_draft',
            ['surveyid' => $survey->id, 'userid' => $userid]
        );
        if ($draft) {
            writer::with_context($context)->export_data(
                array_merge($subcontext, [get_string('privacy:draft', 'mod_satisfactionsurvey')]),
                (object) ['data' => $draft->data,
                    'timecreated' => transform::datetime((int) $draft->timecreated),
                'timemodified' => transform::datetime((int) $draft->timemodified)]
            );
        }

        $teachermentions = array_merge(
            self::get_teacher_mentions((int) $survey->id, $userid),
            self::get_teacher_draft_mentions((int) $survey->id, $userid)
        );
        if ($teachermentions) {
            writer::with_context($context)->export_data(
                array_merge(
                    $subcontext,
                    [get_string('privacy:teachermentions', 'mod_satisfactionsurvey')]
                ),
                (object) ['selections' => $teachermentions]
            );
        }

        // Chart snapshots are uploaded by the exporting user and use that
        // userid as itemid. Export only this user's files from the activity.
        writer::with_context($context)->export_area_files(
            array_merge($subcontext, [get_string('privacy:chartimages', 'mod_satisfactionsurvey')]),
            'mod_satisfactionsurvey',
            'chartimages',
            $userid
        );
    }

    /**
     * Return occurrences where a survey answer identifies one teacher.
     *
     * Only the teacher selection, its question and source are returned. The
     * respondent identity, exact submission time and unrelated answer content
     * are deliberately excluded, preserving anonymous-response guarantees.
     *
     * @param int $surveyid Survey id.
     * @param int $teacherid Selected teacher user id.
     * @return stdClass[] Export-ready teacher selections.
     */
    private static function get_teacher_mentions(int $surveyid, int $teacherid): array {
        global $DB;
        $records = $DB->get_records_sql(
            "SELECT a.id, a.value, q.name AS questionname
               FROM {satisfactionsurvey_answer} a
               JOIN {satisfactionsurvey_question} q ON q.id = a.questionid
              WHERE q.surveyid = :surveyid
                AND q.qtype = :qtype
           ORDER BY a.id",
            ['surveyid' => $surveyid, 'qtype' => 'teacher']
        );
        $mentions = [];
        foreach ($records as $record) {
            foreach (teacher_question::decode_value($record->value) as $selection) {
                if ((int) $selection['teacherid'] !== $teacherid) {
                    continue;
                }
                $mentions[] = (object) [
                    'question' => format_string($record->questionname),
                    'modality' => teacher_question::modality_label($selection['mode']),
                    'source' => get_string(
                        'privacy:teachersource:response',
                        'mod_satisfactionsurvey'
                    ),
                ];
            }
        }
        return $mentions;
    }

    /**
     * Return occurrences where a provisional draft identifies one teacher.
     *
     * @param int $surveyid Survey id.
     * @param int $teacherid Selected teacher user id.
     * @return stdClass[] Export-ready draft selections.
     */
    private static function get_teacher_draft_mentions(int $surveyid, int $teacherid): array {
        global $DB;
        $questions = $DB->get_records_select(
            'satisfactionsurvey_question',
            'surveyid = :surveyid AND qtype = :qtype',
            [
                'surveyid' => $surveyid,
                'qtype' => 'teacher',
            ],
            '',
            'id, name'
        );
        if (!$questions) {
            return [];
        }
        $drafts = $DB->get_records('satisfactionsurvey_draft', ['surveyid' => $surveyid]);
        $mentions = [];
        foreach ($drafts as $draft) {
            foreach (
                self::decode_teacher_draft(
                    (string) $draft->data,
                    array_keys($questions)
                ) as $selection
            ) {
                if ((int) $selection['teacherid'] !== $teacherid) {
                    continue;
                }
                $questionid = (int) $selection['questionid'];
                $mentions[] = (object) [
                    'question' => format_string($questions[$questionid]->name),
                    'modality' => teacher_question::modality_label($selection['mode']),
                    'source' => get_string(
                        'privacy:teachersource:draft',
                        'mod_satisfactionsurvey'
                    ),
                ];
            }
        }
        return $mentions;
    }

    /**
     * Decode Teacher values nested inside a server draft.
     *
     * @param string $data Encoded draft object keyed by q{questionid}.
     * @param int[] $teacherquestionids Valid Teacher question ids.
     * @return array<int, array{questionid: int, teacherid: int, mode: string}>
     */
    private static function decode_teacher_draft(string $data, array $teacherquestionids): array {
        $decoded = json_decode($data, true);
        if (!is_array($decoded)) {
            return [];
        }
        $validids = array_fill_keys(array_map('intval', $teacherquestionids), true);
        $selections = [];
        foreach ($decoded as $key => $value) {
            if (!preg_match('/^q([1-9][0-9]*)$/', (string) $key, $matches)) {
                continue;
            }
            $questionid = (int) $matches[1];
            if (!isset($validids[$questionid])) {
                continue;
            }
            foreach (teacher_question::decode_value($value) as $selection) {
                $selection['questionid'] = $questionid;
                $selections[] = $selection;
            }
        }
        return $selections;
    }

    /**
     * Export the plugin-wide (non-module-scoped) personal data of one user.
     *
     * @param int $userid The user id.
     */
    private static function export_user_context(int $userid): void {
        global $DB;
        $context = context_user::instance($userid);
        $subcontext = [get_string('pluginname', 'mod_satisfactionsurvey')];

        $dismissal = $DB->get_record('satisfactionsurvey_dismissal', ['userid' => $userid]);
        if ($dismissal) {
            writer::with_context($context)->export_data(
                array_merge($subcontext, [get_string('privacy:dismissals', 'mod_satisfactionsurvey')]),
                (object) ['timedismissed' =>
                transform::datetime((int) $dismissal->timedismissed)]
            );
        }

        $ratelimits = $DB->get_records('satisfactionsurvey_ratelimit', ['userid' => $userid]);
        if ($ratelimits) {
            $rows = [];
            foreach ($ratelimits as $rate) {
                $rows[] = (object) [
                    'action' => $rate->action,
                    'windowstart' => transform::datetime((int) $rate->windowstart),
                    'requests' => (int) $rate->requests,
                ];
            }
            writer::with_context($context)->export_data(
                array_merge($subcontext, [get_string('privacy:ratelimits', 'mod_satisfactionsurvey')]),
                (object) ['limits' => $rows]
            );
        }

        $audits = $DB->get_records_sql(
            "SELECT *
               FROM {satisfactionsurvey_audit}
              WHERE userid = :actoruserid
                 OR (objecttype = :userobjecttype AND objectid = :subjectuserid)
           ORDER BY timecreated ASC",
            [
                'actoruserid' => $userid,
                'userobjecttype' => 'user',
                'subjectuserid' => $userid,
            ]
        );
        if ($audits) {
            $rows = [];
            foreach ($audits as $audit) {
                $rows[] = (object) [
                    'action' => $audit->action,
                    'objecttype' => $audit->objecttype,
                    'objectid' => $audit->objectid,
                    'details' => $audit->details,
                    'ip' => $audit->ip,
                    'timecreated' => transform::datetime((int) $audit->timecreated),
                ];
            }
            writer::with_context($context)->export_data(
                array_merge($subcontext, [get_string('privacy:audits', 'mod_satisfactionsurvey')]),
                (object) ['entries' => $rows]
            );
        }
    }

    // ------------------------------------------------------------------
    // Delete_data_for_all_users_in_context.
    // ------------------------------------------------------------------.

    /**
     * Delete all personal data in one context (survey, backup, wipe request).
     *
     * Only the personal data is removed - questions, options and the survey
     * definition itself are activity configuration, not personal data of a
     * respondent, and are left intact (deleting the whole activity is a
     * course-management action, not a privacy-erasure one).
     *
     * @param context $context The context to wipe.
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;
        if ($context instanceof context_user) {
            self::delete_user_context_data((int) $context->instanceid);
            return;
        }
        if (!$context instanceof context_module) {
            return;
        }
        $cm = get_coursemodule_from_id('satisfactionsurvey', $context->instanceid);
        if (!$cm) {
            return;
        }
        $DB->delete_records_select(
            'satisfactionsurvey_answer',
            'responseid IN (SELECT id FROM {satisfactionsurvey_response} WHERE surveyid = :sid)',
            ['sid' => $cm->instance]
        );
        $DB->delete_records('satisfactionsurvey_response', ['surveyid' => $cm->instance]);
        $DB->delete_records('satisfactionsurvey_completed', ['surveyid' => $cm->instance]);
        $DB->delete_records('satisfactionsurvey_draft', ['surveyid' => $cm->instance]);
        $DB->set_field('satisfactionsurvey', 'teacherid', null, ['id' => $cm->instance]);
        $DB->set_field(
            'satisfactionsurvey',
            'usermodified',
            (int) get_admin()->id,
            ['id' => $cm->instance]
        );
        get_file_storage()->delete_area_files(
            $context->id,
            'mod_satisfactionsurvey',
            'chartimages'
        );
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
    }

    // ------------------------------------------------------------------
    // Delete_data_for_user.
    // ------------------------------------------------------------------.

    /**
     * Delete personal data of one user in their approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_module) {
                $cm = get_coursemodule_from_id('satisfactionsurvey', $context->instanceid);
                if (!$cm) {
                    continue;
                }
                self::delete_user_from_survey((int) $cm->instance, $userid, $context);
            } else if (
                $context instanceof context_user
                    && $context->instanceid == $userid
            ) {
                self::delete_user_context_data($userid);
            }
        }
    }

    /**
     * Delete every user in a bulk userlist request (course-level erasure).
     *
     * @param approved_userlist $userlist The approved userlist.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof context_module) {
            return;
        }
        $cm = get_coursemodule_from_id('satisfactionsurvey', $context->instanceid);
        if (!$cm) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            self::delete_user_from_survey((int) $cm->instance, (int) $userid, $context);
        }
    }

    /**
     * Remove one user's identified responses and completion record from one
     * survey. Anonymous response rows are not linked to their respondent and
     * therefore remain; a Teacher answer which identifies this user is
     * redacted separately because that selection is data about the teacher.
     *
     * @param int $surveyid Survey id.
     * @param int $userid User id.
     * @param context_module $context Survey module context.
     */
    private static function delete_user_from_survey(
        int $surveyid,
        int $userid,
        context_module $context
    ): void {
        global $DB;
        $responseids = $DB->get_fieldset_select(
            'satisfactionsurvey_response',
            'id',
            'surveyid = :sid AND userid = :userid',
            ['sid' => $surveyid, 'userid' => $userid]
        );
        if ($responseids) {
            [$insql, $params] = $DB->get_in_or_equal($responseids, SQL_PARAMS_NAMED);
            $DB->delete_records_select(
                'satisfactionsurvey_answer',
                "responseid $insql",
                $params
            );
            $DB->delete_records_select(
                'satisfactionsurvey_response',
                "id $insql",
                $params
            );
        }
        $DB->delete_records(
            'satisfactionsurvey_completed',
            ['surveyid' => $surveyid, 'userid' => $userid]
        );
        $DB->delete_records(
            'satisfactionsurvey_draft',
            ['surveyid' => $surveyid, 'userid' => $userid]
        );
        $DB->set_field_select(
            'satisfactionsurvey',
            'teacherid',
            null,
            'id = :surveyid AND teacherid = :userid',
            ['surveyid' => $surveyid, 'userid' => $userid]
        );
        $DB->set_field_select(
            'satisfactionsurvey',
            'usermodified',
            (int) get_admin()->id,
            'id = :surveyid AND usermodified = :userid',
            ['surveyid' => $surveyid, 'userid' => $userid]
        );
        self::remove_teacher_mentions($surveyid, $userid);
        get_file_storage()->delete_area_files(
            $context->id,
            'mod_satisfactionsurvey',
            'chartimages',
            $userid
        );
        \mod_satisfactionsurvey\cache\pending_cache_helper::invalidate($userid);
    }

    /**
     * Remove a teacher id from every dynamic Teacher answer in one survey.
     *
     * Other selected teachers remain intact. When no selection remains, the
     * answer row is removed because an empty Teacher answer carries no useful
     * response content.
     *
     * @param int $surveyid Survey id.
     * @param int $teacherid Teacher user id to remove.
     */
    private static function remove_teacher_mentions(int $surveyid, int $teacherid): void {
        global $DB;
        $records = $DB->get_records_sql(
            "SELECT a.id, a.value
               FROM {satisfactionsurvey_answer} a
               JOIN {satisfactionsurvey_question} q ON q.id = a.questionid
              WHERE q.surveyid = :surveyid
                AND q.qtype = :qtype",
            ['surveyid' => $surveyid, 'qtype' => 'teacher']
        );
        foreach ($records as $record) {
            $selections = teacher_question::decode_value($record->value);
            $remaining = array_values(array_filter(
                $selections,
                static fn(array $selection): bool =>
                    (int) $selection['teacherid'] !== $teacherid
            ));
            if (count($remaining) === count($selections)) {
                continue;
            }
            if (!$remaining) {
                $DB->delete_records('satisfactionsurvey_answer', ['id' => $record->id]);
                continue;
            }
            $DB->set_field(
                'satisfactionsurvey_answer',
                'value',
                json_encode($remaining, JSON_UNESCAPED_UNICODE),
                ['id' => $record->id]
            );
        }

        $teacherquestionids = $DB->get_fieldset_select(
            'satisfactionsurvey_question',
            'id',
            'surveyid = :surveyid AND qtype = :qtype',
            [
                'surveyid' => $surveyid,
                'qtype' => 'teacher',
            ]
        );
        if (!$teacherquestionids) {
            return;
        }
        $validids = array_fill_keys(array_map('intval', $teacherquestionids), true);
        $drafts = $DB->get_records('satisfactionsurvey_draft', ['surveyid' => $surveyid]);
        foreach ($drafts as $draft) {
            $data = json_decode((string) $draft->data, true);
            if (!is_array($data)) {
                continue;
            }
            $changed = false;
            foreach ($data as $key => $value) {
                if (
                    !preg_match('/^q([1-9][0-9]*)$/', (string) $key, $matches)
                        || !isset($validids[(int) $matches[1]])
                ) {
                    continue;
                }
                $selections = teacher_question::decode_value($value);
                $remaining = array_values(array_filter(
                    $selections,
                    static fn(array $selection): bool =>
                        (int) $selection['teacherid'] !== $teacherid
                ));
                if (count($remaining) === count($selections)) {
                    continue;
                }
                $changed = true;
                if ($remaining) {
                    $data[$key] = json_encode($remaining, JSON_UNESCAPED_UNICODE);
                } else {
                    unset($data[$key]);
                }
            }
            if ($changed) {
                $DB->set_field(
                    'satisfactionsurvey_draft',
                    'data',
                    json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ['id' => $draft->id]
                );
            }
        }
    }

    /**
     * Remove the plugin-wide personal data of one user: dismissals,
     * rate-limit counters and preferences. Audit entries are pseudonymised
     * rather than deleted outright: actor userid and IP are removed, as is a
     * user objectid which points at the erased user. This preserves the event
     * itself while removing the personal link from the security trail.
     *
     * @param int $userid The user id.
     */
    private static function delete_user_context_data(int $userid): void {
        global $DB;
        $DB->delete_records('satisfactionsurvey_dismissal', ['userid' => $userid]);
        $DB->delete_records('satisfactionsurvey_ratelimit', ['userid' => $userid]);
        $actorauditids = $DB->get_fieldset_select(
            'satisfactionsurvey_audit',
            'id',
            'userid = :userid',
            ['userid' => $userid]
        );
        if ($actorauditids) {
            [$insql, $params] = $DB->get_in_or_equal($actorauditids, SQL_PARAMS_NAMED);
            $DB->set_field_select(
                'satisfactionsurvey_audit',
                'userid',
                0,
                "id $insql",
                $params
            );
            $DB->set_field_select(
                'satisfactionsurvey_audit',
                'ip',
                null,
                "id $insql",
                $params
            );
        }
        $DB->set_field_select(
            'satisfactionsurvey_audit',
            'objectid',
            null,
            'objecttype = :objecttype AND objectid = :objectid',
            [
                'objecttype' => 'user',
                'objectid' => $userid,
            ]
        );
        unset_user_preference('mod_satisfactionsurvey_lastreminder', $userid);
        unset_user_preference('mod_satisfactionsurvey_dashboardfilters', $userid);
        unset_user_preference('mod_satisfactionsurvey_pending_lastcheck', $userid);
    }

    // ------------------------------------------------------------------
    // User_preference_provider.
    // ------------------------------------------------------------------.

    /**
     * Export the plugin's site-wide user preferences independently of
     * context data, as required by the user_preference_provider contract.
     *
     * @param int $userid The user id.
     */
    public static function export_user_preferences(int $userid): void {
        $lastreminder = get_user_preferences('mod_satisfactionsurvey_lastreminder', null, $userid);
        if ($lastreminder !== null) {
            writer::export_user_preference(
                'mod_satisfactionsurvey',
                'mod_satisfactionsurvey_lastreminder',
                $lastreminder,
                get_string('privacy:metadata:preference:lastreminder', 'mod_satisfactionsurvey')
            );
        }
        $filters = get_user_preferences('mod_satisfactionsurvey_dashboardfilters', null, $userid);
        if ($filters !== null) {
            writer::export_user_preference(
                'mod_satisfactionsurvey',
                'mod_satisfactionsurvey_dashboardfilters',
                $filters,
                get_string('privacy:metadata:preference:dashboardfilters', 'mod_satisfactionsurvey')
            );
        }
        $lastcheck = get_user_preferences('mod_satisfactionsurvey_pending_lastcheck', null, $userid);
        if ($lastcheck !== null) {
            writer::export_user_preference(
                'mod_satisfactionsurvey',
                'mod_satisfactionsurvey_pending_lastcheck',
                $lastcheck,
                get_string(
                    'privacy:metadata:preference:pendinglastcheck',
                    'mod_satisfactionsurvey'
                )
            );
        }
    }
}
