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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/satisfactionsurvey/backup/moodle2/restore_satisfactionsurvey_stepslib.php');

/**
 * Restore task for one mod_satisfactionsurvey activity instance.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_satisfactionsurvey_activity_task extends restore_activity_task {
    /**
     * Define (add) particular settings this activity can have.
     */
    protected function define_my_settings() {
        // No activity-specific settings beyond the standard userinfo toggle.
    }

    /**
     * Define (add) particular steps this activity can have.
     */
    protected function define_my_steps() {
        $this->add_step(
            new restore_satisfactionsurvey_activity_structure_step(
                'satisfactionsurvey_structure',
                'satisfactionsurvey.xml'
            )
        );
    }

    /**
     * Define the contents in the activity that must be processed by the
     * link decoder (mirrors backup_satisfactionsurvey_activity_task).
     *
     * @return array
     */
    public static function define_decode_contents() {
        return [
            new restore_decode_content(
                'satisfactionsurvey',
                ['intro'],
                'satisfactionsurvey'
            ),
            new restore_decode_content(
                'satisfactionsurvey_question',
                ['description', 'helptext'],
                'satisfactionsurvey_question'
            ),
        ];
    }

    /**
     * Define the decoding rules for links in the activity content.
     *
     * @return array
     */
    public static function define_decode_rules() {
        return [
            new restore_decode_rule(
                'SATISFACTIONSURVEYINDEX',
                '/mod/satisfactionsurvey/index.php?id=$1',
                'course'
            ),
            new restore_decode_rule(
                'SATISFACTIONSURVEYVIEWBYID',
                '/mod/satisfactionsurvey/view.php?id=$1',
                'course_module'
            ),
        ];
    }

    /**
     * Define the restore log rules for this activity's own logs (standard
     * log store entries created via the Events API).
     *
     * @return array
     */
    public static function define_restore_log_rules() {
        return [
            new restore_log_rule(
                'satisfactionsurvey',
                'add',
                'view.php?id={course_module}',
                '{satisfactionsurvey}'
            ),
            new restore_log_rule(
                'satisfactionsurvey',
                'update',
                'view.php?id={course_module}',
                '{satisfactionsurvey}'
            ),
            new restore_log_rule(
                'satisfactionsurvey',
                'view',
                'view.php?id={course_module}',
                '{satisfactionsurvey}'
            ),
            new restore_log_rule(
                'satisfactionsurvey',
                'submit',
                'view.php?id={course_module}',
                '{satisfactionsurvey}'
            ),
        ];
    }
}
