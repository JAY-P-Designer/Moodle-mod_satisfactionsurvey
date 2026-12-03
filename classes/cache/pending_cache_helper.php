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

namespace mod_satisfactionsurvey\cache;

use cache;

/**
 * Thin wrapper around the per-user pending/blocked MUC definition.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pending_cache_helper {
    /**
     * The pendingblock cache instance.
     *
     * @return cache
     */
    public static function instance(): cache {
        return cache::make('mod_satisfactionsurvey', 'pendingblock');
    }

    /**
     * Cached state of one user, or null on miss.
     *
     * @param int $userid User id.
     * @return array|null {pendingids, blockedcourses, siteblocked, done, total}.
     */
    public static function get(int $userid): ?array {
        $state = self::instance()->get($userid);
        return is_array($state) ? $state : null;
    }

    /**
     * Store the state of one user.
     *
     * @param int $userid User id.
     * @param array $state {pendingids, blockedcourses, siteblocked, done, total}.
     */
    public static function set(int $userid, array $state): void {
        self::instance()->set($userid, $state);
    }

    /**
     * Drop the cached state of one user.
     *
     * @param int $userid User id.
     */
    public static function invalidate(int $userid): void {
        self::instance()->delete($userid);
    }
}
