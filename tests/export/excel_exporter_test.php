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

use mod_satisfactionsurvey\entity\survey;
use mod_satisfactionsurvey\entity\question;

/**
 * Regression for exports containing actual responses and question dictionaries.
 * @package mod_satisfactionsurvey
 * @copyright 2026 Joaquim Pascoal Mulima Júnior
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_satisfactionsurvey\export\excel_exporter
 */
final class excel_exporter_test extends \advanced_testcase {
    /**
     * Nonempty exports must work with MoodleExcelWorksheet, which has no set_selection().
     */
    public function test_responses_and_questions_use_supported_moodle_api(): void {
        global $CFG;
        require_once($CFG->libdir . '/excellib.class.php');
        $this->resetAfterTest();
        $survey = new survey();
        $survey->id = 1;
        $survey->name = 'Survey [A/B]';
        $question = new question();
        $question->id = 10;
        $question->qtype = 'shorttext';
        $question->name = 'Code';
        $context = new export_context(
            $survey,
            'Course',
            null,
            null,
            [$question],
            [],
            [],
            [],
            [['responsenumber' => 1, 'respondent' => 'Anonymous', 'submitted' => '2026-09-15',
            'teacher_names' => '',
            'teacher_modes' => '',
            10 => '00123']],
            ''
        );
        $workbook = new class ('test.xlsx') extends \MoodleExcelWorkbook {
            /**
             * Expose the underlying spreadsheet for assertions.
             *
             * @return mixed
             */
            public function spreadsheet() {
                return $this->objspreadsheet;
            }
        };
        $exporter = new excel_exporter();
        $format = $workbook->add_format();
        foreach (['write_responses_sheet', 'write_questions_sheet', 'write_summary_sheet'] as $method) {
            (new \ReflectionMethod($exporter, $method))->invoke($exporter, $workbook, $context, $format, '1. Survey [A/B]');
        }
        $book = $workbook->spreadsheet();
        $this->assertSame(3, $book->getSheetCount());
        $this->assertSame('00123', $book->getSheet(0)->getCell('H2')->getValue());
        $this->assertSame('s', $book->getSheet(0)->getCell('H2')->getDataType());
        $this->assertSame('Code', $book->getSheet(1)->getCell('C2')->getValue());
        $this->assertCount(3, array_unique($book->getSheetNames()));
    }
}
