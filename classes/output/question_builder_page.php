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
use mod_satisfactionsurvey\entity\question;
use mod_satisfactionsurvey\entity\survey;
use mod_satisfactionsurvey\local\question_type_registry;
use mod_satisfactionsurvey\local\likert_matrix;
use moodle_url;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Question builder page renderable: type palette + sortable question list.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_builder_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     * @param cm_info $cm The course module.
     * @param question[] $questions Ordered questions.
     * @param string $dashboardreturnurl Dashboard URL only when opened from it.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
        /** @var cm_info The course module. */
        private readonly cm_info $cm,
        /** @var question[] Ordered questions. */
        private readonly array $questions,
        /** @var string Contextual dashboard return URL. */
        private readonly string $dashboardreturnurl = '',
    ) {
    }

    /** @var array<string,string> FontAwesome icon per question type,
     *  reused by both the palette (adding a new question) and the
     *  question list (showing the type of an existing one), so the same
     *  visual language identifies a type everywhere in the builder. */
    private const TYPE_ICONS = [
        'scale5'       => 'fa-ranking-star',
        'scale10'      => 'fa-ranking-star',
        'likert'       => 'fa-bars',
        'yesno'        => 'fa-toggle-on',
        'singlechoice' => 'fa-circle-dot',
        'multichoice'  => 'fa-square-check',
        'dropdown'     => 'fa-caret-down',
        'stars'        => 'fa-star',
        'shorttext'    => 'fa-i-cursor',
        'longtext'     => 'fa-align-left',
        'comment'      => 'fa-comment',
        'numeric'      => 'fa-hashtag',
        'teacher'      => 'fa-chalkboard-user',
    ];

    /**
     * Export for the question_builder_page template.
     *
     * @param renderer_base $output The renderer.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output): stdClass {
        $data = new stdClass();
        $data->surveyname = format_string($this->survey->name);
        $data->surveyid = $this->survey->id;
        $data->cmid = $this->cm->id;
        $data->backurl = $this->dashboardreturnurl !== ''
            ? $this->dashboardreturnurl
            : (new moodle_url(
                '/mod/satisfactionsurvey/view.php',
                ['id' => $this->cm->id]
            ))->out(false);
        $data->exportjsonurl = (new moodle_url(
            '/mod/satisfactionsurvey/edit.php',
            ['id' => $this->cm->id, 'action' => 'export',
            'format' => 'json',
            'sesskey' => sesskey()]
        ))->out(false);
        $data->exportcsvurl = (new moodle_url(
            '/mod/satisfactionsurvey/edit.php',
            ['id' => $this->cm->id, 'action' => 'export',
            'format' => 'csv',
            'sesskey' => sesskey()]
        ))->out(false);

        $data->palette = [];
        foreach (question_type_registry::get_palette() as $type => $name) {
            $data->palette[] = [
                'qtype' => $type,
                'name' => $name,
                'help' => $type === 'likert'
                    ? get_string('likertmatrix_palette_help', 'mod_satisfactionsurvey') : null,
                'icon' => self::TYPE_ICONS[$type] ?? 'fa-question',
            ];
        }

        $data->questions = [];
        $index = 0;
        foreach (likert_matrix::groups($this->questions) as $group) {
            $question = $group[0];
            $ismatrix = likert_matrix::is_matrix($group);
            $data->questions[] = [
                'id' => $question->id,
                'index' => ++$index,
                'name' => $ismatrix
                    ? format_string($question->sectionname ?: get_string('qtype_likert', 'mod_satisfactionsurvey'))
                    : format_string($question->name),
                'ismatrix' => $ismatrix,
                'questionids' => implode(',', array_map(static fn($row) => $row->id, $group)),
                'statements' => $ismatrix ? array_map(static fn($row) => [
                    'name' => format_string($row->name),
                ], $group) : [],
                'statementcount' => count($group),
                'scalelabels' => $ismatrix ? array_map(static fn($option) => [
                    'label' => format_string($option->label),
                ], $question->options) : [],
                'typename' => get_string(
                    'qtype_' . $question->qtype,
                    'mod_satisfactionsurvey'
                ),
                'typeicon' => self::TYPE_ICONS[$question->qtype] ?? 'fa-question',
                'sectionname' => !$ismatrix && $question->sectionname
                    ? format_string($question->sectionname) : null,
                'required' => count(array_filter($group, static fn($row) => !$row->required)) === 0,
                'optioncount' => count($question->options),
                'hasoptions' => count($question->options) > 0,
            ];
        }
        $data->hasquestions = count($this->questions) > 0;
        $data->questioncount = count($data->questions);
        return $data;
    }
}
