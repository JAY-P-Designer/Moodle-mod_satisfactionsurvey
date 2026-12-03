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
 * Site administration settings for mod_satisfactionsurvey.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Register the cross-course dashboard as a site report, retaining the
// Site administration -> Reports route for anyone holding
// mod/satisfactionsurvey:viewdashboard. The primary-navigation hook provides
// the direct route for authorised non-administrators. The dashboard and the
// plugin settings use separate capabilities, both independently revocable.
$ADMIN->add('reports', new admin_externalpage(
    'mod_satisfactionsurvey_dashboard',
    get_string('dashboardtitle', 'mod_satisfactionsurvey'),
    new moodle_url('/mod/satisfactionsurvey/dashboard.php'),
    'mod/satisfactionsurvey:viewdashboard'
));

$settings->req_capability = ['mod/satisfactionsurvey:configure'];
if ($hassiteconfig || has_capability('mod/satisfactionsurvey:configure', context_system::instance())) {
    $settings->add(new admin_setting_heading(
        'mod_satisfactionsurvey/institutionheading',
        get_string('institutionheading', 'mod_satisfactionsurvey'),
        get_string('institutionheading_desc', 'mod_satisfactionsurvey')
    ));

    $settings->add(new admin_setting_configtext(
        'mod_satisfactionsurvey/institutionname',
        get_string('institutionname', 'mod_satisfactionsurvey'),
        get_string('institutionname_desc', 'mod_satisfactionsurvey'),
        '',
        PARAM_TEXT
    ));

    // The institutional logo is stored as a system-context file (filearea
    // "logo", itemid 0) and managed through this admin_setting_configstoredfile,
    // so no custom upload handling is needed.
    $settings->add(new admin_setting_configstoredfile(
        'mod_satisfactionsurvey/logofile',
        get_string('logofile', 'mod_satisfactionsurvey'),
        get_string('logofile_desc', 'mod_satisfactionsurvey'),
        'logo',
        0,
        ['maxfiles' => 1, 'accepted_types' => ['.png', '.jpg', '.jpeg']]
    ));

    $settings->add(new admin_setting_heading(
        'mod_satisfactionsurvey/supportheading',
        get_string('supportheading', 'mod_satisfactionsurvey'),
        get_string('supportheading_desc', 'mod_satisfactionsurvey')
    ));

    $settings->add(new admin_setting_configtext(
        'mod_satisfactionsurvey/supportphone',
        get_string('supportphone', 'mod_satisfactionsurvey'),
        get_string('supportphone_desc', 'mod_satisfactionsurvey'),
        '',
        PARAM_TEXT
    ));

    $settings->add(new admin_setting_configtext(
        'mod_satisfactionsurvey/supportemail',
        get_string('supportemail', 'mod_satisfactionsurvey'),
        get_string('supportemail_desc', 'mod_satisfactionsurvey'),
        '',
        PARAM_EMAIL
    ));

    $settings->add(new admin_setting_configtext(
        'mod_satisfactionsurvey/supportwhatsapp',
        get_string('supportwhatsapp', 'mod_satisfactionsurvey'),
        get_string('supportwhatsapp_desc', 'mod_satisfactionsurvey'),
        '',
        PARAM_TEXT
    ));

    $settings->add(new admin_setting_heading(
        'mod_satisfactionsurvey/behaviourheading',
        get_string('behaviourheading', 'mod_satisfactionsurvey'),
        ''
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_satisfactionsurvey/shownavbar',
        get_string('navbar_showsetting', 'mod_satisfactionsurvey'),
        get_string('navbar_showsetting_desc', 'mod_satisfactionsurvey'),
        1
    ));

    // A fixed timezone for this plugin's own dates, independent of each
    // individual user's Moodle profile timezone. Without this, a survey's
    // opendate/blockdate/closedate is interpreted (on entry) and displayed
    // (on every page) using whichever timezone the CURRENT user's account
    // happens to have configured - which can differ between the teacher
    // who created the survey and the admin viewing it later, making dates
    // appear to be off by exactly that timezone difference (commonly one
    // hour). Setting this explicitly removes that ambiguity site-wide.
    $timezones = core_date::get_list_of_timezones(null, true);
    $timezonechoices = ['' => get_string('tz_useraccount', 'mod_satisfactionsurvey')]
        + $timezones;
    $settings->add(new admin_setting_configselect(
        'mod_satisfactionsurvey/forcetimezone',
        get_string('forcetimezone', 'mod_satisfactionsurvey'),
        get_string('forcetimezone_desc', 'mod_satisfactionsurvey'),
        '',
        $timezonechoices
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_satisfactionsurvey/keepblockafterclose',
        get_string('keepblockafterclose', 'mod_satisfactionsurvey'),
        get_string('keepblockafterclose_desc', 'mod_satisfactionsurvey'),
        0
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_satisfactionsurvey/storeip',
        get_string('storeip', 'mod_satisfactionsurvey'),
        get_string('storeip_desc', 'mod_satisfactionsurvey'),
        0
    ));

    $settings->add(new admin_setting_heading(
        'mod_satisfactionsurvey/ratelimitheading',
        get_string('ratelimitheading', 'mod_satisfactionsurvey'),
        get_string('ratelimitheading_desc', 'mod_satisfactionsurvey')
    ));

    $settings->add(new admin_setting_configtext(
        'mod_satisfactionsurvey/ratelimitwindow',
        get_string('ratelimitwindow', 'mod_satisfactionsurvey'),
        get_string('ratelimitwindow_desc', 'mod_satisfactionsurvey'),
        60,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'mod_satisfactionsurvey/ratelimitsubmit',
        get_string('ratelimitsubmit', 'mod_satisfactionsurvey'),
        '',
        10,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'mod_satisfactionsurvey/ratelimitreport',
        get_string('ratelimitreport', 'mod_satisfactionsurvey'),
        '',
        60,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'mod_satisfactionsurvey/ratelimitexport',
        get_string('ratelimitexport', 'mod_satisfactionsurvey'),
        '',
        10,
        PARAM_INT
    ));

    $settings->add(new admin_setting_heading(
        'mod_satisfactionsurvey/auditheading',
        get_string('auditheading', 'mod_satisfactionsurvey'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'mod_satisfactionsurvey/auditretention',
        get_string('auditretention', 'mod_satisfactionsurvey'),
        get_string('auditretention_desc', 'mod_satisfactionsurvey'),
        365,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_satisfactionsurvey/storeauditip',
        get_string('storeauditip', 'mod_satisfactionsurvey'),
        get_string('storeauditip_desc', 'mod_satisfactionsurvey'),
        0
    ));
}
