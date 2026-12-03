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

use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Administrative dashboard renderable: KPI cards, survey management table
 * (with independently permissioned mutation controls), interactive
 * comparisons and the rendered filter form.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param array[] $kpis Each: icon, label, value, colorclass.
     * @param string $filterhtml Pre-rendered filter form HTML.
     * @param array[] $charts Comparison chart definitions.
     * @param array[] $surveyrows Survey table rows for the management table.
     * @param bool $canmanage Whether the viewer has at least one management action.
     * @param string $bulkcreateurl URL of the bulk-creation page.
     * @param string $bulkactionurl Bulk action-dispatch endpoint URL (manage_actions.php).
     * @param array $coursebreakdown Per-course survey count + average participation.
     * @param array $analyticscharts Analytics section chart definitions (status distribution, top
     *     courses, response timeline).
     * @param string $auditlogurl Global audit log page URL.
     * @param string $permissionsurl Moodle core permissions page URL for this context.
     * @param bool $canviewaudit Whether the viewer is a site administrator allowed to see the
     *     application audit trail. Kept separate from $canmanage because dashboard managers must
     *     never inherit audit access.
     * @param array $attentionitems List of up to 3 surveys most needing the admin's attention
     *     right now (blocking, closing soon, or low participation), each {score, name, coursename,
     *     reason, urgent, viewurl} - see dashboard.php's survey loop for how each entry's
     *     score/reason is computed. Replaces the previous blended "overall satisfaction index",
     *     which made little sense on a dashboard whose whole premise is per-discipline evaluation
     *     rather than one site-wide average.
     * @param string $executivesummary One-line human-readable executive summary of the currently
     *     filtered view, shown above the KPI grid - see dashboard.php for how it is composed.
     * @param ?array $trendchart Featured trend chart definition (the response timeline, promoted
     *     out of the lower analytics grid), or null if there is no response data yet to chart.
     * @param string $notificationsettingsurl URL of the notification_settings.php page.
     * @param string $singlecreateurl URL of the single-course creation page.
     * @param bool $issiteadmin Whether the viewer is a primary site administrator.
     * @param string $activetab Panel rendered for this request.
     * @param bool $canexportoverview Whether at least one filtered survey can be exported.
     * @param string $overviewexcelurl Consolidated Excel URL for the filtered overview.
     * @param array $comparisondata Interactive comparison dimensions/metrics.
     * @param array $selectedsurveydata Selected survey online report shortcuts and summary.
     * @param array $actionpermissions Granular dashboard action permissions.
     */
    public function __construct(
        /** @var array[] KPI cards. */
        private readonly array $kpis,
        /** @var string Pre-rendered filter form HTML. */
        private readonly string $filterhtml,
        /** @var array[] Comparison chart definitions. */
        private readonly array $charts = [],
        /** @var array[] Survey table rows for the management table. */
        private readonly array $surveyrows = [],
        /** @var bool Whether the viewer has at least one management action. */
        private readonly bool $canmanage = false,
        /** @var string URL of the bulk-creation page. */
        private readonly string $bulkcreateurl = '',
        /** @var string Bulk action-dispatch endpoint URL. */
        private readonly string $bulkactionurl = '',
        /** @var array Per-course survey count + average participation. */
        private readonly array $coursebreakdown = [],
        /** @var array Analytics section chart definitions. */
        private readonly array $analyticscharts = [],
        /** @var string Global audit log page URL. */
        private readonly string $auditlogurl = '',
        /** @var string Moodle core permissions page URL for this context. */
        private readonly string $permissionsurl = '',
        /** @var bool Whether the viewer may see the application audit trail. */
        private readonly bool $canviewaudit = false,
        /** @var array Up to three surveys that most need attention. */
        private readonly array $attentionitems = [],
        /** @var string One-line executive summary of the filtered view. */
        private readonly string $executivesummary = '',
        /** @var ?array Featured trend chart definition. */
        private readonly ?array $trendchart = null,
        /** @var string URL of the notification settings page. */
        private readonly string $notificationsettingsurl = '',
        /** @var string URL of the single-course creation page. */
        private readonly string $singlecreateurl = '',
        /** @var bool Whether the viewer is a primary site administrator. */
        private readonly bool $issiteadmin = false,
        /** @var string Panel rendered for this request. */
        private readonly string $activetab = 'painel',
        /** @var bool Whether at least one filtered survey can be exported. */
        private readonly bool $canexportoverview = false,
        /** @var string Consolidated Excel URL for the filtered overview. */
        private readonly string $overviewexcelurl = '',
        /** @var array Interactive comparison dimensions/metrics. */
        private readonly array $comparisondata = [],
        /** @var array Selected survey online report shortcuts and summary. */
        private readonly array $selectedsurveydata = [],
        /** @var array Granular dashboard action permissions. */
        private readonly array $actionpermissions = [],
    ) {
    }

    /**
     * Export for the dashboard_page template.
     *
     * @param renderer_base $output The renderer.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output): stdClass {
        global $CFG;
        $canexportselection = false;
        $showpreviewcolumn = false;
        foreach ($this->surveyrows as $row) {
            if (!empty($row['canexport'])) {
                $canexportselection = true;
            }
            if (!empty($row['canpreview'])) {
                $showpreviewcolumn = true;
            }
        }
        $canbulkmanage = !empty($this->actionpermissions['canmanagedates'])
            || !empty($this->actionpermissions['canmanageavailability'])
            || !empty($this->actionpermissions['canmanageblocking'])
            || !empty($this->actionpermissions['cansendreminders'])
            || !empty($this->actionpermissions['canquickedit'])
            || !empty($this->actionpermissions['candelete']);
        return (object) [
            'kpis' => array_values($this->kpis),
            'filterhtml' => $this->filterhtml,
            'charts' => array_values($this->charts),
            'haschart' => count($this->charts) > 0,
            'surveyrows' => array_values($this->surveyrows),
            'hassurveys' => count($this->surveyrows) > 0,
            'surveycount' => count($this->surveyrows),
            'canmanage' => $this->canmanage,
            'readonlymode' => !$this->canmanage,
            'canexportselection' => $canexportselection,
            'showpreviewcolumn' => $showpreviewcolumn,
            'canbulkactions' => $canbulkmanage || $canexportselection,
            'canbulkmanage' => $canbulkmanage,
            'cancreate' => !empty($this->actionpermissions['cancreate']),
            'canquickedit' => !empty($this->actionpermissions['canquickedit']),
            'canduplicate' => !empty($this->actionpermissions['canduplicate']),
            'cansendreminders' => !empty($this->actionpermissions['cansendreminders']),
            'canmanageavailability' => !empty(
                $this->actionpermissions['canmanageavailability']
            ),
            'canmanageblocking' => !empty(
                $this->actionpermissions['canmanageblocking']
            ),
            'canmanagedates' => !empty($this->actionpermissions['canmanagedates']),
            'candelete' => !empty($this->actionpermissions['candelete']),
            'canmanagenotifications' => !empty(
                $this->actionpermissions['canmanagenotifications']
            ),
            'bulkcreateurl' => $this->bulkcreateurl,
            'singlecreateurl' => $this->singlecreateurl,
            'bulkactionurl' => $this->bulkactionurl,
            'sesskey' => sesskey(),
            'rowsjson' => json_encode(array_values($this->surveyrows), JSON_UNESCAPED_UNICODE | JSON_HEX_APOS),
            'coursebreakdown' => array_values($this->coursebreakdown),
            'hascoursebreakdown' => count($this->coursebreakdown) > 0,
            'analyticscharts' => array_values($this->analyticscharts),
            'hasanalytics' => count($this->analyticscharts) > 0,
            'auditlogurl' => $this->auditlogurl,
            'permissionsurl' => $this->permissionsurl,
            'notificationsettingsurl' => $this->notificationsettingsurl,
            'studentsimulationurl' => (new \moodle_url('/mod/satisfactionsurvey/student_simulation.php'))->out(false),
            'canviewaudit' => $this->canviewaudit,
            'canmanagepermissions' => has_capability('mod/satisfactionsurvey:managepermissions', \context_system::instance()),
            'canconfigure' => has_capability('mod/satisfactionsurvey:configure', \context_system::instance()),
            'navbarenabled' => \mod_satisfactionsurvey\service\navbar_visibility_service::is_enabled(),
            'pluginsettingsurl' => (new \moodle_url(
                '/admin/settings.php',
                ['section' => 'modsettingsatisfactionsurvey']
            ))->out(false),
            'issiteadmin' => $this->issiteadmin,
            'canadminactions' => $this->canmanage || $this->canviewaudit
                || has_capability('mod/satisfactionsurvey:managepermissions', \context_system::instance())
                || has_capability('mod/satisfactionsurvey:configure', \context_system::instance()),
            'showpainel' => $this->activetab === 'painel',
            'showinqueritos' => $this->activetab === 'inqueritos',
            'showauditoria' => $this->activetab === 'auditoria',
            'attentionitems' => array_values($this->attentionitems),
            'hasattentionitems' => count($this->attentionitems) > 0,
            'executivesummary' => $this->executivesummary,
            'trendchart' => $this->trendchart,
            'hastrendchart' => $this->trendchart !== null,
            'canexportoverview' => $this->canexportoverview,
            'overviewexcelurl' => $this->overviewexcelurl,
            'hascomparison' => count($this->comparisondata['dimensions'] ?? []) > 0,
            'comparisondimensions' => array_values(
                $this->comparisondata['dimensions'] ?? []
            ),
            'comparisonmetrics' => array_values($this->comparisondata['metrics'] ?? []),
            'comparisonjson' => json_encode(
                $this->comparisondata,
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS
                | JSON_HEX_AMP | JSON_HEX_QUOT
            ),
            'selectedsurvey' => $this->selectedsurveydata,
            'hasselectedsurvey' => !empty($this->selectedsurveydata),
        ];
    }
}
