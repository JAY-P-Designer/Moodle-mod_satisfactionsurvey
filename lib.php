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

/**
 * Library of interface functions and constants for mod_satisfactionsurvey.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_satisfactionsurvey\local\notification_helper;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\service\blocking_service;
use mod_satisfactionsurvey\service\survey_manager;

/**
 * Declare the features this module supports.
 *
 * @param string $feature FEATURE_xx constant.
 * @return mixed True/false/constant value, null for unknown features.
 */
function satisfactionsurvey_supports(string $feature): mixed {
    return match ($feature) {
        FEATURE_MOD_INTRO,
        FEATURE_BACKUP_MOODLE2,
        FEATURE_SHOW_DESCRIPTION,
        FEATURE_COMPLETION_TRACKS_VIEWS,
        FEATURE_GROUPS,
        FEATURE_GROUPINGS => true,
        FEATURE_COMPLETION_HAS_RULES => true,
        FEATURE_GRADE_HAS_GRADE, FEATURE_GRADE_OUTCOMES => false,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_ASSESSMENT,
        default => null,
    };
}

/**
 * Create a new survey instance (Activity API).
 *
 * @param stdClass $data Data from mod_form.
 * @param mod_satisfactionsurvey_mod_form|null $mform The form.
 * @return int New instance id.
 */
function satisfactionsurvey_add_instance(
    stdClass $data,
    $mform = null
): int {
    $manager = new survey_manager();
    $survey = $manager->create($manager->from_form($data));

    $context = context_module::instance((int) $data->coursemodule);
    \mod_satisfactionsurvey\event\survey_created::create([
        'objectid' => $survey->id,
        'context' => $context,
    ])->trigger();

    // Notify eligible users immediately (popup message), rather than
    // waiting for their next login, when the survey is mandatory and
    // already accepting responses.
    if (
        (int) $survey->mandatory === 1 && (int) $survey->availability === 1
            && $survey->accepts_responses()
    ) {
        notification_helper::queue_new_survey($survey->id);
    }

    return $survey->id;
}

/**
 * Update a survey instance (Activity API).
 *
 * @param stdClass $data Data from mod_form ($data->instance is the id).
 * @param mod_satisfactionsurvey_mod_form|null $mform The form.
 * @return bool
 */
function satisfactionsurvey_update_instance(
    stdClass $data,
    $mform = null
): bool {
    $repository = new survey_repository();
    $manager = new survey_manager($repository);
    $existing = $repository->get_by_id((int) $data->instance);
    $wasnotifiable = (int) $existing->mandatory === 1
        && (int) $existing->availability === 1
        && $existing->accepts_responses();
    $survey = $manager->from_form($data, $existing);
    $survey->id = (int) $data->instance;
    $manager->update($survey);

    $context = context_module::instance((int) $data->coursemodule);
    \mod_satisfactionsurvey\event\survey_updated::create([
        'objectid' => $survey->id,
        'context' => $context,
    ])->trigger();

    if (
        !$wasnotifiable && (int) $survey->mandatory === 1
            && (int) $survey->availability === 1
            && $survey->accepts_responses()
    ) {
        notification_helper::queue_new_survey($survey->id);
    }

    return true;
}

/**
 * Delete a survey instance and all dependent data (Activity API).
 *
 * @param int $id Instance id.
 * @return bool
 */
function satisfactionsurvey_delete_instance(int $id): bool {
    global $DB;
    $survey = $DB->get_record('satisfactionsurvey', ['id' => $id]);
    if (!$survey) {
        return false;
    }
    $cm = get_coursemodule_from_instance(
        'satisfactionsurvey',
        $id,
        (int) $survey->course,
        false,
        MUST_EXIST
    );
    $event = \mod_satisfactionsurvey\event\survey_deleted::create([
        'objectid' => $id,
        'context' => context_module::instance((int) $cm->id),
    ]);
    $event->add_record_snapshot('satisfactionsurvey', $survey);
    $manager = new survey_manager();
    $manager->delete($id);
    $event->trigger();
    return true;
}

