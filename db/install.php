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
 * Post-installation routine for mod_satisfactionsurvey.
 *
 * Sets deterministic defaults for every site-level setting so the plugin
 * behaves predictably even before an administrator visits the settings page.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Executed after the plugin tables are created.
 *
 * @return bool Always true.
 */
function xmldb_satisfactionsurvey_install(): bool {
    // Institutional identity used on PDF exports and page headers.
    set_config('institutionname', '', 'mod_satisfactionsurvey');

    // Optional student-facing support channels. Only configured and valid
    // values are shown when a response cannot resolve an eligible teacher.
    set_config('supportphone', '', 'mod_satisfactionsurvey');
    set_config('supportemail', '', 'mod_satisfactionsurvey');
    set_config('supportwhatsapp', '', 'mod_satisfactionsurvey');

    // Use each user's Moodle timezone unless the administrator chooses one
    // fixed timezone for every survey date.
    set_config('forcetimezone', '', 'mod_satisfactionsurvey');

    // Popup behaviour: minimum interval (seconds) before the pending popup
    // is shown again after the user clicks "Remind me later". Default: 4 hours.
    set_config('remindinterval', 4 * HOURSECS, 'mod_satisfactionsurvey');

    // Whether a survey keeps blocking courses after its close date.
    // Default: 0 (a closed survey stops blocking - "closed does not punish").
    set_config('keepblockafterclose', 0, 'mod_satisfactionsurvey');

    // Store client IP on identified (non-anonymous) responses.
    set_config('storeip', 0, 'mod_satisfactionsurvey');

    // Audit IP storage is a separate, privacy-sensitive opt-in.
    set_config('storeauditip', 0, 'mod_satisfactionsurvey');

    // Rate limiting: window length (seconds) and max requests per window.
    set_config('ratelimitwindow', 60, 'mod_satisfactionsurvey');
    set_config('ratelimitsubmit', 10, 'mod_satisfactionsurvey');
    set_config('ratelimitreport', 60, 'mod_satisfactionsurvey');
    set_config('ratelimitexport', 10, 'mod_satisfactionsurvey');

    // Audit trail retention in days (purged by the purge_expired_data task).
    set_config('auditretention', 365, 'mod_satisfactionsurvey');

    return true;
}
