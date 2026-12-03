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

declare(strict_types=1);

namespace mod_satisfactionsurvey;

use context_system;
use core\hook\navigation\primary_extend;
use core\hook\output\before_footer_html_generation;
use mod_satisfactionsurvey\service\pending_service;
use moodle_url;
use navigation_node;
use pix_icon;

/**
 * Hook API callbacks for primary navigation and the automatic pending popup.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /** @var string[] Page layouts where the popup may appear. */
    private const LAYOUTS = [
        'mydashboard', 'mycourses', 'frontpage', 'standard',
        'course', 'incourse', 'coursecategory',
    ];

    /** @var int Seconds between active-page checks for a newly sent reminder. */
    private const CHECK_INTERVAL = 15;

    /**
     * Add the central dashboard to Moodle's primary navigation.
     *
     * The link is capability-driven rather than role-driven. This means a
     * member of the Quality team, or any other non-manager user explicitly
     * granted viewdashboard, receives the same visible route to the dashboard
     * as a manager or site administrator. Users without the capability do not
     * see the link and dashboard.php still enforces the capability itself.
     *
     * @param primary_extend $hook The primary-navigation hook.
     */
    public static function extend_primary_navigation(primary_extend $hook): void {
        try {
            if (!isloggedin() || isguestuser() || during_initial_install()) {
                return;
            }

            if (!\mod_satisfactionsurvey\service\navbar_visibility_service::is_enabled()) {
                return;
            }

            if (
                !has_capability(
                    'mod/satisfactionsurvey:viewdashboard',
                    context_system::instance()
                )
            ) {
                return;
            }

            $hook->get_primaryview()->add(
                get_string('dashboardtitle', 'mod_satisfactionsurvey'),
                new moodle_url('/mod/satisfactionsurvey/dashboard.php'),
                navigation_node::TYPE_CUSTOM,
                null,
                'mod_satisfactionsurvey_dashboard',
                new pix_icon('i/report', '')
            );
        } catch (\Throwable $e) {
            // A navigation enhancement must never make the Moodle header fail.
            debugging('mod_satisfactionsurvey primary-navigation hook failed: '
                . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Inject the pending_modal AMD boot when a popup is due.
     *
     * CRITICAL: this hook fires on nearly every page across the ENTIRE
     * site (see LAYOUTS above - dashboard, course pages, frontpage,
     * category pages...), not just this plugin's own pages. An uncaught
     * exception anywhere in here (a bad capability check, a broken
     * pending_service query, anything) does not just break THIS
     * feature - it can break the surrounding page's rendering entirely,
     * including the top navigation bar and breadcrumb, for every single
     * user on the site, on every page they visit. The entire body is
     * therefore wrapped in a try/catch: any failure here is logged (in
     * debug mode only, never surfaced to the end user) and the hook
     * simply does nothing for that page load - a missed reminder popup
     * is a minor inconvenience; a broken site-wide navigation bar is not
     * an acceptable trade-off for it.
     *
     * @param before_footer_html_generation $hook The hook.
     */
    public static function before_footer_html_generation(
        before_footer_html_generation $hook
    ): void {
        try {
            self::maybe_show_dashboard_surveys($hook);
        } catch (\Throwable $e) {
            debugging('mod_satisfactionsurvey user-dashboard hook failed: '
                . $e->getMessage(), DEBUG_DEVELOPER);
        }
        try {
            self::maybe_show_pending_popup();
        } catch (\Throwable $e) {
            debugging('mod_satisfactionsurvey pending-popup hook failed: '
                . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Enforce institution-wide blocks even on pages without a course login.
     *
     * Most Moodle pages call require_login() and are covered by the
     * after_require_login callback in lib.php. A few public-capable entry
     * points (notably Site home, depending on the site's force-login
     * setting) can render for an already authenticated user without doing
     * so. Running the same cached check before HTTP headers closes that gap.
     *
     * @param \core\hook\output\before_http_headers $hook The hook.
     */
    public static function before_http_headers(
        \core\hook\output\before_http_headers $hook
    ): void {
        if (
            during_initial_install() || CLI_SCRIPT
                || defined('AJAX_SCRIPT') && AJAX_SCRIPT === true
        ) {
            return;
        }
        if (!isloggedin() || isguestuser()) {
            return;
        }
        \mod_satisfactionsurvey\service\blocking_service::intercept(null, null, false);
    }

    /**
     * Render selected Site home surveys on the current user's own dashboard.
     *
     * @param before_footer_html_generation $hook Hook.
     */
    private static function maybe_show_dashboard_surveys(before_footer_html_generation $hook): void {
        global $PAGE, $USER;
        if (
            !isloggedin() || isguestuser() || during_initial_install()
                || $PAGE->pagelayout !== 'mydashboard'
                || !preg_match('~/my(?:/index\.php)?/?$~', $PAGE->url->get_path())
        ) {
            return;
        }
        $rows = (new \mod_satisfactionsurvey\service\user_dashboard_service())
            ->get_surveys((int) $USER->id);
        if (!$rows) {
            return;
        }
        $hook->add_html($PAGE->get_renderer('mod_satisfactionsurvey')->render_from_template(
            'mod_satisfactionsurvey/user_dashboard',
            ['surveys' => $rows, 'count' => count($rows), 'domid' => 'ss-user-dashboard-surveys']
        ));
        $PAGE->requires->js_call_amd('mod_satisfactionsurvey/user_dashboard', 'init');
    }

    /**
     * The actual pending-popup logic, split out from the hook entry
     * point above purely so the whole thing can be wrapped in one
     * try/catch without an awkward extra indentation level.
     */
    private static function maybe_show_pending_popup(): void {
        global $PAGE, $USER;

        if (
            !isloggedin() || isguestuser() || during_initial_install()
                || !in_array($PAGE->pagelayout, self::LAYOUTS, true)
        ) {
            return;
        }
        // Never pop over the plugin's own pages.
        if (str_starts_with($PAGE->url->get_path(), '/mod/satisfactionsurvey/')) {
            return;
        }

        $pending = new pending_service();
        // Only students who currently have something pending receive the
        // lightweight browser poll. Fifteen seconds keeps a manual resend
        // responsive while avoiding the previous 12 requests per minute.
        if ($pending->count_pending((int) $USER->id) === 0) {
            return;
        }

        $PAGE->requires->js_call_amd('mod_satisfactionsurvey/pending_modal', 'init', [[
            'pendingurl' => (new moodle_url('/mod/satisfactionsurvey/pending.php'))
                ->out(false),
            'pollinterval' => self::CHECK_INTERVAL,
        ]]);
    }
}