/**
 * Course-access interception point (called by require_login() core callback).
 *
 * This is the heart of the course blocking subsystem: whenever a user passes
 * require_login() for a course with pending mandatory surveys in blocking
 * state, they are redirected to the blocked page unless the current script
 * is allow-listed. No core file is modified.
 *
 * @param mixed $courseorid The course object or id passed to require_login.
 * @param bool|null $autologinguest Guest auto-login flag.
 * @param stdClass|cm_info|null $cm The course module, when in one.
 * @param bool|null $setwantsurltome Unused, part of the callback signature.
 * @param bool|null $preventredirect When true, throw instead of redirecting.
 */
function mod_satisfactionsurvey_after_require_login(
    $courseorid = null,
    $autologinguest = null,
    $cm = null,
    $setwantsurltome = null,
    $preventredirect = null
): void {
    if (during_initial_install() || CLI_SCRIPT || AJAX_SCRIPT === true && !defined('SATISFACTIONSURVEY_BLOCK_AJAX')) {
        // Never interfere with installation, CLI or AJAX flows; blocking of
        // AJAX-initiated navigation happens on the subsequent page load.
        return;
    }
    if (!isloggedin() || isguestuser()) {
        return;
    }
    if (!class_exists(blocking_service::class)) {
        // Safety guard for staged deployments: the blocking subsystem is
        // optional at runtime; without it the plugin never breaks logins.
        return;
    }
    blocking_service::intercept($courseorid, $cm, (bool) $preventredirect);
}

/**
 * Enforce institution-wide blocks even on pages without a course login.
 *
 * Most Moodle pages call require_login() and are covered by the callback
 * above. A few public-capable entry points (notably Site home, depending on
 * the site's force-login setting) can render for an already authenticated
 * user without doing so. Running the same cached check before HTTP headers
 * closes that gap while retaining Moodle's normal plugin callback contract.
 */
function mod_satisfactionsurvey_before_http_headers(): void {
    if (
        during_initial_install() || CLI_SCRIPT
            || defined('AJAX_SCRIPT') && AJAX_SCRIPT === true
    ) {
        return;
    }
    if (!isloggedin() || isguestuser() || !class_exists(blocking_service::class)) {
        return;
    }
    blocking_service::intercept(null, null, false);
}

/**
 * Extend the activity settings navigation with builder and report links.
 *
 * @param settings_navigation $settings The settings navigation.
 * @param navigation_node $node This activity's navigation node.
 */
