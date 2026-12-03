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

use pdf;

/**
 * PDF export via the core TCPDF wrapper (lib/pdflib.php).
 *
 * Layout: institutional logo + header, course/unit metadata, indicators,
 * selected-teacher summary and a readable vertical response table. Every
 * page carries page numbering and a footer with the export date.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_exporter implements exporter_interface {
    /**
     * Build and send the PDF to the browser.
     *
     * @param export_context $context Assembled export data.
     */
    public function export(export_context $context): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');

        $document = new pdf('P', 'mm', 'A4', true, 'UTF-8', false);
        $document->setPrintHeader(false);
        $document->setPrintFooter(true);
        $document->SetCreator('Moodle mod_satisfactionsurvey');
        $document->SetTitle(format_string($context->survey->name));
        $document->SetAuthor($context->institutionname !== ''
            ? $context->institutionname : 'Moodle');
        $document->SetMargins(15, 15, 15);
        $document->SetAutoPageBreak(true, 20);
        $document->AddPage();

        $this->write_header($document, $context);
        $this->write_indicators($document, $context);
        $this->write_teacher_summary($document, $context);
        $this->write_response_table($document, $context);

        // The browser uploads chart snapshots only for this PDF request. No
        // later code path needs their File API copies, so remove them before
        // streaming the finished document.
        foreach ($context->chartimages as $file) {
            $file->delete();
        }
        $document->Output($context->base_filename() . '.pdf', 'D');
        die;
    }

    /**
     * Institutional logo, title and the small amount of context needed to
     * identify the report. The selected teacher belongs to each response and
     * is therefore shown in the response section, not as a single survey-wide
     * administrative field.
     *
     * @param pdf $document The document.
     * @param export_context $context Assembled export data.
     */
    private function write_header(pdf $document, export_context $context): void {
        $logofile = $this->get_logo_path();
        if ($logofile !== null) {
            $document->Image($logofile, 15, 12, 0, 18);
            $document->SetY(32);
        }
        if ($context->institutionname !== '') {
            $document->SetFont('helvetica', '', 9);
            $document->Cell(0, 5, $context->institutionname, 0, 1, 'R');
        }
        $document->SetFont('helvetica', 'B', 16);
        $document->Cell(0, 10, format_string($context->survey->name), 0, 1, 'L');

        $document->SetFont('helvetica', '', 10);
        $meta = get_string('course') . ': ' . $context->coursename;
        if ($context->courseunit !== null) {
            $meta .= '   |   ' . get_string('courseunit', 'mod_satisfactionsurvey')
                . ': ' . $context->courseunit;
        }
        $document->Cell(0, 6, $meta, 0, 1, 'L');
        $document->Cell(0, 6, get_string(
            'generatedon',
            'mod_satisfactionsurvey',
            userdate(time(), get_string('strftimedatetimeshort', 'langconfig'))
        ), 0, 1, 'L');
        $document->Ln(4);
    }

    /**
     * Compact table of the teachers actually selected by respondents.
     *
     * @param pdf $document Document.
     * @param export_context $context Context.
     */
    private function write_teacher_summary(pdf $document, export_context $context): void {
        $counts = [];
        foreach ($context->tablerows as $row) {
            foreach (($row['teacher_selections'] ?? []) as $selection) {
                $key = $selection['name'] . "\x1f" . $selection['mode'];
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }
        if (!$counts) {
            return;
        }

        $html = '<h2 style="font-size:12pt; color:#173f7a;">'
            . get_string('sheet_teacher_summary', 'mod_satisfactionsurvey')
            . '</h2><table border="1" cellpadding="5" cellspacing="0" width="100%">'
            . '<thead><tr style="background-color:#eaf1fb; font-weight:bold;">'
            . '<th width="48%">' . $this->escape(get_string(
                'export_selected_teachers',
                'mod_satisfactionsurvey'
            )) . '</th>'
            . '<th width="32%">' . $this->escape(get_string(
                'export_selected_modes',
                'mod_satisfactionsurvey'
            )) . '</th>'
            . '<th width="20%">' . $this->escape(get_string(
                'ind_responses',
                'mod_satisfactionsurvey'
            )) . '</th></tr></thead><tbody>';
        ksort($counts, SORT_NATURAL | SORT_FLAG_CASE);
        foreach ($counts as $key => $count) {
            [$teacher, $mode] = explode("\x1f", $key, 2);
            $html .= '<tr><td>' . $this->escape($teacher) . '</td><td>'
                . $this->escape($mode) . '</td><td align="center">' . (int) $count
                . '</td></tr>';
        }
        $html .= '</tbody></table><br />';
        $document->writeHTML($html, true, false, true, false, '');
    }

    /**
     * Headline indicators as a compact table.
     *
     * @param pdf $document The document.
     * @param export_context $context Assembled export data.
     */
    private function write_indicators(pdf $document, export_context $context): void {
        $document->SetFont('helvetica', 'B', 12);
        $document->Cell(0, 8, get_string('indicators', 'mod_satisfactionsurvey'), 0, 1);
        $document->SetFont('helvetica', '', 10);

        $percol = 3;
        $colwidth = 60;
        $col = 0;
        foreach ($context->indicators as $indicator) {
            if ($col === 0) {
                $y = $document->GetY();
            }
            $document->SetXY(15 + ($col * $colwidth), $y);
            $document->SetFont('helvetica', 'B', 9);
            $document->Cell($colwidth - 2, 5, $indicator['label'], 0, 2);
            $document->SetFont('helvetica', '', 11);
            $document->Cell($colwidth - 2, 6, (string) $indicator['value'], 0, 2);
            $col++;
            if ($col >= $percol) {
                $col = 0;
                $document->SetY($y + 14);
            }
        }
        if ($col !== 0) {
            $document->SetY($y + 14);
        }
        $document->Ln(4);
    }

    /**
     * Chart images uploaded from the reports page, or a tabular fallback
     * for any chart the browser did not capture.
     *
     * @param pdf $document The document.
     * @param export_context $context Assembled export data.
     */
    private function write_charts(pdf $document, export_context $context): void {
        if (!$context->indicators) {
            return;
        }
        $document->SetFont('helvetica', 'B', 12);
        $document->Cell(0, 8, get_string('charts', 'mod_satisfactionsurvey'), 0, 1);

        if ($context->chartimages) {
            $x = 15;
            $y = $document->GetY();
            $width = 85;
            $col = 0;
            foreach ($context->chartimages as $canvasid => $file) {
                $tmppath = make_request_directory() . '/' . $canvasid . '.png';
                file_put_contents($tmppath, $file->get_content());
                $document->Image($tmppath, $x + ($col * ($width + 5)), $y, $width);
                $col++;
                if ($col >= 2) {
                    $col = 0;
                    $y += 60;
                    $document->SetY($y);
                }
            }
            $document->SetY($y + ($col > 0 ? 60 : 0) + 4);
        } else {
            $document->SetFont('helvetica', 'I', 9);
            $document->Cell(
                0,
                6,
                get_string('chartsunavailable', 'mod_satisfactionsurvey'),
                0,
                1
            );
        }
        $document->Ln(2);
    }

    /**
     * Question ranking table.
     *
     * @param pdf $document The document.
     * @param export_context $context Assembled export data.
     */
    private function write_ranking(pdf $document, export_context $context): void {
        if (!$context->ranking) {
            return;
        }
        $document->SetFont('helvetica', 'B', 12);
        $document->Cell(0, 8, get_string('ranking', 'mod_satisfactionsurvey'), 0, 1);

        $document->SetFont('helvetica', 'B', 9);
        $document->SetFillColor(217, 226, 243);
        $document->Cell(10, 7, '#', 1, 0, 'C', true);
        $document->Cell(120, 7, get_string('questionname', 'mod_satisfactionsurvey'), 1, 0, 'L', true);
        $document->Cell(30, 7, get_string('ind_mean', 'mod_satisfactionsurvey'), 1, 0, 'C', true);
        $document->Cell(20, 7, get_string('ind_responses', 'mod_satisfactionsurvey'), 1, 1, 'C', true);

        $document->SetFont('helvetica', '', 9);
        foreach ($context->ranking as $row) {
            $document->Cell(10, 6, (string) $row['position'], 1, 0, 'C');
            $document->Cell(120, 6, $row['name'], 1, 0, 'L');
            $document->Cell(30, 6, (string) $row['mean'], 1, 0, 'C');
            $document->Cell(20, 6, (string) $row['count'], 1, 1, 'C');
        }
        $document->Ln(4);
    }

    /**
     * Readable vertical response table, paginating automatically via TCPDF.
     *
     * @param pdf $document The document.
     * @param export_context $context Assembled export data.
     */
    private function write_response_table(pdf $document, export_context $context): void {
        $document->AddPage();
        $document->SetFont('helvetica', 'B', 12);
        $document->Cell(0, 8, get_string('fullresponsetable', 'mod_satisfactionsurvey'), 0, 1);

        $html = '<table border="1" cellpadding="4" cellspacing="0" width="100%">'
            . '<thead><tr style="background-color:#eaf1fb; font-weight:bold;">'
            . '<th width="7%">#</th><th width="17%">'
            . $this->escape(get_string('submitted', 'mod_satisfactionsurvey'))
            . '</th><th width="25%">'
            . $this->escape(get_string('export_selected_teachers', 'mod_satisfactionsurvey'))
            . '</th><th width="31%">'
            . $this->escape(get_string('question')) . '</th><th width="20%">'
            . $this->escape(get_string('export_answerlabel', 'mod_satisfactionsurvey'))
            . '</th></tr></thead><tbody>';
        $rownum = 0;
        foreach ($context->tablerows as $row) {
            foreach ($context->questions as $question) {
                $rownum++;
                $answer = (string) ($row[$question->id] ?? '');
                $html .= '<tr><td align="center">' . (int) $row['responsenumber']
                    . '</td><td>' . $this->escape($row['submitted']) . '</td><td>'
                    . $this->escape($row['teacher_details'] ?? '') . '</td><td>'
                    . $this->escape(format_string($question->name)) . '</td><td>'
                    . $this->escape($answer !== '' ? $answer
                        : get_string('report_noanswer', 'mod_satisfactionsurvey')) . '</td></tr>';
            }
        }
        $html .= '</tbody></table>';
        if ($rownum > 0) {
            $document->writeHTML($html, true, false, true, false, '');
        } else {
            $document->SetFont('helvetica', 'I', 9);
            $document->Cell(0, 6, get_string('noresponsesyet', 'mod_satisfactionsurvey'), 0, 1);
        }
    }

    /**
     * Escape a text value before placing it in a TCPDF HTML fragment.
     *
     * @param string $value Value.
     */
    private function escape(string $value): string {
        return htmlspecialchars(strip_tags($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Send ONE PDF covering several surveys: each survey gets its own
     * header/indicators/teacher summary block followed by its full response
     * table (which starts its own page), one after another in the same
     * document.
     *
     * @param export_context[] $contexts One context per selected survey.
     * @param string $institutionname Institution name for the document metadata.
     */
    public function export_multiple(array $contexts, string $institutionname = ''): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');

        $document = new pdf('P', 'mm', 'A4', true, 'UTF-8', false);
        $document->setPrintHeader(false);
        $document->setPrintFooter(true);
        $document->SetCreator('Moodle mod_satisfactionsurvey');
        $document->SetTitle(get_string('bulk_export_title', 'mod_satisfactionsurvey'));
        $document->SetAuthor($institutionname !== '' ? $institutionname : 'Moodle');
        $document->SetMargins(15, 15, 15);
        $document->SetAutoPageBreak(true, 20);

        $total = count($contexts);
        $index = 1;
        foreach ($contexts as $context) {
            // Each survey ALWAYS starts on its own fresh page (including the
            // very first one - export_multiple has no initial AddPage() of
            // its own, unlike export(), which does one before write_header()).
            $document->AddPage();

            $this->write_survey_banner($document, $context, $index, $total);
            $this->write_header($document, $context);
            $this->write_indicators($document, $context);
            $this->write_teacher_summary($document, $context);
            // Write_response_table() adds its own new page for the table.
            $this->write_response_table($document, $context);
            $index++;
        }

        $filename = get_string('bulk_export_title', 'mod_satisfactionsurvey')
            . '_' . userdate(time(), '%Y%m%d') . '.pdf';
        $document->Output($filename, 'D');
        die;
    }

    /**
     * A prominent banner at the top of each survey's section in a combined
     * bulk export, making the survey name and its position ("2 of 5")
     * immediately visible when flicking through a multi-survey PDF.
     *
     * @param pdf $document The document.
     * @param export_context $context Assembled export data for this survey.
     * @param int $index 1-based position of this survey in the export.
     * @param int $total Total number of surveys in this export.
     */
    private function write_survey_banner(
        pdf $document,
        export_context $context,
        int $index,
        int $total
    ): void {
        $document->SetFillColor(217, 226, 243);
        $document->SetFont('helvetica', 'B', 9);
        $document->Cell(
            0,
            7,
            get_string('bulk_export_surveyof', 'mod_satisfactionsurvey', (object) [
                'index' => $index, 'total' => $total,
            ]),
            0,
            1,
            'R',
            true
        );
        $document->Ln(2);
    }

    /**
     * Absolute path of the institutional logo, or null when not configured.
     *
     * @return string|null
     */
    private function get_logo_path(): ?string {
        $filename = get_config('mod_satisfactionsurvey', 'logofile');
        if (empty($filename)) {
            return null;
        }
        $fs = get_file_storage();
        $file = $fs->get_file(
            \context_system::instance()->id,
            'mod_satisfactionsurvey',
            'logo',
            0,
            '/',
            $filename
        );
        if (!$file) {
            return null;
        }
        $path = make_request_directory() . '/logo_' . $filename;
        $file->copy_content_to($path);
        return $path;
    }
}
