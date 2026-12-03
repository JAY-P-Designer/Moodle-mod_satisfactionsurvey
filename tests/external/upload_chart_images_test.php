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
 * Tests for report chart image uploads.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\external\upload_chart_images
 */
final class upload_chart_images_test extends advanced_testcase {
    /**
     * A valid PNG is stored in the current user's private chart area.
     */
    public function test_execute_stores_valid_png(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);
        [, $cm] = get_course_and_cm_from_instance($survey->id, 'satisfactionsurvey');

        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
        $result = upload_chart_images::execute((int) $cm->id, [[
            'canvasid' => 'chart-one',
            'dataurl' => 'data:image/png;base64,' . $png,
        ]]);
        $result = external_api::clean_returnvalue(
            upload_chart_images::execute_returns(),
            $result
        );

        $this->assertSame(1, $result['stored']);
        $context = \context_module::instance($cm->id);
        $this->assertTrue(get_file_storage()->file_exists(
            $context->id,
            'mod_satisfactionsurvey',
            'chartimages',
            (int) $teacher->id,
            '/',
            'chart-one.png'
        ));
    }

    /**
     * A payload that merely starts with PNG bytes must not be stored.
     */
    public function test_execute_rejects_spoofed_png_signature(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);
        [, $cm] = get_course_and_cm_from_instance($survey->id, 'satisfactionsurvey');

        $fake = base64_encode("\x89PNG\r\n\x1a\nnot-a-real-image");
        $result = upload_chart_images::execute((int) $cm->id, [[
            'canvasid' => 'chart-fake',
            'dataurl' => 'data:image/png;base64,' . $fake,
        ]]);
        $result = external_api::clean_returnvalue(
            upload_chart_images::execute_returns(),
            $result
        );

        $this->assertSame(0, $result['stored']);
    }
}
