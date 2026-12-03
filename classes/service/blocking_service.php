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

namespace mod_satisfactionsurvey\service;

use context;
use context_course;
use moodle_exception;
use moodle_url;

/**
 * Course access interception and release.
 *
 * intercept() is called from the after_require_login plugin callback (see
 * lib.php), meaning it runs inside require_login() for every course and
 * course-module page load - the core files are never modified. When the
 * current user has an uncompleted mandatory survey in blocking state for the
 * course being accessed, the request is redirected to blocked.php, except on
 * allow-listed scripts (the plugin's own pages plus login/profile/dashboard
 * areas, which the specification keeps accessible).
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class blocking_service {
    /** @var string[] Script prefixes that must never be intercepted. */
    private const ALLOWLIST = [
        '/mod/satisfactionsurvey/',
        '/login/',
        '/my/',
        '/message/',
        '/lib/',
        '/webservice/',
        '/admin/',
        '/theme/',
        '/pluginfile.php',
        '/enrol/',
    ];

    /**
     * Technical and recovery routes still reachable during a full-site block.
     * The dashboard, My courses, messages and normal admin pages are
     * intentionally absent: an institution-wide block covers all ordinary
     * Moodle navigation. Only the plugin's student response journey remains
     * reachable, and /login/ remains reachable so Cancel can log out safely.
     *
     * @var string[]
     */
    private const SITE_BLOCK_ALLOWLIST = [
        '/mod/satisfactionsurvey/blocked_site.php',
        '/mod/satisfactionsurvey/pending.php',
        '/mod/satisfactionsurvey/view.php',
        '/mod/satisfactionsurvey/submit.php',
        '/login/',
        '/lib/ajax/',
        '/webservice/',
        '/theme/',
        '/pluginfile.php',
    ];

    /**
     * Exact script paths (not prefixes) that must never be intercepted even
     * though they live under a course context - the user's own profile and
     * account pages. Deliberately narrower than a "/user/" prefix, which
     * would also match '/user/index.php' (the course participant list) -
     * that page, along with course grades ('/grade/'), IS meant to be
     * blocked: only the survey itself, messages and the user's own account
     * remain reachable while blocked.
     *
     * @var string[]
     */
    private const ALLOWLIST_EXACT_PREFIXES = [
        '/user/profile.php',
        '/user/edit.php',
        '/user/preferences.php',
        '/user/view.php',
    ];

    /**
     * Intercept a course access after require_login() succeeded.
     *
     * @param mixed $courseorid Course record or id given to require_login.
     * @param mixed $cm Course module, when the access targets one.
     * @param bool $preventredirect require_login() was told not to redirect.
     */
    public static function intercept(
        mixed $courseorid,
        mixed $cm,
        bool $preventredirect
    ): void {
        global $USER, $SESSION;

        $pending = new pending_service();
        $script = self::current_script_path();

        // Institution-wide surveys take precedence over course blocking and
        // are evaluated even when require_login() was called without a
        // course. That is what makes Dashboard, Site home, profiles, reports
        // and every other normal authenticated page consistently unavailable.
        if ($pending->is_site_blocked((int) $USER->id)) {
            if (self::is_site_block_allowlisted($script)) {
                return;
            }
            if (empty($SESSION->mod_satisfactionsurvey_siteblocknotified)) {
                $SESSION->mod_satisfactionsurvey_siteblocknotified = true;
                (new audit_service())->log(
                    'site_block_apply',
                    'user',
                    (int) $USER->id,
                    ['pendingcount' => $pending->count_pending_sitewide((int) $USER->id)],
                    (int) $USER->id
                );
            }
            if ($preventredirect) {
                throw new moodle_exception('err_siteblocked', 'mod_satisfactionsurvey');
            }
            redirect(new moodle_url('/mod/satisfactionsurvey/blocked_site.php'));
        }

        $courseid = self::resolve_courseid($courseorid);
        if ($courseid <= 0 || $courseid == SITEID || self::is_allowlisted($script)) {
            return;
        }
        if (!$pending->is_course_blocked((int) $USER->id, $courseid)) {
            return;
        }

        // Log the block once per course per session to avoid event floods.
        $notified = $SESSION->mod_satisfactionsurvey_blocknotified ?? [];
        if (empty($notified[$courseid])) {
            $notified[$courseid] = true;
            $SESSION->mod_satisfactionsurvey_blocknotified = $notified;
            \mod_satisfactionsurvey\event\course_blocked::create([
                'context' => context_course::instance($courseid),
                'relateduserid' => (int) $USER->id,
                'other' => ['pendingcount' =>
                    $pending->count_pending_for_course((int) $USER->id, $courseid)],
            ])->trigger();
            (new audit_service())->log(
                'block_apply',
                'course',
                $courseid,
                [],
                (int) $USER->id
            );
        }

        if ($preventredirect) {
            throw new moodle_exception('err_courseblocked', 'mod_satisfactionsurvey');
        }
        redirect(new moodle_url(
            '/mod/satisfactionsurvey/blocked.php',
            ['courseid' => $courseid]
        ));
    }

    /**
     * Release every block artefact of one user (post-submission flow).
     *
     * @param int $userid User id.
     * @param context $context Context for the unblocked event.
     */
    public static function unblock_user(int $userid, context $context): void {
        global $SESSION;

        (new pending_service())->invalidate($userid);
        unset($SESSION->mod_satisfactionsurvey_blocknotified);
        unset($SESSION->mod_satisfactionsurvey_siteblocknotified);

        \mod_satisfactionsurvey\event\course_unblocked::create([
            'context' => $context,
            'relateduserid' => $userid,
        ])->trigger();
        (new audit_service())->log('block_release', 'user', $userid, [], $userid);
    }

    /**
     * Course id from the mixed argument require_login() received.
     *
     * @param mixed $courseorid Course record, id, or null.
     * @return int 0 when unresolvable.
     */
    private static function resolve_courseid(mixed $courseorid): int {
        if (is_object($courseorid) && isset($courseorid->id)) {
            return (int) $courseorid->id;
        }
        if (is_numeric($courseorid)) {
            return (int) $courseorid;
        }
        return 0;
    }

    /**
     * Whether the current script is allow-listed.
     *
     * @param string $script The $SCRIPT global (site-relative path).
     * @return bool
     */
    /**
     * Resolve the current request's site-relative script path, trying
     * multiple sources in order of reliability.
     *
     * Moodle's global $SCRIPT is normally set early in setup.php and is the
     * preferred source, but on some hosting configurations (behind certain
     * reverse proxies, CDNs, or non-standard PHP-FPM pool roots) it can end
     * up empty or unset even for a completely normal page request. Falling
     * back to the raw server variables in that case means blocking still
     * works correctly instead of silently never triggering.
     *
     * @return string Site-relative path (e.g. '/course/view.php'), or ''
     *                 only when truly no source yielded anything usable.
     */
    public static function current_script_path(): string {
        global $SCRIPT;
        if (!empty($SCRIPT)) {
            return (string) $SCRIPT;
        }
        // Fall back to the raw request, stripped of $CFG->wwwroot's path
        // prefix so comparisons against the site-relative ALLOWLIST work
        // the same way regardless of source.
        global $CFG;
        $candidate = $_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '';
        if ($candidate === '') {
            return '';
        }
        $wwwrootpath = (string) parse_url($CFG->wwwroot, PHP_URL_PATH);
        if ($wwwrootpath !== '' && str_starts_with($candidate, $wwwrootpath)) {
            $candidate = substr($candidate, strlen($wwwrootpath));
        }
        return '/' . ltrim($candidate, '/');
    }

    /**
     * Whether the current script is allow-listed.
     *
     * Unlike earlier revisions of this method, an unresolved/empty script
     * path is NOT treated as "never interfere" - this plugin exists
     * specifically to enforce a compliance requirement, so failing to
     * identify the current page is not a safe reason to skip enforcement.
     * Every legitimate Moodle entry point the user actually needs while
     * blocked (own account, messages, the survey itself, etc.) is listed
     * explicitly in ALLOWLIST / ALLOWLIST_EXACT_PREFIXES above.
     *
     * @param string $script The resolved site-relative script path.
     * @return bool
     */
    private static function is_allowlisted(string $script): bool {
        foreach (self::ALLOWLIST as $prefix) {
            if (str_starts_with($script, $prefix)) {
                return true;
            }
        }
        foreach (self::ALLOWLIST_EXACT_PREFIXES as $prefix) {
            if (str_starts_with($script, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a request is essential while the whole site is blocked.
     *
     * @param string $script Resolved site-relative script path.
     * @return bool
     */
    private static function is_site_block_allowlisted(string $script): bool {
        foreach (self::SITE_BLOCK_ALLOWLIST as $prefix) {
            if (str_starts_with($script, $prefix)) {
                return true;
            }
        }
        return false;
    }
}
