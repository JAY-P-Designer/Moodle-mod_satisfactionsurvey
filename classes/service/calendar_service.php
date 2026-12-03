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

/**
 * Synchronise public survey dates with Moodle's native calendar.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class calendar_service {
    /**
     * Upsert one opening and one deadline event, removing obsolete duplicates.
     *
     * @param int $surveyid Surveyid.
     */
    public function sync(int $surveyid): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/calendar/lib.php');

        $survey = $DB->get_record(
            'satisfactionsurvey',
            ['id' => $surveyid],
            'id, course, name, opendate, closedate, availability'
        );
        if (!$survey) {
            $this->delete($surveyid);
            return;
        }
        $cm = get_coursemodule_from_instance('satisfactionsurvey', $surveyid, (int) $survey->course);
        if (!$cm) {
            // Add_instance runs before Moodle binds the new course module.
            // course_module_created will synchronise it once that binding exists.
            return;
        }

        $factory = \core\lock\lock_config::get_lock_factory('mod_satisfactionsurvey_calendar');
        $lock = $factory->get_lock('survey_' . $surveyid, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout', 'error');
        }
        try {
            $existing = $DB->get_records(
                'event',
                ['modulename' => 'satisfactionsurvey', 'instance' => $surveyid],
                'id ASC'
            );
            $published = (int) $survey->availability === 1 && (int) $survey->opendate > 0;
            foreach (['open' => 'opendate', 'close' => 'closedate'] as $type => $field) {
                $timestamp = $published ? (int) $survey->$field : 0;
                if ($timestamp <= 0) {
                    continue;
                }
                $event = (object) [
                    'name' => get_string(
                        $type === 'open' ? 'calendaropen' : 'calendarclose',
                        'mod_satisfactionsurvey',
                        $survey->name
                    ),
                    'description' => '',
                    'format' => FORMAT_HTML,
                    'courseid' => (int) $survey->course,
                    'groupid' => 0,
                    'userid' => 0,
                    'modulename' => 'satisfactionsurvey',
                    'instance' => $surveyid,
                    'eventtype' => $type,
                    'type' => CALENDAR_EVENT_TYPE_STANDARD,
                    'timestart' => $timestamp,
                    'timesort' => $timestamp,
                    'timeduration' => 0,
                    'visible' => (int) $cm->visible,
                ];
                $match = null;
                foreach ($existing as $record) {
                    if ($record->eventtype === $type) {
                        $match = $record;
                        break;
                    }
                }
                if ($match) {
                    \calendar_event::load($match->id)->update($event, false);
                    unset($existing[$match->id]);
                } else {
                    \calendar_event::create($event, false);
                }
            }
            foreach ($existing as $record) {
                \calendar_event::load($record->id)->delete();
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Remove calendar entries before deleting the activity, including direct dashboard deletions.
     *
     * @param int $surveyid Surveyid.
     */
    public function delete(int $surveyid): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/calendar/lib.php');
        foreach (
            $DB->get_records(
                'event',
                ['modulename' => 'satisfactionsurvey', 'instance' => $surveyid]
            ) as $record
        ) {
            \calendar_event::load($record->id)->delete();
        }
    }
}
