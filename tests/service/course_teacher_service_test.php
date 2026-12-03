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

/**
 * Tests for resolving selectable course teachers.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\service\course_teacher_service
 */
final class course_teacher_service_test extends advanced_testcase {
    /**
     * Teachers from every internal group are listed while students are not.
     *
     */
    public function test_lists_all_enrolled_teachers_across_groups(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacherone = $this->getDataGenerator()->create_user([
            'firstname' => 'Ana', 'lastname' => 'Docente',
        ]);
        $teachertwo = $this->getDataGenerator()->create_user([
            'firstname' => 'Berta', 'lastname' => 'Docente',
        ]);
        $student = $this->getDataGenerator()->create_user([
            'firstname' => 'Carlos', 'lastname' => 'Estudante',
        ]);

        $teacherroleid = (int) $DB->get_field(
            'role',
            'id',
            ['shortname' => 'editingteacher'],
            MUST_EXIST
        );
        $studentroleid = (int) $DB->get_field(
            'role',
            'id',
            ['shortname' => 'student'],
            MUST_EXIST
        );
        $generator = $this->getDataGenerator();
        $generator->enrol_user($teacherone->id, $course->id, $teacherroleid);
        $generator->enrol_user($teachertwo->id, $course->id, $teacherroleid);
        $generator->enrol_user($student->id, $course->id, $studentroleid);

        $groupone = $generator->create_group(['courseid' => $course->id]);
        $grouptwo = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member([
            'groupid' => $groupone->id,
            'userid' => $teacherone->id,
        ]);
        $generator->create_group_member([
            'groupid' => $grouptwo->id,
            'userid' => $teachertwo->id,
        ]);
        $generator->create_group_member([
            'groupid' => $groupone->id,
            'userid' => $student->id,
        ]);

        course_teacher_service::reset_cache();
        $menu = (new course_teacher_service())->get_for_course((int) $course->id);

        $this->assertArrayHasKey($teacherone->id, $menu);
        $this->assertArrayHasKey($teachertwo->id, $menu);
        $this->assertArrayNotHasKey($student->id, $menu);
        $this->assertCount(2, $menu);
    }

    /**
     * Student menus contain the union of teachers from all shared groups.
     */
    public function test_filters_teachers_by_all_groups_shared_with_student(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacherone = $this->getDataGenerator()->create_user([
            'firstname' => 'Ana', 'lastname' => 'Teoria',
        ]);
        $teachertwo = $this->getDataGenerator()->create_user([
            'firstname' => 'Berta', 'lastname' => 'Praticas',
        ]);
        $teacheroutside = $this->getDataGenerator()->create_user([
            'firstname' => 'Dina', 'lastname' => 'Outra Turma',
        ]);
        $student = $this->getDataGenerator()->create_user([
            'firstname' => 'Carlos', 'lastname' => 'Estudante',
        ]);

        $teacherroleid = (int) $DB->get_field(
            'role',
            'id',
            ['shortname' => 'editingteacher'],
            MUST_EXIST
        );
        $studentroleid = (int) $DB->get_field(
            'role',
            'id',
            ['shortname' => 'student'],
            MUST_EXIST
        );
        $generator = $this->getDataGenerator();
        foreach ([$teacherone, $teachertwo, $teacheroutside] as $teacher) {
            $generator->enrol_user($teacher->id, $course->id, $teacherroleid);
        }
        $generator->enrol_user($student->id, $course->id, $studentroleid);

        $groupone = $generator->create_group(['courseid' => $course->id]);
        $grouptwo = $generator->create_group(['courseid' => $course->id]);
        $groupoutside = $generator->create_group(['courseid' => $course->id]);
        foreach (
            [
            [$groupone->id, $student->id],
            [$grouptwo->id, $student->id],
            [$groupone->id, $teacherone->id],
            // The same teacher may belong to several classes and still appears once.
            [$grouptwo->id, $teacherone->id],
            [$grouptwo->id, $teachertwo->id],
            [$groupoutside->id, $teacheroutside->id],
            ] as [$groupid, $userid]
        ) {
            $generator->create_group_member(['groupid' => $groupid, 'userid' => $userid]);
        }

        course_teacher_service::reset_cache();
        $menu = (new course_teacher_service())->get_for_course_user(
            (int) $course->id,
            (int) $student->id
        );

        $this->assertArrayHasKey($teacherone->id, $menu);
        $this->assertArrayHasKey($teachertwo->id, $menu);
        $this->assertArrayNotHasKey($teacheroutside->id, $menu);
        $this->assertCount(2, $menu);
    }

    /**
     * Without groups, only available teachers enrolled in this course are offered.
     */
    public function test_course_without_groups_lists_available_course_teachers(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $tutor = $generator->create_and_enrol($course, 'teacher');
        $generator->create_and_enrol($othercourse, 'editingteacher');
        $generator->create_and_enrol($course, 'editingteacher', ['suspended' => 1]);
        $generator->create_and_enrol($course, 'editingteacher', null, 'manual', 0, 0, ENROL_USER_SUSPENDED);

        // A group in another course does not change this teacher's eligibility.
        $generator->enrol_user($teacher->id, $othercourse->id, 'editingteacher');
        $group = $generator->create_group(['courseid' => $othercourse->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $teacher->id]);

        course_teacher_service::reset_cache();
        $menu = (new course_teacher_service())->get_for_course_user((int) $course->id, (int) $student->id);
        $this->assertEqualsCanonicalizing([(int) $teacher->id, (int) $tutor->id], array_keys($menu));
    }

    /**
     * An ungrouped student can see ungrouped teachers even when other groups exist.
     */
    public function test_ungrouped_student_lists_only_ungrouped_teachers(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $groupedstudent = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $groupedteacher = $generator->create_and_enrol($course, 'editingteacher');
        $group = $generator->create_group(['courseid' => $course->id]);
        foreach ([$groupedteacher, $groupedstudent] as $member) {
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        }

        course_teacher_service::reset_cache();
        $service = new course_teacher_service();
        $this->assertSame([(int) $teacher->id], array_keys(
            $service->get_for_course_user((int) $course->id, (int) $student->id)
        ));
        $this->assertSame([(int) $groupedteacher->id], array_keys(
            $service->get_for_course_user((int) $course->id, (int) $groupedstudent->id)
        ));
    }

    /**
     * An ungrouped respondent cannot select a teacher assigned to a group.
     */
    public function test_ungrouped_student_has_no_choices_when_all_teachers_are_grouped(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member([
            'groupid' => $group->id,
            'userid' => $teacher->id,
        ]);

        $this->assertTrue($DB->record_exists('groups_members', [
            'groupid' => $group->id,
            'userid' => $teacher->id,
        ]));
        course_teacher_service::reset_cache();
        $menu = (new course_teacher_service())->get_for_course_user(
            (int) $course->id,
            (int) $student->id
        );

        $this->assertSame([], $menu);
    }
}
