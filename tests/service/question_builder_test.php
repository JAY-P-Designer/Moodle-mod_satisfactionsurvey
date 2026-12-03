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

use advanced_testcase;
use coding_exception;
use mod_satisfactionsurvey\entity\value\question_type;
use moodle_exception;

/**
 * Tests for question_builder.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\service\question_builder
 */
final class question_builder_test extends advanced_testcase {
    /**
     * Bulk deletion expands a selected Likert matrix head to every statement.
     */
    public function test_delete_many_removes_complete_matrix(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);
        $firstoption = new \mod_satisfactionsurvey\entity\question_option();
        $firstoption->label = 'Mau';
        $firstoption->value = '1';
        $firstoption->sortorder = 1;
        $lastoption = new \mod_satisfactionsurvey\entity\question_option();
        $lastoption->label = 'Excelente';
        $lastoption->value = '5';
        $lastoption->sortorder = 2;
        $options = [$firstoption, $lastoption];
        $builder = new question_builder();
        $matrix = $builder->save_matrix(
            (int) $survey->id,
            0,
            ['Primeira afirmação', 'Segunda afirmação'],
            $options,
            'Avaliação',
            1
        );
        $keep = $generator->create_question($survey->id, ['name' => 'Manter']);

        $this->assertSame(2, $builder->delete_many((int) $survey->id, [$matrix[0]->id]));
        $remaining = (new \mod_satisfactionsurvey\repository\question_repository())
            ->get_by_survey((int) $survey->id);