function satisfactionsurvey_extend_settings_navigation(
    settings_navigation $settings,
    navigation_node $node
): void {
    $cm = $settings->get_page()->cm;
    if (!$cm) {
        return;
    }
    $context = $cm->context;
    if (has_capability('mod/satisfactionsurvey:managequestions', $context)) {
        $node->add(
            get_string('questionbuilder', 'mod_satisfactionsurvey'),
            new moodle_url('/mod/satisfactionsurvey/edit.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'satisfactionsurveybuilder',
            new pix_icon('t/edit', '')
        );
    }
    if (has_capability('mod/satisfactionsurvey:viewreports', $context)) {
        $node->add(
            get_string('reports', 'mod_satisfactionsurvey'),
            new moodle_url('/mod/satisfactionsurvey/reports.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'satisfactionsurveyreports',
            new pix_icon('i/report', '')
        );
    }
}

/**
 * Add a contextual return route when a course was opened from the SIGAQ dashboard.
 *
 * The node is deliberately request-scoped. Opening a course through Moodle's
 * normal navigation does not expose this return action. The destination is
 * also restricted to this plugin's dashboard and protected by the dashboard
 * capability, so a crafted URL cannot grant access to the administrative area.
 *
 * @param navigation_node $navigation The course navigation node.
 * @param stdClass $course The current course.
 * @param context_course $context The current course context.
 */
function satisfactionsurvey_extend_navigation_course(
    navigation_node $navigation,
    stdClass $course,
    context_course $context
): void {
    if (!optional_param('sigaqfromdashboard', false, PARAM_BOOL)) {
        return;
    }

    $returnurl = optional_param('returnurl', '', PARAM_LOCALURL);
    if (
        $returnurl === ''
            || !has_capability('mod/satisfactionsurvey:viewdashboard', context_system::instance())
    ) {
        return;
    }

    $returnpath = (string) (parse_url($returnurl, PHP_URL_PATH) ?? '');
    if (!str_ends_with($returnpath, '/mod/satisfactionsurvey/dashboard.php')) {
        return;
    }

    $navigation->add(
        get_string('backtosigaqdashboard', 'mod_satisfactionsurvey'),
        new moodle_url($returnurl),
        navigation_node::TYPE_CUSTOM,
        null,
        'satisfactionsurvey-dashboard-return',
        new pix_icon('i/return', '')
    );
}

/**
 * Provide course module info (custom completion rules, description).
 *
 * @param stdClass $coursemodule The course module record.
 * @return cached_cm_info|false
 */
function satisfactionsurvey_get_coursemodule_info(stdClass $coursemodule): cached_cm_info|bool {
    global $DB;
    $fields = 'id, name, intro, introformat, completionsubmit, opendate, closedate';
    $survey = $DB->get_record(
        'satisfactionsurvey',
        ['id' => $coursemodule->instance],
        $fields
    );
    if (!$survey) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $survey->name;
    $info->customdata['opendate'] = (int) $survey->opendate;
    $info->customdata['closedate'] = (int) $survey->closedate;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro(
            'satisfactionsurvey',
            $survey,
            $coursemodule->id,
            false
        );
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionsubmit'] =
            (int) $survey->completionsubmit;
    }
    return $info;
}

/**
 * Refresh calendar entries after restore or a core calendar refresh task.
 */
function satisfactionsurvey_refresh_events($courseid = 0, $instance = null, $cm = null): bool {
    global $DB;
    $calendar = new \mod_satisfactionsurvey\service\calendar_service();
    if ($instance !== null) {
        $calendar->sync(is_object($instance) ? (int) $instance->id : (int) $instance);
        return true;
    }
    $records = $DB->get_recordset('satisfactionsurvey', $courseid ? ['course' => (int) $courseid] : [], '', 'id');
    try {
        foreach ($records as $record) {
            $calendar->sync((int) $record->id);
        }
    } finally {
        $records->close();
    }
    return true;
}

/**
 * Calendar entries are visible only to the activity's audience and its managers.
 */
function mod_satisfactionsurvey_core_calendar_is_event_visible(\calendar_event $event): bool {
    global $USER;
    if (
        empty($USER->id) || isguestuser() || $event->modulename !== 'satisfactionsurvey'
            || !in_array($event->eventtype, ['open', 'close'], true)
    ) {
        return false;
    }
    try {
        $survey = (new survey_repository())->get_by_id((int) $event->instance);
        $cm = get_fast_modinfo($survey->course)->instances['satisfactionsurvey'][$survey->id] ?? null;
        if (!$cm || !$cm->uservisible || (int) $survey->availability !== 1 || (int) $survey->opendate <= 0) {
            return false;
        }
        if (has_capability('mod/satisfactionsurvey:managequestions', \context_module::instance($cm->id))) {
            return true;
        }
        return (new \mod_satisfactionsurvey\service\audience_service())->includes($survey, (int) $USER->id);
    } catch (\moodle_exception $exception) {
        return false;
    }
}

/**
 * Add reset options to the course reset form.
 *
 * @param MoodleQuickForm $mform The course reset form.
 */
function satisfactionsurvey_reset_course_form_definition(MoodleQuickForm $mform): void {
    $mform->addElement(
        'header',
        'satisfactionsurveyheader',
        get_string('modulenameplural', 'mod_satisfactionsurvey')
    );
    $mform->addElement(
        'advcheckbox',
        'reset_satisfactionsurvey_responses',
        get_string('resetresponses', 'mod_satisfactionsurvey')
    );
}

/**
 * Default reset options.
 *
 * @param stdClass $course The course.
 * @return array
 */
function satisfactionsurvey_reset_course_form_defaults(stdClass $course): array {
    return ['reset_satisfactionsurvey_responses' => 1];
}

/**
 * Perform the course reset (delete responses and participation records).
 *
 * @param stdClass $data Reset form data (includes courseid).
 * @return array Status entries.
 */
function satisfactionsurvey_reset_userdata(stdClass $data): array {
    global $DB;
    $status = [];
    $component = get_string('modulenameplural', 'mod_satisfactionsurvey');
    if (!empty($data->reset_satisfactionsurvey_responses)) {
        $surveyids = $DB->get_fieldset_select(
            'satisfactionsurvey',
            'id',
            'course = :courseid',
            ['courseid' => $data->courseid]
        );
        if ($surveyids) {
            [$insql, $params] = $DB->get_in_or_equal($surveyids, SQL_PARAMS_NAMED);
            $DB->delete_records_select(
                'satisfactionsurvey_answer',
                "responseid IN (SELECT id FROM {satisfactionsurvey_response}
                                 WHERE surveyid $insql)",
                $params
            );
            $DB->delete_records_select(
                'satisfactionsurvey_response',
                "surveyid $insql",
                $params
            );
            $DB->delete_records_select(
                'satisfactionsurvey_completed',
                "surveyid $insql",
                $params
            );
            $DB->delete_records_select(
                'satisfactionsurvey_draft',
                "surveyid $insql",
                $params
            );
        }
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
        $status[] = ['component' => $component,
            'item' => get_string('resetresponses', 'mod_satisfactionsurvey'),
            'error' => false];
    }
    return $status;
}

