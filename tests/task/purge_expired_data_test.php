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

namespace mod_satisfactionsurvey\task;

use advanced_testcase;
use context_module;

/**
 * Tests for expired personal-data housekeeping.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\task\purge_expired_data
 */
final class purge_expired_data_test extends advanced_testcase {
    /**
     * Interrupted exports lose stale chart snapshots but retain fresh ones.
     */
    public function test_execute_purges_only_stale_chart_snapshots(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $olduser = $this->getDataGenerator()->create_user();
        $freshuser = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);
        [, $cm] = get_course_and_cm_from_instance($survey->id, 'satisfactionsurvey');
        $context = context_module::instance($cm->id);
        $fs = get_file_storage();

        $oldfile = $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_satisfactionsurvey',
            'filearea' => 'chartimages',
            'itemid' => $olduser->id,
            'filepath' => '/',
            'filename' => 'old.png',
        ], 'old chart');
        $freshfile = $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_satisfactionsurvey',
            'filearea' => 'chartimages',
            'itemid' => $freshuser->id,
            'filepath' => '/',
            'filename' => 'fresh.png',
        ], 'fresh chart');
        $DB->set_field(
            'files',
            'timecreated',
            time() - (2 * DAYSECS),
            ['id' => $oldfile->get_id()]
        );

        $this->expectOutputRegex('/housekeeping done/');
        (new purge_expired_data())->execute();

        $this->assertFalse($fs->file_exists_by_hash($oldfile->get_pathnamehash()));
        $this->assertTrue($fs->file_exists_by_hash($freshfile->get_pathnamehash()));
    }
}
