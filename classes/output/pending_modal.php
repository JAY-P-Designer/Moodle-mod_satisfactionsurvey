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

use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Body content of the automatic pending-surveys popup.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pending_modal implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param array[] $surveys Each: name, coursename, deadline (formatted or null).
     */
    public function __construct(
        /** @var array[] Pending survey summaries. */
        private readonly array $surveys,
    ) {
    }

    /**
     * Export for the pending_modal template.
     *
     * @param renderer_base $output The renderer.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output): stdClass {
        return (object) [
            'surveys' => array_values($this->surveys),
            'count' => count($this->surveys),
        ];
    }
}
