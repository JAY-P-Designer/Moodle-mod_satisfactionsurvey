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

namespace mod_satisfactionsurvey\service;

use mod_satisfactionsurvey\entity\survey;
use mod_satisfactionsurvey\entity\value\audience;
use mod_satisfactionsurvey\repository\survey_repository;
use moodle_exception;
use stdClass;

/**
 * Central-panel bulk operations: creating a survey across many courses at
 * once, and forcing block/unblock/date-shift on existing surveys without
 * navigating into each course individually.
 *
 * All date manipulation reuses the same single source of truth as the rest
 * of the plugin (survey_status::compute() from opendate/blockdate/closedate)
 * - "force block now" and "force unblock now" are implemented purely by
 * adjusting those three dates, never by adding a separate override flag,
 * so the scheduled task, the reports and the dashboard never disagree with
 * a manual action taken here.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class survey_bulk_service {
    /**
     * Constructor.
     *
     * @param survey_repository $surveys Survey repository.
     * @param audit_service $audit Audit service.
     */
    public function __construct(
        /** @var survey_repository Surveys. */
        private readonly survey_repository $surveys = new survey_repository(),
        /** @var audit_service Audit. */
        private readonly audit_service $audit = new audit_service(),
    ) {
    }

    /**
     * The first active enrolled user who can be evaluated in the course.
     *
     * Selecting by capability, rather than by a hard-coded role shortname,
     * keeps bulk creation and duplication compatible with custom Moodle
     * roles. The single stored teacherid is still only the primary teacher;
     * the reporting UI resolves every eligible teacher independently.
     *
     * @param int $courseid Course id.
     * @return int|null The teacher's user id, or null if none enrolled.
     */
    private function get_primary_teacherid(int $courseid): ?int {
        $context = \context_course::instance($courseid);
        $users = get_enrolled_users(
            $context,
            'mod/satisfactionsurvey:bereviewed',
            0,
            'u.id',
            'u.id ASC',
            0,
            1,
            true
        );
        $user = reset($users);
        return $user ? (int) $user->id : null;
    }

    /**
     * Create one satisfactionsurvey activity in each given course, using
     * the Activity API's create_module() so the result is indistinguishable
     * from one created by hand through "Add an activity".
     *
     * @param int[] $courseids Target course ids.
     * @param stdClass $template Shared settings: name, intro, opendate,
     *                 blockdate, closedate, mandatory,
     *                 singleresponse, anonymous, availability,
     *                 completionsubmit.
     * @param string|null $questionsjson Optional exported question set
     *                     (question_builder::export_json() format) imported
     *                     into every created instance.
     * @return array{created: int[], errors: array<int, string>} Course id
     *              keyed maps: created survey id per successful course,
     *              error message per failed course.
     */
    public function bulk_create(
        array $courseids,
        stdClass $template,
        ?string $questionsjson = null
    ): array {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/course/modlib.php');

        $created = [];
        $errors = [];
        $moduleid = $DB->get_field('modules', 'id', ['name' => 'satisfactionsurvey'], MUST_EXIST);

        // Site home and normal-course creation are intentionally disjoint.
        // Even internal callers cannot accidentally mix an institutional
        // survey into a batch of disciplines, or place a site-wide survey in
        // an ordinary course.
        $sitewide = !empty($template->sitewide);
        $courseids = array_values(array_filter(
            array_unique(array_map('intval', $courseids)),
            static fn(int $courseid): bool => $sitewide
                ? $courseid === (int) SITEID
            : $courseid > 0 && $courseid !== (int) SITEID
        ));

        if (!$courseids) {
            return ['created' => [], 'errors' => [
                0 => get_string('bulk_notargetcourses', 'mod_satisfactionsurvey'),
            ]];
        }

        foreach ($courseids as $courseid) {
            try {
                $course = get_course($courseid);
            } catch (moodle_exception $exception) {
                $errors[$courseid] = get_string('err_coursenotfound', 'mod_satisfactionsurvey');
                continue;
            }

            $moduleinfo = new stdClass();
            $moduleinfo->modulename = 'satisfactionsurvey';
            $moduleinfo->module = $moduleid;
            $moduleinfo->course = $courseid;
            $moduleinfo->section = 0;
            $moduleinfo->visible = 1;
            // Optionally append THIS course's FULL name to the shared
            // base name, so "Inquérito de Satisfação" becomes "Inquérito
            // de Satisfação - Álgebra Linear" rather than the terser
            // "... - ALGA". The full name is what students and staff
            // actually recognise a discipline by; the shortname (used
            // here previously) is an internal code that often means
            // nothing to them.
            $moduleinfo->name = !empty($template->includecoursename)
                ? $template->name . ' (' . $course->fullname . ')'
                : $template->name;
            $moduleinfo->intro = $template->intro ?? '';
            $moduleinfo->introformat = FORMAT_HTML;
            // Create_module() (course/lib.php) requires 'introeditor' as a
            // mandatory attribute for any module type that declares
            // FEATURE_MOD_INTRO support (ours does) - it is NOT satisfied
            // by 'intro'/'introformat' alone, even though those are the
            // fields our own add_instance() actually reads. Missing this
            // exact property previously made every bulk-created survey
            // fail with "createmodulemissingattribut".
            $moduleinfo->introeditor = [
                'text' => $template->intro ?? '', 'format' => FORMAT_HTML, 'itemid' => 0,
            ];
            // Survey_manager derives curricular unit and category from
            // this target course, preventing mismatched metadata.
            // Auto-detect the responsible teacher(s) from this specific
            // course's own enrolment, instead of asking the admin to
            // manually pick one teacher to apply blindly across every
            // target course (which never made sense - each course
            // naturally has its own teacher(s)). The single teacherid
            // field keeps storing the primary one (needed wherever the
            // rest of the codebase resolves a survey's teacher by id,
            // e.g. reminder e-mails); when a course has more than one
            // teacher, the dashboard's own display (see dashboard.php)
            // separately looks up and shows every enrolled teacher's
            // name for that course, not just this single stored id, so
            // "Prof. A e Prof. B" appears automatically without a schema
            // change here.
            $moduleinfo->teacherid = $courseid === (int) SITEID
                ? null : $this->get_primary_teacherid($courseid);
            $moduleinfo->opendate = (int) ($template->opendate ?? 0);
            $moduleinfo->blockdate = (int) ($template->blockdate ?? 0);
            $moduleinfo->closedate = (int) ($template->closedate ?? 0);
            $moduleinfo->mandatory = (int) ($template->mandatory ?? 1);
            $moduleinfo->blockscope = !empty($template->sitewide)
                ? 1 : (int) ($template->blockscope ?? 0);
            $moduleinfo->singleresponse = (int) ($template->singleresponse ?? 1);
            $moduleinfo->anonymous = (int) ($template->anonymous ?? 1);
            $moduleinfo->draftmode = (int) ($template->draftmode ?? survey::DRAFT_BROWSER);
            $moduleinfo->showondashboard = $sitewide && !empty($template->showondashboard) ? 1 : 0;
            $moduleinfo->audience = 0; // ALL - group targeting is per-course, not set in bulk.
            // IMPORTANT: do NOT set $moduleinfo->availability here - that
            // property name collides with Moodle core's own "Restrict
            // access" conditional-availability JSON tree on
            // course_modules, which create_module() validates strictly
            // (rejecting anything that is not a valid structure, including
            // a plain int). Leave it unset/null so core defaults to "no
            // restrictions", and set our own same-named plugin field
            // directly in the database once the instance actually exists.
            $moduleinfo->completionsubmit = (int) ($template->completionsubmit ?? 0);
            $moduleinfo->completion = ($template->completionsubmit ?? 0)
                ? COMPLETION_TRACKING_AUTOMATIC : COMPLETION_TRACKING_NONE;
            $availabilityflag = (int) ($template->availability ?? 1);

            try {
                $createdmoduleinfo = create_module($moduleinfo, $course);
                $created[$courseid] = (int) $createdmoduleinfo->instance;
                $DB->set_field(
                    'satisfactionsurvey',
                    'availability',
                    $availabilityflag,
                    ['id' => $createdmoduleinfo->instance]
                );
                $DB->set_field(
                    'satisfactionsurvey',
                    'blockscope',
                    !empty($template->sitewide) ? 1 : (int) ($template->blockscope ?? 0),
                    ['id' => $createdmoduleinfo->instance]
                );
                $this->audit->log(
                    ($template->creationmode ?? 'bulk') === 'single'
                        ? 'survey_create_single' : 'survey_bulk_create',
                    'survey',
                    (int) $createdmoduleinfo->instance,
                    ['course' => $courseid],
                    (int) $USER->id
                );

                if ($questionsjson !== null && trim($questionsjson) !== '') {
                    try {
                        (new question_builder())->import_json(
                            (int) $createdmoduleinfo->instance,
                            $questionsjson
                        );
                    } catch (moodle_exception $exception) {
                        $errors[$courseid] = get_string(
                            'err_bulkquestionsimport',
                            'mod_satisfactionsurvey',
                            $exception->getMessage()
                        );
                    }
                }
            } catch (\Throwable $exception) {
                $errors[$courseid] = $exception->getMessage();
            }
        }

        if ($created) {
            \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
        }
        return ['created' => $created, 'errors' => $errors];
    }

    /**
     * Force a survey into the BLOCKING state right now, by adjusting only
     * its dates: blockdate is set slightly in the past, and closedate is
     * extended automatically if it would not otherwise leave the survey in
     * BLOCKING (i.e. if it is unset or already in the past).
     *
     * @param int $surveyid Survey id.
     * @param int $extenddays Days to extend closedate by, when needed
     *            (default 7).
     */
    public function block_now(int $surveyid, int $extenddays = 7): void {
        global $USER;
        $survey = $this->surveys->get_by_id($surveyid);
        $now = time();

        $survey->blockdate = $now - MINSECS;
        if ($survey->closedate === 0 || $survey->closedate <= $now) {
            $survey->closedate = $now + ($extenddays * DAYSECS);
        }
        if ($survey->opendate === 0 || $survey->opendate > $now) {
            $survey->opendate = $now - MINSECS;
        }
        $this->surveys->save($survey);
        $this->audit->log('survey_force_block', 'survey', $surveyid, [], (int) $USER->id);
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
    }

    /**
     * Lift blocking for a survey right now, by clearing blockdate. The
     * survey remains open (still accepts responses if within its open/close
     * window) and mandatory/reporting stay untouched - only the "block
     * course content" effect is removed, matching the date_window
     * semantics where blockdate = 0 skips the blocking check entirely.
     *
     * @param int $surveyid Survey id.
     */
    public function unblock_now(int $surveyid): void {
        global $USER;
        $survey = $this->surveys->get_by_id($surveyid);
        $survey->blockdate = 0;
        $this->surveys->save($survey);
        $this->audit->log('survey_force_unblock', 'survey', $surveyid, [], (int) $USER->id);
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
    }

    /**
     * Single unified toggle for the blocking state - same one-action,
     * opposite-of-current-state pattern as toggle_availability() below:
     * checks whether the survey is blocking RIGHT NOW using the exact same
     * is_blocking() logic the dashboard itself uses to decide which label
     * to show ("Bloquear agora" vs "Desbloquear agora"), then calls
     * whichever of block_now()/unblock_now() is the opposite action. This
     * replaces having two separately-visible menu items with a single
     * link that always does "the other thing", matching how
     * Ativar/Desativar already behaves.
     *
     * @param int $surveyid Survey id.
     * @return bool The NEW blocking state after the toggle (true = now
     *              blocking, false = now unblocked).
     */
    public function toggle_blocking(int $surveyid): bool {
        $survey = $this->surveys->get_by_id($surveyid);
        $keepblockafterclose = (bool) get_config('mod_satisfactionsurvey', 'keepblockafterclose');
        $wasblocking = $survey->is_blocking($keepblockafterclose);

        if ($wasblocking) {
            $this->unblock_now($surveyid);
            return false;
        }

        $this->block_now($surveyid);
        return true;
    }

    /**
     * Shift one or more date fields of one or more surveys by a number of
     * days (positive to push later, negative to pull earlier).
     *
     * @param int[] $surveyids Survey ids to adjust.
     * @param int $deltadays Days to add (may be negative).
     * @param string[] $fields Subset of ['opendate', 'blockdate', 'closedate'].
     * @return int Number of surveys actually updated.
     */
    public function shift_dates(
        array $surveyids,
        int $deltadays,
        array $fields = ['blockdate', 'closedate']
    ): int {
        global $USER;
        $allowed = ['opendate', 'blockdate', 'closedate'];
        $fields = array_values(array_intersect($fields, $allowed));
        if (!$fields || $deltadays === 0) {
            return 0;
        }
        $delta = $deltadays * DAYSECS;

        $updated = 0;
        foreach (array_unique(array_map('intval', $surveyids)) as $surveyid) {
            try {
                $survey = $this->surveys->get_by_id($surveyid);
            } catch (\dml_missing_record_exception $exception) {
                continue;
            }
            foreach ($fields as $field) {
                if ($survey->$field > 0) {
                    $survey->$field = max(0, $survey->$field + $delta);
                }
            }
            // Keep the window internally consistent: never let blockdate
            // end up after closedate, or opendate after blockdate, as a
            // result of shifting only some fields.
            if ($survey->closedate > 0 && $survey->blockdate > $survey->closedate) {
                $survey->blockdate = $survey->closedate;
            }
            if ($survey->blockdate > 0 && $survey->opendate > $survey->blockdate) {
                $survey->opendate = $survey->blockdate;
            }
            $this->surveys->save($survey);
            $updated++;
        }
        if ($updated) {
            $this->audit->log(
                'survey_bulk_shiftdates',
                'survey',
                0,
                ['surveyids' => $surveyids, 'deltadays' => $deltadays, 'fields' => $fields],
                (int) $USER->id
            );
            \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
        }
        return $updated;
    }

    /**
     * Backward-compatible opening-only validation.
     *
     * @param array $surveyids Surveyids.
     * @param int $opendate Opendate.
     */
    public function validate_opening_date(array $surveyids, int $opendate): void {
        if ($opendate <= 0) {
            throw new moodle_exception('bulk_opening_required', 'mod_satisfactionsurvey');
        }
        $this->prepare_dates($surveyids, ['opendate' => $opendate], 'bulk_opening_conflict');
    }

    /**
     * Backward-compatible opening-only action for existing callers.
     *
     * @param array $surveyids Surveyids.
     * @param int $opendate Opendate.
     */
    public function set_opening_date(array $surveyids, int $opendate): int {
        if ($opendate <= 0) {
            throw new moodle_exception('bulk_opening_required', 'mod_satisfactionsurvey');
        }
        return $this->apply_dates(
            $surveyids,
            ['opendate' => $opendate],
            'survey_bulk_openingdate',
            'bulk_opening_conflict'
        );
    }

    /**
     * Validate the final window of every selected survey, without writing.
     *
     * @param array $surveyids Surveyids.
     * @param array $dates Dates.
     */
    public function validate_dates(array $surveyids, array $dates): void {
        $this->prepare_dates($surveyids, $dates);
    }

    /**
     * Set selected dates atomically. Omitted fields retain each survey's value.
     * A zero explicitly removes a date. Identical repeats produce no writes.
     *
     * @param int[] $surveyids Explicit selection.
     * @param array<string, int> $dates opendate, blockdate and/or closedate.
     * @param array $dates Dates.
     * @return int Number of changed surveys.
     */
    public function set_dates(array $surveyids, array $dates): int {
        return $this->apply_dates($surveyids, $dates);
    }

    /**
     * Recheck all permissions and final dates before the first write.
     *
     * @param array $surveyids Surveyids.
     * @param array $dates Dates.
     * @param string $action Action.
     * @param string $conflictkey Conflictkey.
     */
    private function apply_dates(
        array $surveyids,
        array $dates,
        string $action = 'survey_bulk_setdates',
        string $conflictkey = 'bulk_dates_conflict'
    ): int {
        global $DB, $USER;
        $surveys = $this->prepare_dates($surveyids, $dates, $conflictkey);
        $transaction = $DB->start_delegated_transaction();
        $previous = [];
        $courses = [];
        $now = time();
        $calendar = new calendar_service();
        foreach ($surveys as $survey) {
            $update = (object) ['id' => $survey->id];
            $before = [];
            foreach ($dates as $field => $value) {
                $value = (int) $value;
                if ((int) $survey->$field !== $value) {
                    $before[$field] = (int) $survey->$field;
                    $update->$field = $value;
                    $survey->$field = $value;
                }
            }
            if (!$before) {
                continue;
            }
            $previous[$survey->id] = $before;
            // Only requested date fields and derived metadata are written.
            $update->status = $survey->effective_status($now)->code();
            $update->timemodified = $now;
            $update->usermodified = (int) $USER->id;
            $DB->update_record('satisfactionsurvey', $update);
            $calendar->sync((int) $survey->id);
            $courses[(int) $survey->course] = true;
        }
        if ($previous) {
            $this->audit->log(
                $action,
                'survey',
                null,
                ['surveyids' => array_keys($previous), 'dates' => array_map('intval', $dates), 'previous' => $previous]
            );
        }
        $transaction->allow_commit();
        if ($previous) {
            foreach (array_keys($courses) as $courseid) {
                rebuild_course_cache($courseid, true);
            }
            \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
        }
        return count($previous);
    }

    /**
     * Validate field allowlist, values, selection, permissions and combined date windows.
     *
     * @param array $surveyids Surveyids.
     * @param array $dates Dates.
     * @param string $conflictkey Conflictkey.
     */
    private function prepare_dates(
        array $surveyids,
        array $dates,
        string $conflictkey = 'bulk_dates_conflict'
    ): array {
        global $DB;
        require_capability('mod/satisfactionsurvey:managedates', \context_system::instance());
        if (!$dates) {
            throw new moodle_exception('bulk_dates_nochanges', 'mod_satisfactionsurvey');
        }
        foreach ($dates as $field => $value) {
            if (
                !in_array($field, ['opendate', 'blockdate', 'closedate'], true)
                    || (!is_int($value) && (!is_string($value) || !ctype_digit($value))) || (int) $value < 0
            ) {
                throw new \invalid_parameter_exception('Invalid survey date.');
            }
        }
        $ids = [];
        foreach ($surveyids as $id) {
            if ((!is_int($id) && (!is_string($id) || !ctype_digit($id))) || (int) $id <= 0) {
                throw new \invalid_parameter_exception('Invalid survey id.');
            }
            $ids[(int) $id] = (int) $id;
        }
        if (!$ids) {
            throw new moodle_exception('bulk_opening_noselection', 'mod_satisfactionsurvey');
        }
        $records = $DB->get_records_list('satisfactionsurvey', 'id', array_values($ids));
        $surveys = [];
        $conflicts = [];
        foreach ($ids as $id) {
            if (!isset($records[$id])) {
                throw new moodle_exception('bulk_opening_missing', 'mod_satisfactionsurvey', '', $id);
            }
            $survey = survey::from_record($records[$id]);
            $cm = get_coursemodule_from_instance('satisfactionsurvey', $id, $survey->course, false, MUST_EXIST);
            require_capability('mod/satisfactionsurvey:managedates', \context_module::instance($cm->id));
            try {
                new \mod_satisfactionsurvey\entity\value\date_window(
                    (int) ($dates['opendate'] ?? $survey->opendate),
                    (int) ($dates['blockdate'] ?? $survey->blockdate),
                    (int) ($dates['closedate'] ?? $survey->closedate)
                );
            } catch (\coding_exception $exception) {
                $conflicts[] = s(strip_tags(format_string($survey->name))) . ' (ID ' . $id . ')';
            }
            $surveys[] = $survey;
        }
        if ($conflicts) {
            throw new moodle_exception($conflictkey, 'mod_satisfactionsurvey', '', (object) [
                'count' => count($conflicts),
                'names' => implode(', ', array_slice($conflicts, 0, 5)) . (count($conflicts) > 5 ? '…' : ''),
            ]);
        }
        return $surveys;
    }

    /**
     * Duplicate a survey (its settings and questions, never its responses)
     * into another course - a fast way to reuse a well-built survey across
     * disciplines without going through bulk-create's shared-template flow.
     *
     * @param int $surveyid Source survey id.
     * @param int $targetcourseid Destination course id.
     * @return int The new survey's instance id.
     * @throws \moodle_exception If the target course does not exist.
     */
    public function duplicate_to_course(int $surveyid, int $targetcourseid): int {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/course/modlib.php');

        $source = $this->surveys->get_by_id($surveyid);
        $course = get_course($targetcourseid); // Throws if missing.
        $moduleid = $DB->get_field('modules', 'id', ['name' => 'satisfactionsurvey'], MUST_EXIST);

        $moduleinfo = new \stdClass();
        $moduleinfo->modulename = 'satisfactionsurvey';
        $moduleinfo->module = $moduleid;
        $moduleinfo->course = $targetcourseid;
        $moduleinfo->section = 0;
        $moduleinfo->visible = 1;
        // Keep the EXACT same name as the source survey - no "(cópia)"
        // suffix. The duplicate is a genuinely distinct instance with
        // its own id, its own course, its own responses; there is no
        // ambiguity in reusing the same display name across surveys, so
        // adding a suffix here only got in the way of admins who
        // deliberately want identical-looking survey names across
        // several disciplines.
        // Persist the raw source name. format_string() is for output and can
        // otherwise bake filters or escaped entities into the copied record.
        $moduleinfo->name = $source->name;
        $moduleinfo->intro = $source->intro;
        $moduleinfo->introformat = $source->introformat;
        $moduleinfo->introeditor = [
            'text' => $source->intro, 'format' => $source->introformat, 'itemid' => 0,
        ];
        // Course metadata is derived from the destination course by
        // survey_manager rather than copied from the source survey.
        $moduleinfo->teacherid = $targetcourseid === (int) SITEID
            ? null : $this->get_primary_teacherid($targetcourseid);
        $moduleinfo->opendate = $source->opendate;
        $moduleinfo->blockdate = $source->blockdate;
        $moduleinfo->closedate = $source->closedate;
        $moduleinfo->mandatory = $source->mandatory;
        // A Site home copy is institution-wide by definition. Copies to
        // regular courses remain course-scoped by default.
        $moduleinfo->blockscope = $targetcourseid === (int) SITEID ? 1 : 0;
        $moduleinfo->singleresponse = $source->singleresponse;
        $moduleinfo->anonymous = $source->anonymous;
        $moduleinfo->draftmode = $source->draftmode ?? survey::DRAFT_BROWSER;
        $moduleinfo->showondashboard = $targetcourseid === (int) SITEID
            ? (int) $source->showondashboard : 0;
        $moduleinfo->audience = audience::ALL;
        $moduleinfo->groupids = [];
        // Same collision as bulk_create(): never set $moduleinfo->availability
        // directly - it means something different to Moodle core. Applied
        // to the database directly once the instance exists, below.
        $moduleinfo->completionsubmit = $source->completionsubmit;
        $moduleinfo->completion = $source->completionsubmit
            ? COMPLETION_TRACKING_AUTOMATIC : COMPLETION_TRACKING_NONE;

        $transaction = $DB->start_delegated_transaction();
        $created = create_module($moduleinfo, $course);
        $DB->set_field(
            'satisfactionsurvey',
            'availability',
            (int) $source->availability,
            ['id' => $created->instance]
        );
        $DB->set_field(
            'satisfactionsurvey',
            'blockscope',
            $targetcourseid === (int) SITEID ? 1 : 0,
            ['id' => $created->instance]
        );

        // The intro text stores @@PLUGINFILE@@ references. Copy its files to
        // the new module context so embedded images/documents keep working.
        [, $sourcecm] = get_course_and_cm_from_instance($surveyid, 'satisfactionsurvey');
        [, $targetcm] = get_course_and_cm_from_instance(
            (int) $created->instance,
            'satisfactionsurvey'
        );
        $sourcecontext = \context_module::instance((int) $sourcecm->id);
        $targetcontext = \context_module::instance((int) $targetcm->id);
        $fs = get_file_storage();
        foreach (
            $fs->get_area_files(
                $sourcecontext->id,
                'mod_satisfactionsurvey',
                'intro',
                0,
                'id ASC',
                false
            ) as $file
        ) {
            $fs->create_file_from_storedfile([
                'contextid' => $targetcontext->id,
                'component' => 'mod_satisfactionsurvey',
                'filearea' => 'intro',
                'itemid' => 0,
            ], $file);
        }

        $questionsjson = (new question_builder())->export_json($surveyid);
        if (trim($questionsjson) !== '') {
            (new question_builder())->import_json((int) $created->instance, $questionsjson);
        }

        $this->audit->log(
            'survey_duplicate',
            'survey',
            (int) $created->instance,
            ['from' => $surveyid, 'targetcourse' => $targetcourseid],
            (int) $USER->id
        );
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
        $transaction->allow_commit();
        return (int) $created->instance;
    }

    /**
     * Duplicate one survey to several courses and/or course categories.
     *
     * Selecting a category includes every course directly inside it and every
     * course in all descendant categories. Explicit courses and category
     * results are merged, so only one copy is ever created per destination
     * course even when selections overlap.
     *
     * @param int $surveyid Source survey id.
     * @param int[] $targetcourseids Explicit destination course ids.
     * @param int[] $targetcategoryids Parent, child or grandchild category ids.
     * @return array<int, int> New survey ids keyed by destination course id.
     */
    public function duplicate_to_targets(
        int $surveyid,
        array $targetcourseids,
        array $targetcategoryids
    ): array {
        global $DB;

        $targetcourseids = array_values(array_unique(array_filter(
            array_map('intval', $targetcourseids),
            static fn(int $id): bool => $id > 0
        )));
        $targetcategoryids = array_values(array_unique(array_filter(
            array_map('intval', $targetcategoryids),
            static fn(int $id): bool => $id > 0
        )));

        $targets = [];
        foreach ($targetcourseids as $courseid) {
            if (!$DB->record_exists('course', ['id' => $courseid])) {
                throw new moodle_exception('invalidcourseid');
            }
            $targets[$courseid] = true;
        }

        if ($targetcategoryids) {
            $categoryrecords = $DB->get_records('course_categories', null, '', 'id, path');
            foreach ($targetcategoryids as $categoryid) {
                if (!isset($categoryrecords[$categoryid])) {
                    throw new moodle_exception(
                        'duplicate_invalidcategories',
                        'mod_satisfactionsurvey'
                    );
                }
            }

            $selectedcategories = array_fill_keys($targetcategoryids, true);
            $includedcategoryids = [];
            foreach ($categoryrecords as $category) {
                $pathids = array_values(array_filter(array_map(
                    'intval',
                    explode('/', trim((string) $category->path, '/'))
                )));
                foreach ($pathids as $pathid) {
                    if (isset($selectedcategories[$pathid])) {
                        $includedcategoryids[] = (int) $category->id;
                        break;
                    }
                }
            }

            if ($includedcategoryids) {
                [$categorysql, $categoryparams] = $DB->get_in_or_equal(
                    array_values(array_unique($includedcategoryids)),
                    SQL_PARAMS_NAMED,
                    'duplicate_category'
                );
                $categorycourseids = $DB->get_fieldset_select(
                    'course',
                    'id',
                    "category $categorysql AND id <> :duplicate_siteid",
                    $categoryparams + ['duplicate_siteid' => SITEID]
                );
                foreach ($categorycourseids as $courseid) {
                    $targets[(int) $courseid] = true;
                }
            }
        }

        if (!$targets) {
            if ($targetcategoryids) {
                throw new moodle_exception(
                    'duplicate_nocoursesincategories',
                    'mod_satisfactionsurvey'
                );
            }
            throw new moodle_exception(
                'duplicate_targetrequired',
                'mod_satisfactionsurvey'
            );
        }
        ksort($targets);

        $transaction = $DB->start_delegated_transaction();
        $created = [];
        foreach (array_keys($targets) as $courseid) {
            $created[$courseid] = $this->duplicate_to_course($surveyid, (int) $courseid);
        }
        $transaction->allow_commit();
        return $created;
    }

    /**
     * Resend the "pending survey" notice immediately to every user who
     * still has not responded to a survey - a manual nudge, independent of
     * the automatic daily reminder task.
     *
     * @param int $surveyid Survey id.
     * @param ?string $customsubject Customsubject.
     * @param ?string $custombody Custombody.
     * @return int Number of pending students whose popup was rearmed.
     */
    public function resend_reminder(
        int $surveyid,
        ?string $customsubject = null,
        ?string $custombody = null
    ): int {
        global $USER;
        $survey = $this->surveys->get_by_id($surveyid);
        $course = get_course($survey->course);
        $payload = (object) [
            'survey' => format_string($survey->name),
            'course' => format_string($course->fullname),
            'deadline' => $survey->blockdate || $survey->closedate
                ? userdate(
                    $survey->blockdate ?: $survey->closedate,
                    get_string('strftimedatetimeshort', 'langconfig')
                )
                : get_string('notavailable_short', 'mod_satisfactionsurvey'),
        ];
        $subject = $customsubject === null
            ? message_settings_service::get('remindersubject', $payload)
            : $this->interpolate_reminder($customsubject, $payload);
        $body = $custombody === null
            ? message_settings_service::get('reminderbody', $payload)
            : $this->interpolate_reminder($custombody, $payload);

        $sent = 0;
        $rearmed = 0;
        $pending = new pending_service();
        foreach (\mod_satisfactionsurvey\local\notification_helper::get_uncompleted_recipients($survey) as $userid) {
            // Rearm first and independently of Moodle message delivery. A
            // manual admin action must always override "Answer later";
            // notification preferences or a messaging failure must not stop
            // the in-page popup from appearing to a still-pending student.
            $pending->rearm_popup($userid);
            $rearmed++;
            try {
                if (
                    \mod_satisfactionsurvey\local\notification_helper::send(
                        'pendingreminder',
                        $userid,
                        $subject,
                        $body,
                        $survey->id
                    )
                ) {
                    $sent++;
                }
            } catch (\Throwable $exception) {
                debugging('mod_satisfactionsurvey manual reminder message failed: '
                    . $exception->getMessage(), DEBUG_DEVELOPER);
            }
        }
        $this->audit->log(
            'survey_manual_reminder',
            'survey',
            $surveyid,
            ['sent' => $sent, 'popuprearmed' => $rearmed],
            (int) $USER->id
        );
        return $rearmed;
    }

    /**
     * Resolve both placeholder styles accepted by the admin interfaces.
     *
     * @param string $text Reminder template.
     * @param stdClass $payload Survey, course and deadline values.
     * @return string Resolved reminder text.
     */
    private function interpolate_reminder(string $text, stdClass $payload): string {
        foreach (['survey', 'course', 'deadline'] as $key) {
            $value = (string) ($payload->$key ?? '');
            $text = str_replace(['{' . $key . '}', '{$a->' . $key . '}'], $value, $text);
        }
        return $text;
    }

    /**
     * Toggle a survey's availability flag (the "Ativação" switch on the
     * dashboard): when off, the survey never accepts responses and never
     * blocks its course, regardless of its dates - a fast way to
     * temporarily suspend a survey without touching its schedule.
     *
     * @param int $surveyid Survey id.
     * @return bool The new availability state.
     */
    public function toggle_availability(int $surveyid): bool {
        global $USER;
        $survey = $this->surveys->get_by_id($surveyid);
        $wasavailable = (int) $survey->availability === 1;
        $survey->availability = (int) $survey->availability === 1 ? 0 : 1;
        $this->surveys->save($survey);
        if (
            !$wasavailable && (int) $survey->mandatory === 1
                && $survey->accepts_responses()
        ) {
            \mod_satisfactionsurvey\local\notification_helper::queue_new_survey($surveyid);
        }
        $this->audit->log(
            'survey_toggle_availability',
            'survey',
            $surveyid,
            ['availability' => $survey->availability],
            (int) $USER->id
        );
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
        return (bool) $survey->availability;
    }


    /**
     * Set availability for multiple surveys at once (added v1.12.0).
     *
     * @param int[]  $ids       Survey IDs.
     * @param bool   $available True = activate, false = deactivate.
     * @return int Number of surveys updated.
     */
    public function set_availability_many(array $ids, bool $available): int {
        global $USER;
        if (empty($ids)) {
            return 0;
        }
        $updated = 0;
        foreach (array_unique(array_map('intval', $ids)) as $surveyid) {
            try {
                $survey = $this->surveys->get_by_id($surveyid);
                $wasavailable = (int) $survey->availability === 1;
                $survey->availability = (int) $available;
                $this->surveys->save($survey);
                if (
                    !$wasavailable && $available
                        && (int) $survey->mandatory === 1
                        && $survey->accepts_responses()
                ) {
                    \mod_satisfactionsurvey\local\notification_helper::queue_new_survey($surveyid);
                }
                $updated++;
            } catch (\Throwable $e) {
                continue;
            }
        }
        $this->audit->log(
            'survey_bulk_set_availability',
            'survey',
            0,
            ['ids' => $ids, 'available' => $available],
            (int) $USER->id
        );
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
        return $updated;
    }

    /**
     * Mark one or more surveys as mandatory (or optional) in bulk.
     *
     * Only mandatory surveys count as pending, show the popup, send
     * notifications and block courses. A survey that becomes notifiable
     * through this change (mandatory + available + accepting responses)
     * queues the same "new survey" notice as the quick-edit form does.
     *
     * @param int[] $ids       Survey IDs.
     * @param bool  $mandatory True = mandatory, false = optional.
     * @return int Number of surveys updated.
     */
    public function set_mandatory_many(array $ids, bool $mandatory): int {
        global $USER;
        if (empty($ids)) {
            return 0;
        }
        $manager = new survey_manager($this->surveys);
        $updated = 0;
        foreach (array_unique(array_map('intval', $ids)) as $surveyid) {
            try {
                $survey = $this->surveys->get_by_id($surveyid);
                $wasnotifiable = (int) $survey->mandatory === 1
                    && (int) $survey->availability === 1
                    && $survey->accepts_responses();
                if ((int) $survey->mandatory === (int) $mandatory) {
                    $updated++;
                    continue;
                }
                $survey->mandatory = (int) $mandatory;
                $survey = $manager->update($survey);
                if (
                    !$wasnotifiable && $mandatory
                        && (int) $survey->availability === 1
                        && $survey->accepts_responses()
                ) {
                    \mod_satisfactionsurvey\local\notification_helper::queue_new_survey($surveyid);
                }
                $updated++;
            } catch (\Throwable $e) {
                continue;
            }
        }
        $this->audit->log(
            'survey_bulk_set_mandatory',
            'survey',
            0,
            ['ids' => $ids, 'mandatory' => $mandatory],
            (int) $USER->id
        );
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
        return $updated;
    }

    /**
     * Delete one or more surveys entirely (thin batch wrapper over
     * survey_manager::delete(), which already cascades correctly).
     *
     * @param int[] $surveyids Survey ids to delete.
     * @return int Number of surveys actually deleted.
     */
    public function delete_many(array $surveyids): int {
        $manager = new survey_manager();
        $deleted = 0;
        foreach (array_unique(array_map('intval', $surveyids)) as $surveyid) {
            try {
                $manager->delete($surveyid);
                $deleted++;
            } catch (\dml_missing_record_exception $exception) {
                continue;
            }
        }
        return $deleted;
    }
}
