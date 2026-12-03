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

namespace mod_satisfactionsurvey\service;

use context_module;
use mod_satisfactionsurvey\entity\survey;
use mod_satisfactionsurvey\export\csv_exporter;
use mod_satisfactionsurvey\export\excel_exporter;
use mod_satisfactionsurvey\export\export_context;
use mod_satisfactionsurvey\export\exporter_interface;
use mod_satisfactionsurvey\export\pdf_exporter;
use mod_satisfactionsurvey\export\print_exporter;
use mod_satisfactionsurvey\local\question_type_registry;
use mod_satisfactionsurvey\question\teacher as teacher_question;
use mod_satisfactionsurvey\repository\question_repository;
use mod_satisfactionsurvey\repository\response_repository;
use moodle_exception;

/**
 * Orchestrates report exports: assembles the shared export_context once and
 * dispatches to the requested format strategy (Strategy pattern).
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export_service {
    /** @var array<string, class-string<exporter_interface>> Format map. */
    private const EXPORTERS = [
        'excel' => excel_exporter::class,
        'csv' => csv_exporter::class,
        'pdf' => pdf_exporter::class,
        'print' => print_exporter::class,
    ];

    /**
     * Build the export context and dispatch to the requested format.
     *
     * Capability, sesskey and rate-limit checks are the caller's
     * responsibility (see export.php); this method assumes they passed.
     *
     * @param survey $survey The survey.
     * @param string $format One of EXPORTERS keys.
     * @param int $requestinguserid User performing the export (for chart images).
     * @throws moodle_exception For an unknown format.
     */
    public function export(survey $survey, string $format, int $requestinguserid): void {
        if (!isset(self::EXPORTERS[$format])) {
            throw new moodle_exception('err_invalidexportformat', 'mod_satisfactionsurvey');
        }

        $context = $this->build_context($survey, $requestinguserid);

        (new audit_service())->log(
            'export_' . $format,
            'survey',
            $survey->id,
            [],
            $requestinguserid
        );
        \mod_satisfactionsurvey\event\report_exported::create([
            'objectid' => $survey->id,
            'context' => $this->module_context($survey),
            'other' => ['format' => $format],
        ])->trigger();

        $exporterclass = self::EXPORTERS[$format];
        (new $exporterclass())->export($context);
    }

    /**
     * Assemble the shared export_context from every source (statistics,
     * responses, chart snapshots, institutional settings).
     *
     * @param survey $survey The survey.
     * @param int $requestinguserid User performing the export.
     * @return export_context
     */
    public function build_context(survey $survey, int $requestinguserid): export_context {
        $course = get_course($survey->course);
        $teachername = null;
        if ($survey->teacherid && ($teacher = \core_user::get_user($survey->teacherid))) {
            $teachername = fullname($teacher);
        }

        $questions = (new question_repository())->get_by_survey($survey->id);
        $statistics = new statistics_service();
        $stats = $statistics->get_survey_statistics($survey);
        $indicators = $statistics->get_indicators($survey);
        $ranking = $statistics->get_question_ranking($survey);
        $tablerows = $this->build_table_rows($survey, $questions);

        return new export_context(
            $survey,
            format_string($course->fullname),
            $survey->courseunit !== null && $survey->courseunit !== ''
                ? format_string($survey->courseunit) : null,
            $teachername,
            $questions,
            $stats,
            $indicators,
            $ranking,
            $tablerows,
            (string) get_config('mod_satisfactionsurvey', 'institutionname'),
            $this->load_chart_images($survey, $requestinguserid)
        );
    }

    /**
     * One row per response, with respondent identity resolved (or the
     * anonymous placeholder) and each answer formatted for display.
     *
     * @param survey $survey The survey.
     * @param \mod_satisfactionsurvey\entity\question[] $questions Ordered questions.
     * @param ?array $responses Responses.
     * @return array[] Each row keyed by export metadata and question id.
     */
    public function build_table_rows(
        survey $survey,
        array $questions,
        ?array $responses = null
    ): array {
        $dateformat = get_string('strftimedatetimeshort', 'langconfig');
        $responses = $responses ?? (new response_repository())->get_by_survey($survey->id);

        // Resolve selected teachers once for the whole export, including
        // teachers who are no longer enrolled but remain in older answers.
        $teacherids = [];
        foreach ($questions as $question) {
            if ($question->qtype !== \mod_satisfactionsurvey\entity\value\question_type::TEACHER) {
                continue;
            }
            foreach ($responses as $response) {
                $answer = $response->answers[$question->id] ?? null;
                if ($answer === null) {
                    continue;
                }
                foreach (teacher_question::decode_value($answer->value) as $selection) {
                    $teacherids[$selection['teacherid']] = true;
                }
            }
        }
        $teacherlabels = (new course_teacher_service())
            ->get_labels_for_userids(array_keys($teacherids));

        $rows = [];
        $responsenumber = 0;
        foreach ($responses as $response) {
            $responsenumber++;
            $teachersummary = $this->build_teacher_summary(
                $questions,
                $response,
                $teacherlabels
            );
            $row = [
                // Never expose the database response id in an export. The
                // sequential label is useful for joining the wide and
                // analysis sheets while preserving anonymity.
                'responsenumber' => $responsenumber,
                'respondent' => !$survey->anonymous && $response->userid > 0
                    ? fullname(\core_user::get_user($response->userid) ?: new \stdClass())
                    : get_string(
                        'report_anonymous_response',
                        'mod_satisfactionsurvey',
                        $responsenumber
                    ),
                'submitted' => userdate($response->timecreated, $dateformat),
                'submittedtimestamp' => (int) $response->timecreated,
                'teacher_names' => $teachersummary['names'],
                'teacher_modes' => $teachersummary['modes'],
                'teacher_details' => $teachersummary['details'],
                'teacher_questions' => $teachersummary['questions'],
                'teacher_selections' => $teachersummary['selections'],
            ];
            foreach ($questions as $question) {
                $answer = $response->answers[$question->id] ?? null;
                $row[$question->id] = $answer !== null
                    ? $this->format_answer_value(
                        $question,
                        $answer->value,
                        $teacherlabels
                    ) : '';
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Resolve the teacher question selected by the respondent into separate
     * filterable fields. A response may select up to three teachers and may
     * use more than one teacher question, so labels are de-duplicated while
     * preserving their original order.
     *
     * @param array $questions Ordered survey questions.
     * @param \mod_satisfactionsurvey\entity\response $response Response.
     * @param array<int, string> $teacherlabels Teacher names keyed by userid.
     * @param array $teacherlabels Teacherlabels.
     * @return array{names: string, modes: string, details: string,
     *               questions: string, selections: array[]}
     */
    private function build_teacher_summary(
        array $questions,
        $response,
        array $teacherlabels
    ): array {
        $names = [];
        $modes = [];
        $details = [];
        $questionnames = [];
        $selections = [];
        $seen = [];

        foreach ($questions as $question) {
            if ($question->qtype !== \mod_satisfactionsurvey\entity\value\question_type::TEACHER) {
                continue;
            }
            $answer = $response->answers[$question->id] ?? null;
            if ($answer === null) {
                continue;
            }
            $questionhadselection = false;
            foreach (teacher_question::decode_value($answer->value) as $selection) {
                $userid = (int) $selection['teacherid'];
                $mode = (string) $selection['mode'];
                $name = $teacherlabels[$userid] ?? get_string(
                    'teacherunavailable',
                    'mod_satisfactionsurvey',
                    $userid
                );
                $modality = teacher_question::modality_label($mode);
                $key = $userid . '|' . $mode;
                $questionhadselection = true;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                if (!in_array($name, $names, true)) {
                    $names[] = $name;
                }
                if ($modality !== '' && !in_array($modality, $modes, true)) {
                    $modes[] = $modality;
                }
                $details[] = $modality === '' ? $name : $name . ' (' . $modality . ')';
                $selections[] = [
                    'name' => $name,
                    'mode' => $modality,
                ];
            }
            if ($questionhadselection) {
                $questionnames[] = format_string($question->name);
            }
        }

        return [
            'names' => implode('; ', $names),
            'modes' => implode('; ', $modes),
            'details' => implode('; ', $details),
            'questions' => implode('; ', array_unique($questionnames)),
            'selections' => $selections,
        ];
    }

    /**
     * Human-readable rendering of one stored answer value.
     *
     * @param \mod_satisfactionsurvey\entity\question $question The question.
     * @param string|null $value Raw stored value.
     * @param array<int, string> $teacherlabels Pre-resolved teacher labels.
     * @param array $teacherlabels Teacherlabels.
     * @return string
     */
    private function format_answer_value(
        $question,
        ?string $value,
        array $teacherlabels = []
    ): string {
        if ($value === null || $value === '') {
            return '';
        }
        if ($question->qtype === \mod_satisfactionsurvey\entity\value\question_type::TEACHER) {
            $rendered = [];
            foreach (teacher_question::decode_value($value) as $selection) {
                $userid = $selection['teacherid'];
                $name = $teacherlabels[$userid] ?? get_string(
                    'teacherunavailable',
                    'mod_satisfactionsurvey',
                    $userid
                );
                $modality = teacher_question::modality_label($selection['mode']);
                $rendered[] = $modality === '' ? $name : $name . ' (' . $modality . ')';
            }
            return implode('; ', $rendered);
        }
        if ($question->qtype === \mod_satisfactionsurvey\entity\value\question_type::MULTICHOICE) {
            $decoded = json_decode($value, true);
            if (!is_array($decoded)) {
                return $value;
            }
            $labels = [];
            foreach ($question->options as $option) {
                if (in_array($option->value, $decoded, true)) {
                    $labels[] = $option->label;
                }
            }
            return implode('; ', $labels);
        }
        if ($question->type()->has_options()) {
            foreach ($question->options as $option) {
                if ($option->value === $value) {
                    return $option->label;
                }
            }
        }
        if ($question->qtype === \mod_satisfactionsurvey\entity\value\question_type::YESNO) {
            return $value === '1' ? get_string('yes') : get_string('no');
        }
        return $value;
    }

    /**
     * Uploaded chart PNG snapshots of the requesting user, keyed by canvas id.
     *
     * @param survey $survey The survey (for context resolution).
     * @param int $userid Requesting user id.
     * @return \stored_file[]
     */
    private function load_chart_images(survey $survey, int $userid): array {
        $context = $this->module_context($survey);
        if ($context === null) {
            return [];
        }
        $fs = get_file_storage();
        $images = [];
        foreach (
            $fs->get_area_files(
                $context->id,
                'mod_satisfactionsurvey',
                'chartimages',
                $userid,
                'filename',
                false
            ) as $file
        ) {
            $canvasid = pathinfo($file->get_filename(), PATHINFO_FILENAME);
            $images[$canvasid] = $file;
        }
        return $images;
    }

    /**
     * Module context of a survey, or null when the course module is missing.
     *
     * @param survey $survey The survey.
     * @return context_module|null
     */
    private function module_context(survey $survey): ?context_module {
        try {
            [, $cm] = get_course_and_cm_from_instance(
                $survey->id,
                'satisfactionsurvey',
                $survey->course
            );
            return context_module::instance($cm->id);
        } catch (moodle_exception $exception) {
            return null;
        }
    }
}
