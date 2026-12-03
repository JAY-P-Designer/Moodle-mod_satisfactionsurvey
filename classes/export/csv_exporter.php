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

use csv_export_writer;

/**
 * CSV export via the core csv_export_writer (UTF-8 BOM, configurable delimiter).
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class csv_exporter implements exporter_interface {
    /**
     * Send the CSV to the browser.
     *
     * @param export_context $context Assembled export data.
     */
    public function export(export_context $context): void {
        global $CFG;
        require_once($CFG->libdir . '/csvlib.class.php');

        $csv = new csv_export_writer('comma');
        $csv->set_filename($context->base_filename());

        $headers = [
            get_string('export_response_no', 'mod_satisfactionsurvey'),
            get_string('respondent', 'mod_satisfactionsurvey'),
            get_string('submitted', 'mod_satisfactionsurvey'),
            get_string('course'),
            get_string('name'),
            get_string('export_selected_teachers', 'mod_satisfactionsurvey'),
            get_string('export_selected_modes', 'mod_satisfactionsurvey'),
        ];
        foreach ($context->questions as $index => $question) {
            $headers[] = 'P' . str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)
                . ': ' . format_string($question->name);
        }
        $csv->add_data($headers);

        foreach ($context->tablerows as $row) {
            $line = [(int) $row['responsenumber'], $row['respondent'], $row['submitted'],
                $context->coursename, $context->survey->name,
                $row['teacher_names'] ?? '', $row['teacher_modes'] ?? ''];
            foreach ($context->questions as $question) {
                $line[] = $row[$question->id] ?? '';
            }
            $csv->add_data($line);
        }

        $csv->download_file();
        die;
    }

    /**
     * Send ONE combined CSV covering several surveys: each survey's block
     * is preceded by a title line ("=== Survey Name (Course) ===") and its
     * own header row, since different surveys generally have different
     * questions and cannot share a single column layout.
     *
     * @param export_context[] $contexts One context per selected survey.
     * @param string $filename Filename (without extension) for the combined file.
     */
    public function export_multiple(array $contexts, string $filename): void {
        global $CFG;
        require_once($CFG->libdir . '/csvlib.class.php');

        $csv = new csv_export_writer('comma');
        $csv->set_filename($filename);

        $total = count($contexts);
        $index = 1;
        foreach ($contexts as $context) {
            if ($index > 1) {
                $csv->add_data(['']);
            }

            $csv->add_data([get_string(
                'bulk_export_surveyof',
                'mod_satisfactionsurvey',
                (object) ['index' => $index, 'total' => $total]
            )
                . ': ' . format_string($context->survey->name)
                . ' (' . $context->coursename . ')']);
            $index++;

            $headers = [
                get_string('export_response_no', 'mod_satisfactionsurvey'),
                get_string('respondent', 'mod_satisfactionsurvey'),
                get_string('submitted', 'mod_satisfactionsurvey'),
                get_string('course'),
                get_string('name'),
                get_string('export_selected_teachers', 'mod_satisfactionsurvey'),
                get_string('export_selected_modes', 'mod_satisfactionsurvey'),
            ];
            foreach ($context->questions as $questionindex => $question) {
                $headers[] = 'P' . str_pad((string) ($questionindex + 1), 2, '0', STR_PAD_LEFT)
                    . ': ' . format_string($question->name);
            }
            $csv->add_data($headers);

            foreach ($context->tablerows as $row) {
                $line = [(int) $row['responsenumber'], $row['respondent'], $row['submitted'],
                    $context->coursename, $context->survey->name,
                    $row['teacher_names'] ?? '', $row['teacher_modes'] ?? ''];
                foreach ($context->questions as $question) {
                    $line[] = $row[$question->id] ?? '';
                }
                $csv->add_data($line);
            }
        }

        $csv->download_file();
        die;
    }
}
