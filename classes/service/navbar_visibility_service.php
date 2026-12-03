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

/**
 * Global visibility of the dashboard shortcut; access remains capability-driven.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class navbar_visibility_service {
    /**
     * Preserve the existing navigation link when the setting is not yet saved.
     */
    public static function is_enabled(): bool {
        $value = get_config('mod_satisfactionsurvey', 'shownavbar');
        return $value === false || (bool) $value;
    }

    /**
     * Save an explicit state, so repeated submissions cannot reverse it.
     *
     * @param bool $enabled Enabled.
     */
    public static function set_enabled(bool $enabled): void {
        require_capability('mod/satisfactionsurvey:configure', \context_system::instance());
        $previous = self::is_enabled();
        if (!set_config('shownavbar', (int) $enabled, 'mod_satisfactionsurvey')) {
            throw new \moodle_exception('errorsetting', 'admin');
        }
        if ($previous !== $enabled) {
            (new audit_service())->log(
                'dashboard_navbar_visibility',
                'setting',
                null,
                ['shownavbar_before' => (int) $previous, 'shownavbar' => (int) $enabled]
            );
        }
    }
}
