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
use mod_satisfactionsurvey\entity\value\survey_status;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\repository\survey_repository_interface;
use stdClass;

/**
 * Survey lifecycle use cases: create, update, delete, status transitions.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class survey_manager {
    /** @var survey_repository_interface Survey repository. */
    private survey_repository_interface $surveys;

    /** @var audit_service Audit trail. */
    private audit_service $audit;

    /**
     * Constructor.
     *
     * @param survey_repository_interface|null $surveys Injected repository.
     * @param audit_service|null $audit Injected audit service.
     */
    public function __construct(
        ?survey_repository_interface $surveys = null,
        ?audit_service $audit = null
    ) {
        $this->surveys = $surveys ?? new survey_repository();
        $this->audit = $audit ?? new audit_service();
    }

    /**
     * Map activity form data (mod_form) to a survey entity.
     *
     * @param stdClass $data Data from mod_form.
     * @param survey|null $existing Existing entity when updating.
     * @return survey
     */
    public function from_form(stdClass $data, ?survey $existing = null): survey {
        global $DB, $USER;
        $survey = $existing ?? new survey();
        $survey->course = (int) $data->course;
        $course = $DB->get_record(
            'course',
            ['id' => $survey->course],
            'id, fullname, category',
            MUST_EXIST
        );
        $survey->name = trim($data->name);
        $survey->intro = $data->intro ?? '';
        $survey->introformat = (int) ($data->introformat ?? FORMAT_HTML);
        // These values describe the owning Moodle course; accepting them
        // from a form allowed contradictory metadata to be stored.
        $survey->categoryid = (int) $course->category;
        $survey->courseunit = trim((string) $course->fullname);
        $survey->teacherid = !empty($data->teacherid) ? (int) $data->teacherid : null;
        $survey->opendate = (int) ($data->opendate ?? 0);
        $survey->blockdate = (int) ($data->blockdate ?? 0);
        $survey->closedate = (int) ($data->closedate ?? 0);
        $survey->mandatory = empty($data->mandatory) ? 0 : 1;
        // The normal activity form never controls this high-impact option.
        // New surveys are course-only; an existing value set by an admin
        // is preserved when a teacher edits the activity.
        $survey->blockscope = (int) ($existing->blockscope ?? 0);
        $survey->singleresponse = empty($data->singleresponse) ? 0 : 1;
        $survey->anonymous = empty($data->anonymous) ? 0 : 1;
        $draftmode = isset($data->draftmode)
            ? (int) $data->draftmode
            : ($existing->draftmode ?? survey::DRAFT_BROWSER);
        $survey->draftmode = in_array(
            $draftmode,
            [survey::DRAFT_NONE, survey::DRAFT_BROWSER, survey::DRAFT_SERVER],
            true
        )
            ? $draftmode : survey::DRAFT_BROWSER;
        $survey->audience = (int) ($data->audience ?? 0);
        $survey->availability = isset($data->availability) && $data->availability === 0 ? 0 : 1;
        $survey->showondashboard = $survey->is_sitewide()
            ? (isset($data->showondashboard) ? (int) !empty($data->showondashboard)
                : (int) ($existing->showondashboard ?? 0)) : 0;
        $survey->completionsubmit = empty($data->completionsubmit) ? 0 : 1;
        $survey->groupids = array_map('intval', (array) ($data->groupids ?? []));
        $survey->usermodified = (int) $USER->id;
        // Materialise the effective status immediately (never wait for cron).
        $survey->status = $survey->effective_status()->code();
        return $survey;
    }

    /**
     * Create a survey.
     *
     * @param survey $survey Entity to create.
     * @return survey Persisted entity.
     */
    public function create(survey $survey): survey {
        $now = time();
        $survey->timecreated = $now;
        $survey->timemodified = $now;
        $survey = $this->surveys->save($survey);
        $this->audit->log(
            'survey_create',
            'survey',
            $survey->id,
            ['name' => $survey->name, 'course' => $survey->course]
        );
        $this->invalidate_caches();
        return $survey;
    }

    /**
     * Update a survey.
     *
     * @param survey $survey Entity to update.
     * @return survey Persisted entity.
     */
    public function update(survey $survey): survey {
        global $DB;
        $survey->timemodified = time();
        $survey->status = $survey->effective_status()->code();
        $survey = $this->surveys->save($survey);
        // Switching away from server drafts is also a retention decision:
        // remove provisional user-linked content immediately.
        if ($survey->draftmode !== survey::DRAFT_SERVER) {
            $DB->delete_records('satisfactionsurvey_draft', ['surveyid' => $survey->id]);
        }
        $this->audit->log(
            'survey_update',
            'survey',
            $survey->id,
            ['name' => $survey->name]
        );
        $this->invalidate_caches();
        return $survey;
    }

    /**
     * Delete a survey and all dependent data.
     *
     * @param int $surveyid Survey id.
     */
    public function delete(int $surveyid): void {
        $this->surveys->delete($surveyid);
        $this->audit->log('survey_delete', 'survey', $surveyid);
        $this->invalidate_caches();
    }

    /**
     * Run all due status transitions (called by the scheduled task and,
     * lazily, before status-sensitive reads).
     *
     * @param int|null $now Reference time.
     * @return int Number of surveys transitioned.
     */
    public function run_transitions(?int $now = null): int {
        $now = $now ?? time();
        $count = 0;
        foreach ($this->surveys->get_pending_transitions($now) as $survey) {
            $newstatus = $survey->effective_status($now)->code();
            if ($newstatus !== $survey->status) {
                $this->surveys->update_status($survey->id, $newstatus);
                $this->audit->log(
                    'survey_transition',
                    'survey',
                    $survey->id,
                    ['from' => $survey->status, 'to' => $newstatus],
                    0
                );
                $count++;
            }
        }
        if ($count > 0) {
            $this->invalidate_caches();
        }
        return $count;
    }

    /**
     * Invalidate the MUC caches affected by survey changes.
     */
    private function invalidate_caches(): void {
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
    }
}
