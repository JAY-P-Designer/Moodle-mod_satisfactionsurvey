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
use core\task\manager;
use mod_satisfactionsurvey\repository\question_repository;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\task\notify_new_survey;

/**
 * Tests for central-panel survey actions.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\service\survey_bulk_service
 */
final class survey_bulk_service_test extends advanced_testcase {
    /**
     * All three dates move together beyond the old window, without transient conflicts.
     */
    public function test_explicit_bulk_date_window(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $ids = [];
        for ($i = 0; $i < 2; $i++) {
            $instance = $generator->create_instance(['course' => $course->id,
                'opendate' => time() - HOURSECS, 'blockdate' => time() + DAYSECS,
                'closedate' => time() + 2 * DAYSECS]);
            $ids[] = (int) $instance->id;
        }
        $dates = ['opendate' => time() + 3 * DAYSECS,
            'blockdate' => time() + 4 * DAYSECS, 'closedate' => time() + 5 * DAYSECS];
        $service = new survey_bulk_service();
        $this->assertSame(2, $service->set_dates([...$ids, $ids[0]], $dates));
        foreach ($ids as $id) {
            $record = $DB->get_record('satisfactionsurvey', ['id' => $id]);
            foreach ($dates as $field => $timestamp) {
                $this->assertSame($timestamp, (int) $record->$field);
            }
            foreach (['open' => 'opendate', 'close' => 'closedate'] as $type => $field) {
                $this->assertSame($dates[$field], (int) $DB->get_field(
                    'event',
                    'timestart',
                    ['modulename' => 'satisfactionsurvey', 'instance' => $id, 'eventtype' => $type]
                ));
            }
        }
        $this->assertSame(0, $service->set_dates($ids, $dates));
        $this->assertSame(1, $DB->count_records('satisfactionsurvey_audit', ['action' => 'survey_bulk_setdates']));
    }

