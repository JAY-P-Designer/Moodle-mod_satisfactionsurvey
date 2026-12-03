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
 * Whole-site block shown for an unanswered institution-wide survey.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_satisfactionsurvey\output\blocked_course_page;
use mod_satisfactionsurvey\service\pending_service;

require_login(null, false);
$context = context_system::instance();
$pending = new pending_service();

if (!$pending->is_site_blocked((int) $USER->id)) {
    redirect(new moodle_url('/my/'));
}

$sitesurveys = $pending->get_site_blocking_surveys((int) $USER->id);
$first = reset($sitesurveys);
if (!$first) {
    $pending->invalidate((int) $USER->id);
    redirect(new moodle_url('/my/'));
}

$cm = get_coursemodule_from_instance(
    'satisfactionsurvey',
    $first->id,
    SITEID,
    false,
    MUST_EXIST
);
$respondurl = new moodle_url('/mod/satisfactionsurvey/view.php', [
    'id' => $cm->id,
    'fromsiteblocked' => 1,
]);
$logouturl = new moodle_url('/login/logout.php', ['sesskey' => sesskey()]);
$sitename = format_string($SITE->fullname);
$pendingcount = count($sitesurveys);

$PAGE->set_url('/mod/satisfactionsurvey/blocked_site.php');
$PAGE->set_context($context);
$PAGE->set_title(get_string('siteblocked_title', 'mod_satisfactionsurvey'));
$PAGE->set_heading('');
$PAGE->set_pagelayout('standard');
$PAGE->add_body_class('ss-blocked-page');
$PAGE->add_body_class('ss-site-blocked-page');

$renderer = $PAGE->get_renderer('mod_satisfactionsurvey');
echo $OUTPUT->header();
echo $renderer->render(new blocked_course_page(
    $sitename,
    $pendingcount,
    $respondurl->out(false),
    true,
    $logouturl->out(false),
    format_string($first->name)
));
echo $OUTPUT->footer();
