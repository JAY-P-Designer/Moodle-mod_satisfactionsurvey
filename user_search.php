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
 * Read-only account lookup for the simulation and individual permission pages.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);
require(__DIR__ . '/../../config.php');

require_login(null, false);
$purpose = required_param('purpose', PARAM_ALPHA);
if (!in_array($purpose, ['simulation', 'permissions'], true)) {
    throw new invalid_parameter_exception('Invalid search purpose.');
}
require_capability($purpose === 'permissions' ? 'mod/satisfactionsurvey:managepermissions'
    : 'mod/satisfactionsurvey:viewdashboard', context_system::instance());
require_sesskey();
$query = core_text::substr(trim(optional_param('q', '', PARAM_TEXT)), 0, 100);
$data = (new \mod_satisfactionsurvey\service\student_simulation_service())
    ->search_context($query, $purpose === 'permissions');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(
    ['users' => $data['users'], 'status' => $data['searchstatus']],
    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
);
