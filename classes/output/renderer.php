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

use mod_satisfactionsurvey\entity\question;
use mod_satisfactionsurvey\export\export_context;
use mod_satisfactionsurvey\local\question_type_registry;
use mod_satisfactionsurvey\output\dashboard_page;
use plugin_renderer_base;

/**
 * Plugin renderer.
 *
 * Every page renderable implements templatable, so rendering falls through
 * to the core template dispatch (class name = template name). This class
 * adds only the helpers that need extra logic.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends plugin_renderer_base {
    /**
     * Render the read-only preview of one question using its type template.
     *
     * @param question $question The question.
     * @return string HTML.
     */
    public function render_question_preview(question $question): string {
        if (!question_type_registry::is_valid($question->qtype)) {
            return html_writer::div(
                get_string('err_invalidquestiontype', 'mod_satisfactionsurvey'),
                'alert alert-warning'
            );
        }
        $strategy = question_type_registry::get($question->qtype);
        $context = $strategy->export_for_template($question, $this);
        $context->preview = true;
        return $this->render_from_template($strategy->get_template(), $context);
    }

    /**
     * Render only the dashboard's inner tab-panel content (no
     * sidebar/top-bar shell) - used for the AJAX partial reload triggered
     * by applying filters, so the whole page never has to reload just to
     * refresh the KPIs/table/charts.
     *
     * @param dashboard_page $page The same renderable used for a full page load.
     * @return string HTML.
     */
    public function render_dashboard_content(dashboard_page $page): string {
        return $this->render_from_template(
            'mod_satisfactionsurvey/dashboard_content',
            $page->export_for_template($this)
        );
    }

    /**
     * Render the print-friendly full report (used by print_exporter).
     *
     * @param export_context $exportcontext Assembled export data.
     * @return string HTML.
     */
    public function render_print_report(export_context $exportcontext): string {
        $data = new \stdClass();
        $data->surveyname = format_string($exportcontext->survey->name);
        $data->institutionname = $exportcontext->institutionname;
        $data->coursename = $exportcontext->coursename;
        $data->courseunit = $exportcontext->courseunit;
        $data->generatedon = userdate(
            time(),
            get_string('strftimedatetimeshort', 'langconfig')
        );
        $data->indicators = array_values($exportcontext->indicators);
        $teachercounts = [];
        foreach ($exportcontext->tablerows as $row) {
            foreach (($row['teacher_selections'] ?? []) as $selection) {
                $key = $selection['name'] . "\x1f" . $selection['mode'];
                $teachercounts[$key] = ($teachercounts[$key] ?? 0) + 1;
            }
        }
        ksort($teachercounts, SORT_NATURAL | SORT_FLAG_CASE);
        $data->teachers = [];
        foreach ($teachercounts as $key => $count) {
            [$teacher, $mode] = explode("\x1f", $key, 2);
            $data->teachers[] = [
                'name' => format_string($teacher),
                'mode' => format_string($mode),
                'count' => $count,
            ];
        }
        $data->hasteachers = count($data->teachers) > 0;

        $data->rows = [];
        foreach ($exportcontext->tablerows as $row) {
            $data->rows[] = [
                'number' => (int) $row['responsenumber'],
                'respondent' => $row['respondent'],
                'submitted' => $row['submitted'],
                'teacher' => $row['teacher_details'] ?? '',
                'answers' => array_map(function ($question) use ($row) {
                    $value = (string) ($row[$question->id] ?? '');
                    return [
                        'question' => format_string($question->name),
                        'value' => $value !== '' ? $value
                            : get_string('report_noanswer', 'mod_satisfactionsurvey'),
                    ];
                }, $exportcontext->questions),
            ];
        }
        $data->hasrows = count($data->rows) > 0;

        return $this->render_from_template('mod_satisfactionsurvey/print_report', $data);
    }
}
