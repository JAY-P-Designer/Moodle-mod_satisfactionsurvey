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
 * Pending surveys page renderable: table of pending items + progress bar.
 *
 * Receives plain row data so it stays decoupled from the pending service.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pending_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param array[] $rows Each: coursename, surveyname and respondurl.
     * @param int $done Completed surveys in the current window.
     * @param int $total Total surveys in the current window (done + pending).
     * @param string $returnurl Contextual destination for the back button.
     */
    public function __construct(
        /** @var array[] Table rows. */
        private readonly array $rows,
        /** @var int Completed count. */
        private readonly int $done,
        /** @var int Total count. */
        private readonly int $total,
        /** @var string Returnurl. */
        private readonly string $returnurl = '',
    ) {
    }

    /**
     * Export for the pending_page template.
     *
     * @param renderer_base $output The renderer.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output): stdClass {
        $data = new stdClass();
        $data->rows = array_map(function (array $row): array {
            if ($this->returnurl !== '' && !empty($row['respondurl'])) {
                $respondurl = new \moodle_url($row['respondurl']);
                $respondurl->param('returnurl', $this->returnurl);
                $row['respondurl'] = $respondurl->out(false);
            }
            return $row;
        }, array_values($this->rows));
        $data->hasrows = count($this->rows) > 0;
        $data->progress = self::progress_context($this->done, $this->total);
        $data->returnurl = $this->returnurl ?: (new \moodle_url('/my/'))->out(false);
        return $data;
    }

    /**
     * Shared progress-bar context builder ("3 of 8 completed · 37%").
     *
     * @param int $done Completed count.
     * @param int $total Total count.
     * @return stdClass
     */
    public static function progress_context(int $done, int $total): stdClass {
        $percent = $total > 0 ? (int) round(($done / $total) * 100) : 100;
        return (object) [
            'done' => $done,
            'total' => $total,
            'percent' => $percent,
            'label' => get_string(
                'progresscount',
                'mod_satisfactionsurvey',
                (object) ['done' => $done, 'total' => $total]
            ),
        ];
    }
}
