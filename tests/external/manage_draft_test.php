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
use mod_satisfactionsurvey\entity\survey;

/**
 * Tests for institutional server drafts.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\external\manage_draft
 */
final class manage_draft_test extends advanced_testcase {
    /**
     * A hidden Site home module no longer accepts response drafts.
     */
    public function test_hidden_sitewide_survey_rejects_drafts(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance([
            'course' => SITEID,
            'draftmode' => survey::DRAFT_SERVER,
        ]);
        $question = $generator->create_question($instance->id, ['required' => 0]);
        [, $cm] = get_course_and_cm_from_instance($instance->id, 'satisfactionsurvey');

        $DB->set_field('course_modules', 'visible', 0, ['id' => $cm->id]);
        rebuild_course_cache((int) SITEID, true);

        $payload = json_encode(['q' . $question->id => 'Draft answer'], JSON_THROW_ON_ERROR);
        // Hidden surveys no longer accept responses or drafts.
        $this->expectException(\moodle_exception::class);
        manage_draft::execute((int) $cm->id, 'save', $payload);
    }
}
