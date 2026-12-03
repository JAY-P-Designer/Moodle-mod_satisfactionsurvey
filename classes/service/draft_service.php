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
use mod_satisfactionsurvey\repository\question_repository;
use mod_satisfactionsurvey\repository\completion_repository;
use moodle_exception;

/**
 * Store and retrieve provisional server-side responses.
 *
 * Drafts are deliberately kept outside the response/answer tables so they
 * never affect reports, completion or the anonymous-response contract.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft_service {
    /** Maximum encoded draft size (512 KiB). */
    private const MAX_BYTES = 524288;

    /**
     * Get the current user's draft.
     *
     * @param survey $survey Survey.
     * @param int $userid User id.
     * @return array{data: string, timemodified: int}
     */
    public function get(survey $survey, int $userid): array {
        global $DB;
        $this->assert_available($survey, $userid);
        $record = $DB->get_record('satisfactionsurvey_draft', [
            'surveyid' => $survey->id,
            'userid' => $userid,
        ], 'data, timemodified');
        return [
            'data' => $record ? (string) $record->data : '{}',
            'timemodified' => $record ? (int) $record->timemodified : 0,
        ];
    }

    /**
     * Upsert a sanitized partial response.
     *
     * @param survey $survey Survey.
     * @param int $userid User id.
     * @param string $json Form values encoded as JSON.
     * @return array{data: string, timemodified: int}
     */
    public function save(survey $survey, int $userid, string $json): array {
        global $DB;
        $this->assert_available($survey, $userid);
        if (strlen($json) > self::MAX_BYTES) {
            throw new moodle_exception('err_drafttoolarge', 'mod_satisfactionsurvey');
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            throw new moodle_exception('err_invaliddraft', 'mod_satisfactionsurvey');
        }

        $questions = (new question_repository())->get_by_survey($survey->id);
        $clean = [];
        foreach ($decoded as $name => $value) {
            if (!preg_match('/^q([1-9][0-9]*)$/', (string) $name, $matches)) {
                continue;
            }
            $questionid = (int) $matches[1];
            if (!isset($questions[$questionid])) {
                continue;
            }
            if (is_scalar($value) || $value === null) {
                $clean[$name] = (string) ($value ?? '');
            } else if (is_array($value)) {
                $clean[$name] = array_values(array_map(
                    'strval',
                    array_filter($value, 'is_scalar')
                ));
            }
        }
        $encoded = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || strlen($encoded) > self::MAX_BYTES) {
            throw new moodle_exception('err_drafttoolarge', 'mod_satisfactionsurvey');
        }

        $now = time();
        $existingid = $DB->get_field('satisfactionsurvey_draft', 'id', [
            'surveyid' => $survey->id,
            'userid' => $userid,
        ]);
        if ($existingid) {
            $DB->update_record('satisfactionsurvey_draft', (object) [
                'id' => $existingid,
                'data' => $encoded,
                'timemodified' => $now,
            ]);
        } else {
            try {
                $DB->insert_record('satisfactionsurvey_draft', (object) [
                    'surveyid' => $survey->id,
                    'userid' => $userid,
                    'data' => $encoded,
                    'timecreated' => $now,
                    'timemodified' => $now,
                ]);
            } catch (\dml_write_exception $exception) {
                // Two devices may create the first draft concurrently.
                // The unique survey/user index chooses one insert; update
                // that row with the latest payload instead of failing.
                $existingid = $DB->get_field('satisfactionsurvey_draft', 'id', [
                    'surveyid' => $survey->id,
                    'userid' => $userid,
                ], MUST_EXIST);
                $DB->update_record('satisfactionsurvey_draft', (object) [
                    'id' => $existingid,
                    'data' => $encoded,
                    'timemodified' => $now,
                ]);
            }
        }
        return ['data' => $encoded, 'timemodified' => $now];
    }

    /**
     * Delete one user's draft.
     *
     * @param survey $survey Survey.
     * @param int $userid User id.
     */
    public function delete(survey $survey, int $userid): void {
        global $DB;
        $DB->delete_records('satisfactionsurvey_draft', [
            'surveyid' => $survey->id,
            'userid' => $userid,
        ]);
    }

    /**
     * Ensure server drafts are enabled and the respondent remains eligible.
     *
     * @param survey $survey Survey.
     * @param int $userid Userid.
     */
    private function assert_available(survey $survey, int $userid): void {
        if ($survey->draftmode !== survey::DRAFT_SERVER) {
            throw new moodle_exception('err_draftdisabled', 'mod_satisfactionsurvey');
        }
        if (
            !$survey->accepts_responses()
                || !$survey->get_audience()->includes($userid, $survey->course)
        ) {
            throw new moodle_exception('err_notopen', 'mod_satisfactionsurvey');
        }
        if (
            $survey->singleresponse
                && (new completion_repository())->is_completed($survey->id, $userid)
        ) {
            throw new moodle_exception('err_alreadyresponded', 'mod_satisfactionsurvey');
        }
    }
}
