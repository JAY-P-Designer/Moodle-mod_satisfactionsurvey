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
 * Export endpoint: ?id=<cmid>&format=excel|csv|pdf|print&sesskey=...
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

use mod_satisfactionsurvey\service\export_service;
use mod_satisfactionsurvey\service\rate_limiter;

$id = required_param('id', PARAM_INT); // Course module id.
$format = required_param('format', PARAM_ALPHA);

[$course, $cm, $survey] = satisfactionsurvey_get_records_from_cmid($id);

// Export access is governed by the activity capability below. A system-level
// Quality role therefore does not need artificial enrolments in every course.
require_login(null, false);
$context = context_module::instance($cm->id);
require_capability('mod/satisfactionsurvey:export', $context);
require_sesskey();

(new rate_limiter())->assert(rate_limiter::ACTION_EXPORT, (int) $USER->id);

// Only print renders a Moodle page. File exports must not initialise any
// page output before their download headers are emitted.
if ($format === 'print') {
    $PAGE->set_url(
        '/mod/satisfactionsurvey/export.php',
        ['id' => $cm->id, 'format' => $format]
    );
    $PAGE->set_title(format_string($survey->name));
    $PAGE->set_heading(format_string($course->fullname));
    $PAGE->set_pagelayout('embedded');
    $PAGE->activityheader->set_attrs(['hidecompletion' => true]);
}

(new export_service())->export($survey, $format, (int) $USER->id);
