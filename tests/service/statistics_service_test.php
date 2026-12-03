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
use mod_satisfactionsurvey\entity\value\question_type;
use mod_satisfactionsurvey\repository\survey_repository;

/**
 * Tests for statistics_service.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\service\statistics_service
 */
final class statistics_service_test extends advanced_testcase {
    /**
     * Historic textual scales are scored without rewriting answers; nominal and N/A choices are excluded.
     */
    public function test_historical_text_choices_are_analysed_automatically(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'anonymous' => 1]);
        $options = array_map(
            static fn(string $label): array => ['label' => $label, 'value' => $label],
            ['Mau', 'Razoável', 'Bom', 'Muito bom', 'Excelente', 'Não se aplica']
        );
        $low = $generator->create_question($survey->id, ['qtype' => question_type::SINGLECHOICE,
            'name' => 'Lower score', 'options' => $options]);
        $high = $generator->create_question($survey->id, ['qtype' => question_type::DROPDOWN,
            'name' => 'Higher score', 'options' => $options]);
        $category = $generator->create_question($survey->id, ['qtype' => question_type::SINGLECHOICE,
            'options' => [['label' => 'Library', 'value' => 'library'], ['label' => 'Office', 'value' => 'office']]]);
        foreach (['Mau', 'Bom', 'Não se aplica'] as $value) {
            $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $generator->create_response(
                $survey->id,
                (int) $user->id,
                [$low->id => $value, $high->id => 'Excelente', $category->id => 'library']
            );
        }
        // Reproduce rows submitted by versions that never stored a text choice's numeric projection.
        foreach ([$low, $high] as $question) {
            $DB->set_field('satisfactionsurvey_answer', 'numericvalue', null, ['questionid' => $question->id]);
        }
        $service = new statistics_service();
        $entity = (new survey_repository())->get_by_id($survey->id);
        $stats = $service->get_survey_statistics($entity);
        $this->assertSame(2, $stats['questions'][0]['stats']['count']);
        $this->assertFalse($stats['questions'][2]['isnumeric']);
        $indicators = $service->get_indicators($entity);
        $this->assertSame('3.80', $indicators[2]['value']);
        $this->assertSame('1.79', $indicators[3]['value']);
        $this->assertSame('Higher score', $indicators[4]['value']);
        $this->assertSame('Lower score', $indicators[5]['value']);
        $this->assertCount(2, $service->get_question_ranking($entity));
        $this->assertSame(0, $DB->count_records_select(
            'satisfactionsurvey_answer',
            'questionid = :qid AND numericvalue IS NOT NULL',
            ['qid' => $low->id]
        ));
        $charts = $service->get_chart_payload($entity);
        $this->assertNotEmpty(array_filter($charts, static fn(array $chart): bool =>
            $chart['canvasid'] === 'chart-choices'));
    }

    /**
     * A successful submission invalidates the statistics shared by Web, App and export.
     */
    public function test_new_response_refreshes_primed_statistics_cache(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);
        $question = $generator->create_question($survey->id, ['qtype' => question_type::SINGLECHOICE,
            'options' => array_map(
                static fn(string $label): array => ['label' => $label, 'value' => $label],
                ['Mau', 'Razoável', 'Bom', 'Muito bom', 'Excelente']
            )]);
        $entity = (new survey_repository())->get_by_id($survey->id);
        $service = new statistics_service();
        $this->assertSame(0, $service->get_survey_statistics($entity)['responsecount']);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator->create_response($survey->id, (int) $user->id, [$question->id => 'Muito bom']);
        $updated = $service->get_survey_statistics($entity);
        $this->assertSame(1, $updated['responsecount']);
        $this->assertSame(4.0, $updated['questions'][0]['stats']['mean']);
    }

    /**
     * Numeric aggregation (mean/stddev/min/max) matches a hand-computed
     * reference for a known set of answers - validates the Welford
     * single-pass algorithm shared by every numeric question type.
     */
    public function test_numeric_aggregation_matches_reference_statistics(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'singleresponse' => 0,
            'anonymous' => 0]);
        $question = $generator->create_question(
            $survey->id,
            ['qtype' => question_type::SCALE5]
        );

        $values = [2, 3, 3, 4, 5]; // Mean 3.4, sample stddev ~= 1.1402.
        foreach ($values as $value) {
            $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $generator->create_response(
                $survey->id,
                (int) $user->id,
                [$question->id => (string) $value]
            );
        }

        $surveyentity = (new survey_repository())->get_by_id($survey->id);
        $stats = (new statistics_service())->get_survey_statistics($surveyentity);

        $questionstats = $stats['questions'][0]['stats'];
        $this->assertEquals(5, $questionstats['count']);
        $this->assertEqualsWithDelta(3.4, $questionstats['mean'], 0.001);
        $this->assertEqualsWithDelta(1.1402, $questionstats['stddev'], 0.001);
        $this->assertEquals(2, $questionstats['min']);
        $this->assertEquals(5, $questionstats['max']);
    }

    /**
     * get_question_ranking() orders numeric questions by descending mean.
     */
    public function test_question_ranking_orders_by_mean_descending(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'anonymous' => 0]);
        $low = $generator->create_question(
            $survey->id,
            ['qtype' => question_type::SCALE5, 'name' => 'Low scorer']
        );
        $high = $generator->create_question(
            $survey->id,
            ['qtype' => question_type::SCALE5, 'name' => 'High scorer']
        );
        $generator->create_response($survey->id, (int) $user->id, [
            $low->id => '1', $high->id => '5',
        ]);

        $surveyentity = (new survey_repository())->get_by_id($survey->id);
        $ranking = (new statistics_service())->get_question_ranking($surveyentity);

        $this->assertEquals('High scorer', $ranking[0]['name']);
        $this->assertEquals(1, $ranking[0]['position']);
        $this->assertEquals('Low scorer', $ranking[1]['name']);
    }

    /**
     * get_chart_payload() includes the participation doughnut once someone
     * is invited, and emits valid JSON for labels/datasets.
     */
    public function test_chart_payload_participation_chart_present(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);
        $generator->create_likert_question($survey->id);

        $surveyentity = (new survey_repository())->get_by_id($survey->id);
        $charts = (new statistics_service())->get_chart_payload($surveyentity);

        $participation = current(array_filter(
            $charts,
            static fn(array $c) => $c['canvasid'] === 'chart-participation'
        ));
        $this->assertNotFalse($participation);
        $this->assertEquals('doughnut', $participation['charttype']);
        $this->assertIsArray(json_decode($participation['labels'], true));
        $this->assertIsArray(json_decode($participation['datasets'], true));
    }

    /**
     * Multichoice distribution counts one "vote" per selected option across
     * all responses, not per response.
     */
    public function test_multichoice_distribution_counts_per_option(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $user2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'anonymous' => 0,
            'singleresponse' => 0]);
        $question = $generator->create_question($survey->id, [
            'qtype' => question_type::MULTICHOICE,
            'options' => [['label' => 'Slides', 'value' => 'a'],
                ['label' => 'Videos', 'value' => 'b']],
        ]);
        $generator->create_response(
            $survey->id,
            (int) $user1->id,
            [$question->id => ['a', 'b']]
        );
        $generator->create_response(
            $survey->id,
            (int) $user2->id,
            [$question->id => ['a']]
        );

        $surveyentity = (new survey_repository())->get_by_id($survey->id);
        $stats = (new statistics_service())->get_survey_statistics($surveyentity);

        $distribution = $stats['questions'][0]['stats']['distribution'];
        $this->assertEquals(2, $distribution['a']);
        $this->assertEquals(1, $distribution['b']);
    }

    /**
     * count_unique_respondents() counts each student once across surveys
     * and ignores deleted accounts.
     */
    public function test_count_unique_respondents_counts_each_student_once(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $first = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $second = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $removed = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $surveya = $generator->create_instance(['course' => $course->id, 'name' => 'A']);
        $surveyb = $generator->create_instance(['course' => $course->id, 'name' => 'B']);
        $generator->create_likert_question($surveya->id);
        $generator->create_likert_question($surveyb->id);

        $generator->create_response($surveya->id, (int) $first->id);
        $generator->create_response($surveyb->id, (int) $first->id);
        $generator->create_response($surveya->id, (int) $second->id);
        $generator->create_response($surveyb->id, (int) $removed->id);
        delete_user($removed);

        $repository = new survey_repository();
        $surveys = [$repository->get_by_id($surveya->id), $repository->get_by_id($surveyb->id)];
        $service = new statistics_service();

        $this->assertSame(2, $service->count_unique_respondents($surveys));
        // Responses stay counted per survey, the deleted account included.
        $this->assertSame(4, array_sum($service->get_completed_counts($surveys)));
    }
}
