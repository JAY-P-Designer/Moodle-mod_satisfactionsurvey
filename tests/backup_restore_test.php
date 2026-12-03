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

namespace mod_satisfactionsurvey;

use advanced_testcase;
use backup;
use backup_controller;
use mod_satisfactionsurvey\entity\survey;
use mod_satisfactionsurvey\entity\value\question_type;
use mod_satisfactionsurvey\question\teacher as teacher_question;
use mod_satisfactionsurvey\service\draft_service;
use restore_controller;
use restore_dbops;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Backup and restore smoke tests for mod_satisfactionsurvey.
 *
 * Focuses on the two properties that matter most for this activity: the
 * question/option structure survives a round trip intact, and anonymity is
 * never broken by the process (an anonymous response restores as userid = 0
 * with a freshly generated anonhash, never trusting the backed-up token or
 * attempting a user id remap).
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_satisfactionsurvey_activity_task
 * @covers     \restore_satisfactionsurvey_activity_task
 */
final class backup_restore_test extends advanced_testcase {
    /**
     * Full backup + restore of a survey with an identified response and an
     * anonymous response preserves the question structure, restores the
     * identified response linked to the (remapped) user, and restores the
     * anonymous response with userid = 0 and a brand new anonhash.
     */
    public function test_backup_and_restore_preserves_structure_and_anonymity(): void {
        global $CFG, $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $sourcecategory = $this->getDataGenerator()->create_category([
            'name' => 'Source category',
        ]);
        $targetcategory = $this->getDataGenerator()->create_category([
            'name' => 'Target category',
        ]);
        $course = $this->getDataGenerator()->create_course([
            'category' => $sourcecategory->id,
        ]);
        $identifieduser = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $anonuser = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $draftuser = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');

        // Identified response.
        $identifiedsurvey = $generator->create_instance([
            'course' => $course->id,
            'name' => 'Identified survey',
            'anonymous' => 0,
            'draftmode' => survey::DRAFT_SERVER,
            'teacherid' => $teacher->id,
        ]);
        $question = $generator->create_likert_question($identifiedsurvey->id);
        $teacherquestion = $generator->create_question($identifiedsurvey->id, [
            'qtype' => question_type::TEACHER,
            'name' => 'Select the teacher',
        ]);
        $DB->set_field(
            'satisfactionsurvey_question',
            'sectionname',
            'Teaching quality',
            ['id' => $question->id]
        );
        $generator->create_response($identifiedsurvey->id, (int) $identifieduser->id, [
            $teacherquestion->id => [[
                'teacherid' => (int) $teacher->id,
                'mode' => teacher_question::MODE_BOTH,
            ]],
        ]);
        $identifiedentity = \mod_satisfactionsurvey\entity\survey::from_record(
            $DB->get_record('satisfactionsurvey', ['id' => $identifiedsurvey->id], '*', MUST_EXIST)
        );
        (new draft_service())->save($identifiedentity, (int) $draftuser->id, json_encode([
            'q' . $question->id => '4',
            'q' . $teacherquestion->id => json_encode([[
                'teacherid' => (int) $teacher->id,
                'mode' => teacher_question::MODE_THEORY,
            ]]),
        ]));

        // Standard intro editor files must survive the round trip as well.
        [, $identifiedcm] = get_course_and_cm_from_instance(
            $identifiedsurvey->id,
            'satisfactionsurvey'
        );
        $identifiedcontext = \context_module::instance($identifiedcm->id);
        get_file_storage()->create_file_from_string([
            'contextid' => $identifiedcontext->id,
            'component' => 'mod_satisfactionsurvey',
            'filearea' => 'intro',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'privacy-safe-evidence.txt',
        ], 'backup restore evidence');

        // Anonymous response (the sensitive case).
        $anonsurvey = $generator->create_instance([
            'course' => $course->id, 'name' => 'Anonymous survey', 'anonymous' => 1,
        ]);
        $generator->create_question($anonsurvey->id);
        $generator->create_response($anonsurvey->id, (int) $anonuser->id);
        $originalanonresponse = $DB->get_record(
            'satisfactionsurvey_response',
            ['surveyid' => $anonsurvey->id]
        );

        // Backup the course with user data. Import mode never includes
        // users, so a general backup with kept temp files is used instead.
        $CFG->keeptempdirectoriesonbackup = true;
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            (int) $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        // Restore into a new course.
        $newcourseid = \restore_dbops::create_new_course(
            'Restored course',
            'restored-shortname',
            (int) $targetcategory->id
        );
        $rc = new restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            (int) $USER->id,
            backup::TARGET_NEW_COURSE
        );
        // A general restore copies the source course name by default.
        $rc->get_plan()->get_setting('course_fullname')->set_value('Restored course');
        $rc->get_plan()->get_setting('course_shortname')->set_value('restored-shortname');
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        // Verify the restored structure.
        $restoredsurveys = $DB->get_records(
            'satisfactionsurvey',
            ['course' => $newcourseid],
            'name ASC'
        );
        $this->assertCount(2, $restoredsurveys);

