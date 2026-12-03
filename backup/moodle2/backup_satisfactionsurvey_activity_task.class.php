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

require_once($CFG->dirroot . '/mod/satisfactionsurvey/backup/moodle2/backup_satisfactionsurvey_stepslib.php');

/**
 * Backup task for one mod_satisfactionsurvey activity instance.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_satisfactionsurvey_activity_task extends backup_activity_task {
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
            new backup_satisfactionsurvey_activity_structure_step(
                'satisfactionsurvey_structure',
                'satisfactionsurvey.xml'
            )
        );
    }

    /**
     * Encode content links, rewriting plugin URLs found in intro/description
     * fields so restored courses point to the correct new ids.
     *
     * @param string $content The content to encode.
     * @return string The encoded content.
     */
    public static function encode_content_links($content) {
        global $CFG;
        $base = preg_quote($CFG->wwwroot . '/mod/satisfactionsurvey', '/');

        // Link to the list of surveys.
        $content = preg_replace(
            "/({$base}\/index\.php\?id=)(\d+)/",
            '$@SATISFACTIONSURVEYINDEX*$2@$',
            $content
        );

        // Link to a survey view page by course module id.
        $content = preg_replace(
            "/({$base}\/view\.php\?id=)(\d+)/",
            '$@SATISFACTIONSURVEYVIEWBYID*$2@$',
            $content
        );

        return $content;
    }
}
