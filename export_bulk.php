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
 * Bulk export endpoint: combines several surveys' export data into ONE
 * downloadable file per format, instead of exporting each survey one at a
 * time. Called from the dashboard's bulk-action toolbar
 * (?surveyids=1,2,3&format=excel|csv|pdf).
 *
 * Unlike export.php (single survey, cmid-based), this endpoint is
 * dashboard-scoped (system context) since it may span several courses at
 * once. The caller needs dashboard access and export permission in every
 * selected activity; mutation permission is deliberately not required.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_satisfactionsurvey\service\export_service;
use mod_satisfactionsurvey\service\rate_limiter;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\export\csv_exporter;
use mod_satisfactionsurvey\export\excel_exporter;
use mod_satisfactionsurvey\export\pdf_exporter;

require_login(null, false);
$context = context_system::instance();
require_capability('mod/satisfactionsurvey:viewdashboard', $context);
require_sesskey();

$surveyids = required_param('surveyids', PARAM_SEQUENCE);
$format    = required_param('format', PARAM_ALPHA);

$ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $surveyids)))));
if (empty($ids)) {
    throw new moodle_exception('err_invalidaction', 'mod_satisfactionsurvey');
}

(new rate_limiter())->assert(rate_limiter::ACTION_EXPORT, (int) $USER->id);

if (!in_array($format, ['excel', 'csv', 'pdf'], true)) {
    throw new moodle_exception('err_invalidexportformat', 'mod_satisfactionsurvey');
}
raise_memory_limit(MEMORY_EXTRA);
$service = new export_service();
$surveys = new survey_repository();
$contexts = [];

foreach ($ids as $surveyid) {
    $survey = $surveys->get_by_id($surveyid);
    [, $cm] = get_course_and_cm_from_instance($surveyid, 'satisfactionsurvey', $survey->course);
    require_capability('mod/satisfactionsurvey:export', context_module::instance($cm->id));
    $contexts[] = $service->build_context($survey, (int) $USER->id);
}

if (empty($contexts)) {
    throw new moodle_exception('nosurveysfound', 'mod_satisfactionsurvey');
}

(new \mod_satisfactionsurvey\service\audit_service())->log(
    'export_bulk_' . $format,
    null,
    null,
    ['surveyids' => $ids],
    (int) $USER->id
);
$institutionname = $contexts[0]->institutionname ?? '';
$filename = get_string('bulk_export_title', 'mod_satisfactionsurvey')
    . '_' . userdate(time(), '%Y%m%d_%His');

switch ($format) {
    case 'csv':
        (new csv_exporter())->export_multiple($contexts, $filename);
        break;

    case 'excel':
        (new excel_exporter())->export_multiple($contexts, $filename);
        break;

    case 'pdf':
        (new pdf_exporter())->export_multiple($contexts, $institutionname);
        break;

    default:
        throw new moodle_exception('err_invalidexportformat', 'mod_satisfactionsurvey');
}
