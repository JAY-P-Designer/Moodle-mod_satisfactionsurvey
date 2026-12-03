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

namespace mod_satisfactionsurvey\task;

use core\task\manager;
use core\task\scheduled_task;
use mod_satisfactionsurvey\entity\value\survey_status;
use mod_satisfactionsurvey\local\notification_helper;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\service\survey_manager;

/**
 * Per-minute status materialisation: draft -> open -> blocking -> closed.
 *
 * Surveys entering OPEN queue a new-survey notice and surveys entering
 * BLOCKING queue a block notice, so scheduled date changes are communicated
 * without requiring the activity to be edited again.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_survey_states extends scheduled_task {
    /**
     * Localised task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_updatestates', 'mod_satisfactionsurvey');
    }

    /**
     * Run the due transitions.
     */
    public function execute(): void {
        $now = time();
        $repository = new survey_repository();

        // Capture notification-worthy transitions before materialising.
        // queue_adhoc_task(..., true) below protects against duplicate queue
        // rows if two cron runners briefly inspect the same transition.
        $enteringopen = [];
        $enteringblock = [];
        foreach ($repository->get_pending_transitions($now) as $survey) {
            $newstatus = $survey->effective_status($now)->code();
            if (
                $survey->status !== survey_status::OPEN
                    && $newstatus === survey_status::OPEN
                    && (int) $survey->mandatory === 1
                    && (int) $survey->availability === 1
            ) {
                $enteringopen[] = $survey->id;
            }
            if (
                $survey->status !== survey_status::BLOCKING
                    && $newstatus === survey_status::BLOCKING
                    && (int) $survey->mandatory === 1
            ) {
                $enteringblock[] = $survey->id;
            }
        }

        $count = (new survey_manager($repository))->run_transitions($now);
        mtrace("mod_satisfactionsurvey: {$count} survey state transition(s).");

        foreach ($enteringopen as $surveyid) {
            notification_helper::queue_new_survey($surveyid);
            mtrace("mod_satisfactionsurvey: queued new-survey notice for survey {$surveyid}.");
        }
        foreach ($enteringblock as $surveyid) {
            $adhoc = new notify_blocked_users();
            $adhoc->set_custom_data(['surveyid' => $surveyid]);
            manager::queue_adhoc_task($adhoc, true);
            mtrace("mod_satisfactionsurvey: queued block notice for survey {$surveyid}.");
        }
    }
}
