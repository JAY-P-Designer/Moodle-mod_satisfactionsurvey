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

/**
 * Dates displayed by Moodle beneath the activity name in a course.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dates extends \core\activity_dates {
    /**
     * Return public opening and deadline dates; blocking is an administrative setting.
     */
    protected function get_dates(): array {
        $dates = [];
        $open = (int) ($this->cm->customdata['opendate'] ?? 0);
        $close = (int) ($this->cm->customdata['closedate'] ?? 0);
        if ($open > 0) {
            $dates[] = [
                'dataid' => 'opendate',
                'label' => get_string($open > time() ? 'activitydate:opens' : 'activitydate:opened', 'course'),
                'timestamp' => $open,
            ];
        }
        if ($close > 0) {
            $dates[] = [
                'dataid' => 'closedate',
                'label' => get_string('activitydate:due', 'mod_satisfactionsurvey'),
                'timestamp' => $close,
            ];
        }
        return $dates;
    }
}
