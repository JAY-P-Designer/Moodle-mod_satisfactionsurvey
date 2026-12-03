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
 * Uninstallation cleanup for mod_satisfactionsurvey.
 *
 * The core uninstaller already drops the plugin tables (from install.xml),
 * removes rows from config_plugins, capabilities, events, tasks and files
 * owned by the component. This routine removes the artefacts the core does
 * NOT clean automatically: the dedicated Quality role, prefixed user
 * preferences and live cache data.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Executed before the plugin tables are dropped.
 *
 * @return bool Always true.
 */
function xmldb_satisfactionsurvey_uninstall(): bool {
    global $DB;

    // Remove the dedicated system role created and owned by this plugin. This
    // also removes its role assignments, preventing an orphaned Quality role
    // after Ausculta is uninstalled.
    $qualityroleid = $DB->get_field('role', 'id', [
        'shortname' => 'satisfactionsurvey_quality',
    ]);
    if ($qualityroleid) {
        delete_role((int) $qualityroleid);
    }

    $roles = $DB->get_records_select('role', $DB->sql_like('shortname', ':prefix'), [
        'prefix' => $DB->sql_like_escape('satisfactionsurvey_restrict_') . '%',
    ], '', 'id, shortname');
    foreach ($roles as $role) {
        if (preg_match('/^satisfactionsurvey_restrict_[0-9]+$/', $role->shortname)) {
            delete_role((int) $role->id);
        }
    }

    // Remove per-user preferences created by the plugin (dashboard filters,
    // reminder timestamps and legacy popup state). Escape the literal
    // underscores before appending the SQL wildcard so similarly named
    // preferences belonging to another component can never be removed.
    $like = $DB->sql_like('name', ':prefname');
    $prefix = $DB->sql_like_escape('mod_satisfactionsurvey_');
    $DB->delete_records_select(
        'user_preferences',
        $like,
        ['prefname' => $prefix . '%']
    );

    // Purge every MUC cache owned by the component so no stale definitions
    // survive in shared stores.
    \cache_helper::purge_by_definition('mod_satisfactionsurvey', 'pendingblock');
    \cache_helper::purge_by_definition('mod_satisfactionsurvey', 'surveystats');
    \cache_helper::purge_by_definition('mod_satisfactionsurvey', 'pendinglist');

    return true;
}