    /**
     * Clearing the deadline removes its event and keeps the opening date untouched.
     */
    public function test_bulk_clear_deadline_preserves_other_dates(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id,
            'opendate' => time() - HOURSECS, 'blockdate' => time() + DAYSECS,
            'closedate' => time() + 2 * DAYSECS]);
        (new calendar_service())->sync((int) $survey->id);
        $this->assertSame(1, (new survey_bulk_service())->set_dates([(int) $survey->id], ['closedate' => 0]));
        $record = $DB->get_record('satisfactionsurvey', ['id' => $survey->id]);
        $this->assertSame(0, (int) $record->closedate);
        $this->assertSame((int) $survey->opendate, (int) $record->opendate);
        $this->assertSame((int) $survey->blockdate, (int) $record->blockdate);
        $this->assertFalse($DB->record_exists(
            'event',
            ['modulename' => 'satisfactionsurvey', 'instance' => $survey->id, 'eventtype' => 'close']
        ));
        $this->assertTrue($DB->record_exists(
            'event',
            ['modulename' => 'satisfactionsurvey', 'instance' => $survey->id, 'eventtype' => 'open']
        ));
    }

    /**
     * A kept deadline can invalidate a change; all selected activities stay unchanged.
     */
    public function test_bulk_dates_kept_deadline_conflict_is_atomic(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $first = $generator->create_instance(['course' => $course->id,
            'opendate' => time() - HOURSECS, 'closedate' => time() + 3 * DAYSECS]);
        $second = $generator->create_instance(['course' => $course->id,
            'opendate' => time() - HOURSECS, 'closedate' => time() + DAYSECS]);
        try {
            (new survey_bulk_service())->set_dates(
                [(int) $first->id, (int) $second->id],
                ['opendate' => time() + 2 * DAYSECS, 'blockdate' => 0]
            );
            $this->fail('A kept deadline conflict should reject the full batch.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('bulk_dates_conflict', $exception->errorcode);
        }
        foreach ([$first, $second] as $before) {
            $this->assertSame(
                (int) $before->opendate,
                (int) $DB->get_field('satisfactionsurvey', 'opendate', ['id' => $before->id])
            );
        }
    }

    /**
     * Opening dates are applied once, preserving other dates and native calendar entries.
     */
    public function test_explicit_bulk_opening_date(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instances = [];
        for ($i = 0; $i < 2; $i++) {
            $instances[] = $generator->create_instance(['course' => $course->id,
                'opendate' => time() - HOURSECS, 'blockdate' => time() + DAYSECS,
                'closedate' => time() + 2 * DAYSECS]);
        }
        $opening = time() + HOURSECS;
        $ids = array_map(static fn($survey): int => (int) $survey->id, $instances);
        $service = new survey_bulk_service();
        $this->assertSame(2, $service->set_opening_date([...$ids, $ids[0]], $opening));
        foreach ($instances as $before) {
            $after = $DB->get_record('satisfactionsurvey', ['id' => $before->id]);
            $this->assertSame($opening, (int) $after->opendate);
            $this->assertSame((int) $before->blockdate, (int) $after->blockdate);
            $this->assertSame((int) $before->closedate, (int) $after->closedate);
            $this->assertSame($opening, (int) $DB->get_field(
                'event',
                'timestart',
                ['modulename' => 'satisfactionsurvey', 'instance' => $before->id, 'eventtype' => 'open']
            ));
        }
        $this->assertSame(0, $service->set_opening_date($ids, $opening));
        $this->assertSame(1, $DB->count_records('satisfactionsurvey_audit', ['action' => 'survey_bulk_openingdate']));
    }

    /**
     * A conflict in any selected survey leaves every opening date unchanged.
     */
    public function test_bulk_opening_date_conflict_is_atomic(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $first = $generator->create_instance(['course' => $course->id,
            'opendate' => time() - DAYSECS, 'closedate' => time() + 3 * DAYSECS]);
        $second = $generator->create_instance(['course' => $course->id,
            'opendate' => time() - DAYSECS, 'closedate' => time() + HOURSECS]);
        $denied = false;
        try {
            (new survey_bulk_service())->set_opening_date([(int) $first->id, (int) $second->id], time() + DAYSECS);
        } catch (\moodle_exception $exception) {
            $denied = true;
        }
        $this->assertTrue($denied);
        foreach ([$first, $second] as $survey) {
            $this->assertSame(
                (int) $survey->opendate,
                (int) $DB->get_field('satisfactionsurvey', 'opendate', ['id' => $survey->id])
            );
        }
    }

    /**
     * Individual creation can create one institution-wide Site home survey.
     */
    public function test_single_creation_can_target_site_home(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $template = (object) [
            'name' => 'Institutional survey',
            'creationmode' => 'single',
            'sitewide' => 1,
            'blockscope' => 1,
            'intro' => '<p>Institutional quality survey</p>',
        ];
        $result = (new survey_bulk_service())->bulk_create([SITEID], $template);

        $this->assertEmpty($result['errors']);
        $this->assertArrayHasKey(SITEID, $result['created']);
        $survey = (new survey_repository())->get_by_id($result['created'][SITEID]);
        $this->assertTrue($survey->is_sitewide());
        $this->assertSame(1, (int) $survey->blockscope);
        $this->assertNull($survey->teacherid);
        $this->assertTrue($DB->record_exists('satisfactionsurvey_audit', [
            'action' => 'survey_create_single',
            'objectid' => (int) $survey->id,
        ]));
    }

    /**
     * Course batches never include Site home implicitly.
     */
    public function test_course_bulk_creation_excludes_site_home(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $template = (object) [
            'name' => 'Course survey',
            'creationmode' => 'bulk',
            'sitewide' => 0,
            'intro' => '',
        ];
        $result = (new survey_bulk_service())->bulk_create(
            [SITEID, (int) $course->id, (int) $course->id],
            $template
        );

        $this->assertEmpty($result['errors']);
        $this->assertCount(1, $result['created']);
        $this->assertArrayHasKey((int) $course->id, $result['created']);
        $this->assertArrayNotHasKey(SITEID, $result['created']);
    }

    /**
     * Activating an open mandatory survey queues the availability notice.
     */
    public function test_activation_queues_new_survey_notification(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance([
            'course' => $course->id,
            'mandatory' => 1,
        ]);
        // The normal activity creation correctly queues a notice. Reset that
        // initial state, then simulate an administrator-disabled survey so
        // this test isolates the activation path.
        $DB->set_field(
            'satisfactionsurvey',
            'availability',
            0,
            ['id' => $survey->id]
        );
        $DB->delete_records('task_adhoc', ['classname' => '\\' . notify_new_survey::class]);
        $this->assertEmpty(manager::get_adhoc_tasks(notify_new_survey::class));

        $this->assertTrue((new survey_bulk_service())->toggle_availability(
            (int) $survey->id
        ));

        $this->assertCount(1, manager::get_adhoc_tasks(notify_new_survey::class));
    }

    /**
     * Parent, child and grandchild category selection includes every nested
     * course, merges explicit courses and never duplicates overlapping ones.
     */
    public function test_duplicate_to_multiple_courses_and_categories(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $sourcecourse = $this->getDataGenerator()->create_course();
        $explicitcourse = $this->getDataGenerator()->create_course();
        $parent = $this->getDataGenerator()->create_category(['name' => 'Parent']);
        $child = $this->getDataGenerator()->create_category([
            'name' => 'Child', 'parent' => $parent->id,
        ]);
        $grandchild = $this->getDataGenerator()->create_category([
            'name' => 'Grandchild', 'parent' => $child->id,
        ]);
        $parentcourse = $this->getDataGenerator()->create_course(['category' => $parent->id]);
        $childcourse = $this->getDataGenerator()->create_course(['category' => $child->id]);
        $grandchildcourse = $this->getDataGenerator()->create_course([
            'category' => $grandchild->id,
        ]);

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $source = $generator->create_instance(['course' => $sourcecourse->id]);
        $generator->create_likert_question($source->id);

        $created = (new survey_bulk_service())->duplicate_to_targets(
            (int) $source->id,
            [(int) $explicitcourse->id, (int) $childcourse->id],
            [(int) $parent->id, (int) $child->id]
        );

        $this->assertCount(4, $created);
        $repository = new survey_repository();
        foreach ([$explicitcourse, $parentcourse, $childcourse, $grandchildcourse] as $course) {
            $copy = $repository->get_by_id($created[(int) $course->id]);
            $this->assertCount(1, (new question_repository())->get_by_survey($copy->id));
        }
    }

    /**
     * A duplicate can target Site home and becomes institution-wide.
     */
    public function test_duplicate_to_site_home_creates_sitewide_survey(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $sourcecourse = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $source = $generator->create_instance(['course' => $sourcecourse->id]);
        $generator->create_likert_question($source->id);

        $copyid = (new survey_bulk_service())->duplicate_to_course(
            (int) $source->id,
            (int) SITEID
        );
        $copy = (new survey_repository())->get_by_id($copyid);

        $this->assertTrue($copy->is_sitewide());
        $this->assertSame(1, (int) $copy->blockscope);
        $this->assertNull($copy->teacherid);
        $this->assertCount(1, (new question_repository())->get_by_survey($copyid));
    }

    /**
     * A cross-course copy derives destination metadata and teacher, copies
     * embedded intro files, and never brings responses from the source.
     */
    public function test_duplicate_to_course_uses_destination_teacher_and_files(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $sourcecategory = $this->getDataGenerator()->create_category(['name' => 'Source']);
        $targetcategory = $this->getDataGenerator()->create_category(['name' => 'Target']);
        $sourcecourse = $this->getDataGenerator()->create_course([
            'category' => $sourcecategory->id,
        ]);
        $targetcourse = $this->getDataGenerator()->create_course([
            'category' => $targetcategory->id,
            'fullname' => 'Destination course',
        ]);
        $sourceteacher = $this->getDataGenerator()->create_and_enrol(
            $sourcecourse,
            'editingteacher'
        );
        $customroleid = create_role(
            'Survey reviewer',
            'surveyreviewer',
            'Custom course role eligible for teacher evaluation.'
        );
        set_role_contextlevels($customroleid, [CONTEXT_COURSE]);
        assign_capability(
            'mod/satisfactionsurvey:bereviewed',
            CAP_ALLOW,
            $customroleid,
            \context_system::instance()->id,
            true
        );
        $targetteacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user(
            $targetteacher->id,
            $targetcourse->id,
            $customroleid
        );
        $student = $this->getDataGenerator()->create_and_enrol($sourcecourse, 'student');

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $source = $generator->create_instance([
            'course' => $sourcecourse->id,
            'name' => 'Quality & satisfaction',
            'intro' => '<p>@@PLUGINFILE@@/evidence.txt</p>',
            'teacherid' => $sourceteacher->id,
            'anonymous' => 0,
        ]);
        $generator->create_likert_question($source->id);
        $generator->create_response($source->id, (int) $student->id);

        [, $sourcecm] = get_course_and_cm_from_instance(
            $source->id,
            'satisfactionsurvey'
        );
        $sourcecontext = \context_module::instance((int) $sourcecm->id);
        get_file_storage()->create_file_from_string([
            'contextid' => $sourcecontext->id,
            'component' => 'mod_satisfactionsurvey',
            'filearea' => 'intro',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'evidence.txt',
        ], 'embedded evidence');

        $copyid = (new survey_bulk_service())->duplicate_to_course(
            (int) $source->id,
            (int) $targetcourse->id
        );
        $copy = (new survey_repository())->get_by_id($copyid);

        $this->assertSame('Quality & satisfaction', $copy->name);
        $this->assertSame((int) $targetteacher->id, $copy->teacherid);
        $this->assertSame((int) $targetcategory->id, $copy->categoryid);
        $this->assertSame('Destination course', $copy->courseunit);
        $this->assertEquals(0, $DB->count_records('satisfactionsurvey_response', [
            'surveyid' => $copyid,
        ]));

        [, $targetcm] = get_course_and_cm_from_instance($copyid, 'satisfactionsurvey');
        $targetcontext = \context_module::instance((int) $targetcm->id);
        $this->assertTrue(get_file_storage()->file_exists(
            $targetcontext->id,
            'mod_satisfactionsurvey',
            'intro',
            0,
            '/',
            'evidence.txt'
        ));
    }

    /**
     * A manual resend overrides "Answer later" only for students who
     * still have the selected survey pending.
     */
    public function test_manual_reminder_rearms_only_pending_students(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $pendinguser = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $completeduser = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance([
            'course' => $course->id,
            'mandatory' => 1,
        ]);
        $generator->create_likert_question($survey->id);
        $generator->create_response($survey->id, (int) $completeduser->id);

        $pending = new pending_service();
        $pending->invalidate((int) $pendinguser->id);
        $pending->invalidate((int) $completeduser->id);
        $pending->dismiss_popup((int) $pendinguser->id);
        $pending->dismiss_popup((int) $completeduser->id);
        $this->assertFalse($pending->should_show_popup((int) $pendinguser->id));
        $this->assertFalse($pending->should_show_popup((int) $completeduser->id));

        $this->setAdminUser();
        $rearmed = (new survey_bulk_service())->resend_reminder((int) $survey->id);

        $this->assertEquals(1, $rearmed);
        $this->assertTrue($pending->should_show_popup((int) $pendinguser->id));
        $this->assertFalse($pending->should_show_popup((int) $completeduser->id));
    }
}
