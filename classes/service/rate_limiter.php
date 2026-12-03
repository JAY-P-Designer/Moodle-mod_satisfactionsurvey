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

use moodle_database;
use moodle_exception;

/**
 * Fixed-window rate limiter per user and action.
 *
 * Actions and their per-window limits come from site settings:
 * ratelimitsubmit, ratelimitreport, ratelimitexport (window: ratelimitwindow).
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rate_limiter {
    /** @var string Rate limit table. */
    public const TABLE = 'satisfactionsurvey_ratelimit';

    /** @var string Submission action. */
    public const ACTION_SUBMIT = 'submit';

    /** @var string Report data action. */
    public const ACTION_REPORT = 'report';

    /** @var string Export action. */
    public const ACTION_EXPORT = 'export';

    /** @var moodle_database Database connection. */
    private moodle_database $db;

    /**
     * Constructor.
     *
     * @param moodle_database|null $db Injected connection (defaults to global $DB).
     */
    public function __construct(?moodle_database $db = null) {
        global $DB;
        $this->db = $db ?? $DB;
    }

    /**
     * Whether the user may perform one more action inside the current window.
     *
     * Consumes one unit when allowed.
     *
     * @param string $action One of the ACTION_* constants.
     * @param int $userid Acting user id.
     * @return bool True when allowed.
     */
    public function allow(string $action, int $userid): bool {
        $window = max(1, (int) get_config('mod_satisfactionsurvey', 'ratelimitwindow'));
        $limit = (int) get_config('mod_satisfactionsurvey', 'ratelimit' . $action);
        if ($limit <= 0) {
            return true; // Limiting disabled for this action.
        }

        $now = time();
        $record = $this->db->get_record(
            self::TABLE,
            ['userid' => $userid, 'action' => $action]
        );

        if (!$record || ($now - (int) $record->windowstart) >= $window) {
            // New window.
            if ($record) {
                $record->windowstart = $now;
                $record->requests = 1;
                $this->db->update_record(self::TABLE, $record);
            } else {
                $this->db->insert_record(self::TABLE, (object) [
                    'userid' => $userid, 'action' => $action,
                    'windowstart' => $now, 'requests' => 1,
                ]);
            }
            return true;
        }

        if ((int) $record->requests >= $limit) {
            return false;
        }
        $record->requests = (int) $record->requests + 1;
        $this->db->update_record(self::TABLE, $record);
        return true;
    }

    /**
     * Assert the action is allowed, throwing a friendly exception otherwise.
     *
     * @param string $action One of the ACTION_* constants.
     * @param int $userid Acting user id.
     * @throws moodle_exception When the limit is exceeded.
     */
    public function assert(string $action, int $userid): void {
        if (!$this->allow($action, $userid)) {
            throw new moodle_exception('err_ratelimited', 'mod_satisfactionsurvey');
        }
    }
}
