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

namespace mod_satisfactionsurvey\privacy;

use advanced_testcase;
use context_module;
use context_user;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;

/**
 * Tests for the Privacy API provider.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\privacy\provider
 */
final class provider_test extends advanced_testcase {
    /**
     * Audit-only users must still be discoverable in their user context.
     */
    public function test_get_contexts_for_userid_audit_only(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('satisfactionsurvey_audit', (object) [
            'userid' => $user->id,
            'action' => 'privacy_test',
            'objecttype' => 'survey',
            'objectid' => 42,
            'details' => '{"source":"phpunit"}',
            'ip' => '192.0.2.1',
            'timecreated' => time(),
        ]);

        $contexts = provider::get_contexts_for_userid((int) $user->id);

        $this->assertContains(
            context_user::instance($user->id)->id,
            array_map('intval', $contexts->get_contextids())
        );
    }

    /**
     * Audit entries are exported and pseudonymised during erasure.
     */
    public function test_audit_data_export_and_erasure(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $DB->insert_record('satisfactionsurvey_audit', (object) [
            'userid' => $user->id,
            'action' => 'privacy_test',
            'objecttype' => 'survey',
            'objectid' => 42,
            'details' => '{"source":"phpunit"}',
            'ip' => '192.0.2.1',
            'timecreated' => time(),
        ]);
        $context = context_user::instance($user->id);

        writer::reset();
        $approved = new approved_contextlist($user, 'mod_satisfactionsurvey', [$context->id]);
        provider::export_user_data($approved);
        $exported = writer::with_context($context)->get_data([
            get_string('pluginname', 'mod_satisfactionsurvey'),
            get_string('privacy:audits', 'mod_satisfactionsurvey'),
        ]);
        $this->assertNotEmpty($exported);
        $this->assertEquals('privacy_test', $exported->entries[0]->action);

        provider::delete_data_for_all_users_in_context($context);
        $this->assertFalse($DB->record_exists(
            'satisfactionsurvey_audit',
            ['userid' => $user->id]
        ));
        $pseudonymised = $DB->get_record(
            'satisfactionsurvey_audit',
            ['userid' => 0, 'action' => 'privacy_test'],
            '*',
            MUST_EXIST
        );
        $this->assertNull($pseudonymised->ip);
    }

    /**
     * An audit entry which names the user as its subject is discoverable and
     * loses only that subject link; the separate administrator actor remains.
     */
    public function test_audit_subject_reference_export_and_erasure(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $actor = $this->getDataGenerator()->create_user();
        $DB->insert_record('satisfactionsurvey_audit', (object) [
            'userid' => $actor->id,
            'action' => 'privacy_subject_test',
            'objecttype' => 'user',
            'objectid' => $user->id,
            'details' => '{}',
            'ip' => '192.0.2.2',
            'timecreated' => time(),
        ]);
        $context = context_user::instance($user->id);

        $contexts = provider::get_contexts_for_userid((int) $user->id);
        $this->assertContains($context->id, array_map('intval', $contexts->get_contextids()));

        writer::reset();
        $approved = new approved_contextlist($user, 'mod_satisfactionsurvey', [$context->id]);
        provider::export_user_data($approved);
        $exported = writer::with_context($context)->get_data([
            get_string('pluginname', 'mod_satisfactionsurvey'),
            get_string('privacy:audits', 'mod_satisfactionsurvey'),
        ]);
        $this->assertEquals('privacy_subject_test', $exported->entries[0]->action);

        provider::delete_data_for_all_users_in_context($context);
        $entry = $DB->get_record(
            'satisfactionsurvey_audit',
            ['action' => 'privacy_subject_test'],
            '*',
            MUST_EXIST
        );
        $this->assertEquals($actor->id, $entry->userid);
        $this->assertNull($entry->objectid);
        $this->assertEquals('192.0.2.2', $entry->ip);
    }

