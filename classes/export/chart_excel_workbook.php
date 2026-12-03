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

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Moodle workbook variant that preserves native PhpSpreadsheet charts.
 *
 * Moodle's wrapper intentionally exposes only the common spreadsheet API.
 * The Xlsx writer, however, needs setIncludeCharts(true) or embedded charts
 * are discarded while the file is being streamed to the browser.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class chart_excel_workbook extends \MoodleExcelWorkbook {
    /**
     * Return the underlying spreadsheet for chart and presentation APIs.
     */
    public function spreadsheet(): Spreadsheet {
        return $this->objspreadsheet;
    }

    /**
     * Build the workbook with charts and let Moodle serve the finished file.
     *
     * Saving to a temporary file before sending is deliberate. It gives the
     * core file API a real file whose size and MIME type it can determine and
     * prevents a web server, proxy or browser from treating the ZIP-based
     * Xlsx byte stream as an HTML document.
     */
    public function close(): void {
        $this->objspreadsheet->setActiveSheetIndex(0);

        $writer = IOFactory::createWriter($this->objspreadsheet, $this->type);
        if (method_exists($writer, 'setIncludeCharts')) {
            $writer->setIncludeCharts(true);
        }

        $requestdir = make_request_directory();
        $tempfile = $requestdir . '/satisfactionsurvey-export.xlsx';
        $writer->save($tempfile);
        $this->objspreadsheet->disconnectWorksheets();

        $downloadfilename = clean_filename($this->filename);
        if (!str_ends_with(strtolower($downloadfilename), '.xlsx')) {
            $downloadfilename .= '.xlsx';
        }

        // This core API forces a download, emits the correct headers and
        // removes the temporary file after a successful or aborted transfer.
        send_temp_file($tempfile, $downloadfilename);
    }
}
