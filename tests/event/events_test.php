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

namespace mod_satisfactionsurvey\event;

use advanced_testcase;
use context_module;

/**
 * Tests for the plugin's events.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\event\response_submitted
 * @covers     \mod_satisfactionsurvey\event\survey_created
 */
final class events_test extends advanced_testcase {
    /**
     * response_submitted uses the survey (never the response row) as its
     * objectid, so the standard log never links a user to the content of an
     * anonymous response - only to the fact that a survey received one.
     */
    public function test_response_submitted_objectid_is_the_survey(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'anonymous' => 1]);
        $question = $generator->create_likert_question($cmrecord->id);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');
        $context = context_module::instance($cm->id);
        $this->setUser($user);

        // The event is triggered by the submission entry points (web form
        // and web service), so exercise the web service.
        $sink = $this->redirectEvents();
        \mod_satisfactionsurvey\external\submit_response::execute((int) $cm->id, [
            ['questionid' => $question->id, 'value' => $question->options[0]->value],
        ]);
        $events = $sink->get_events();
        $sink->close();

        $matching = array_values(array_filter(
            $events,
            static fn($e) => $e instanceof response_submitted
        ));
        $this->assertCount(1, $matching);
        $this->assertEquals($cmrecord->id, $matching[0]->objectid);
        $this->assertEquals($context->id, $matching[0]->contextid);
    }

    /**
     * survey_created fires with the correct objectid and objecttable when
     * an activity instance is created via the Activity API.
     */
    public function test_survey_created_event_fires_on_add_instance(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        $sink = $this->redirectEvents();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);
        $events = $sink->get_events();
        $sink->close();

        $matching = array_values(array_filter(
            $events,
            static fn($e) => $e instanceof survey_created
        ));
        $this->assertCount(1, $matching);
        $this->assertEquals($cmrecord->id, $matching[0]->objectid);
        $this->assertEquals('satisfactionsurvey', $matching[0]->objecttable);
    }

    /**
     * Every event which stores a survey as objectid declares the restore
     * mapping expected by Moodle's event/log restore infrastructure.
     */
    public function test_survey_events_declare_objectid_mapping(): void {
        $expected = ['db' => 'satisfactionsurvey', 'restore' => 'satisfactionsurvey'];
        $classes = [
            response_submitted::class,
            report_exported::class,
            survey_created::class,
            survey_deleted::class,
            survey_updated::class,
        ];
        foreach ($classes as $eventclass) {
            $this->assertSame($expected, $eventclass::get_objectid_mapping(), $eventclass);
        }
    }
}