/**
 * Serve plugin files: the institutional logo (system context, admin setting)
 * and per-user chart PNG snapshots (module context, export pipeline).
 *
 * @param stdClass $course Course record.
 * @param stdClass|null $cm Course module record, null for system-context files.
 * @param context $context The file's context.
 * @param string $filearea File area identifier.
 * @param array $args Remaining URL path segments.
 * @param bool $forcedownload Whether to force a download.
 * @param array $options Additional send_file() options.
 * @return bool False if the file does not exist or access is denied.
 */
function satisfactionsurvey_pluginfile(
    $course,
    $cm,
    context $context,
    string $filearea,
    array $args,
    bool $forcedownload,
    array $options = []
): bool {
    if ($filearea === 'logo' && $context->contextlevel == CONTEXT_SYSTEM) {
        $itemid = 0;
        $filename = array_pop($args);
        $fs = get_file_storage();
        $file = $fs->get_file(
            $context->id,
            'mod_satisfactionsurvey',
            'logo',
            $itemid,
            '/',
            $filename
        );
        if (!$file) {
            return false;
        }
        send_stored_file($file, null, 0, $forcedownload, $options);
        return true;
    }

    if ($filearea === 'chartimages' && $context->contextlevel == CONTEXT_MODULE) {
        require_login($course, true, $cm);
        require_capability('mod/satisfactionsurvey:export', $context);
        $itemid = (int) array_shift($args);
        if ($itemid !== (int) $GLOBALS['USER']->id) {
            return false; // Snapshots are private to the exporting user.
        }
        $filename = array_pop($args);
        $fs = get_file_storage();
        $file = $fs->get_file(
            $context->id,
            'mod_satisfactionsurvey',
            'chartimages',
            $itemid,
            '/',
            $filename
        );
        if (!$file) {
            return false;
        }
        send_stored_file($file, null, 0, $forcedownload, $options);
        return true;
    }

    return false;
}

/**
 * Map the module icon to a FontAwesome icon.
 *
 * @return array
 */
function mod_satisfactionsurvey_get_fontawesome_icon_map(): array {
    return ['mod_satisfactionsurvey:icon' => 'fa-square-poll-vertical'];
}
