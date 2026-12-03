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

namespace mod_satisfactionsurvey\external;

use advanced_testcase;
use core_external\external_api;

/**
 * Tests for the get_pending_surveys and dismiss_popup web services.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\external\get_pending_surveys
 * @covers     \mod_satisfactionsurvey\external\dismiss_popup
 */
final class get_pending_surveys_test extends advanced_testcase {
    /**
     * The WS reports the pending survey list for the calling user, matching
     * pending_service directly.
     */
    public function test_execute_returns_pending_surveys(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'mandatory' => 1]);
        $generator->create_likert_question($survey->id);

        $result = get_pending_surveys::execute();
        $result = external_api::clean_returnvalue(
            get_pending_surveys::execute_returns(),
            $result
        );

        $this->assertEquals(1, $result['count']);
        $this->assertTrue($result['showpopup']);
        $this->assertCount(1, $result['surveys']);
        $this->assertEquals(0, $result['done']);
        $this->assertEquals(1, $result['total']);
        $this->assertEquals(0, $result['progresspercentage']);
        $this->assertEquals(
            get_string('pending_one', 'mod_satisfactionsurvey'),
            $result['pendinglabel']
        );
        $this->assertGreaterThan(0, $result['surveys'][0]['cmid']);
        $this->assertEquals($course->id, $result['surveys'][0]['courseid']);
        $this->assertFalse($result['surveys'][0]['sitewide']);
        $this->assertFalse($result['siteblocked']);
        $this->assertSame([], $result['blockedcourseids']);
    }

    /**
     * A user with nothing pending gets an empty list.
     */
    public function test_execute_empty_when_nothing_pending(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $result = external_api::clean_returnvalue(
            get_pending_surveys::execute_returns(),
            get_pending_surveys::execute()
        );

        $this->assertEquals(0, $result['count']);
        $this->assertFalse($result['showpopup']);
        $this->assertEmpty($result['surveys']);
        $this->assertEquals(0, $result['progresspercentage']);
        $this->assertSame([], $result['blockedcourseids']);
    }

    /**
     * A blocking survey exposes the affected course to the native App guard.
     */
    public function test_execute_returns_blocked_course_ids(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance([
            'course' => $course->id,
            'mandatory' => 1,
            'opendate' => time() - HOURSECS,
            'blockdate' => time() - MINSECS,
            'closedate' => time() + DAYSECS,
        ]);
        $generator->create_likert_question($survey->id);
        set_config('msg_blockedtitle', 'Acesso configurado', 'mod_satisfactionsurvey');
        set_config(
            'msg_blockedmessage',
            'Responda para entrar em {$a->course}.',
            'mod_satisfactionsurvey'
        );
        set_config(
            'msg_blockedprimarybutton',
            'Responder o inquérito',
            'mod_satisfactionsurvey'
        );

        $result = external_api::clean_returnvalue(
            get_pending_surveys::execute_returns(),
            get_pending_surveys::execute()
        );

        $this->assertTrue($result['surveys'][0]['blocking']);
        $this->assertContains((int) $course->id, array_map('intval', $result['blockedcourseids']));
        $this->assertGreaterThanOrEqual(1, $result['blockedcoursecount']);
        $this->assertSame(1, $result['blockingcount']);
        $this->assertSame(
            get_string('mobile_blocking_count_one', 'mod_satisfactionsurvey'),
            $result['blockingcountlabel']
        );
        $this->assertSame('Acesso configurado', $result['blockingtitle']);
        $this->assertSame('Responder o inquérito', $result['blockingrespondlabel']);
        $this->assertStringContainsString(
            format_string($course->fullname),
            $result['blockingnotice']
        );
    }

    /**
     * Web edits are read again by both the popup WS and native pending page.
     */
    public function test_message_edits_are_shared_without_reinitialising_the_app(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance([
            'course' => $course->id, 'mandatory' => 1,
            'opendate' => time() - HOURSECS,
            'blockdate' => time() - MINSECS,
            'closedate' => time() + DAYSECS,
        ]);
        $generator->create_likert_question($survey->id);
        \mod_satisfactionsurvey\output\mobile::mobile_app_init();

        foreach (['Primeira versão', 'Texto actualizado na Web'] as $text) {
            set_config('msg_popuptitle', $text, 'mod_satisfactionsurvey');
            set_config('msg_popupbody', $text . ' — aviso', 'mod_satisfactionsurvey');
            set_config(
                'msg_blockedmessage',
                $text . ' {$a->count}: {$a->course}',
                'mod_satisfactionsurvey'
            );
            $result = external_api::clean_returnvalue(
                get_pending_surveys::execute_returns(),
                get_pending_surveys::execute()
            );
            $app = \mod_satisfactionsurvey\output\mobile::mobile_pending_view([])['otherdata'];
            $web = new \mod_satisfactionsurvey\output\blocked_course_page(
                format_string($course->fullname),
                1,
                '#'
            );
            global $OUTPUT;
            $webdata = $web->export_for_template($OUTPUT);
            $this->assertSame($text, $result['popuptitle']);
            $this->assertSame($result['popuptitle'], $app['noticetitle']);
            $this->assertSame($result['popupbody'], $app['noticebody']);
            $this->assertSame($result['blockingnotice'], $app['blockingnotice']);
            $this->assertSame($webdata->blockedmessage, $app['blockingnotice']);
            $this->assertSame(get_string('respondnow', 'mod_satisfactionsurvey'), $result['respondlabel']);
        }
    }

    /**
     * dismiss_popup() records a dismissal that pending_service honours.
     */
    public function test_dismiss_popup_records_dismissal(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $result = dismiss_popup::execute();
        $result = external_api::clean_returnvalue(dismiss_popup::execute_returns(), $result);

        $this->assertTrue($result['status']);
        global $DB;
        $this->assertTrue($DB->record_exists(
            'satisfactionsurvey_dismissal',
            ['userid' => $user->id]
        ));
    }
}
