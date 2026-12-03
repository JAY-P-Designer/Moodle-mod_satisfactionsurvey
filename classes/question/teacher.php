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

namespace mod_satisfactionsurvey\question;

use mod_satisfactionsurvey\entity\question;
use mod_satisfactionsurvey\output\support_contacts;
use mod_satisfactionsurvey\service\course_teacher_service;
use context_module;
use MoodleQuickForm;

/**
 * Dynamic selector for the course teachers eligible for one respondent.
 *
 * Options are resolved from active course enrolments on every request. A
 * sole eligible teacher is selected automatically without asking for a
 * teaching modality. With several teachers, the respondent can select one or
 * more and identify each modality. Answers remain a JSON list of
 * teacherid/mode pairs; no option rows or schema changes are required.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teacher extends abstract_question_type {
    /** @var int Maximum teachers selectable in one answer. */
    public const MAX_TEACHERS = 3;

    /** @var string Theory modality. */
    public const MODE_THEORY = 'theory';

    /** @var string Practical classes modality. */
    public const MODE_PRACTICE = 'practice';

    /** @var string Teacher delivers both modalities. */
    public const MODE_BOTH = 'both';

    /** @var string Modality deliberately omitted for an automatic sole teacher. */
    public const MODE_UNSPECIFIED = 'unspecified';

    /** @var string[] Modalities a respondent can explicitly choose. */
    private const SELECTABLE_MODES = [self::MODE_THEORY, self::MODE_PRACTICE, self::MODE_BOTH];

    /** @var string[] Valid stored modality identifiers. */
    private const STORED_MODES = [
        self::MODE_THEORY,
        self::MODE_PRACTICE,
        self::MODE_BOTH,
        self::MODE_UNSPECIFIED,
    ];

    /**
     * Get name.
     *
     * @return string Type identifier.
     */
    public function get_name(): string {
        return 'teacher';
    }

    /**
     * Dynamic enrolments replace stored editable option rows.
     */
    public function supports_options(): bool {
        return false;
    }

    /**
     * Display a compact progressive teacher picker.
     *
     * A single registered hidden value carries the JSON answer. One eligible
     * teacher is rendered as an automatic read-only choice. With multiple
     * teachers, the picker starts with one row and reveals an explicit
     * "add another teacher" action.
     *
     * @param MoodleQuickForm $mform Form.
     * @param question $question Question.
     */
    public function add_form_element(MoodleQuickForm $mform, question $question): void {
        $name = $this->element_name($question);
        $teachermenu = $this->options_menu($question);
        if (!$teachermenu) {
            $mform->addElement('hidden', $name, '');
            $mform->setType($name, PARAM_RAW);
            $notice = \html_writer::div(
                \html_writer::tag('i', '', [
                    'class' => 'fa fa-exclamation-triangle',
                    'aria-hidden' => 'true',
                ])
                . \html_writer::span(get_string('teachernone', 'mod_satisfactionsurvey')),
                'alert alert-warning ss-teacher-unavailable mb-0'
            );
            $mform->addElement(
                'static',
                $name . 'notice',
                format_string($question->name),
                $notice . support_contacts::render()
            );
            return;
        }

        $label = format_string($question->name);
        if ($question->required) {
            $label .= ' ' . \html_writer::tag('abbr', '*', [
                'class' => 'req',
                'title' => get_string('required'),
            ]);
        }

        if (count($teachermenu) === 1) {
            $teacherid = (int) array_key_first($teachermenu);
            $teachername = (string) reset($teachermenu);
            $automaticvalue = json_encode([[
                'teacherid' => $teacherid,
                'mode' => self::MODE_UNSPECIFIED,
            ]], JSON_UNESCAPED_UNICODE);
            $mform->addElement('hidden', $name, $automaticvalue, [
                'class' => 'satisfactionsurvey-teacher-value satisfactionsurvey-teacher-auto-value',
                'data-auto-value' => $automaticvalue,
            ]);
            $mform->setType($name, PARAM_RAW);
            $automatic = \html_writer::div(
                \html_writer::tag(
                    'span',
                    \html_writer::tag('i', '', [
                        'class' => 'fa fa-user',
                        'aria-hidden' => 'true',
                    ]),
                    ['class' => 'ss-teacher-auto-icon']
                )
                . \html_writer::div(
                    \html_writer::tag('strong', format_string($teachername), [
                        'class' => 'ss-teacher-auto-name',
                    ])
                    . \html_writer::div(
                        get_string('teacherautoselected', 'mod_satisfactionsurvey'),
                        'ss-teacher-auto-note'
                    ),
                    'ss-teacher-auto-copy'
                ),
                'ss-teacher-auto'
            );
            $mform->addElement('static', $name . 'widget', $label, $automatic);
            return;
        }

        $mform->addElement('hidden', $name, '', [
            'class' => 'satisfactionsurvey-teacher-value',
        ]);
        $mform->setType($name, PARAM_RAW);

        $rows = '';
        $maxteachers = min(self::MAX_TEACHERS, count($teachermenu));
        for ($index = 0; $index < $maxteachers; $index++) {
            $position = $index + 1;
            $teacherid = 'ss_teacher_' . $question->id . '_' . $index;
            $modeid = 'ss_teacher_mode_' . $question->id . '_' . $index;
            $teacherselect = \html_writer::select(
                $teachermenu,
                'teacherui_' . $question->id . '_teacher_' . $index,
                '',
                ['' => get_string('teacherchoose', 'mod_satisfactionsurvey')],
                [
                    'id' => $teacherid,
                    'class' => 'form-select ss-teacher-person',
                    'data-role' => 'teacher',
                ]
            );
            $modeselect = \html_writer::select(
                $this->modality_menu(),
                'teacherui_' . $question->id . '_mode_' . $index,
                '',
                ['' => get_string('teachermodalitychoose', 'mod_satisfactionsurvey')],
                [
                    'id' => $modeid,
                    'class' => 'form-select ss-teacher-mode',
                    'data-role' => 'mode',
                ]
            );
            $teacherfield = \html_writer::tag(
                'label',
                get_string('teacherposition', 'mod_satisfactionsurvey', $position),
                [
                        'for' => $teacherid,
                        'class' => 'visually-hidden',
                ]
            )
                . $teacherselect;
            $modefield = \html_writer::tag(
                'label',
                get_string('teachermodalityposition', 'mod_satisfactionsurvey', $position),
                [
                        'for' => $modeid,
                        'class' => 'visually-hidden',
                ]
            )
                . $modeselect;
            $remove = $index === 0 ? '' : \html_writer::tag('button', '&times;', [
                'type' => 'button',
                'class' => 'btn ss-teacher-remove',
                'data-action' => 'remove-teacher',
                'title' => get_string('teacherremove', 'mod_satisfactionsurvey'),
                'aria-label' => get_string('teacherremove', 'mod_satisfactionsurvey'),
            ]);
            $rowattributes = [
                'class' => 'ss-teacher-picker-row',
                'data-row' => (string) $index,
            ];
            if ($index > 0) {
                $rowattributes['hidden'] = 'hidden';
            }
            $rows .= \html_writer::div(
                \html_writer::div($teacherfield, 'ss-teacher-picker-field')
                . \html_writer::div($modefield, 'ss-teacher-picker-field ss-teacher-mode-field', [
                    'hidden' => 'hidden',
                ])
                . $remove,
                $rowattributes['class'],
                array_diff_key($rowattributes, ['class' => true])
            );
        }

        $addbutton = \html_writer::tag(
            'button',
            '<span aria-hidden="true">+</span> '
                . get_string('teacheraddanother', 'mod_satisfactionsurvey'),
            [
                'type' => 'button',
                'class' => 'btn btn-link ss-teacher-add',
                'data-action' => 'add-teacher',
                'hidden' => 'hidden',
            ]
        );
        $picker = \html_writer::div($rows . $addbutton, 'ss-teacher-picker', [
            'data-target' => $name,
            'data-required' => $question->required ? '1' : '0',
            'data-max' => (string) $maxteachers,
        ]);
        $mform->addElement('static', $name . 'widget', $label, $picker);
    }

    /**
     * Required, pair completeness, current enrolment, modality, duplicate and
     * maximum-count validation.
     *
     * @param mixed $value Raw value.
     * @param question $question Question.
     * @return string[]
     */
    public function validate(mixed $value, question $question): array {
        $resolvedvalue = $this->resolve_automatic_value($value, $question);
        $entries = self::raw_entries($resolvedvalue);
        if (!$entries) {
            return $question->required
                ? [get_string('err_required', 'mod_satisfactionsurvey')] : [];
        }
        if (count($entries) > self::MAX_TEACHERS) {
            return [get_string('err_teachermax', 'mod_satisfactionsurvey', self::MAX_TEACHERS)];
        }

        $validteachers = $this->options_menu($question);
        $seen = [];
        foreach ($entries as $entry) {
            $teacherid = (int) ($entry['teacherid'] ?? 0);
            $mode = (string) ($entry['mode'] ?? '');
            if ($teacherid <= 0 || $mode === '') {
                return [get_string('err_teacherpair', 'mod_satisfactionsurvey')];
            }
            $validmode = in_array($mode, self::SELECTABLE_MODES, true)
                || (count($validteachers) === 1 && $mode === self::MODE_UNSPECIFIED);
            if (
                !array_key_exists($teacherid, $validteachers)
                    || !$validmode
            ) {
                return [get_string('err_invalidvalue', 'mod_satisfactionsurvey')];
            }
            if (isset($seen[$teacherid])) {
                return [get_string('err_teacherduplicate', 'mod_satisfactionsurvey')];
            }
            $seen[$teacherid] = true;
        }
        return [];
    }

    /**
     * Whether no complete or partial teacher row was supplied.
     *
     * @param mixed $value Value.
     */
    public function is_empty_value(mixed $value): bool {
        return self::raw_entries($value) === [];
    }

    /**
     * Teacher answers are identifiers, never numeric ratings.
     *
     * @param mixed $value Value.
     * @param question $question Question.
     */
    public function numeric_value(mixed $value, question $question): ?float {
        return null;
    }

    /**
     * Store the canonical teacher/modality list as JSON.
     *
     * @param mixed $value Value.
     * @param question $question Question.
     */
    public function normalise(mixed $value, question $question): string {
        return json_encode(self::decode_value(
            $this->resolve_automatic_value($value, $question)
        ), JSON_UNESCAPED_UNICODE);
    }

    /**
     * Replace any client value with the sole eligible teacher when applicable.
     *
     * This server-side resolution makes the automatic selection authoritative:
     * a disabled script, restored old draft or crafted request cannot remove or
     * replace the only teacher available to the respondent.
     *
     * @param mixed $value Submitted value.
     * @param question $question Question.
     * @return mixed Resolved value.
     */
    public function resolve_automatic_value(mixed $value, question $question): mixed {
        $teachers = $this->options_menu($question);
        if (count($teachers) !== 1) {
            return $value;
        }
        return [[
            'teacherid' => (int) array_key_first($teachers),
            'mode' => self::MODE_UNSPECIFIED,
        ]];
    }

    /**
     * Decode a form value, web-service value, stored JSON value, or legacy
     * single teacher id into a canonical list.
     *
     * @param mixed $value Value to decode.
     * @return array<int, array{teacherid: int, mode: string}>
     */
    public static function decode_value(mixed $value): array {
        $decoded = [];
        $seen = [];
        foreach (self::raw_entries($value) as $entry) {
            $teacherid = (int) ($entry['teacherid'] ?? 0);
            $mode = (string) ($entry['mode'] ?? '');
            if (
                $teacherid <= 0 || !in_array($mode, self::STORED_MODES, true)
                    || isset($seen[$teacherid])
            ) {
                continue;
            }
            $decoded[] = ['teacherid' => $teacherid, 'mode' => $mode];
            $seen[$teacherid] = true;
            if (count($decoded) === self::MAX_TEACHERS) {
                break;
            }
        }
        return $decoded;
    }

    /**
     * Human-readable modality label.
     *
     * @param string $mode Mode.
     */
    public static function modality_label(string $mode): string {
        if ($mode === self::MODE_UNSPECIFIED) {
            return '';
        }
        return get_string('teachermode_' . $mode, 'mod_satisfactionsurvey');
    }

    /**
     * Template used by read-only question previews.
     */
    public function get_template(): string {
        return 'mod_satisfactionsurvey/question/teacher';
    }

    /**
     * Dynamic options for form rendering and server-side validation.
     *
     * @param question $question Question.
     * @return array<int, string>
     */
    protected function options_menu(question $question): array {
        global $USER;

        $service = new course_teacher_service();
        $cm = get_coursemodule_from_instance('satisfactionsurvey', $question->surveyid);
        if (!$cm) {
            return [];
        }
        $context = context_module::instance($cm->id);

        // Managers need the complete course list in the builder and preview.
        // Real respondents receive teachers from shared course groups, or
        // ungrouped teachers when they have no course group. The same rules
        // apply during server-side validation.
        if (
            !has_capability('mod/satisfactionsurvey:managequestions', $context)
                && has_capability('mod/satisfactionsurvey:submit', $context)
        ) {
            return $service->get_for_survey_user($question->surveyid, (int) $USER->id);
        }
        return $service->get_for_survey($question->surveyid);
    }

    /**
     * Modality menu.
     *
     * @return array<string, string> Stored mode => display label.
     */
    private function modality_menu(): array {
        $menu = [];
        foreach (self::SELECTABLE_MODES as $mode) {
            $menu[$mode] = self::modality_label($mode);
        }
        return $menu;
    }

    /**
     * Dynamic rows for read-only previews.
     *
     * @param question $question Question.
     * @return array
     */
    protected function export_extra(question $question): array {
        $teacheroptions = [];
        foreach ($this->options_menu($question) as $value => $label) {
            $teacheroptions[] = ['value' => (string) $value, 'label' => $label];
        }
        if (count($teacheroptions) === 1) {
            return [
                'singleteacher' => [
                    'name' => $teacheroptions[0]['label'],
                    'note' => get_string('teacherautoselected', 'mod_satisfactionsurvey'),
                ],
                'teacherrows' => [],
            ];
        }
        $modalityoptions = [];
        foreach ($this->modality_menu() as $value => $label) {
            $modalityoptions[] = ['value' => $value, 'label' => $label];
        }
        $rows = [];
        $maxteachers = min(self::MAX_TEACHERS, count($teacheroptions));
        for ($index = 0; $index < $maxteachers; $index++) {
            $rows[] = [
                'number' => $index + 1,
                'teacherlabel' => get_string(
                    'teacherposition',
                    'mod_satisfactionsurvey',
                    $index + 1
                ),
                'modelabel' => get_string(
                    'teachermodalityposition',
                    'mod_satisfactionsurvey',
                    $index + 1
                ),
                'teacherfield' => $this->element_name($question) . '[teacher' . $index . ']',
                'modefield' => $this->element_name($question) . '[mode' . $index . ']',
                'teacheroptions' => $teacheroptions,
                'modalityoptions' => $modalityoptions,
            ];
        }
        return ['teacherrows' => $rows];
    }

    /**
     * Response distribution by teacher and teaching modality.
     *
     * @param \mod_satisfactionsurvey\entity\answer[] $answers Answers.
     * @return array
     */
    public function aggregate(array $answers): array {
        $counts = [];
        $teacherids = [];
        $responsecount = 0;
        foreach ($answers as $answer) {
            $selections = self::decode_value($answer->value);
            if ($selections) {
                $responsecount++;
            }
            foreach ($selections as $selection) {
                $key = $selection['teacherid'] . '|' . $selection['mode'];
                $counts[$key] = ($counts[$key] ?? 0) + 1;
                $teacherids[$selection['teacherid']] = true;
            }
        }

        $labels = (new course_teacher_service())
            ->get_labels_for_userids(array_keys($teacherids));
        $distribution = [];
        foreach ($counts as $key => $count) {
            [$teacherid, $mode] = explode('|', $key, 2);
            $teacherlabel = $labels[(int) $teacherid]
                ?? get_string('teacherunavailable', 'mod_satisfactionsurvey', $teacherid);
            $modelabel = self::modality_label($mode);
            $label = $modelabel === '' ? $teacherlabel : $teacherlabel . ' (' . $modelabel . ')';
            $distribution[$label] = $count;
        }
        return ['count' => $responsecount, 'distribution' => $distribution];
    }

    /**
     * Convert all accepted wire formats to raw pairs without discarding
     * incomplete rows, so validation can report them accurately.
     *
     * @param mixed $value Raw value.
     * @return array<int, array{teacherid: mixed, mode: mixed}>
     */
    private static function raw_entries(mixed $value): array {
        if ($value === null || $value === '') {
            return [];
        }
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return [];
            }
            if (ctype_digit($trimmed)) {
                return [['teacherid' => $trimmed, 'mode' => self::MODE_BOTH]];
            }
            $json = json_decode($trimmed, true);
            if (!is_array($json)) {
                return [['teacherid' => $trimmed, 'mode' => '']];
            }
            $value = $json;
        }
        if (!is_array($value)) {
            return [['teacherid' => $value, 'mode' => self::MODE_BOTH]];
        }

        if (array_key_exists('teacherid', $value) || array_key_exists('teacher', $value)) {
            return [[
                'teacherid' => $value['teacherid'] ?? $value['teacher'],
                'mode' => $value['mode'] ?? '',
            ]];
        }

        $isformvalue = false;
        foreach (array_keys($value) as $key) {
            if (is_string($key) && preg_match('/^(teacher|mode)[0-2]$/', $key)) {
                $isformvalue = true;
                break;
            }
        }
        if ($isformvalue) {
            $entries = [];
            for ($index = 0; $index < self::MAX_TEACHERS; $index++) {
                $teacherid = $value['teacher' . $index] ?? '';
                $mode = $value['mode' . $index] ?? '';
                if ($teacherid !== '' || $mode !== '') {
                    $entries[] = ['teacherid' => $teacherid, 'mode' => $mode];
                }
            }
            return $entries;
        }

        $entries = [];
        foreach ($value as $key => $entry) {
            if (is_array($entry)) {
                $teacherid = $entry['teacherid'] ?? $entry['teacher'] ?? '';
                $mode = $entry['mode'] ?? '';
            } else {
                $teacherid = $key;
                $mode = $entry;
            }
            if ($teacherid !== '' || $mode !== '') {
                $entries[] = ['teacherid' => $teacherid, 'mode' => $mode];
            }
        }
        return $entries;
    }
}
