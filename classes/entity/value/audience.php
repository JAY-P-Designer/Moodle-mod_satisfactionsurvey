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

namespace mod_satisfactionsurvey\entity\value;

/**
 * Target audience value object: everyone enrolled, or selected groups only.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class audience {
    /** @var int Every enrolled user with the submit capability. */
    public const ALL = 0;

    /** @var int Only members of the selected groups. */
    public const GROUPS = 1;

    /**
     * Constructor.
     *
     * @param int $mode audience::ALL or audience::GROUPS.
     * @param int[] $groupids Selected group ids when mode is GROUPS.
     */
    public function __construct(
        /** @var int Audience mode. */
        public $mode,
        /** @var int[] Group ids. */
        public $groupids = [],
    ) {
    }

    /**
     * Whether a user belongs to the audience.
     *
     * @param int $userid The user to test.
     * @param int $courseid Course of the survey.
     * @return bool
     */
    public function includes(int $userid, int $courseid): bool {
        if ((int) $this->mode === self::ALL) {
            return true;
        }
        if (empty($this->groupids)) {
            // Groups mode with no groups selected targets nobody.
            return false;
        }
        $usergroups = groups_get_user_groups($courseid, $userid)[0] ?? [];
        return (bool) array_intersect($this->groupids, $usergroups);
    }
}
