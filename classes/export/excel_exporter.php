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

use MoodleExcelWorkbook;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Excel export via the core MoodleExcelWorkbook (backed by PhpSpreadsheet).
 *
 * Produces documented, analysis-ready response, question and summary sheets
 * using the public Moodle API. Combined workbooks retain one detailed sheet
 * per survey and add normalized tables for pivots, filters and charts.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class excel_exporter implements exporter_interface {
    /**
     * Send the workbook to the browser.
     *
     * @param export_context $context Assembled export data.
     */
    public function export(export_context $context): void {
        global $CFG;
        require_once($CFG->libdir . '/excellib.class.php');

        $workbook = new chart_excel_workbook($context->base_filename());

        $headerformat = $workbook->add_format();
        $headerformat->set_bold(true);
        $headerformat->set_bg_color('#D9E2F3');
        $headerformat->set_border(1);
        $headerformat->set_text_wrap();

        $this->write_dashboard_sheet($workbook, [$context]);
        $this->write_summary_sheet($workbook, $context, $headerformat);
        $this->write_teacher_summary_sheet($workbook, [$context], $headerformat);
        $this->write_responses_sheet($workbook, $context, $headerformat);
        $this->write_analysis_responses_sheet($workbook, [$context], $headerformat);

        $workbook->close();
        die;
    }

    /**
     * "Responses" sheet: one row per submission, one column per question.
     *
     * @param MoodleExcelWorkbook $workbook The workbook.
     * @param export_context $context Assembled export data.
     * @param \moodle_excel_format $headerformat Header cell format.
     * @param string $sheetprefix Sheetprefix.
     * @param ?string $bannertext Bannertext.
     * @param mixed $sheet Sheet.
     * @param int $startrow Startrow.
     */
    private function write_responses_sheet(
        MoodleExcelWorkbook $workbook,
        export_context $context,
        $headerformat,
        string $sheetprefix = '',
        ?string $bannertext = null,
        $sheet = null,
        int $startrow = 0
    ): void {
        $sheetname = get_string('sheet_responses', 'mod_satisfactionsurvey');
        if ($sheetprefix !== '') {
            $sheetname = self::sheet_name($sheetprefix, $sheetname);
        }
        $sheet = $sheet ?? $workbook->add_worksheet($sheetname);

        $columns = [
            get_string('export_response_no', 'mod_satisfactionsurvey'),
            get_string('respondent', 'mod_satisfactionsurvey'),
            get_string('submitted', 'mod_satisfactionsurvey'),
            get_string('course'),
            get_string('name'),
            get_string('export_selected_teachers', 'mod_satisfactionsurvey'),
            get_string('export_selected_modes', 'mod_satisfactionsurvey'),
        ];
        foreach ($context->questions as $question) {
            $columns[] = 'P' . str_pad((string) (count($columns) - 6), 2, '0', STR_PAD_LEFT)
                . ': ' . self::plain($question->name);
        }

        // In a combined bulk export, a full-width banner row carries the
        // COMPLETE survey name + course (never truncated, unlike the sheet
        // tab name which is capped at Excel's 31-character limit) - so the
        // survey is always unambiguously identifiable even after the tab
        // name has been shortened.
        $headerrow = $startrow;
        if ($bannertext !== null) {
            $sheet->write_string($startrow, 0, $bannertext, $headerformat);
            $headerrow = $startrow + 1;
        }

        foreach ($columns as $col => $label) {
            $sheet->write_string($headerrow, $col, $label, $headerformat);
            $width = max(12, min(40, strlen($label) + 4));
            $sheet->set_column($col, $col, $width);
        }

        $rownum = $headerrow + 1;
        foreach ($context->tablerows as $row) {
            $sheet->write_number($rownum, 0, (int) $row['responsenumber']);
            $sheet->write_string($rownum, 1, $row['respondent']);
            $sheet->write_string($rownum, 2, $row['submitted']);
            $sheet->write_string($rownum, 3, self::plain($context->coursename));
            $sheet->write_string($rownum, 4, self::plain($context->survey->name));
            $sheet->write_string($rownum, 5, self::plain($row['teacher_names'] ?? ''));
            $sheet->write_string($rownum, 6, self::plain($row['teacher_modes'] ?? ''));
            $col = 7;
            foreach ($context->questions as $question) {
                $value = $row[$question->id] ?? '';
                if (
                    in_array($question->qtype, ['numeric', 'scale5', 'scale10', 'stars'], true)
                        && is_numeric($value)
                ) {
                    $sheet->write_number($rownum, $col, (float) $value);
                } else {
                    $sheet->write_string($rownum, $col, self::plain((string) $value));
                }
                $col++;
            }
            $rownum++;
        }
    }

    /**
     * "Summary" sheet: survey metadata + headline indicators.
     *
     * @param MoodleExcelWorkbook $workbook The workbook.
     * @param export_context $context Assembled export data.
     * @param \moodle_excel_format $headerformat Header cell format.
     * @param string $sheetprefix Sheetprefix.
     */
    private function write_summary_sheet(
        MoodleExcelWorkbook $workbook,
        export_context $context,
        $headerformat,
        string $sheetprefix = ''
    ): void {
        $sheetname = get_string('sheet_summary', 'mod_satisfactionsurvey');
        if ($sheetprefix !== '') {
            $sheetname = self::sheet_name($sheetprefix, $sheetname);
        }
        $sheet = $workbook->add_worksheet($sheetname);
        $sheet->set_column(0, 0, 28);
        $sheet->set_column(1, 1, 50);

        $rows = [
            [get_string('name'), format_string($context->survey->name)],
            [get_string('course'), $context->coursename],
            [get_string('courseunit', 'mod_satisfactionsurvey'),
                $context->courseunit ?? get_string('notavailable_short', 'mod_satisfactionsurvey')],
            [get_string('export_selected_teachers', 'mod_satisfactionsurvey'),
                $this->selected_teacher_names($context)
                    ?: get_string('notavailable_short', 'mod_satisfactionsurvey')],
            [get_string('questions', 'mod_satisfactionsurvey'), count($context->questions)],
            [get_string('ind_responses', 'mod_satisfactionsurvey'), count($context->tablerows)],
        ];
        $rownum = 0;
        foreach ($rows as [$label, $value]) {
            $sheet->write_string($rownum, 0, $label, $headerformat);
            $sheet->write_string($rownum, 1, (string) $value);
            $rownum++;
        }

        $rownum++;
        $sheet->write_string(
            $rownum,
            0,
            get_string('indicators', 'mod_satisfactionsurvey'),
            $headerformat
        );
        $rownum++;
        foreach ($context->indicators as $indicator) {
            $sheet->write_string($rownum, 0, $indicator['label']);
            $sheet->write_string($rownum, 1, $indicator['value']);
            $rownum++;
        }
    }

    /**
     * Compact teacher summary derived from the teacher question answered by
     * students. This deliberately does not use the optional teacher assigned
     * to the activity, because that value is administrative metadata rather
     * than the teacher actually selected for evaluation.
     *
     * @param MoodleExcelWorkbook $workbook Workbook.
     * @param export_context[] $contexts Contexts to combine.
     * @param \moodle_excel_format $headerformat Header format.
     */
    private function write_teacher_summary_sheet(
        MoodleExcelWorkbook $workbook,
        array $contexts,
        $headerformat
    ): void {
        $sheet = $workbook->add_worksheet(
            get_string('sheet_teacher_summary', 'mod_satisfactionsurvey')
        );
        $labels = [
            get_string('export_selected_teachers', 'mod_satisfactionsurvey'),
            get_string('export_selected_modes', 'mod_satisfactionsurvey'),
            get_string('course'),
            get_string('name'),
            get_string('ind_responses', 'mod_satisfactionsurvey'),
        ];
        foreach ($labels as $col => $label) {
            $sheet->write_string(0, $col, $label, $headerformat);
            $sheet->set_column($col, $col, in_array($col, [0, 1, 2, 3], true) ? 32 : 16);
        }

        $counts = [];
        foreach ($contexts as $context) {
            foreach ($context->tablerows as $row) {
                foreach (($row['teacher_selections'] ?? []) as $selection) {
                    // Use a non-printing separator so names containing a
                    // visible pipe remain intact when the key is unpacked.
                    $key = self::plain($selection['name']) . "\x1f"
                        . self::plain($selection['mode']) . "\x1f"
                        . self::plain($context->coursename) . "\x1f"
                        . self::plain($context->survey->name);
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
            }
        }
        ksort($counts, SORT_NATURAL | SORT_FLAG_CASE);
        $rownum = 1;
        foreach ($counts as $key => $count) {
            [$teacher, $mode, $course, $surveyname] = explode("\x1f", $key, 4);
            $values = [$teacher, $mode, $course, $surveyname, $count];
            foreach ($values as $col => $value) {
                $this->write_typed($sheet, $rownum, $col, $value);
            }
            $rownum++;
        }
        if ($rownum === 1) {
            $sheet->write_string(
                1,
                0,
                get_string('export_no_teacher_selection', 'mod_satisfactionsurvey')
            );
        }
    }

    /**
     * Strip display markup from text written to spreadsheet cells.
     *
     * @param string $text Text.
     */
    private static function plain(string $text): string {
        return html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Return the unique teacher names selected by respondents.
     *
     * @param export_context $context Context.
     */
    private function selected_teacher_names(export_context $context): string {
        $names = [];
        foreach ($context->tablerows as $row) {
            foreach (explode(';', (string) ($row['teacher_names'] ?? '')) as $name) {
                $name = trim($name);
                if ($name !== '' && !in_array($name, $names, true)) {
                    $names[] = $name;
                }
            }
        }
        return implode('; ', $names);
    }

    /**
     * Stable suffix plus numeric survey prefix prevent truncated-name collisions.
     *
     * @param string $prefix Prefix.
     * @param string $suffix Suffix.
     */
    private static function sheet_name(string $prefix, string $suffix): string {
        $prefix = str_replace(['[', ']', ':', '*', '?', '/', chr(92), "'"], '-', self::plain($prefix));
        $suffix = mb_substr($suffix, 0, 18);
        return mb_substr($prefix, 0, 31 - mb_strlen($suffix) - 1) . ' ' . $suffix;
    }

    /**
     * Write a short data dictionary and workbook index for report analysts.
     *
     * @param MoodleExcelWorkbook $workbook Workbook.
     * @param array $contexts Contexts.
     * @param mixed $headerformat Headerformat.
     */
    private function write_guide_sheet(
        MoodleExcelWorkbook $workbook,
        array $contexts,
        $headerformat
    ): void {
        $sheet = $workbook->add_worksheet(get_string('sheet_guide', 'mod_satisfactionsurvey'));
        $sheet->set_column(0, 0, 24);
        $sheet->set_column(1, 1, 72);
        $sheet->set_column(2, 7, 24);
        $sheet->write_string(0, 0, get_string('export_guide_title', 'mod_satisfactionsurvey'), $headerformat);
        $sheet->write_string(1, 0, get_string('export_guide_purpose', 'mod_satisfactionsurvey'));
        $sheet->write_string(1, 1, get_string('export_guide_purpose_text', 'mod_satisfactionsurvey'));
        $sheet->write_string(2, 0, get_string('sheet_analysis_responses', 'mod_satisfactionsurvey'));
        $sheet->write_string(2, 1, get_string('export_guide_answers', 'mod_satisfactionsurvey'));
        $sheet->write_string(3, 0, get_string('sheet_analysis_questions', 'mod_satisfactionsurvey'));
        $sheet->write_string(3, 1, get_string('export_guide_questions', 'mod_satisfactionsurvey'));
        $sheet->write_string(4, 0, get_string('sheet_analysis_summary', 'mod_satisfactionsurvey'));
        $sheet->write_string(4, 1, get_string('export_guide_summary', 'mod_satisfactionsurvey'));
        $sheet->write_string(5, 0, get_string('export_guide_charttip', 'mod_satisfactionsurvey'));
        $sheet->write_string(5, 1, get_string('export_guide_charttip_text', 'mod_satisfactionsurvey'));

        $labels = [get_string('export_surveyid', 'mod_satisfactionsurvey'), get_string('name'),
            get_string('course'), get_string('courseunit', 'mod_satisfactionsurvey'),
            get_string('teacherid', 'mod_satisfactionsurvey'),
            get_string('questions', 'mod_satisfactionsurvey'),
            get_string('sheet_responses', 'mod_satisfactionsurvey')];
        foreach ($labels as $col => $label) {
            $sheet->write_string(7, $col, $label, $headerformat);
        }
        foreach (array_values($contexts) as $index => $context) {
            $row = $index + 8;
            $sheet->write_number($row, 0, $context->survey->id);
            $sheet->write_string($row, 1, self::plain($context->survey->name));
            $sheet->write_string($row, 2, self::plain($context->coursename));
            $sheet->write_string($row, 3, self::plain($context->courseunit ?? ''));
            $sheet->write_string($row, 4, self::plain($context->teachername ?? ''));
            $sheet->write_number($row, 5, count($context->questions));
            $sheet->write_number($row, 6, count($context->tablerows));
        }
    }

    /**
     * One normalized row per answer, suitable for pivot tables and charts.
     *
     * @param MoodleExcelWorkbook $workbook Workbook.
     * @param array $contexts Contexts.
     * @param mixed $headerformat Headerformat.
     */
    private function write_analysis_responses_sheet(
        MoodleExcelWorkbook $workbook,
        array $contexts,
        $headerformat
    ): void {
        $sheet = $workbook->add_worksheet(
            get_string('sheet_analysis_responses', 'mod_satisfactionsurvey')
        );
        $labels = [
            get_string('export_response_no', 'mod_satisfactionsurvey'),
            get_string('respondent', 'mod_satisfactionsurvey'),
            get_string('submitted', 'mod_satisfactionsurvey'),
            get_string('course'),
            get_string('name'),
            get_string('export_selected_teachers', 'mod_satisfactionsurvey'),
            get_string('export_selected_modes', 'mod_satisfactionsurvey'),
            get_string('export_questionid', 'mod_satisfactionsurvey'),
            get_string('sectionname', 'mod_satisfactionsurvey'),
            get_string('question'),
            get_string('questiontypes', 'mod_satisfactionsurvey'),
            get_string('export_answerlabel', 'mod_satisfactionsurvey'),
            get_string('export_answercode', 'mod_satisfactionsurvey')];
        foreach ($labels as $col => $label) {
            $sheet->write_string(0, $col, $label, $headerformat);
            $sheet->set_column($col, $col, in_array($col, [1, 3, 4, 5, 6, 8, 9, 11], true)
                ? 34 : 18);
        }
        $rownum = 1;
        $dateformat = $workbook->add_format();
        $dateformat->set_num_format('dd/mm/yyyy hh:mm');
        foreach ($contexts as $context) {
            foreach ($context->tablerows as $response) {
                foreach ($context->questions as $question) {
                    $answer = self::plain((string) ($response[$question->id] ?? ''));
                    $values = [
                        (int) $response['responsenumber'], self::plain($response['respondent']),
                        self::plain($response['submitted']), self::plain($context->coursename),
                        self::plain($context->survey->name), self::plain($response['teacher_names'] ?? ''),
                        self::plain($response['teacher_modes'] ?? ''), $question->id,
                        self::plain((string) $question->sectionname), self::plain($question->name),
                        get_string('qtype_' . $question->qtype, 'mod_satisfactionsurvey'), $answer,
                        $this->answer_code($question, $answer),
                    ];
                    foreach ($values as $col => $value) {
                        if ($col === 2 && !empty($response['submittedtimestamp'])) {
                            $sheet->write_date(
                                $rownum,
                                $col,
                                (int) $response['submittedtimestamp'],
                                $dateformat
                            );
                        } else {
                            $this->write_typed($sheet, $rownum, $col, $value);
                        }
                    }
                    $rownum++;
                }
            }
        }
    }

    /**
     * One normalized row per question across every included survey.
     *
     * @param MoodleExcelWorkbook $workbook Workbook.
     * @param array $contexts Contexts.
     * @param mixed $headerformat Headerformat.
     */
    private function write_analysis_questions_sheet(
        MoodleExcelWorkbook $workbook,
        array $contexts,
        $headerformat
    ): void {
        $sheet = $workbook->add_worksheet(
            get_string('sheet_analysis_questions', 'mod_satisfactionsurvey')
        );
        $labels = [get_string('export_surveyid', 'mod_satisfactionsurvey'), get_string('name'),
            get_string('course'), get_string('courseunit', 'mod_satisfactionsurvey'),
            get_string('teacherid', 'mod_satisfactionsurvey'),
            get_string('export_questionid', 'mod_satisfactionsurvey'),
            get_string('sectionname', 'mod_satisfactionsurvey'),
            get_string('question'),
            get_string('questiontypes', 'mod_satisfactionsurvey'), get_string('required'),
            get_string('options', 'mod_satisfactionsurvey'), get_string('description'),
            get_string('export_questionhelp', 'mod_satisfactionsurvey')];
        foreach ($labels as $col => $label) {
            $sheet->write_string(0, $col, $label, $headerformat);
            $sheet->set_column($col, $col, in_array($col, [1, 2, 6, 7, 10, 11, 12], true) ? 34 : 18);
        }
        $rownum = 1;
        foreach ($contexts as $context) {
            foreach ($context->questions as $question) {
                $values = [$context->survey->id, $context->survey->name, $context->coursename,
                    $context->courseunit ?? '', $context->teachername ?? '', $question->id,
                    (string) $question->sectionname, $question->name,
                    get_string('qtype_' . $question->qtype, 'mod_satisfactionsurvey'),
                    get_string($question->required ? 'yes' : 'no'),
                    implode("\n", array_map(static fn($option) =>
                        $option->value . ' | ' . $option->label, $question->options)),
                    (string) $question->description, (string) $question->helptext];
                foreach ($values as $col => $value) {
                    $this->write_typed($sheet, $rownum, $col, self::plain((string) $value));
                }
                $rownum++;
            }
        }
    }

    /**
     * One numeric-friendly survey summary row for comparisons.
     *
     * @param MoodleExcelWorkbook $workbook Workbook.
     * @param array $contexts Contexts.
     * @param mixed $headerformat Headerformat.
     */
    private function write_analysis_summary_sheet(
        MoodleExcelWorkbook $workbook,
        array $contexts,
        $headerformat
    ): void {
        $sheet = $workbook->add_worksheet(
            get_string('sheet_analysis_summary', 'mod_satisfactionsurvey')
        );
        $labels = [get_string('name'), get_string('course'),
            get_string('courseunit', 'mod_satisfactionsurvey'),
            get_string('export_selected_teachers', 'mod_satisfactionsurvey'),
            get_string('questions', 'mod_satisfactionsurvey'),
            get_string('ind_responses', 'mod_satisfactionsurvey'),
            get_string('export_invited', 'mod_satisfactionsurvey'),
            get_string('export_completed', 'mod_satisfactionsurvey'),
            get_string('export_participationpct', 'mod_satisfactionsurvey'),
            get_string('ind_mean', 'mod_satisfactionsurvey'),
            get_string('ind_stddev', 'mod_satisfactionsurvey'),
            get_string('ind_best', 'mod_satisfactionsurvey'),
            get_string('ind_worst', 'mod_satisfactionsurvey')];
        foreach ($labels as $col => $label) {
            $sheet->write_string(0, $col, $label, $headerformat);
            $sheet->set_column($col, $col, in_array($col, [0, 1, 2, 3, 11, 12], true) ? 34 : 16);
        }
        foreach (array_values($contexts) as $index => $context) {
            $means = [];
            $stddevs = [];
            foreach (($context->statistics['questions'] ?? []) as $question) {
                if (!empty($question['isnumeric']) && $question['stats']['mean'] !== null) {
                    $means[] = (float) $question['stats']['mean'];
                    if ($question['stats']['stddev'] !== null) {
                        $stddevs[] = (float) $question['stats']['stddev'];
                    }
                }
            }
            $row = $index + 1;
            $values = [$context->survey->name, $context->coursename,
                $context->courseunit ?? '', $this->selected_teacher_names($context),
                count($context->questions),
                (int) ($context->statistics['responsecount'] ?? count($context->tablerows)),
                (int) ($context->statistics['invited'] ?? 0),
                (int) ($context->statistics['completedcount'] ?? 0),
                $context->statistics['participationrate'] ?? '',
                $means ? round(array_sum($means) / count($means), 2) : '',
                $stddevs ? round(array_sum($stddevs) / count($stddevs), 2) : '',
                $context->ranking[0]['name'] ?? '',
                $context->ranking ? $context->ranking[array_key_last($context->ranking)]['name'] : ''];
            foreach ($values as $col => $value) {
                $this->write_typed($sheet, $row, $col, $value);
            }
        }
    }

    /**
     * Recover an option value/code from the human-readable exported answer.
     *
     * @param mixed $question Question.
     * @param string $answer Answer.
     */
    private function answer_code($question, string $answer): string|float {
        if ($answer === '') {
            return '';
        }
        if ($question->qtype === 'numeric' && is_numeric($answer)) {
            return (float) $answer;
        }
        foreach ($question->options as $option) {
            if (self::plain($option->label) === $answer) {
                return is_numeric($option->value) ? (float) $option->value : (string) $option->value;
            }
        }
        return '';
    }

    /**
     * Preserve numbers as numbers and all other content as safe text.
     *
     * @param mixed $sheet Sheet.
     * @param int $row Row.
     * @param int $col Col.
     * @param mixed $value Value.
     */
    private function write_typed($sheet, int $row, int $col, mixed $value): void {
        if (is_int($value) || is_float($value)) {
            $sheet->write_number($row, $col, $value);
        } else {
            $sheet->write_string($row, $col, self::plain((string) $value));
        }
    }

    /**
     * Question dictionary includes every statement, shared scale and optional text.
     *
     * @param MoodleExcelWorkbook $workbook Workbook.
     * @param export_context $context Context.
     * @param mixed $headerformat Headerformat.
     * @param string $prefix Prefix.
     * @param mixed $sheet Sheet.
     * @param int $startrow Startrow.
     */
    private function write_questions_sheet(
        MoodleExcelWorkbook $workbook,
        export_context $context,
        $headerformat,
        string $prefix = '',
        $sheet = null,
        int $startrow = 0
    ): int {
        $name = get_string('sheet_questions', 'mod_satisfactionsurvey');
        $sheet = $sheet ?? $workbook->add_worksheet($prefix === '' ? $name : self::sheet_name($prefix, $name));
        $labels = ['ID', get_string('sectionname', 'mod_satisfactionsurvey'),
            get_string('name'), get_string('questiontypes', 'mod_satisfactionsurvey'),
            get_string('required'), get_string('options', 'mod_satisfactionsurvey'),
            get_string('description'), get_string('export_questionhelp', 'mod_satisfactionsurvey')];
        foreach ($labels as $col => $label) {
            $sheet->write_string($startrow, $col, $label, $headerformat);
            $sheet->set_column($col, $col, $col === 0 ? 10 : 35);
        }
        $textformat = $workbook->add_format();
        $textformat->set_text_wrap();
        $rownum = $startrow + 1;
        foreach ($context->questions as $question) {
            $values = [(string) $question->id, (string) $question->sectionname,
                $question->name, get_string('qtype_' . $question->qtype, 'mod_satisfactionsurvey'),
                get_string($question->required ? 'yes' : 'no'),
                implode("\n", array_map(
                    static fn($option) => $option->value . ' | ' . $option->label,
                    $question->options
                )),
                (string) $question->description, (string) $question->helptext];
            foreach ($values as $col => $value) {
                $sheet->write_string($rownum, $col, self::plain($value), $textformat);
            }
            $rownum++;
        }
        return $rownum;
    }

    /**
     * Workbook index makes every exported survey identifiable, even without responses.
     *
     * @param MoodleExcelWorkbook $workbook Workbook.
     * @param array $contexts Contexts.
     * @param mixed $format Format.
     */
    private function write_index_sheet(MoodleExcelWorkbook $workbook, array $contexts, $format): void {
        $sheet = $workbook->add_worksheet(get_string('sheet_surveys', 'mod_satisfactionsurvey'));
        $labels = ['ID', get_string('name'), get_string('course'),
            get_string('questions', 'mod_satisfactionsurvey'), get_string('sheet_responses', 'mod_satisfactionsurvey')];
        foreach ($labels as $col => $label) {
            $sheet->write_string(0, $col, $label, $format);
            $sheet->set_column($col, $col, $col === 1 || $col === 2 ? 50 : 16);
        }
        foreach (array_values($contexts) as $index => $context) {
            $row = $index + 1;
            $sheet->write_number($row, 0, $context->survey->id);
            $sheet->write_string($row, 1, self::plain($context->survey->name));
            $sheet->write_string($row, 2, self::plain($context->coursename));
            $sheet->write_number($row, 3, count(\mod_satisfactionsurvey\local\likert_matrix::groups($context->questions)));
            $sheet->write_number($row, 4, count($context->tablerows));
        }
    }

    /**
     * One course-labelled sheet contains the response rows for one survey.
     *
     * @param MoodleExcelWorkbook $workbook Workbook.
     * @param export_context $context Context.
     * @param mixed $headerformat Headerformat.
     * @param int $index Index.
     */
    private function write_survey_sheet(
        MoodleExcelWorkbook $workbook,
        export_context $context,
        $headerformat,
        int $index
    ): void {
        $name = str_replace(
            ['[', ']', ':', '*', '?', '/', chr(92), "'"],
            '-',
            self::plain($context->coursename)
        );
        $sheet = $workbook->add_worksheet(mb_substr($index . '. ' . $name, 0, 31));
        $this->write_responses_sheet(
            $workbook,
            $context,
            $headerformat,
            '',
            get_string('sheet_responses', 'mod_satisfactionsurvey') . ': '
            . self::plain($context->survey->name),
            $sheet
        );
    }

    /**
     * Build a complete, presentation-ready dashboard with native Excel charts.
     * All series point at a dedicated source-data sheet, so charts remain
     * editable and update correctly when an analyst changes source values.
     *
     * @param chart_excel_workbook $workbook Workbook that retains charts.
     * @param export_context[] $contexts Export contexts.
     */
    private function write_dashboard_sheet(chart_excel_workbook $workbook, array $contexts): void {
        $dashboardname = get_string('sheet_dashboard', 'mod_satisfactionsurvey');
        $dataname = get_string('sheet_chart_data', 'mod_satisfactionsurvey');
        $workbook->add_worksheet($dashboardname);
        $workbook->add_worksheet($dataname);

        $spreadsheet = $workbook->spreadsheet();
        $dashboard = $spreadsheet->getSheetByName($dashboardname);
        $datasheet = $spreadsheet->getSheetByName($dataname);
        if (!$dashboard || !$datasheet) {
            return;
        }

        $this->style_dashboard($dashboard, $contexts);
        $metrics = $this->dashboard_metrics($contexts);
        $this->write_dashboard_metrics($dashboard, $metrics);

        $row = 1;
        $charts = [];

        // Overall completed versus pending participation.
        if ($metrics['invited'] > 0 || $metrics['completed'] > 0) {
            $table = $this->write_chart_table(
                $datasheet,
                $row,
                [get_string('export_status', 'mod_satisfactionsurvey'),
                    get_string('ind_responses', 'mod_satisfactionsurvey')],
                [
                    [get_string('export_completed', 'mod_satisfactionsurvey'), $metrics['completed']],
                    [get_string('pendingtitle', 'mod_satisfactionsurvey'), $metrics['pending']],
                ]
            );
            $charts[] = [$table, 'doughnut', get_string('chart_participation', 'mod_satisfactionsurvey')];
        }

        // Submission timeline across all included surveys.
        $timeline = [];
        foreach ($contexts as $context) {
            foreach ($context->tablerows as $response) {
                $timestamp = (int) ($response['submittedtimestamp'] ?? 0);
                if ($timestamp > 0) {
                    $key = userdate($timestamp, '%Y-%m-%d');
                    $timeline[$key] = ($timeline[$key] ?? 0) + 1;
                }
            }
        }
        ksort($timeline);
        if ($timeline) {
            $rows = [];
            foreach ($timeline as $date => $count) {
                $rows[] = [$date, $count];
            }
            $table = $this->write_chart_table(
                $datasheet,
                $row,
                [get_string('date'), get_string('ind_responses', 'mod_satisfactionsurvey')],
                $rows
            );
            $charts[] = [$table, 'line', get_string('chart_timeline', 'mod_satisfactionsurvey')];
        }

        // Responses and participation by survey/course.
        $responsebycourse = [];
        $participationbycourse = [];
        foreach ($contexts as $context) {
            $label = count($contexts) > 1
                ? self::chart_label($context->coursename . ': ' . $context->survey->name)
                : self::chart_label($context->coursename);
            $responsebycourse[] = [$label,
                (int) ($context->statistics['responsecount'] ?? count($context->tablerows))];
            if ($context->statistics['participationrate'] !== null) {
                $participationbycourse[] = [$label, (float) $context->statistics['participationrate']];
            }
        }
        if ($responsebycourse) {
            $table = $this->write_chart_table(
                $datasheet,
                $row,
                [get_string('course'), get_string('ind_responses', 'mod_satisfactionsurvey')],
                $responsebycourse
            );
            $charts[] = [$table, 'bar', get_string('export_chart_responses_course', 'mod_satisfactionsurvey')];
        }
        if ($participationbycourse) {
            $table = $this->write_chart_table(
                $datasheet,
                $row,
                [get_string('course'), get_string('export_participationpct', 'mod_satisfactionsurvey')],
                $participationbycourse
            );
            $charts[] = [$table, 'bar', get_string('export_chart_participation_course', 'mod_satisfactionsurvey')];
        }

        // Average satisfaction by numeric/Likert question.
        $questionaverages = [];
        foreach ($contexts as $context) {
            foreach (($context->statistics['questions'] ?? []) as $questionstats) {
                if (!empty($questionstats['isnumeric']) && $questionstats['stats']['mean'] !== null) {
                    $label = count($contexts) > 1
                        ? $context->coursename . ': ' . $questionstats['name']
                        : $questionstats['name'];
                    $questionaverages[] = [self::chart_label($label),
                        round((float) $questionstats['stats']['mean'], 2)];
                }
            }
        }
        if ($questionaverages) {
            usort($questionaverages, static fn(array $a, array $b): int => $b[1] <=> $a[1]);
            $questionaverages = array_slice($questionaverages, 0, 20);
            $table = $this->write_chart_table(
                $datasheet,
                $row,
                [get_string('question'),
                get_string('ind_mean', 'mod_satisfactionsurvey')],
                $questionaverages
            );
            $charts[] = [$table, 'bar', get_string('chart_averages', 'mod_satisfactionsurvey')];
        }

        // Teachers are derived exclusively from the student's teacher answer.
        $teachercounts = [];
        foreach ($contexts as $context) {
            foreach ($context->tablerows as $response) {
                foreach (($response['teacher_selections'] ?? []) as $selection) {
                    $label = self::plain((string) $selection['name']);
                    $mode = self::plain((string) $selection['mode']);
                    if ($mode !== '') {
                        $label .= ' (' . $mode . ')';
                    }
                    $teachercounts[$label] = ($teachercounts[$label] ?? 0) + 1;
                }
            }
        }
        arsort($teachercounts);
        if ($teachercounts) {
            $rows = [];
            foreach (array_slice($teachercounts, 0, 20, true) as $teacher => $count) {
                $rows[] = [self::chart_label($teacher), $count];
            }
            $table = $this->write_chart_table(
                $datasheet,
                $row,
                [get_string('export_selected_teachers', 'mod_satisfactionsurvey'),
                get_string('ind_responses', 'mod_satisfactionsurvey')],
                $rows
            );
            $charts[] = [$table, 'bar', get_string('chart_teacher_distribution', 'mod_satisfactionsurvey')];
        }

        // Combined distribution of scored answers (Likert, scales and stars).
        $scoredistribution = [];
        $scoretypes = ['likert', 'scale5', 'scale10', 'stars'];
        foreach ($contexts as $context) {
            foreach ($context->tablerows as $response) {
                foreach ($context->questions as $question) {
                    if (!in_array($question->qtype, $scoretypes, true)) {
                        continue;
                    }
                    $answer = self::plain((string) ($response[$question->id] ?? ''));
                    $code = $this->answer_code($question, $answer);
                    if ($code !== '' && is_numeric($code)) {
                        $key = (string) $code;
                        $scoredistribution[$key] = ($scoredistribution[$key] ?? 0) + 1;
                    }
                }
            }
        }
        uksort($scoredistribution, static fn(string $a, string $b): int => (float) $a <=> (float) $b);
        if ($scoredistribution) {
            $rows = [];
            foreach ($scoredistribution as $score => $count) {
                $rows[] = [$score, $count];
            }
            $table = $this->write_chart_table(
                $datasheet,
                $row,
                [get_string('export_answercode', 'mod_satisfactionsurvey'),
                get_string('ind_responses', 'mod_satisfactionsurvey')],
                $rows
            );
            $charts[] = [$table, 'column', get_string('export_chart_score_distribution', 'mod_satisfactionsurvey')];
        }

        // Answer completeness gives immediate visibility of skipped questions.
        $answered = 0;
        $blank = 0;
        foreach ($contexts as $context) {
            foreach ($context->tablerows as $response) {
                foreach ($context->questions as $question) {
                    if (trim((string) ($response[$question->id] ?? '')) === '') {
                        $blank++;
                    } else {
                        $answered++;
                    }
                }
            }
        }
        if ($answered + $blank > 0) {
            $table = $this->write_chart_table(
                $datasheet,
                $row,
                [get_string('export_status', 'mod_satisfactionsurvey'),
                    get_string('questions', 'mod_satisfactionsurvey')],
                [
                    [get_string('export_answered', 'mod_satisfactionsurvey'), $answered],
                    [get_string('export_blank', 'mod_satisfactionsurvey'), $blank],
                ]
            );
            $charts[] = [$table, 'doughnut', get_string('export_chart_completion', 'mod_satisfactionsurvey')];
        }

        $positions = [
            ['A10', 'H25'], ['I10', 'P25'],
            ['A27', 'H42'], ['I27', 'P42'],
            ['A44', 'H59'], ['I44', 'P59'],
            ['A61', 'H76'], ['I61', 'P76'],
        ];
        foreach (array_slice($charts, 0, count($positions)) as $index => [$table, $type, $title]) {
            $this->add_dashboard_chart(
                $dashboard,
                $datasheet,
                $table,
                $type,
                $title,
                $positions[$index][0],
                $positions[$index][1],
                $index + 1
            );
        }

        if (!$charts) {
            $dashboard->setCellValue('A10', get_string('report_noresponses', 'mod_satisfactionsurvey'));
            $dashboard->mergeCells('A10:P12');
            $dashboard->getStyle('A10:P12')->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);
        }
        $datasheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
    }

    /**
     * Aggregate dashboard values without exposing respondent identities.
     *
     * @param array $contexts Contexts.
     */
    private function dashboard_metrics(array $contexts): array {
        $courses = [];
        $invited = 0;
        $completed = 0;
        $responses = 0;
        $means = [];
        foreach ($contexts as $context) {
            $courses[self::plain($context->coursename)] = true;
            $invited += (int) ($context->statistics['invited'] ?? 0);
            $completed += (int) ($context->statistics['completedcount'] ?? 0);
            $responses += (int) ($context->statistics['responsecount'] ?? count($context->tablerows));
            foreach (($context->statistics['questions'] ?? []) as $question) {
                if (!empty($question['isnumeric']) && $question['stats']['mean'] !== null) {
                    $means[] = (float) $question['stats']['mean'];
                }
            }
        }
        return [
            'surveys' => count($contexts),
            'courses' => count($courses),
            'invited' => $invited,
            'completed' => $completed,
            'pending' => max(0, $invited - $completed),
            'responses' => $responses,
            'participation' => $invited > 0 ? round(($completed / $invited) * 100, 1) : 0,
            'mean' => $means ? round(array_sum($means) / count($means), 2) : null,
        ];
    }

    /**
     * Premium, restrained workbook cover styling.
     *
     * @param Worksheet $sheet Sheet.
     * @param array $contexts Contexts.
     */
    private function style_dashboard(Worksheet $sheet, array $contexts): void {
        $sheet->setShowGridlines(false);
        foreach (range('A', 'P') as $column) {
            $sheet->getColumnDimension($column)->setWidth(12);
        }
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getRowDimension(2)->setRowHeight(24);
        $sheet->mergeCells('A1:P2');
        $sheet->setCellValue('A1', get_string('export_dashboard_title', 'mod_satisfactionsurvey'));
        $sheet->getStyle('A1:P2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 22, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '173F7A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->mergeCells('A3:P3');
        $subtitle = count($contexts) === 1
            ? self::plain($contexts[0]->coursename . ': ' . $contexts[0]->survey->name)
            : get_string('export_dashboard_subtitle_multiple', 'mod_satisfactionsurvey', count($contexts));
        $sheet->setCellValue('A3', $subtitle);
        $sheet->getStyle('A3:P3')->applyFromArray([
            'font' => ['size' => 11, 'color' => ['rgb' => '40546D']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EAF1FA']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->freezePane('A10');
    }

    /**
     * Render seven compact KPI cards.
     *
     * @param Worksheet $sheet Sheet.
     * @param array $metrics Metrics.
     */
    private function write_dashboard_metrics(Worksheet $sheet, array $metrics): void {
        $cards = [
            [get_string('export_metric_surveys', 'mod_satisfactionsurvey'), $metrics['surveys']],
            [get_string('export_metric_courses', 'mod_satisfactionsurvey'), $metrics['courses']],
            [get_string('export_invited', 'mod_satisfactionsurvey'), $metrics['invited']],
            [get_string('export_completed', 'mod_satisfactionsurvey'), $metrics['completed']],
            [get_string('pendingtitle', 'mod_satisfactionsurvey'), $metrics['pending']],
            [get_string('ind_responses', 'mod_satisfactionsurvey'), $metrics['responses']],
            [get_string('ind_participation', 'mod_satisfactionsurvey'), $metrics['participation'] . '%'],
            [get_string('ind_mean', 'mod_satisfactionsurvey'), $metrics['mean']
                ?? get_string('notavailable_short', 'mod_satisfactionsurvey')],
        ];
        foreach ($cards as $index => [$label, $value]) {
            $start = $index * 2 + 1;
            $startcol = self::column_name($start);
            $endcol = self::column_name($start + 1);
            $range = $startcol . '5:' . $endcol . '8';
            $sheet->mergeCells($startcol . '5:' . $endcol . '5');
            $sheet->mergeCells($startcol . '6:' . $endcol . '8');
            $sheet->setCellValue($startcol . '5', $label);
            $sheet->setCellValue($startcol . '6', $value);
            $sheet->getStyle($range)->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F7F9FC']],
                'borders' => ['outline' => ['borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CFD8E6']]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getStyle($startcol . '5')->getFont()->setBold(true)->setSize(10)
                ->getColor()->setRGB('52657D');
            $sheet->getStyle($startcol . '6')->getFont()->setBold(true)->setSize(18)
                ->getColor()->setRGB('173F7A');
        }
    }

    /**
     * Write one compact chart-source table and return its coordinates.
     *
     * @param Worksheet $sheet Sheet.
     * @param int $row Row.
     * @param array $headers Headers.
     * @param array $rows Rows.
     */
    private function write_chart_table(Worksheet $sheet, int &$row, array $headers, array $rows): array {
        $headerrow = $row;
        foreach ($headers as $col => $header) {
            $sheet->setCellValue(self::column_name($col + 1) . $row, $header);
        }
        $firstrow = ++$row;
        foreach ($rows as $values) {
            foreach ($values as $col => $value) {
                $sheet->setCellValue(self::column_name($col + 1) . $row, $value);
            }
            $row++;
        }
        $lastrow = $row - 1;
        $sheet->getStyle('A' . $headerrow . ':' . self::column_name(count($headers)) . $headerrow)
            ->getFont()->setBold(true);
        $row += 2;
        return ['header' => $headerrow, 'first' => $firstrow, 'last' => $lastrow];
    }

    /**
     * Add a source-linked native chart to the dashboard.
     *
     * @param Worksheet $dashboard Dashboard.
     * @param Worksheet $datasheet Datasheet.
     * @param array $table Table.
     * @param string $type Type.
     * @param string $title Title.
     * @param string $topleft Topleft.
     * @param string $bottomright Bottomright.
     * @param int $number Number.
     */
    private function add_dashboard_chart(
        Worksheet $dashboard,
        Worksheet $datasheet,
        array $table,
        string $type,
        string $title,
        string $topleft,
        string $bottomright,
        int $number
    ): void {
        $sheetname = str_replace("'", "''", $datasheet->getTitle());
        $prefix = "'" . $sheetname . "'!";
        $count = max(1, $table['last'] - $table['first'] + 1);
        $labels = [new DataSeriesValues(
            DataSeriesValues::DATASERIES_TYPE_STRING,
            $prefix . '$B$' . $table['header'],
            null,
            1
        )];
        $categories = [new DataSeriesValues(
            DataSeriesValues::DATASERIES_TYPE_STRING,
            $prefix . '$A$' . $table['first'] . ':$A$' . $table['last'],
            null,
            $count
        )];
        $values = [new DataSeriesValues(
            DataSeriesValues::DATASERIES_TYPE_NUMBER,
            $prefix . '$B$' . $table['first'] . ':$B$' . $table['last'],
            null,
            $count
        )];

        $plottype = DataSeries::TYPE_BARCHART;
        $grouping = DataSeries::GROUPING_CLUSTERED;
        $direction = DataSeries::DIRECTION_BAR;
        if ($type === 'doughnut') {
            $plottype = DataSeries::TYPE_DOUGHNUTCHART;
            $grouping = null;
            $direction = null;
        } else if ($type === 'line') {
            $plottype = DataSeries::TYPE_LINECHART;
            $grouping = DataSeries::GROUPING_STANDARD;
            $direction = null;
        } else if ($type === 'column') {
            $direction = DataSeries::DIRECTION_COL;
        }

        $series = new DataSeries($plottype, $grouping, [0], $labels, $categories, $values);
        if ($direction !== null) {
            $series->setPlotDirection($direction);
        }
        $plotarea = new PlotArea(null, [$series]);
        $legend = new Legend(Legend::POSITION_BOTTOM, null, false);
        $chart = new Chart(
            'ausculta_chart_' . $number,
            new Title($title),
            $legend,
            $plotarea,
            true,
            '0'
        );
        $chart->setTopLeftPosition($topleft);
        $chart->setBottomRightPosition($bottomright);
        $dashboard->addChart($chart);
    }

    /**
     * Excel column letters from a one-based index.
     *
     * @param int $index Index.
     */
    private static function column_name(int $index): string {
        $name = '';
        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)) . $name;
            $index = intdiv($index, 26);
        }
        return $name;
    }

    /**
     * Keep chart axes readable without changing the source data sheets.
     *
     * @param string $label Label.
     */
    private static function chart_label(string $label): string {
        $label = self::plain($label);
        return mb_strlen($label) > 52 ? mb_substr($label, 0, 49) . '…' : $label;
    }

    /**
     * Send ONE workbook covering several surveys: each survey gets its own
     * sheet with questions and responses, labelled by course and prefixed
     * with an index to keep names unique within Excel's 31-character limit.
     *
     * @param export_context[] $contexts One context per selected survey.
     * @param string $filename Filename (without extension) for the combined file.
     */
    public function export_multiple(array $contexts, string $filename): void {
        global $CFG;
        require_once($CFG->libdir . '/excellib.class.php');

        $workbook = new chart_excel_workbook($filename);

        $headerformat = $workbook->add_format();
        $headerformat->set_bold(true);
        $headerformat->set_bg_color('#D9E2F3');
        $headerformat->set_border(1);
        $headerformat->set_text_wrap();

        $this->write_dashboard_sheet($workbook, $contexts);
        $this->write_analysis_summary_sheet($workbook, $contexts, $headerformat);
        $this->write_teacher_summary_sheet($workbook, $contexts, $headerformat);
        $this->write_analysis_responses_sheet($workbook, $contexts, $headerformat);
        foreach (array_values($contexts) as $index => $context) {
            $this->write_survey_sheet($workbook, $context, $headerformat, $index + 1);
        }

        $workbook->close();
        die;
    }
}
