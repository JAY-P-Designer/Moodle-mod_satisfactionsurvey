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

namespace mod_satisfactionsurvey\output;

use advanced_testcase;
use mod_satisfactionsurvey\service\course_teacher_service;

/**
 * Tests for the native Moodle App activity view.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\output\mobile
 */
final class mobile_test extends advanced_testcase {
    /**
     * The App init payload installs both the notice and course guard.
     */
    public function test_mobile_app_init_installs_notice_and_course_guard(): void {
        $this->resetAfterTest();
        set_config('msg_blockedtitle', 'Bloqueio configurado', 'mod_satisfactionsurvey');
        set_config(
            'msg_blockedmessage',
            'Mensagem configurada para Web e App.',
            'mod_satisfactionsurvey'
        );
        set_config('msg_blockedprimarybutton', 'Responder já', 'mod_satisfactionsurvey');
        $content = mobile::mobile_app_init();

        $this->assertSame(
            get_string('pendingtitle', 'mod_satisfactionsurvey'),
            $content['otherdata']['pendingtitle']
        );
        // Editable instructions must be fetched live, not frozen at App init.
        $this->assertArrayNotHasKey('blockingtitle', $content['otherdata']);
        $this->assertArrayNotHasKey('blockingnotice', $content['otherdata']);
        $this->assertArrayNotHasKey('blockingrespondlabel', $content['otherdata']);
        $this->assertStringContainsString(
            'mod_satisfactionsurvey_get_pending_surveys',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'mod_satisfactionsurvey_dismiss_popup',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'CoreCourseFormatDelegate',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'CoreCourseProvider',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'CoreNavigatorService',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'getCourseIdFromRoute',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'buildNoticeMessage',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'class="ss-notice-summary"',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'name="clipboard-outline"',
            $content['javascript']
        );
        $this->assertStringNotContainsString(
            '<ul>',
            $content['javascript']
        );
        $this->assertStringNotContainsString(
            "' — ' + survey.coursename",
            $content['javascript']
        );
        $this->assertStringContainsString(
            'openAfterDismiss',
            $content['javascript']
        );
        $this->assertSame(
            get_string('respond', 'mod_satisfactionsurvey'),
            $content['otherdata']['chooselabel']
        );
        $this->assertStringContainsString(
            'relevant.length === 1',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'var sigaqFirstInstall = !sigaqRegistry.installed',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'sigaqRegistry.codeVersion = sigaqCodeVersion',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'if (sigaqFirstInstall)',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'text: result.remindlaterlabel',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'result.blockingrespondlabel',
            $content['javascript']
        );
        $this->assertStringNotContainsString(
            'relevant.slice(0, 6)',
            $content['javascript']
        );
        $this->assertStringContainsString(
            'blockedcourseids',
            $content['javascript']
        );
    }

    /**
     * A student receives a native form and a valid JSON answer envelope.
     */
    public function test_course_survey_returns_native_response_form(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance(['course' => $course->id]);
        $question = $generator->create_likert_question($instance->id);
        [, $cm] = get_course_and_cm_from_instance($instance->id, 'satisfactionsurvey');

        $content = mobile::mobile_course_view([
            'cmid' => $cm->id,
            'courseid' => $course->id,
            'userid' => $student->id,
        ]);

        $this->assertStringContainsString(
            'core-site-plugins-call-ws',
            $content['templates'][0]['html']
        );
        $this->assertFalse(str_starts_with(
            ltrim($content['templates'][0]['html']),
            '}}'
        ));
        $this->assertStringContainsString(
            'mod_satisfactionsurvey_submit_response',
            $content['templates'][0]['html']
        );
        $definitions = json_decode($content['otherdata']['answerdefinitions'], true);
        $this->assertSame((int) $question->id, (int) $definitions[0]['questionid']);
        $this->assertSame('answer_' . $question->id, $definitions[0]['key']);
        $this->assertSame('', $content['otherdata']['answer_' . $question->id]);
        $submitparams = json_decode($content['otherdata']['submitparams'], true);
        $this->assertSame((int) $cm->id, (int) $submitparams['cmid']);
        $this->assertSame('[]', $submitparams['answersjson']);
        $this->assertStringContainsString('syncSurveyAnswers', $content['javascript']);
        $this->assertStringContainsString(
            '[params]="CONTENT_OTHERDATA.submitparams"',
            $content['templates'][0]['html']
        );
        $this->assertStringNotContainsString(
            'buildSurveyAnswers()',
            $content['templates'][0]['html']
        );
        $this->assertStringContainsString(
            'CONTENT_OTHERDATA.answer_' . $question->id,
            $content['templates'][0]['html']
        );
        $this->assertStringNotContainsString(
            'CONTENT_OTHERDATA.answersjson[',
            $content['templates'][0]['html']
        );
    }