        [$anonrestored] = array_values(array_filter(
            $restoredsurveys,
            static fn($s) => $s->name === 'Anonymous survey'
        ));
        $restoredanonresponse = $DB->get_record(
            'satisfactionsurvey_response',
            ['surveyid' => $anonrestored->id]
        );

        $this->assertNotFalse($restoredanonresponse);
        $this->assertEquals(
            0,
            (int) $restoredanonresponse->userid,
            'An anonymous response must restore with userid = 0.'
        );
        $this->assertNotEmpty($restoredanonresponse->anonhash);
        $this->assertNotEquals(
            $originalanonresponse->anonhash,
            $restoredanonresponse->anonhash,
            'The anonhash must be freshly generated on restore, never trusted from the backup file.'
        );

        [$identifiedrestored] = array_values(array_filter(
            $restoredsurveys,
            static fn($s) => $s->name === 'Identified survey'
        ));
        $restoredquestions = $DB->get_records(
            'satisfactionsurvey_question',
            ['surveyid' => $identifiedrestored->id]
        );
        $this->assertCount(2, $restoredquestions);
        $restoredlikert = array_values(array_filter(
            $restoredquestions,
            static fn($q) => $q->qtype === question_type::LIKERT
        ))[0];
        $restoredteacherquestion = array_values(array_filter(
            $restoredquestions,
            static fn($q) => $q->qtype === question_type::TEACHER
        ))[0];
        $this->assertEquals('Teaching quality', $restoredlikert->sectionname);
        $restoredoptions = $DB->get_records(
            'satisfactionsurvey_option',
            ['questionid' => $restoredlikert->id]
        );
        $this->assertCount(5, $restoredoptions); // Likert has 5 default options.
        $this->assertEquals((int) $targetcategory->id, (int) $identifiedrestored->categoryid);
        $this->assertEquals('Restored course', $identifiedrestored->courseunit);

        // User ids embedded in final teacher answers are remapped too.
        $restoredidentifieduser = $DB->get_record(
            'user',
            ['username' => $identifieduser->username],
            '*',
            MUST_EXIST
        );
        $restoredteacher = $DB->get_record(
            'user',
            ['username' => $teacher->username],
            '*',
            MUST_EXIST
        );
        $restoredresponse = $DB->get_record('satisfactionsurvey_response', [
            'surveyid' => $identifiedrestored->id,
            'userid' => $restoredidentifieduser->id,
        ], '*', MUST_EXIST);
        $restoredteacheranswer = $DB->get_record('satisfactionsurvey_answer', [
            'responseid' => $restoredresponse->id,
            'questionid' => $restoredteacherquestion->id,
        ], '*', MUST_EXIST);
        $teacherselections = teacher_question::decode_value($restoredteacheranswer->value);
        $this->assertSame((int) $restoredteacher->id, $teacherselections[0]['teacherid']);

        // Draft owners, question keys and nested teacher ids survive safely.
        $restoreddraftuser = $DB->get_record(
            'user',
            ['username' => $draftuser->username],
            '*',
            MUST_EXIST
        );
        $restoreddraft = $DB->get_record('satisfactionsurvey_draft', [
            'surveyid' => $identifiedrestored->id,
            'userid' => $restoreddraftuser->id,
        ], '*', MUST_EXIST);
        $draftdata = json_decode($restoreddraft->data, true);
        $this->assertSame('4', $draftdata['q' . $restoredlikert->id]);
        $draftteachers = teacher_question::decode_value(
            $draftdata['q' . $restoredteacherquestion->id]
        );
        $this->assertSame((int) $restoredteacher->id, $draftteachers[0]['teacherid']);
        $this->assertSame(teacher_question::MODE_THEORY, $draftteachers[0]['mode']);

        [, $restoredcm] = get_course_and_cm_from_instance(
            $identifiedrestored->id,
            'satisfactionsurvey'
        );
        $restoredcontext = \context_module::instance($restoredcm->id);
        $this->assertTrue(get_file_storage()->file_exists(
            $restoredcontext->id,
            'mod_satisfactionsurvey',
            'intro',
            0,
            '/',
            'privacy-safe-evidence.txt'
        ));
        $this->assertEquals((int) $USER->id, (int) $identifiedrestored->usermodified);
    }
}
