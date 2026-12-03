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
 * Dashboard filter bar renderable: hand-built markup (see
 * templates/filter_bar.mustache), submitted via AJAX when JavaScript is
 * available, falling back to a normal GET page reload otherwise.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class filter_bar implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param array $options Dropdown option lists from filter_form::get_options().
     * @param string $actionurl Form action URL (dashboard.php).
     * @param string $reseturl Reset-filters URL.
     * @param string $tab Dashboard tab that owns this filter bar.
     */
    public function __construct(
        /** @var array Dropdown option lists. */
        private readonly array $options,
        /** @var string Form action URL. */
        private readonly string $actionurl,
        /** @var string Reset URL. */
        private readonly string $reseturl,
        /** @var string Dashboard tab preserved by normal and AJAX submissions. */
        private readonly string $tab = 'inqueritos',
    ) {
    }

    /**
     * Export for the filter_bar template.
     *
     * @param renderer_base $output The renderer.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output): stdClass {
        return (object) array_merge($this->options, [
            'actionurl' => $this->actionurl,
            'reseturl' => $this->reseturl,
            'tab' => $this->tab,
        ]);
    }
}
