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
use context_module;
use mod_satisfactionsurvey\repository\survey_repository;

/**
 * Tests for origin-aware navigation on activity pages.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\output\question_builder_page
 * @covers     \mod_satisfactionsurvey\output\reports_page
 * @covers     \mod_satisfactionsurvey\output\view_page
 */
final class navigation_origin_test extends advanced_testcase {
    /**
     * Create one activity and return its entity and cm_info.
     */
    private function fixture(): array {
        global $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $record = $generator->create_instance(['course' => $course->id]);
        $module = get_coursemodule_from_instance(
            'satisfactionsurvey',
            $record->id,
            $record->course
        );
        $cm = get_fast_modinfo($record->course)->get_cm($module->id);
        $PAGE->set_context(context_module::instance($cm->id));
        $survey = (new survey_repository())->get_by_id((int) $record->id);
        return [$survey, $cm];
    }

    /**
     * The question editor returns to the activity unless it came from the dashboard.
     */
    public function test_question_builder_uses_contextual_back_destination(): void {
        global $PAGE;
        [$survey, $cm] = $this->fixture();
        $renderer = $PAGE->get_renderer('core');
        $returnurl = 'https://example.test/mod/satisfactionsurvey/dashboard.php?tab=inqueritos';

        $direct = (new question_builder_page($survey, $cm, []))
            ->export_for_template($renderer);
        $contextual = (new question_builder_page($survey, $cm, [], $returnurl))
            ->export_for_template($renderer);

        $this->assertStringContainsString('/mod/satisfactionsurvey/view.php', $direct->backurl);
        $this->assertSame($returnurl, $contextual->backurl);
    }

    /**
     * Reports expose dashboard navigation only when given a validated origin.
     */
    public function test_reports_hide_dashboard_link_on_direct_access(): void {
        global $PAGE;
        [$survey, $cm] = $this->fixture();
        $renderer = $PAGE->get_renderer('core');
        $returnurl = 'https://example.test/mod/satisfactionsurvey/dashboard.php?tab=inqueritos';

        $direct = (new reports_page($survey, $cm, [], [], false))
            ->export_for_template($renderer);
        $contextual = (new reports_page(
            $survey,
            $cm,
            [],
            [],
            false,
            [],
            0,
            'summary',
            [],
            [],
            0,
            '',
            $returnurl
        ))->export_for_template($renderer);

        $this->assertFalse($direct->candashboard);
        $this->assertTrue($contextual->candashboard);
        $this->assertSame($returnurl, $contextual->dashboardurl);
        $this->assertStringContainsString('returnurl=', $contextual->questionsurl);
    }

    /**
     * The activity view carries the dashboard origin into manager actions.
     */
    public function test_view_preserves_dashboard_origin_for_manager_actions(): void {
        global $PAGE;
        [$survey, $cm] = $this->fixture();
        $renderer = $PAGE->get_renderer('core');
        $returnurl = 'https://example.test/mod/satisfactionsurvey/dashboard.php?tab=inqueritos';

        $direct = (new view_page($survey, $cm, true, false, false, 0))
            ->export_for_template($renderer);
        $contextual = (new view_page(
            $survey,
            $cm,
            true,
            false,
            false,
            0,
            false,
            true,
            $returnurl
        ))->export_for_template($renderer);

        $this->assertFalse($direct->showdashboardreturn);
        $this->assertTrue($contextual->showdashboardreturn);
        $this->assertSame($returnurl, $contextual->dashboardurl);
        $this->assertStringContainsString('returnurl=', $contextual->editurl);
        $this->assertStringContainsString('returnurl=', $contextual->reportsurl);
    }
}
