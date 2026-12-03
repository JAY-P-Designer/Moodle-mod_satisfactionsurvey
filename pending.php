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
 * Dedicated pending-surveys page: table + progress bar
 * ("3 de 8 concluídos · 37%").
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_satisfactionsurvey\output\pending_page;
use mod_satisfactionsurvey\service\pending_service;

require_login(null, false);

$PAGE->set_url('/mod/satisfactionsurvey/pending.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_title(get_string('pendingtitle', 'mod_satisfactionsurvey'));
$PAGE->set_heading(get_string('pendingtitle', 'mod_satisfactionsurvey'));
$PAGE->set_pagelayout('standard');
$PAGE->navbar->add(get_string('pendingtitle', 'mod_satisfactionsurvey'));

$details = (new pending_service())->get_pending_details((int) $USER->id);
$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);
if ($returnurl === '') {
    $returnurl = (new moodle_url('/my/'))->out(false);
}

$renderer = $PAGE->get_renderer('mod_satisfactionsurvey');

echo $OUTPUT->header();
echo $renderer->render(new pending_page(
    $details['rows'],
    $details['done'],
    $details['total'],
    $returnurl
));
echo $OUTPUT->footer();
