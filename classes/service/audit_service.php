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

/**
 * Application-level audit trail, complementing the standard logstore.
 *
 * NEVER receives answer content of anonymous responses in $details.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audit_service {
    /** @var string Audit table. */
    public const TABLE = 'satisfactionsurvey_audit';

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
     * Record one audit entry.
     *
     * @param string $action Short action code, e.g. 'response_submit'.
     * @param string|null $objecttype e.g. 'survey', 'question', 'export'.
     * @param int|null $objectid Related object id.
     * @param array $details Context payload, JSON-encoded.
     * @param int|null $userid Acting user, defaults to $USER->id.
     */
    public function log(
        string $action,
        ?string $objecttype = null,
        ?int $objectid = null,
        array $details = [],
        ?int $userid = null
    ): void {
        global $USER;
        $this->db->insert_record(self::TABLE, (object) [
            'userid' => $userid ?? (int) ($USER->id ?? 0),
            'action' => substr($action, 0, 50),
            'objecttype' => $objecttype !== null ? substr($objecttype, 0, 50) : null,
            'objectid' => $objectid,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
            'ip' => get_config('mod_satisfactionsurvey', 'storeauditip')
                ? getremoteaddr() : null,
            'timecreated' => time(),
        ]);
    }

    /**
     * Purge entries older than the configured retention.
     *
     * @return int Number of rows deleted.
     */
    public function purge_expired(): int {
        $retention = (int) get_config('mod_satisfactionsurvey', 'auditretention');
        if ($retention <= 0) {
            return 0;
        }
        $cutoff = time() - ($retention * DAYSECS);
        $count = $this->db->count_records_select(
            self::TABLE,
            'timecreated < :cutoff',
            ['cutoff' => $cutoff]
        );
        $this->db->delete_records_select(
            self::TABLE,
            'timecreated < :cutoff',
            ['cutoff' => $cutoff]
        );
        return $count;
    }
}
