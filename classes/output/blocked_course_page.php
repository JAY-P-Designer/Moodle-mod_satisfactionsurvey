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

namespace mod_satisfactionsurvey\output;

use moodle_url;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Blocked course notice renderable.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class blocked_course_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param string $coursename Formatted course name.
     * @param int $pendingcount Pending surveys blocking this course.
     * @param string $respondurl Direct URL of a pending survey in this course.
     * @param bool $sitewide Whether this is a whole-site block.
     * @param string|null $secondaryurl Override for the secondary action.
     * @param string|null $surveyname Name of the next survey to answer.
     */
    public function __construct(
        /** @var string Course name. */
        private readonly string $coursename,
        /** @var int Pending count. */
        private readonly int $pendingcount,
        /** @var string Respondurl. */
        private readonly string $respondurl,
        /** @var bool Sitewide. */
        private readonly bool $sitewide = false,
        /** @var string|null Secondaryurl. */
        private readonly ?string $secondaryurl = null,
        /** @var string|null Surveyname. */
        private readonly ?string $surveyname = null,
    ) {
    }

    /**
     * Export for the blocked_course_page template.
     *
     * @param renderer_base $output The renderer.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output): stdClass {
        $data = [
            'coursename' => $this->coursename,
            'pendingcount' => $this->pendingcount,
            'pendinglabel' => $this->pendingcount === 1
                ? get_string('pending_one', 'mod_satisfactionsurvey')
                : get_string('pending_many', 'mod_satisfactionsurvey'),
            'pendingurl' => $this->respondurl,
            'surveyname' => $this->surveyname
                ?: get_string('pending_one', 'mod_satisfactionsurvey'),
            'homeurl' => $this->secondaryurl
                ?? (new moodle_url('/my/'))->out(false),
            'sitewide' => $this->sitewide,
            'secondaryicon' => $this->sitewide ? 'fa-arrow-right-from-bracket' : 'fa-house',
        ];
        $data += \mod_satisfactionsurvey\service\message_settings_service::get_blocked_messages(
            $this->sitewide,
            $this->coursename,
            $this->pendingcount
        );

        return (object) $data;
    }
}
