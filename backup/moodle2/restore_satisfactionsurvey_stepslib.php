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
 * Restore structure step for mod_satisfactionsurvey.
 *
 * Anonymity is preserved on restore by design: process_satisfactionsurvey_response
 * never remaps userid when it is 0 (anonymous), and always forces the
 * anonhash to a freshly generated value rather than trusting the backup file
 * verbatim (defence in depth against a tampered .mbz).
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_satisfactionsurvey_activity_structure_step extends restore_activity_structure_step {
    /** @var array<int, int> Old question id -> new question id, for this instance. */
    private array $questionidmap = [];

    /** @var array<int, string> Old question id -> question type. */
    private array $questiontypemap = [];

    /**
     * Define the restore structure paths.
     *
     * @return array
     */
    protected function define_structure() {
        $paths = [];
        $userinfo = $this->get_setting_value('userinfo');

        $paths[] = new restore_path_element('satisfactionsurvey', '/activity/satisfactionsurvey');
        $paths[] = new restore_path_element(
            'satisfactionsurvey_group',
            '/activity/satisfactionsurvey/groups/group'
        );
        $paths[] = new restore_path_element(
            'satisfactionsurvey_question',
            '/activity/satisfactionsurvey/questions/question'
        );
        $paths[] = new restore_path_element(
            'satisfactionsurvey_option',
            '/activity/satisfactionsurvey/questions/question/options/option'
        );

        if ($userinfo) {
            $paths[] = new restore_path_element(
                'satisfactionsurvey_response',
                '/activity/satisfactionsurvey/responses/response'
            );
            $paths[] = new restore_path_element(
                'satisfactionsurvey_answer',
                '/activity/satisfactionsurvey/responses/response/answers/answer'
            );
            $paths[] = new restore_path_element(
                'satisfactionsurvey_completed',
                '/activity/satisfactionsurvey/completed_records/completed'
            );
            $paths[] = new restore_path_element(
                'satisfactionsurvey_draft',
                '/activity/satisfactionsurvey/draft_records/draft'
            );
        }

        return $this->prepare_activity_structure($paths);
    }

    /**
     * Process the satisfactionsurvey element: create the activity instance.
     *
     * @param array $data Raw restore data.
     */
    protected function process_satisfactionsurvey($data): void {
        global $DB;
        $data = (object) $data;
        $data->course = $this->get_courseid();
        $data->showondashboard = (int) $data->course === (int) SITEID
            ? (int) !empty($data->showondashboard) : 0;

        $data->teacherid = $this->get_mappingid('user', $data->teacherid) ?: null;
        $data->usermodified = $this->get_mappingid('user', (int) ($data->usermodified ?? 0))
            ?: (int) get_admin()->id;
        // Categoryid and courseunit describe the destination course. They
        // must never retain metadata from the source site/course.
        $targetcourse = get_course($this->get_courseid());
        $data->categoryid = (int) $targetcourse->category;
        $data->courseunit = (string) $targetcourse->fullname;

        $data->opendate = $this->apply_date_offset($data->opendate);
        $data->blockdate = $this->apply_date_offset($data->blockdate);
        $data->closedate = $this->apply_date_offset($data->closedate);
        $data->timecreated = $this->apply_date_offset($data->timecreated);
        $data->timemodified = $this->apply_date_offset($data->timemodified);

        $newitemid = $DB->insert_record('satisfactionsurvey', $data);
        $this->apply_activity_instance($newitemid);
    }

    /**
     * Process one audience group row.
     *
     * @param array $data Raw restore data.
     */
    protected function process_satisfactionsurvey_group($data): void {
        global $DB;
        $data = (object) $data;
        $groupid = $this->get_mappingid('group', $data->groupid);
        if (!$groupid) {
            return; // Group not restored (e.g. restoring into another course).
        }
        $DB->insert_record('satisfactionsurvey_group', (object) [
            'surveyid' => $this->get_new_parentid('satisfactionsurvey'),
            'groupid' => $groupid,
        ]);
    }

    /**
     * Process one question row, tracking the old->new id mapping locally
     * (options and answers of this instance need it and it is not a
     * cross-activity identifier, so the shared mapping table is not used).
     *
     * @param array $data Raw restore data.
     */
    protected function process_satisfactionsurvey_question($data): void {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $data->surveyid = $this->get_new_parentid('satisfactionsurvey');
        $data->timecreated = $this->apply_date_offset($data->timecreated);
        $data->timemodified = $this->apply_date_offset($data->timemodified);

        $newid = $DB->insert_record('satisfactionsurvey_question', $data);
        $this->questionidmap[$oldid] = $newid;
        $this->questiontypemap[$oldid] = (string) $data->qtype;
        $this->set_mapping('satisfactionsurvey_question', $oldid, $newid);
    }

    /**
     * Process one question option row.
     *
     * @param array $data Raw restore data.
     */
    protected function process_satisfactionsurvey_option($data): void {
        global $DB;
        $data = (object) $data;
        $data->questionid = $this->get_new_parentid('satisfactionsurvey_question');
        $DB->insert_record('satisfactionsurvey_option', $data);
    }

    /**
     * Process one response header. Anonymous responses (userid == 0) are
     * restored exactly as anonymous: no user mapping is attempted and a
     * fresh anonhash is generated regardless of the stored value.
     *
     * @param array $data Raw restore data.
     */
    protected function process_satisfactionsurvey_response($data): void {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $data->surveyid = $this->get_new_parentid('satisfactionsurvey');
        $data->timecreated = $this->apply_date_offset($data->timecreated);

        if ((int) $data->userid > 0) {
            $mapped = $this->get_mappingid('user', $data->userid);
            if (!$mapped) {
                return; // Identified respondent not restored: drop the row.
            }
            $data->userid = $mapped;
            $data->anonhash = null;
        } else {
            $data->userid = 0;
            $data->anonhash = random_string(64);
        }

        $newid = $DB->insert_record('satisfactionsurvey_response', $data);
        $this->set_mapping('satisfactionsurvey_response', $oldid, $newid);
    }

    /**
     * Process one answer row, remapping to the new question id.
     *
     * @param array $data Raw restore data.
     */
    protected function process_satisfactionsurvey_answer($data): void {
        global $DB;
        $data = (object) $data;
        $data->responseid = $this->get_new_parentid('satisfactionsurvey_response');
        if (!$data->responseid) {
            // The parent is deliberately omitted when its identified user
            // was not restored. Never create an answer orphaned at id 0.
            return;
        }
        $oldquestionid = (int) $data->questionid;
        $data->questionid = $this->questionidmap[$data->questionid]
            ?? $this->get_mappingid('satisfactionsurvey_question', $data->questionid);
        if (!$data->questionid) {
            return; // Orphaned answer: its question could not be mapped.
        }
        if (($this->questiontypemap[$oldquestionid] ?? '') === 'teacher') {
            $data->value = $this->remap_teacher_value((string) $data->value);
        }
        $DB->insert_record('satisfactionsurvey_answer', $data);
    }

    /**
     * Process one participation record.
     *
     * @param array $data Raw restore data.
     */
    protected function process_satisfactionsurvey_completed($data): void {
        global $DB;
        $data = (object) $data;
        $userid = $this->get_mappingid('user', $data->userid);
        if (!$userid) {
            return; // User not restored: drop the participation record.
        }
        $data->surveyid = $this->get_new_parentid('satisfactionsurvey');
        $data->userid = $userid;
        $data->timecompleted = $this->apply_date_offset($data->timecompleted);
        $DB->insert_record('satisfactionsurvey_completed', $data);
    }

    /**
     * Restore one provisional server-side draft.
     *
     * Question ids are keys inside the JSON payload and teacher answers
     * contain user ids inside a second JSON string, so both layers need an
     * explicit remap. Invalid or unmapped entries are discarded.
     *
     * @param array $data Raw restore data.
     */
    protected function process_satisfactionsurvey_draft($data): void {
        global $DB;
        $data = (object) $data;
        $userid = $this->get_mappingid('user', (int) $data->userid);
        if (!$userid) {
            return;
        }

        $decoded = json_decode((string) $data->data, true);
        if (!is_array($decoded)) {
            return;
        }
        $clean = [];
        foreach ($decoded as $name => $value) {
            if (!preg_match('/^q([1-9][0-9]*)$/', (string) $name, $matches)) {
                continue;
            }
            $oldquestionid = (int) $matches[1];
            $newquestionid = $this->questionidmap[$oldquestionid]
                ?? $this->get_mappingid('satisfactionsurvey_question', $oldquestionid);
            if (!$newquestionid) {
                continue;
            }

            if (($this->questiontypemap[$oldquestionid] ?? '') === 'teacher') {
                $clean['q' . $newquestionid] = $this->remap_teacher_value((string) $value);
            } else if (is_scalar($value) || $value === null) {
                $clean['q' . $newquestionid] = (string) ($value ?? '');
            } else if (is_array($value)) {
                $clean['q' . $newquestionid] = array_values(array_map(
                    'strval',
                    array_filter($value, 'is_scalar')
                ));
            }
        }

        $encoded = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || strlen($encoded) > 524288) {
            return;
        }
        $DB->insert_record('satisfactionsurvey_draft', (object) [
            'surveyid' => $this->get_new_parentid('satisfactionsurvey'),
            'userid' => $userid,
            'data' => $encoded,
            'timecreated' => $this->apply_date_offset((int) $data->timecreated),
            'timemodified' => $this->apply_date_offset((int) $data->timemodified),
        ]);
    }

    /**
     * Remap the user ids embedded in a teacher-question answer.
     *
     * @param string $value Stored canonical or legacy value.
     * @return string Canonical JSON containing only restored users.
     */
    private function remap_teacher_value(string $value): string {
        $mapped = [];
        foreach (\mod_satisfactionsurvey\question\teacher::decode_value($value) as $selection) {
            $teacherid = $this->get_mappingid('user', (int) $selection['teacherid']);
            if ($teacherid) {
                $mapped[] = [
                    'teacherid' => $teacherid,
                    'mode' => (string) $selection['mode'],
                ];
            }
        }
        return (string) json_encode($mapped, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Restore the embedded files used by the standard intro editor.
     */
    protected function after_execute() {
        $this->add_related_files('mod_satisfactionsurvey', 'intro', null);
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
    }
}
