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

use cm_info;
use mod_satisfactionsurvey\entity\survey;
use context_module;
use context_system;
use moodle_url;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Reports page renderable: indicator list + chart card grid + export toolbar.
 *
 * Chart data itself is fetched by AMD via the get_report_data web service;
 * this renderable lays out the containers.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reports_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     * @param cm_info $cm The course module.
     * @param array[] $indicators Each: label, value.
     * @param array[] $charts Each: canvasid, title, charttype.
     * @param bool $canexport User can export.
     * @param array[] $ranking Question ranking rows: position, name, mean, count.
     * @param int $responsecount Number of submitted responses.
     * @param string $view Active report view.
     * @param array $questions Ordered survey questions.
     * @param array $responses Formatted response rows for the current page.
     * @param int $responseoffset Zero-based offset of the current response page.
     * @param string $pagination Rendered Moodle pagination.
     * @param string $dashboardreturnurl Dashboard URL only when this page was opened from it.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
        /** @var cm_info The course module. */
        private readonly cm_info $cm,
        /** @var array[] Indicators. */
        private readonly array $indicators,
        /** @var array[] Chart definitions. */
        private readonly array $charts,
        /** @var bool Export capability. */
        private readonly bool $canexport,
        /** @var array[] Question ranking rows: position, name, mean, count. */
        private readonly array $ranking = [],
        /** @var int Responsecount. */
        private readonly int $responsecount = 0,
        /** @var string View. */
        private readonly string $view = 'summary',
        /** @var array Questions. */
        private readonly array $questions = [],
        /** @var array Responses. */
        private readonly array $responses = [],
        /** @var int Responseoffset. */
        private readonly int $responseoffset = 0,
        /** @var string Pagination. */
        private readonly string $pagination = '',
        /** @var string Dashboardreturnurl. */
        private readonly string $dashboardreturnurl = '',
    ) {
    }

    /**
     * Export for the reports_page template.
     *
     * @param renderer_base $output The renderer.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output): stdClass {
        $exportbase = new moodle_url(
            '/mod/satisfactionsurvey/export.php',
            ['id' => $this->cm->id, 'sesskey' => sesskey()]
        );
        $reportparams = ['id' => $this->cm->id];
        if ($this->dashboardreturnurl !== '') {
            $reportparams['returnurl'] = $this->dashboardreturnurl;
        }
        $reportbase = new moodle_url('/mod/satisfactionsurvey/reports.php', $reportparams);
        $candashboard = $this->dashboardreturnurl !== ''
            && has_capability('mod/satisfactionsurvey:viewdashboard', context_system::instance());

        // Add stable presentation metadata to the six dashboard indicators.
        // Statistics deliberately remain independent of the visual treatment.
        $indicatorstyles = [
            ['icon' => 'fa-users', 'tone' => 'primary', 'istext' => false],
            ['icon' => 'fa-comments', 'tone' => 'info', 'istext' => false],
            ['icon' => 'fa-chart-line', 'tone' => 'purple', 'istext' => false],
            ['icon' => 'fa-wave-square', 'tone' => 'warning', 'istext' => false],
            ['icon' => 'fa-arrow-trend-up', 'tone' => 'success', 'istext' => true],
            ['icon' => 'fa-arrow-trend-down', 'tone' => 'danger', 'istext' => true],
        ];
        $indicators = [];
        foreach (array_values($this->indicators) as $index => $indicator) {
            $indicator = (array) $indicator;
            $style = $indicatorstyles[$index] ?? [
                'icon' => 'fa-chart-simple',
                'tone' => 'primary',
                'istext' => false,
            ];
            $value = trim((string) ($indicator['value'] ?? ''));
            $indicators[] = [
                'label' => (string) ($indicator['label'] ?? ''),
                'description' => (string) ($indicator['description'] ?? ''),
                'value' => $value !== '' ? $value
                    : get_string('notavailable_short', 'mod_satisfactionsurvey'),
                'icon' => $style['icon'],
                'tone' => $style['tone'],
                'istext' => $style['istext'],
                'empty' => $value === '',
            ];
        }

        $data = (object) [
            'surveyname' => format_string($this->survey->name),
            'responsecount' => $this->responsecount,
            'hasresponses' => $this->responsecount > 0,
            'questioncount' => count($this->questions),
            'indicators' => $indicators,
            'hasindicators' => count($indicators) > 0,
            'charts' => array_values($this->charts),
            'haschart' => count($this->charts) > 0,
            'ranking' => array_values($this->ranking),
            'hasranking' => count($this->ranking) > 0,
            'hasanalysis' => count($this->charts) > 0 || count($this->ranking) > 0,
            'canexport' => $this->canexport,
            'candashboard' => $candashboard,
            'hasreportactions' => $this->canexport || $candashboard,
            'dashboardurl' => $candashboard ? $this->dashboardreturnurl : '',
            'exportexcel' => (new moodle_url($exportbase, ['format' => 'excel']))->out(false),
            'exportcsv' => (new moodle_url($exportbase, ['format' => 'csv']))->out(false),
            'exportpdf' => (new moodle_url($exportbase, ['format' => 'pdf']))->out(false),
            'exportprint' => (new moodle_url($exportbase, ['format' => 'print']))->out(false),
            'issummary' => $this->view === 'summary',
            'isquestions' => $this->view === 'questions',
            'isresponses' => $this->view === 'responses',
            'summaryurl' => (new moodle_url($reportbase, ['view' => 'summary']))->out(false),
            'questionsurl' => (new moodle_url($reportbase, ['view' => 'questions']))->out(false),
            'responsesurl' => (new moodle_url($reportbase, ['view' => 'responses']))->out(false),
            'pagination' => $this->pagination,
        ];

        $context = context_module::instance($this->cm->id);
        $data->questions = [];
        foreach (array_values($this->questions) as $index => $question) {
            $description = trim((string) $question->description);
            $options = [];
            foreach ($question->options as $option) {
                $options[] = ['label' => format_string($option->label)];
            }
            $data->questions[] = [
                'number' => $index + 1,
                'name' => format_string($question->name),
                'typename' => get_string(
                    'qtype_' . $question->qtype,
                    'mod_satisfactionsurvey'
                ),
                'sectionname' => $question->sectionname
                    ? format_string($question->sectionname) : null,
                'required' => (bool) $question->required,
                'description' => $description !== ''
                    ? format_text(
                        $description,
                        $question->descriptionformat,
                        ['context' => $context]
                    ) : null,
                'options' => $options,
                'hasoptions' => count($options) > 0,
            ];
        }
        $data->hasquestions = count($data->questions) > 0;

        $data->responses = [];
        foreach (array_values($this->responses) as $rowindex => $row) {
            $number = $this->responseoffset + $rowindex + 1;
            $answers = [];
            $answered = 0;
            foreach (array_values($this->questions) as $questionindex => $question) {
                $value = (string) ($row[$question->id] ?? '');
                $isempty = $value === '';
                if (!$isempty) {
                    $answered++;
                }
                $answers[] = [
                    'number' => $questionindex + 1,
                    'question' => format_string($question->name),
                    'sectionname' => $question->sectionname
                        ? format_string($question->sectionname) : null,
                    'answer' => $isempty
                        ? get_string('report_noanswer', 'mod_satisfactionsurvey') : $value,
                    'isempty' => $isempty,
                ];
            }
            $data->responses[] = [
                'number' => $number,
                'respondent' => $this->survey->anonymous
                    ? get_string(
                        'report_anonymous_response',
                        'mod_satisfactionsurvey',
                        $number
                    )
                    : (string) $row['respondent'],
                'submitted' => (string) $row['submitted'],
                'anonymous' => (bool) $this->survey->anonymous,
                'identified' => !(bool) $this->survey->anonymous,
                'answeredsummary' => get_string(
                    'report_answered_count',
                    'mod_satisfactionsurvey',
                    (object) [
                        'answered' => $answered,
                        'total' => count($this->questions),
                    ]
                ),
                'answers' => $answers,
                'first' => $rowindex === 0,
            ];
        }
        $data->hasbrowserresponses = count($data->responses) > 0;
        $data->anonymous = (bool) $this->survey->anonymous;
        return $data;
    }
}
