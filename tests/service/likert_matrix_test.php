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

namespace mod_satisfactionsurvey\service;

use mod_satisfactionsurvey\local\likert_matrix;
use mod_satisfactionsurvey\repository\question_repository;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\output\question_builder_page;

/**
 * Matrix boundaries and whole-matrix editor operations.
 *
 * @package mod_satisfactionsurvey
 * @copyright 2026 Joaquim Pascoal Mulima Júnior
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_satisfactionsurvey\service\question_builder
 * @covers \mod_satisfactionsurvey\local\likert_matrix
 * @covers \mod_satisfactionsurvey\output\question_builder_page
 */
final class likert_matrix_test extends \advanced_testcase {
    /**
     * Build a survey and matrix through the same service used by the modal.
     */
    private function fixture(): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $record = $generator->create_instance(['course' => $course->id]);
        $builder = new question_builder();
        $options = (new \mod_satisfactionsurvey\question\likert())->default_options();
        $rows = $builder->save_matrix((int) $record->id, 0, ['A', 'B', 'C'], $options, 'Matrix', 1);
        return [$record, $builder, $rows, $options];
    }

    /**
     * Reproduce the screenshot: three statements must produce exactly one editor item.
     */
    public function test_three_statements_are_one_editor_item(): void {
        global $PAGE;
        [$record, , $rows] = $this->fixture();
        $module = get_coursemodule_from_instance('satisfactionsurvey', $record->id, $record->course);
        $cm = get_fast_modinfo($record->course)->get_cm($module->id);
        $PAGE->set_context(\context_module::instance($cm->id));
        $PAGE->set_url('/mod/satisfactionsurvey/edit.php', ['id' => $cm->id]);
        $survey = (new survey_repository())->get_by_id((int) $record->id);
        $questions = (new question_repository())->get_by_survey((int) $record->id);
        $data = (new question_builder_page($survey, $cm, $questions))
            ->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame(1, $data->questioncount);
        $this->assertCount(1, $data->questions);
        $this->assertCount(3, $data->questions[0]['statements']);
        $this->assertSame(
            implode(',', array_map(static fn($row) => $row->id, $rows)),
            $data->questions[0]['questionids']
        );
    }

    /**
     * Editing retains IDs; duplicating and deleting operate on the complete matrix.
     */
    public function test_matrix_edit_duplicate_delete(): void {
        [$record, $builder, $rows, $options] = $this->fixture();
        $surveyid = (int) $record->id;
        $saved = $builder->save_matrix($surveyid, $rows[0]->id, ['A', 'B', 'C', 'D'], $options, 'Updated', 0);
        $this->assertSame(
            array_map(static fn($row) => $row->id, $rows),
            array_map(static fn($row) => $row->id, array_slice($saved, 0, 3))
        );
        $copy = $builder->duplicate_matrix($rows[0]->id, $surveyid);
        $this->assertCount(4, $builder->get_matrix($copy->id, $surveyid));
        $this->assertNotSame($saved[0]->config['matrixid'], $copy->config['matrixid']);
        $builder->delete_matrix($copy->id, $surveyid);
        $this->assertCount(4, (new question_repository())->get_by_survey($surveyid));
    }

    /**
     * Identical scales/titles must not merge separately created matrices.
     */
    public function test_distinct_matrices_and_legacy_rows(): void {
        [$record, $builder, $rows, $options] = $this->fixture();
        $builder->save_matrix((int) $record->id, 0, ['D', 'E'], $options, 'Matrix', 1);
        $questions = (new question_repository())->get_by_survey((int) $record->id);
        $this->assertCount(2, likert_matrix::groups($questions));
        $legacy = [];
        foreach ($rows as $row) {
            $row->config = [];
            $legacy[$row->id] = $row;
        }
        $this->assertCount(1, likert_matrix::groups($legacy));
    }
}