    /**
     * A user with an identified response and a completion record has the
     * module context returned by get_contexts_for_userid().
     */
    public function test_get_contexts_for_userid_identified_response(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'anonymous' => 0]);
        $generator->create_likert_question($cmrecord->id);
        $generator->create_response($cmrecord->id, (int) $user->id);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');

        $contextlist = provider::get_contexts_for_userid((int) $user->id);

        $this->assertContains(
            context_module::instance($cm->id)->id,
            array_map('intval', $contextlist->get_contextids())
        );
    }

    /**
     * A user who only ever answered an ANONYMOUS survey still has the
     * module context returned - not because of the response (which carries
     * no link to them) but because of the completion record, which always
     * tracks the real user. This is the crux of the anonymity design: the
     * user's right to erasure still reaches their participation fact even
     * though the answer content was never linked to them in the first place.
     */
    public function test_get_contexts_for_userid_anonymous_survey_via_completion(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'anonymous' => 1]);
        $generator->create_likert_question($cmrecord->id);
        $generator->create_response($cmrecord->id, (int) $user->id);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');

        $contextlist = provider::get_contexts_for_userid((int) $user->id);

        $this->assertContains(
            context_module::instance($cm->id)->id,
            array_map('intval', $contextlist->get_contextids())
        );
    }

    /**
     * export_user_data() for an anonymous survey exports the completion
     * fact but never exports response content under this user, because no
     * such link exists to export.
     */
    public function test_export_user_data_anonymous_survey_exports_no_answer_content(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'anonymous' => 1]);
        $generator->create_likert_question($cmrecord->id);
        $generator->create_response($cmrecord->id, (int) $user->id);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');
        $context = context_module::instance($cm->id);

        writer::reset();
        $approved = new approved_contextlist($user, 'mod_satisfactionsurvey', [$context->id]);
        provider::export_user_data($approved);

        $exportedcompletion = writer::with_context($context)->get_data(
            [get_string('pluginname', 'mod_satisfactionsurvey'),
            format_string($cmrecord->name),
            get_string('privacy:completion', 'mod_satisfactionsurvey')]
        );
        $this->assertNotEmpty($exportedcompletion);

        $exportedresponses = writer::with_context($context)->get_data(
            [get_string('pluginname', 'mod_satisfactionsurvey'),
            format_string($cmrecord->name),
            get_string('privacy:responses', 'mod_satisfactionsurvey'),
            '1']
        );
        $this->assertEmpty($exportedresponses);
    }

    /**
     * delete_data_for_user() on an anonymous survey removes the completion
     * record (the user's participation fact) but the response row itself
     * (already anonymous, userid = 0) is left untouched - there is nothing
     * of this specific user's left to delete from it.
     */
    public function test_delete_data_for_user_removes_completion_keeps_anonymous_response(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'anonymous' => 1]);
        $generator->create_likert_question($cmrecord->id);
        $generator->create_response($cmrecord->id, (int) $user->id);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');
        $context = context_module::instance($cm->id);

        $responsecountbefore = $DB->count_records(
            'satisfactionsurvey_response',
            ['surveyid' => $cmrecord->id]
        );

        $approved = new approved_contextlist($user, 'mod_satisfactionsurvey', [$context->id]);
        provider::delete_data_for_user($approved);

        $this->assertFalse($DB->record_exists(
            'satisfactionsurvey_completed',
            ['surveyid' => $cmrecord->id, 'userid' => $user->id]
        ));
        $this->assertEquals($responsecountbefore, $DB->count_records(
            'satisfactionsurvey_response',
            ['surveyid' => $cmrecord->id]
        ));
    }

    /**
     * delete_data_for_user() on an identified survey removes the user's
     * response and its answers.
     */
    public function test_delete_data_for_user_removes_identified_response(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'anonymous' => 0]);
        $generator->create_likert_question($cmrecord->id);
        $generator->create_response($cmrecord->id, (int) $user->id);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');
        $context = context_module::instance($cm->id);

        $approved = new approved_contextlist($user, 'mod_satisfactionsurvey', [$context->id]);
        provider::delete_data_for_user($approved);

        $this->assertEquals(0, $DB->count_records(
            'satisfactionsurvey_response',
            ['surveyid' => $cmrecord->id, 'userid' => $user->id]
        ));
    }

    /**
     * delete_data_for_all_users_in_context() clears personal data but keeps
     * the survey's question definitions intact - deleting activity
     * configuration is not what a privacy erasure request means.
     */
    public function test_delete_data_for_all_users_in_context_keeps_questions(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'anonymous' => 0]);
        $question = $generator->create_likert_question($cmrecord->id);
        $generator->create_response($cmrecord->id, (int) $user->id);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');

        provider::delete_data_for_all_users_in_context(context_module::instance($cm->id));

        $this->assertEquals(0, $DB->count_records(
            'satisfactionsurvey_response',
            ['surveyid' => $cmrecord->id]
        ));
        $this->assertEquals(0, $DB->count_records(
            'satisfactionsurvey_completed',
            ['surveyid' => $cmrecord->id]
        ));
        $this->assertTrue($DB->record_exists(
            'satisfactionsurvey_question',
            ['id' => $question->id]
        ));
    }

    /**
     * A temporary chart snapshot is discoverable and erased with its owner.
     */
    public function test_chart_snapshot_context_and_erasure(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);
        [, $cm] = get_course_and_cm_from_instance($survey->id, 'satisfactionsurvey');
        $context = context_module::instance($cm->id);
        $fs = get_file_storage();
        $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_satisfactionsurvey',
            'filearea' => 'chartimages',
            'itemid' => $user->id,
            'filepath' => '/',
            'filename' => 'participation.png',
        ], 'temporary chart');

        $contexts = provider::get_contexts_for_userid((int) $user->id);
        $this->assertContains($context->id, array_map('intval', $contexts->get_contextids()));

        $approved = new approved_contextlist($user, 'mod_satisfactionsurvey', [$context->id]);
        provider::delete_data_for_user($approved);
        $this->assertEmpty($fs->get_area_files(
            $context->id,
            'mod_satisfactionsurvey',
            'chartimages',
            $user->id,
            'id',
            false
        ));
    }

    /**
     * A teacher selected inside an anonymous answer is still discoverable as
     * the data subject, without linking the response to its respondent.
     */
    public function test_teacher_selection_is_exported_and_redacted(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'anonymous' => 1]);
        $question = $generator->create_question($survey->id, [
            'qtype' => 'teacher',
            'name' => 'Selected lecturer',
        ]);
        $responseid = $DB->insert_record('satisfactionsurvey_response', (object) [
            'surveyid' => $survey->id,
            'userid' => 0,
            'anonhash' => random_string(64),
            'ip' => null,
            'timecreated' => time(),
        ]);
        $answerid = $DB->insert_record('satisfactionsurvey_answer', (object) [
            'responseid' => $responseid,
            'questionid' => $question->id,
            'value' => json_encode([[
                'teacherid' => (int) $teacher->id,
                'mode' => 'theory',
            ]]),
            'numericvalue' => null,
        ]);
        [, $cm] = get_course_and_cm_from_instance($survey->id, 'satisfactionsurvey');
        $context = context_module::instance($cm->id);

        $contexts = provider::get_contexts_for_userid((int) $teacher->id);
        $this->assertContains($context->id, array_map('intval', $contexts->get_contextids()));

        writer::reset();
        $approved = new approved_contextlist($teacher, 'mod_satisfactionsurvey', [$context->id]);
        provider::export_user_data($approved);
        $exported = writer::with_context($context)->get_data([
            get_string('pluginname', 'mod_satisfactionsurvey'),
            format_string($survey->name),
            get_string('privacy:teachermentions', 'mod_satisfactionsurvey'),
        ]);
        $this->assertNotEmpty($exported);
        $this->assertCount(1, $exported->selections);

        provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists(
            'satisfactionsurvey_answer',
            ['id' => $answerid]
        ));
        $this->assertTrue($DB->record_exists(
            'satisfactionsurvey_response',
            ['id' => $responseid, 'userid' => 0]
        ));
    }

    /**
     * Teacher ids nested in another user's provisional draft are covered too.
     */
    public function test_teacher_selection_in_draft_is_exported_and_redacted(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_user();
        $draftowner = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'anonymous' => 1]);
        $question = $generator->create_question($survey->id, [
            'qtype' => 'teacher',
            'name' => 'Draft lecturer',
        ]);
        $teachervalue = json_encode([[
            'teacherid' => (int) $teacher->id,
            'mode' => 'practice',
        ]]);
        $draftid = $DB->insert_record('satisfactionsurvey_draft', (object) [
            'surveyid' => $survey->id,
            'userid' => $draftowner->id,
            'data' => json_encode(['q' . $question->id => $teachervalue]),
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        [, $cm] = get_course_and_cm_from_instance($survey->id, 'satisfactionsurvey');
        $context = context_module::instance($cm->id);

        $contexts = provider::get_contexts_for_userid((int) $teacher->id);
        $this->assertContains($context->id, array_map('intval', $contexts->get_contextids()));

        writer::reset();
        $approved = new approved_contextlist($teacher, 'mod_satisfactionsurvey', [$context->id]);
        provider::export_user_data($approved);
        $exported = writer::with_context($context)->get_data([
            get_string('pluginname', 'mod_satisfactionsurvey'),
            format_string($survey->name),
            get_string('privacy:teachermentions', 'mod_satisfactionsurvey'),
        ]);
        $this->assertNotEmpty($exported);
        $this->assertEquals(get_string(
            'privacy:teachersource:draft',
            'mod_satisfactionsurvey'
        ), $exported->selections[0]->source);

        provider::delete_data_for_user($approved);
        $draftdata = json_decode((string) $DB->get_field(
            'satisfactionsurvey_draft',
            'data',
            ['id' => $draftid]
        ), true);
        $this->assertArrayNotHasKey('q' . $question->id, $draftdata);
        $this->assertTrue($DB->record_exists(
            'satisfactionsurvey_draft',
            ['id' => $draftid, 'userid' => $draftowner->id]
        ));
    }

    /**
     * The legacy popup-check preference is advertised and erased on upgrade.
     */
    public function test_legacy_pending_check_preference_erasure(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        set_user_preference('mod_satisfactionsurvey_pending_lastcheck', time(), $user->id);
        $context = context_user::instance($user->id);

        $contexts = provider::get_contexts_for_userid((int) $user->id);
        $this->assertContains($context->id, array_map('intval', $contexts->get_contextids()));

        provider::delete_data_for_all_users_in_context($context);
        $this->assertFalse(get_user_preferences(
            'mod_satisfactionsurvey_pending_lastcheck',
            false,
            $user->id
        ));
    }

    /**
     * get_metadata() registers every table storing personal data.
     */
    public function test_get_metadata_registers_tables(): void {
        $collection = new \core_privacy\local\metadata\collection('mod_satisfactionsurvey');
        $collection = provider::get_metadata($collection);

        $tables = array_map(static fn($item) => $item->get_name(), $collection->get_collection());
        foreach (
            ['satisfactionsurvey', 'satisfactionsurvey_response', 'satisfactionsurvey_answer',
                'satisfactionsurvey_completed', 'satisfactionsurvey_draft',
                'satisfactionsurvey_dismissal',
                'satisfactionsurvey_ratelimit', 'satisfactionsurvey_audit',
                'core_files', 'mod_satisfactionsurvey_pending_lastcheck'] as $expected
        ) {
            $this->assertContains($expected, $tables);
        }
    }
}
