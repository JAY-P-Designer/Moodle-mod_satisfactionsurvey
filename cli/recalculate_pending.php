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
 * CLI: purge every cached pending/blocked state (support tooling).
 *
 * Usage: php mod/satisfactionsurvey/cli/recalculate_pending.php [--userid=N]
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognised] = cli_get_params(
    ['userid' => 0, 'help' => false],
    ['h' => 'help']
);
if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognised)));
}
if ($options['help']) {
    cli_writeln('Purge cached pending/blocked survey state.');
    cli_writeln('Options: --userid=N  purge one user only (default: all).');
    exit(0);
}

$userid = (int) $options['userid'];
if ($userid > 0) {
    \mod_satisfactionsurvey\cache\pending_cache_helper::invalidate($userid);
    cli_writeln("Purged pending cache for user {$userid}.");
} else {
    \cache_helper::purge_by_definition('mod_satisfactionsurvey', 'pendingblock');
    cli_writeln('Purged pending cache for all users.');
}
exit(0);