        $this->assertCount(1, $remaining);
        $this->assertSame($keep->id, reset($remaining)->id);
    }

    /**
     * Invalid ownership aborts a bulk deletion before any item is removed.
     */
    public function test_delete_many_is_atomic_when_selection_contains_foreign_question(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $surveya = $generator->create_instance(['course' => $course->id]);
        $surveyb = $generator->create_instance(['course' => $course->id]);
        $owned = $generator->create_question($surveya->id, ['name' => 'Owned']);
        $foreign = $generator->create_question($surveyb->id, ['name' => 'Foreign']);

        try {
            (new question_builder())->delete_many((int) $surveya->id, [$owned->id, $foreign->id]);
            $this->fail('A foreign question id must abort the complete operation.');
        } catch (coding_exception $exception) {
            $this->assertStringContainsString('does not belong', $exception->getMessage());
        }

        $this->assertTrue($DB->record_exists('satisfactionsurvey_question', ['id' => $owned->id]));
        $this->assertTrue($DB->record_exists('satisfactionsurvey_question', ['id' => $foreign->id]));
    }

    /**
     * New Likert questions use the ordered agreement scale by default.
     */
    public function test_likert_default_is_agreement_scale(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);
        $question = $generator->create_likert_question($survey->id);

        $this->assertCount(5, $question->options);
        $this->assertSame(
            get_string('likert1', 'mod_satisfactionsurvey'),
            $question->options[0]->label
        );
        $this->assertSame(
            get_string('likert5', 'mod_satisfactionsurvey'),
            $question->options[4]->label
        );
    }

    /**
     * duplicate() copies a question and its options into the same survey,
     * appending it after the existing questions.
     */
    public function test_duplicate_copies_question_and_options(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);
        $original = $generator->create_question($survey->id, [
            'qtype' => question_type::SINGLECHOICE,
            'name' => 'Original',
            'options' => [['label' => 'A', 'value' => '1'], ['label' => 'B', 'value' => '2']],
        ]);

        $copy = (new question_builder())->duplicate($original->id, $survey->id);

        $this->assertNotEquals($original->id, $copy->id);
        $this->assertStringContainsString('Original', $copy->name);
        $this->assertCount(2, $copy->options);
        $this->assertGreaterThan($original->sortorder, $copy->sortorder);
    }

    /**
     * duplicate() refuses to copy a question belonging to another survey.
     */
    public function test_duplicate_rejects_foreign_survey(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $surveya = $generator->create_instance(['course' => $course->id]);
        $surveyb = $generator->create_instance(['course' => $course->id]);
        $question = $generator->create_question($surveya->id);

        $this->expectException(coding_exception::class);
        (new question_builder())->duplicate($question->id, $surveyb->id);
    }

    /**
     * A dynamic teacher question persists without static options or config.
     */
    public function test_save_teacher_question_uses_dynamic_data_only(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);

        $question = $generator->create_question($survey->id, [
            'qtype' => question_type::TEACHER,
            'name' => 'Docente',
            'config' => ['unexpected' => true],
            'options' => [['label' => 'Static teacher', 'value' => '42']],
        ]);

        $this->assertGreaterThan(0, $question->id);
        $this->assertSame(question_type::TEACHER, $question->qtype);
        $this->assertSame([], $question->config);
        $this->assertSame([], $question->options);
    }

    /**
     * export_json() then import_json() into a fresh survey reproduces the
     * same question set (round-trip).
     */
    public function test_export_then_import_round_trip(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $source = $generator->create_instance(['course' => $course->id]);
        $target = $generator->create_instance(['course' => $course->id]);
        $generator->create_question($source->id, [
            'qtype' => question_type::LIKERT,
            'name' => 'Pace of the course',
            'options' => [['label' => 'Too slow', 'value' => '1'],
                ['label' => 'Just right', 'value' => '2']],
        ]);
        $generator->create_question(
            $source->id,
            ['qtype' => question_type::SHORTTEXT, 'name' => 'Suggestions']
        );

        $builder = new question_builder();
        $json = $builder->export_json($source->id);
        $imported = $builder->import_json($target->id, $json);

        $this->assertEquals(2, $imported);
        $questions = array_values(
            (new \mod_satisfactionsurvey\repository\question_repository())
                ->get_by_survey($target->id)
        );
        $this->assertCount(2, $questions);
        $likert = current(array_filter(
            $questions,
            static fn($q) => $q->qtype === question_type::LIKERT
        ));
        $this->assertNotFalse($likert);
        $this->assertCount(2, $likert->options);
    }

    /**
     * CSV export/import preserves questions, options and spreadsheet-safe text.
     */
    public function test_csv_export_then_import_round_trip(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $source = $generator->create_instance(['course' => $course->id]);
        $target = $generator->create_instance(['course' => $course->id]);
        $generator->create_question($source->id, [
            'qtype' => question_type::SINGLECHOICE,
            'name' => '=Formula-like question',
            'required' => 1,
            'options' => [['label' => 'First; option', 'value' => '01'],
                ['label' => 'Second option', 'value' => '02']],
        ]);

        $builder = new question_builder();
        $csv = $builder->export_csv($source->id);
        $this->assertStringStartsWith("\xEF\xBB\xBFqtype;name;", $csv);
        $this->assertSame(1, $builder->import_csv($target->id, $csv));

        $questions = array_values((new \mod_satisfactionsurvey\repository\question_repository())
            ->get_by_survey($target->id));
        $this->assertSame('=Formula-like question', $questions[0]->name);
        $this->assertSame('01', $questions[0]->options[0]->value);
        $this->assertSame('First; option', $questions[0]->options[0]->label);
        $this->assertSame(1, $questions[0]->required);
    }

    /**
     * Moodle Feedback XML imports rating scales and text fields correctly.
     */
    public function test_import_moodle_feedback_xml(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $target = $generator->create_instance(['course' => $course->id]);
        $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<FEEDBACK VERSION="200701">
  <ITEMS>
    <ITEM TYPE="label" REQUIRED="0">
      <ITEMTEXT><![CDATA[label]]></ITEMTEXT>
      <PRESENTATION><![CDATA[<h4>Avaliação do docente</h4>]]></PRESENTATION>
    </ITEM>
    <ITEM TYPE="multichoice" REQUIRED="1">
      <ITEMTEXT><![CDATA[Explicou com clareza.]]></ITEMTEXT>
      <PRESENTATION><![CDATA[r>>>>>Mau|Razoável|Bom|Muito Bom|Excelente]]></PRESENTATION>
    </ITEM>
    <ITEM TYPE="multichoice" REQUIRED="1">
      <ITEMTEXT><![CDATA[Disponibilizou os materiais.]]></ITEMTEXT>
      <PRESENTATION><![CDATA[r>>>>>Mau|Razoável|Bom|Muito Bom|Excelente]]></PRESENTATION>
    </ITEM>
    <ITEM TYPE="textfield" REQUIRED="0">
      <ITEMTEXT><![CDATA[Sugestão breve]]></ITEMTEXT>
      <PRESENTATION><![CDATA[30|255]]></PRESENTATION>
    </ITEM>
  </ITEMS>
</FEEDBACK>
XML;

        $builder = new question_builder();
        $this->assertSame(3, $builder->import_xml((int) $target->id, $xml));
        $questions = array_values((new \mod_satisfactionsurvey\repository\question_repository())
            ->get_by_survey((int) $target->id));
        $this->assertCount(3, $questions);
        $this->assertSame(question_type::LIKERT, $questions[0]->qtype);
        $this->assertSame(question_type::LIKERT, $questions[1]->qtype);
        $this->assertSame(question_type::SHORTTEXT, $questions[2]->qtype);
        $this->assertSame('Avaliação do docente', $questions[0]->sectionname);
        $this->assertSame(
            $questions[0]->config[\mod_satisfactionsurvey\local\likert_matrix::KEY],
            $questions[1]->config[\mod_satisfactionsurvey\local\likert_matrix::KEY]
        );
        $this->assertCount(5, $questions[0]->options);
        $this->assertSame('Excelente', $questions[0]->options[4]->label);
    }

    /**
     * XML containing a doctype is rejected before it reaches the parser.
     */
    public function test_import_xml_rejects_doctype(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);

        $this->expectException(moodle_exception::class);
        (new question_builder())->import_xml(
            (int) $survey->id,
            '<!DOCTYPE FEEDBACK><FEEDBACK><ITEMS/></FEEDBACK>'
        );
    }

    /**
     * import_json() rejects a malformed document rather than partially
     * importing it.
     */
    public function test_import_rejects_malformed_json(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);

        $this->expectException(moodle_exception::class);
        (new question_builder())->import_json($survey->id, '{"not": "valid"}');
    }

    /**
     * reorder() delegates to the repository guard and rejects a foreign id.
     */
    public function test_reorder_delegates_ownership_guard(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $surveya = $generator->create_instance(['course' => $course->id]);
        $surveyb = $generator->create_instance(['course' => $course->id]);
        $questiona = $generator->create_question($surveya->id);
        $questionb = $generator->create_question($surveyb->id);

        $this->expectException(coding_exception::class);
        (new question_builder())->reorder($surveya->id, [$questiona->id, $questionb->id]);
    }
}
