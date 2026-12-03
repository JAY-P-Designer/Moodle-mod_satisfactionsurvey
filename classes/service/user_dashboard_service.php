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
use moodle_url;

/**
 * Institutional surveys explicitly selected for the current user's Dashboard.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class user_dashboard_service {
    /** @var array<int, array<int, bool>> Surveys rendered in native blocks during this request. */
    private static array $displayed = [];

    /**
     * Avoid repeating block cards in the automatic Dashboard area.
     *
     * @param int $userid Userid.
     * @param array $rows Rows.
     */
    public static function note_displayed(int $userid, array $rows): void {
        foreach ($rows as $row) {
            self::$displayed[$userid][(int) $row['surveyid']] = true;
        }
    }

    /**
     * Return open, unanswered surveys; an explicit selection ignores the automatic-display flag.
     *
     * @param int $userid Userid.
     * @param ?array $surveyids Surveyids.
     */
    public function get_surveys(int $userid, ?array $surveyids = null): array {
        global $DB;
        if ($userid <= 0) {
            return [];
        }
        $selectionsql = 's.showondashboard = 1';
        $selectionparams = [];
        if ($surveyids !== null) {
            $surveyids = array_values(array_unique(array_filter(
                array_map('intval', $surveyids),
                static fn(int $id): bool => $id > 0
            )));
            if (!$surveyids) {
                return [];
            }
            [$insql, $selectionparams] = $DB->get_in_or_equal(
                $surveyids,
                SQL_PARAMS_NAMED,
                'dashboard_survey'
            );
            $selectionsql = "s.id $insql";
        }
        $now = time();
        $records = $DB->get_records_sql(
            "SELECT s.* FROM {satisfactionsurvey} s
              WHERE s.course = :siteid AND $selectionsql AND s.availability = 1
                AND s.opendate > 0 AND s.opendate <= :nowopen
                AND (s.closedate = 0 OR s.closedate > :nowclose)
                AND EXISTS (SELECT 1 FROM {satisfactionsurvey_question} q WHERE q.surveyid = s.id)
                AND NOT EXISTS (SELECT 1 FROM {satisfactionsurvey_completed} done
                                 WHERE done.surveyid = s.id AND done.userid = :userid)",
            ['siteid' => (int) SITEID, 'nowopen' => $now, 'nowclose' => $now, 'userid' => $userid] + $selectionparams
        );
        $audiences = new audience_service();
        $rows = [];
        foreach ($records as $record) {
            if ($surveyids === null && isset(self::$displayed[$userid][(int) $record->id])) {
                continue;
            }
            $survey = survey::from_record($record);
            if (
                !$survey->is_sitewide() || !$survey->accepts_responses($now)
                    || !$audiences->includes($survey, $userid)
            ) {
                continue;
            }
            try {
                $cm = get_coursemodule_from_instance(
                    'satisfactionsurvey',
                    $survey->id,
                    (int) SITEID,
                    false,
                    MUST_EXIST
                );
            } catch (\moodle_exception $exception) {
                continue;
            }
            $deadline = (int) ($survey->blockdate ?: $survey->closedate);
            $rows[] = [
                'surveyid' => (int) $survey->id,
                'name' => format_string($survey->name),
                'mandatory' => (bool) $survey->mandatory,
                'respondurl' => (new moodle_url('/mod/satisfactionsurvey/view.php', [
                    'id' => $cm->id, 'returnurl' => (new moodle_url('/my/'))->out(false),
                ]))->out(false),
                'deadline' => $deadline > 0 ? get_string(
                    'userdashboard_deadline',
                    'mod_satisfactionsurvey',
                    \satisfactionsurvey_userdate($deadline)
                ) : '',
                'sortdeadline' => $deadline ?: PHP_INT_MAX,
            ];
        }
        usort($rows, static fn(array $a, array $b): int => $a['sortdeadline'] <=> $b['sortdeadline']);
        return $rows;
    }
}
