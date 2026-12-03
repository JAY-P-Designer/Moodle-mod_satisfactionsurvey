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
use cm_info;
use mod_satisfactionsurvey\completion\custom_completion;

/**
 * Tests for the custom_completion rule (completionsubmit).
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\completion\custom_completion
 */
final class custom_completion_test extends advanced_testcase {
    /**
     * get_defined_custom_rules() exposes exactly the completionsubmit rule.
     */
    public function test_get_defined_custom_rules(): void {
        $this->assertEquals(
            ['completionsubmit'],
            custom_completion::get_defined_custom_rules()
        );
    }

    /**
     * get_state() reports COMPLETION_INCOMPLETE before a response and
     * COMPLETION_COMPLETE after one.
     */
    public function test_get_state_reflects_completion(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance([
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionsubmit' => 1,
        ]);
        $generator->create_likert_question($cmrecord->id);

        $modinfo = get_fast_modinfo($course, (int) $user->id);
        $cm = $modinfo->get_cm(get_coursemodule_from_instance(
            'satisfactionsurvey',
            $cmrecord->id
        )->id);

        $completion = new custom_completion($cm, (int) $user->id);
        $this->assertEquals(
            COMPLETION_INCOMPLETE,
            $completion->get_state('completionsubmit')
        );

        $generator->create_response($cmrecord->id, (int) $user->id);

        $completion = new custom_completion($cm, (int) $user->id);
        $this->assertEquals(
            COMPLETION_COMPLETE,
            $completion->get_state('completionsubmit')
        );
    }
}
