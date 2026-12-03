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

namespace mod_satisfactionsurvey\export;

use context_module;
use moodle_page;

/**
 * Print-optimised HTML export: a clean, self-contained report page relying
 * on the plugin's @media print rules (styles.css) for page breaks.
 *
 * Unlike the other exporters this one renders through the normal Moodle
 * page (header/footer) rather than sending a raw file, so the browser print
 * dialog behaves as expected.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class print_exporter implements exporter_interface {
    /**
     * Render the print-friendly report page.
     *
     * @param export_context $context Assembled export data.
     */
    public function export(export_context $context): void {
        global $OUTPUT, $PAGE;

        $renderer = $PAGE->get_renderer('mod_satisfactionsurvey');
        echo $OUTPUT->header();
        echo $renderer->render_print_report($context);
        echo $OUTPUT->footer();
        die;
    }
}
