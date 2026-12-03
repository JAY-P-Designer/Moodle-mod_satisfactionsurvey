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
use context_system;

/**
 * Tests for the lazy dashboard tab context.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\output\dashboard_page
 */
final class dashboard_page_test extends advanced_testcase {
    /**
     * Only the requested dashboard panel is marked for rendering.
     */
    public function test_only_active_tab_is_exported(): void {
        global $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_context(context_system::instance());
        $renderer = $PAGE->get_renderer('core');

        $data = (new dashboard_page(
            kpis: [],
            filterhtml: '',
            activetab: 'inqueritos'
        ))->export_for_template($renderer);

        $this->assertFalse($data->showpainel);
        $this->assertTrue($data->showinqueritos);
        $this->assertFalse($data->showauditoria);
    }

    /**
     * Read-only exporters receive selection controls without management access.
     */
    public function test_export_capability_enables_bulk_selection_for_readonly_user(): void {
        global $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_context(context_system::instance());
        $renderer = $PAGE->get_renderer('core');

        $data = (new dashboard_page(
            kpis: [],
            filterhtml: '',
            surveyrows: [
                ['surveyid' => 10, 'canexport' => true],
                ['surveyid' => 20, 'canexport' => false],
            ],
            canmanage: false,
            activetab: 'inqueritos'
        ))->export_for_template($renderer);

        $this->assertTrue($data->canexportselection);
        $this->assertTrue($data->canbulkactions);
        $this->assertTrue($data->readonlymode);
    }

    /**
     * Preview column is exported only when at least one visible survey permits it.
     */
    public function test_preview_capability_controls_preview_column(): void {
        global $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_context(context_system::instance());
        $renderer = $PAGE->get_renderer('core');

        $withoutpreview = (new dashboard_page(
            kpis: [],
            filterhtml: '',
            surveyrows: [
                ['surveyid' => 10, 'canpreview' => false],
            ],
            activetab: 'inqueritos'
        ))->export_for_template($renderer);
        $this->assertFalse($withoutpreview->showpreviewcolumn);

        $withpreview = (new dashboard_page(
            kpis: [],
            filterhtml: '',
            surveyrows: [
                ['surveyid' => 10, 'canpreview' => false],
                ['surveyid' => 20, 'canpreview' => true],
            ],
            activetab: 'inqueritos'
        ))->export_for_template($renderer);
        $this->assertTrue($withpreview->showpreviewcolumn);
    }

    /**
     * Granular actions expose only their own dashboard controls.
     */
    public function test_granular_action_permissions_are_exported_independently(): void {
        global $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_context(context_system::instance());
        $renderer = $PAGE->get_renderer('core');

        $data = (new dashboard_page(
            kpis: [],
            filterhtml: '',
            surveyrows: [['surveyid' => 10, 'canexport' => false]],
            canmanage: true,
            activetab: 'inqueritos',
            actionpermissions: [
                'candelete' => true,
                'cancreate' => false,
                'cansendreminders' => false,
            ]
        ))->export_for_template($renderer);

        $this->assertTrue($data->canbulkactions);
        $this->assertTrue($data->candelete);
        $this->assertFalse($data->cancreate);
        $this->assertFalse($data->cansendreminders);
    }
}
