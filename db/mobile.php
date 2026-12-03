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
 * Moodle App integration for mod_satisfactionsurvey.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$addons = [
    'mod_satisfactionsurvey' => [
        'handlers' => [
            'satisfactionsurvey' => [
                'delegate' => 'CoreCourseModuleDelegate',
                'method' => 'mobile_course_view',
                // Also initialise from the activity handler. Some App layouts
                // do not load the custom Home handler early enough.
                'init' => 'mobile_app_init',
                'displaydata' => [
                    'icon' => $CFG->wwwroot . '/mod/satisfactionsurvey/pix/icon.png',
                    'class' => 'satisfactionsurvey-mobile',
                ],
                'styles' => [
                    'url' => $CFG->wwwroot . '/mod/satisfactionsurvey/mobile.css',
                    'version' => 2026102101,
                ],
            ],
            'pendingsurveys' => [
                'delegate' => 'CoreMainMenuHomeDelegate',
                'method' => 'mobile_pending_view',
                // Install the native pending notice and course access guard
                // as soon as the official App retrieves this site plugin.
                'init' => 'mobile_app_init',
                'displaydata' => [
                    // The App prefixes this key with plugin.mod_satisfactionsurvey.
                    'title' => 'pendingtitle',
                    'class' => 'satisfactionsurvey-mobile-tab',
                ],
                'priority' => 1000,
                'styles' => [
                    'url' => $CFG->wwwroot . '/mod/satisfactionsurvey/mobile.css',
                    'version' => 2026101515,
                ],
                'ptrenabled' => true,
            ],
        ],
        'lang' => [
            ['pluginname', 'satisfactionsurvey'],
            ['anonymous', 'satisfactionsurvey'],
            ['submitresponse', 'satisfactionsurvey'],
            ['mobile_required', 'satisfactionsurvey'],
            ['mobile_optional', 'satisfactionsurvey'],
            ['mobile_selectanswer', 'satisfactionsurvey'],
            ['mobile_completed', 'satisfactionsurvey'],
            ['mobile_notavailable', 'satisfactionsurvey'],
            ['mobile_noquestions', 'satisfactionsurvey'],
            ['mobile_noaccess', 'satisfactionsurvey'],
            ['mobile_submission_success', 'satisfactionsurvey'],
            ['teacherchoose', 'satisfactionsurvey'],
            ['teachermodalitychoose', 'satisfactionsurvey'],
            ['teachermode_theory', 'satisfactionsurvey'],
            ['teachermode_practice', 'satisfactionsurvey'],
            ['teachermode_both', 'satisfactionsurvey'],
            ['teacherautoselected', 'satisfactionsurvey'],
            ['teachernone', 'satisfactionsurvey'],
            ['pendingtitle', 'satisfactionsurvey'],
            ['respond', 'satisfactionsurvey'],
            ['sitewide_destination', 'satisfactionsurvey'],
            ['mobile_pending_intro', 'satisfactionsurvey'],
            ['mobile_progress', 'satisfactionsurvey'],
            ['mobile_blocking_title', 'satisfactionsurvey'],
            ['mobile_blocking_notice', 'satisfactionsurvey'],
            ['mobile_blocking_now', 'satisfactionsurvey'],
            ['mobile_no_pending', 'satisfactionsurvey'],
            ['mobile_response_saved', 'satisfactionsurvey'],
            ['mobile_choose_survey', 'satisfactionsurvey'],
        ],
    ],
];