    /**
     * A sole course teacher is preselected in the App even without groups.
     */
    public function test_course_survey_preselects_sole_teacher_without_groups(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $plugin = $generator->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $plugin->create_instance(['course' => $course->id]);
        $question = $plugin->create_question($instance->id, ['qtype' => 'teacher', 'required' => 1]);
        [, $cm] = get_course_and_cm_from_instance($instance->id, 'satisfactionsurvey');

        $this->setUser($student);
        course_teacher_service::reset_cache();
        $content = mobile::mobile_course_view(['cmid' => $cm->id, 'courseid' => $course->id]);
        $this->assertSame(
            [['teacherid' => (int) $teacher->id, 'mode' => 'unspecified']],
            json_decode($content['otherdata']['answer_' . $question->id], true)
        );
    }

    /**
     * Hidden Site home surveys no longer offer a response form.
     */
    public function test_hidden_sitewide_survey_offers_no_response_form(): void {
        global $DB;

        $this->resetAfterTest();
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($student);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance(['course' => SITEID]);
        $generator->create_likert_question($instance->id);
        [$course, $cm] = get_course_and_cm_from_instance($instance->id, 'satisfactionsurvey');
        $DB->set_field('course_modules', 'visible', 0, ['id' => $cm->id]);
        rebuild_course_cache((int) SITEID, true);

        $content = mobile::mobile_course_view([
            'cmid' => $cm->id,
            'courseid' => $course->id,
            'userid' => $student->id,
        ]);

        $this->assertStringContainsString(
            'satisfactionsurvey-mobile',
            $content['templates'][0]['html']
        );
        // Hidden surveys no longer accept answers, so no form is offered.
        $this->assertEmpty(json_decode(
            $content['otherdata']['answerdefinitions'],
            true
        ));
    }

    /**
     * The App home area lists pending surveys and opens native content.
     */
    public function test_pending_home_returns_native_survey_list(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance([
            'course' => $course->id,
            'mandatory' => 1,
        ]);
        $generator->create_likert_question($instance->id);
        [, $cm] = get_course_and_cm_from_instance($instance->id, 'satisfactionsurvey');

        set_config(
            'msg_popuptitle',
            'Aviso móvel configurado',
            'mod_satisfactionsurvey'
        );
        set_config(
            'msg_popupbody',
            'Mensagem móvel configurada pelo administrador.',
            'mod_satisfactionsurvey'
        );
        set_config(
            'msg_blockedtitle',
            'Bloqueio móvel configurado',
            'mod_satisfactionsurvey'
        );
        set_config(
            'msg_blockedmessage',
            'Resolva os inquéritos apresentados.',
            'mod_satisfactionsurvey'
        );

        $content = mobile::mobile_pending_view(['userid' => $student->id]);
        $html = $content['templates'][0]['html'];

        $this->assertFalse(str_starts_with(ltrim($html), '}}'));
        $this->assertStringContainsString('core-site-plugins-new-content', $html);
        $this->assertStringContainsString('mobile_course_view', $html);
        $this->assertStringContainsString('cmid: ' . $cm->id, $html);
        $this->assertStringContainsString(format_string($instance->name), $html);
        $this->assertSame(
            'Aviso móvel configurado',
            $content['otherdata']['noticetitle']
        );
        $this->assertSame(
            'Mensagem móvel configurada pelo administrador.',
            $content['otherdata']['noticebody']
        );
        $this->assertSame(
            'Bloqueio móvel configurado',
            $content['otherdata']['blockingtitle']
        );
        $this->assertSame(
            'Resolva os inquéritos apresentados.',
            $content['otherdata']['blockingnotice']
        );
        $this->assertSame(
            get_string('respond', 'mod_satisfactionsurvey'),
            $content['otherdata']['respondlabel']
        );
        $this->assertStringContainsString('CONTENT_OTHERDATA.noticetitle', $html);
        $this->assertStringContainsString('CONTENT_OTHERDATA.blockingtitle', $html);
        $this->assertStringContainsString('CONTENT_OTHERDATA.respondlabel', $html);
        $this->assertStringNotContainsString('Aviso móvel configurado', $html);
    }
}
