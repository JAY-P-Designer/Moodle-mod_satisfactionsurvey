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

use core\task\scheduled_task;
use mod_satisfactionsurvey\service\audit_service;

/**
 * Daily housekeeping: audit retention, stale rate-limit windows, temporary
 * chart snapshots and very old popup dismissals.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class purge_expired_data extends scheduled_task {
    /**
     * Localised task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_purgeexpired', 'mod_satisfactionsurvey');
    }

    /**
     * Run the housekeeping.
     */
    public function execute(): void {
        global $DB;

        $auditpurged = (new audit_service())->purge_expired();

        $DB->delete_records_select(
            'satisfactionsurvey_ratelimit',
            'windowstart < :cutoff',
            ['cutoff' => time() - DAYSECS]
        );
        $DB->delete_records_select(
            'satisfactionsurvey_dismissal',
            'timedismissed < :cutoff',
            ['cutoff' => time() - (30 * DAYSECS)]
        );

        // Successful PDF exports delete their snapshots immediately. This
        // fallback removes files left behind by an interrupted request.
        $chartfiles = $DB->get_records_select(
            'files',
            'component = :component AND filearea = :filearea
                AND filename <> :directory AND timecreated < :filecutoff',
            [
                'component' => 'mod_satisfactionsurvey',
                'filearea' => 'chartimages',
                'directory' => '.',
                'filecutoff' => time() - DAYSECS,
            ],
            '',
            'id, contextid, itemid'
        );
        $chartspurged = 0;
        $fs = get_file_storage();
        $chartareas = [];
        foreach ($chartfiles as $file) {
            $chartareas[(int) $file->contextid . ':' . (int) $file->itemid] = $file;
        }
        foreach ($chartareas as $file) {
            $fs->delete_area_files(
                (int) $file->contextid,
                'mod_satisfactionsurvey',
                'chartimages',
                (int) $file->itemid
            );
            $chartspurged++;
        }
        // Drafts are temporary by definition: purge stale drafts after
        // 30 days and immediately remove those belonging to surveys that
        // are closed, unavailable, or no longer configured for server use.
        $DB->delete_records_select(
            'satisfactionsurvey_draft',
            'timemodified < :draftcutoff OR surveyid IN (
                SELECT id FROM {satisfactionsurvey}
                 WHERE draftmode <> :servermode OR availability = 0
                    OR (closedate > 0 AND closedate <= :nowclosed)
            )',
            [
                'draftcutoff' => time() - (30 * DAYSECS),
                'servermode' => \mod_satisfactionsurvey\entity\survey::DRAFT_SERVER,
                'nowclosed' => time(),
            ]
        );

        mtrace("mod_satisfactionsurvey: housekeeping done ({$auditpurged} audit rows, "
            . "{$chartspurged} chart files purged).");
    }
}
