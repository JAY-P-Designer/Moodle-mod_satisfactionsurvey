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
use mod_satisfactionsurvey\entity\survey;
use mod_satisfactionsurvey\repository\survey_repository;
use moodle_exception;

/**
 * Tests for provisional server drafts.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\service\draft_service
 */
final class draft_service_test extends advanced_testcase {
    /**
     * Saving keeps only fields belonging to this survey and supports retrieval.
     */
    public function test_save_sanitizes_and_gets_draft(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance([
            'course' => $course->id,
            'draftmode' => survey::DRAFT_SERVER,
        ]);
        $question = $generator->create_likert_question($instance->id);
        $survey = (new survey_repository())->get_by_id($instance->id);

        $service = new draft_service();
        $service->save($survey, (int) $user->id, json_encode([
            'q' . $question->id => '3',
            'q999999' => 'foreign',
            'sesskey' => 'must-not-be-stored',
        ]));
        $stored = json_decode($service->get($survey, (int) $user->id)['data'], true);

        $this->assertSame(['q' . $question->id => '3'], $stored);
    }

    /**
     * Drafts cannot be created when the selected policy is not server-side.
     */
    public function test_save_rejects_disabled_server_drafts(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance([
            'course' => $course->id,
            'draftmode' => survey::DRAFT_BROWSER,
        ]);
        $survey = (new survey_repository())->get_by_id($instance->id);

        $this->expectException(moodle_exception::class);
        (new draft_service())->save($survey, (int) $user->id, '{}');
    }

    /**
     * A successful final submission removes the provisional user link.
     */
    public function test_final_submission_deletes_server_draft(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance([
            'course' => $course->id,
            'draftmode' => survey::DRAFT_SERVER,
            'anonymous' => 1,
        ]);
        $question = $generator->create_likert_question($instance->id);
        $survey = (new survey_repository())->get_by_id($instance->id);
        $answers = [$question->id => $question->options[0]->value];
        (new draft_service())->save(
            $survey,
            (int) $user->id,
            json_encode(['q' . $question->id => $question->options[0]->value])
        );

        (new submission_service())->submit($survey, (int) $user->id, $answers);

        $this->assertFalse($DB->record_exists('satisfactionsurvey_draft', [
            'surveyid' => $survey->id,
            'userid' => $user->id,
        ]));
    }
}
