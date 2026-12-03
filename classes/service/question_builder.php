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

use coding_exception;
use mod_satisfactionsurvey\entity\question;
use mod_satisfactionsurvey\entity\question_option;
use mod_satisfactionsurvey\entity\value\question_type;
use mod_satisfactionsurvey\local\question_type_registry;
use mod_satisfactionsurvey\local\likert_matrix;
use mod_satisfactionsurvey\repository\question_repository;
use mod_satisfactionsurvey\repository\question_repository_interface;
use moodle_exception;

/**
 * Question builder use cases: CRUD, reorder, duplicate and portable imports.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_builder {
    /** @var int Import/export schema version. */
    public const SCHEMA_VERSION = 1;

    /** @var question_repository_interface Question repository. */
    private question_repository_interface $questions;

    /** @var audit_service Audit trail. */
    private audit_service $audit;

    /**
     * Constructor.
     *
     * @param question_repository_interface|null $questions Injected repository.
     * @param audit_service|null $audit Injected audit service.
     */
    public function __construct(
        ?question_repository_interface $questions = null,
        ?audit_service $audit = null
    ) {
        $this->questions = $questions ?? new question_repository();
        $this->audit = $audit ?? new audit_service();
    }

    /**
     * Create or update a question, filling defaults from its strategy.
     *
     * @param question $question The entity.
     * @return question Persisted entity.
     */
    public function save(question $question): question {
        $type = new question_type($question->qtype); // Validates the type.
        if ($question->qtype === question_type::TEACHER) {
            // Teacher choices are resolved dynamically from active course
            // enrolments, so this type never persists options or config.
            $question->config = [];
            $question->options = [];
        } else {
            $strategy = question_type_registry::get($question->qtype);
            $question->config = array_merge($strategy->default_config(), $question->config);
            if ($type->has_options() && !$question->options && $question->id === 0) {
                $question->options = $strategy->default_options();
            }
        }
        if ($question->id === 0 && $question->sortorder === 0) {
            $question->sortorder = $this->questions->next_sortorder($question->surveyid);
        }
        $isnew = $question->id === 0;
        $question = $this->questions->save($question);
        \cache::make('mod_satisfactionsurvey', 'surveystats')->delete($question->surveyid);
        $this->audit->log(
            $isnew ? 'question_create' : 'question_update',
            'question',
            $question->id,
            ['surveyid' => $question->surveyid]
        );
        return $question;
    }

    /**
     * Delete a question, guarding survey ownership.
     *
     * @param int $questionid Question id.
     * @param int $surveyid Expected owning survey id.
     * @throws coding_exception If the question belongs to another survey.
     */
    public function delete(int $questionid, int $surveyid): void {
        $question = $this->questions->get_by_id($questionid);
        if ($question->surveyid !== $surveyid) {
            throw new coding_exception('Question does not belong to this survey.');
        }
        $this->questions->delete($questionid);
        \cache::make('mod_satisfactionsurvey', 'surveystats')->delete($surveyid);
        $this->audit->log(
            'question_delete',
            'question',
            $questionid,
            ['surveyid' => $surveyid]
        );
    }

    /**
     * Duplicate a question inside the same survey.
     *
     * @param int $questionid Question id.
     * @param int $surveyid Expected owning survey id.
     * @return question The new copy.
     * @throws coding_exception If the question belongs to another survey.
     */
    public function duplicate(int $questionid, int $surveyid): question {
        $original = $this->questions->get_by_id($questionid);
        if ($original->surveyid !== $surveyid) {
            throw new coding_exception('Question does not belong to this survey.');
        }
        $copy = clone $original;
        $copy->id = 0;
        if (isset($copy->config[likert_matrix::KEY])) {
            $copy->config[likert_matrix::KEY] = likert_matrix::new_id();
        }
        $copy->name = get_string(
            'duplicatename',
            'mod_satisfactionsurvey',
            $original->name
        );
        $copy->sortorder = $this->questions->next_sortorder($surveyid);
        $copy->options = array_map(static function (question_option $option) {
            $clone = clone $option;
            $clone->id = 0;
            return $clone;
        }, $original->options);
        $copy = $this->questions->save($copy);
        $this->audit->log(
            'question_duplicate',
            'question',
            $copy->id,
            ['from' => $questionid, 'surveyid' => $surveyid]
        );
        return $copy;
    }

    /**
     * Return the complete matrix identified by its first statement, checking ownership.
     *
     * @param int $questionid Questionid.
     * @param int $surveyid Surveyid.
     */
    public function get_matrix(int $questionid, int $surveyid): array {
        foreach (likert_matrix::groups($this->questions->get_by_survey($surveyid)) as $group) {
            if ($group[0]->id === $questionid && likert_matrix::is_matrix($group)) {
                return $group;
            }
        }
        throw new coding_exception('Matrix does not belong to this survey or has changed. Reload the editor.');
    }

    /**
     * Return form errors before editing a matrix that already has answers.
     *
     * @param array $rows Rows.
     * @param array $statements Statements.
     * @param array $options Options.
     */
    public function matrix_edit_errors(array $rows, array $statements, array $options): array {
        global $DB;
        $hasanswers = false;
        foreach ($rows as $row) {
            if ($DB->record_exists('satisfactionsurvey_answer', ['questionid' => $row->id])) {
                $hasanswers = true;
                break;
            }
        }
        if (!$hasanswers) {
            return [];
        }
        $errors = [];
        // Positional edits must not reassign old answers to different statements.
        if ($statements !== array_map(static fn($row) => $row->name, $rows)) {
            $errors['statements'] = get_string('err_matrixanswered', 'mod_satisfactionsurvey');
        }
        $values = static fn($items) => array_map(static fn($option) => (string) $option->value, $items);
        if ($values($options) !== $values($rows[0]->options)) {
            $errors['optionslist'] = get_string('err_matrixanswered', 'mod_satisfactionsurvey');
        }
        return $errors;
    }

    /**
     * Save one matrix atomically; retain existing statement IDs and position.
     *
     * @param int $surveyid Surveyid.
     * @param int $questionid Questionid.
     * @param array $statements Statements.
     * @param array $options Options.
     * @param ?string $title Title.
     * @param int $required Required.
     */
    public function save_matrix(
        int $surveyid,
        int $questionid,
        array $statements,
        array $options,
        ?string $title,
        int $required
    ): array {
        global $DB;
        if (count($statements) < 2 || count($options) < 2) {
            throw new coding_exception('A matrix requires at least two statements and options.');
        }
        $transaction = $DB->start_delegated_transaction();
        $all = $this->questions->get_by_survey($surveyid);
        $rows = $questionid ? $this->get_matrix($questionid, $surveyid) : [];
        if ($rows && $this->matrix_edit_errors($rows, $statements, $options)) {
            throw new moodle_exception('err_matrixanswered', 'mod_satisfactionsurvey');
        }
        $matrixid = $rows[0]->config[likert_matrix::KEY] ?? likert_matrix::new_id();
        $saved = [];
        foreach ($statements as $index => $statement) {
            $question = isset($rows[$index]) ? clone $rows[$index] : new question();
            $question->surveyid = $surveyid;
            $question->qtype = 'likert';
            $question->name = $statement;
            $question->sectionname = $title;
            // A value of -1 means preserve mixed required flags on legacy matrices.
            $question->required = $required < 0 ? ($rows[$index]->required ?? 0) : $required;
            $question->config[likert_matrix::KEY] = $matrixid;
            $question->options = array_map(static function ($option) {
                $copy = clone $option;
                $copy->id = 0;
                return $copy;
            }, $options);
            $saved[] = $this->save($question);
        }
        foreach (array_slice($rows, count($saved)) as $removed) {
            $this->delete($removed->id, $surveyid);
        }
        if ($rows) {
            $oldids = array_map(static fn($row) => $row->id, $rows);
            $order = [];
            foreach ($all as $question) {
                if ($question->id === $questionid) {
                    array_push($order, ...array_map(static fn($row) => $row->id, $saved));
                } else if (!in_array($question->id, $oldids, true)) {
                    $order[] = $question->id;
                }
            }
            $this->reorder($surveyid, $order);
        }
        $transaction->allow_commit();
        return $saved;
    }

    /**
     * Duplicate all statements as a new, separately identified matrix.
     *
     * @param int $questionid Questionid.
     * @param int $surveyid Surveyid.
     */
    public function duplicate_matrix(int $questionid, int $surveyid): question {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $rows = $this->get_matrix($questionid, $surveyid);
        $matrixid = likert_matrix::new_id();
        $title = get_string(
            'duplicatename',
            'mod_satisfactionsurvey',
            $rows[0]->sectionname ?: get_string('qtype_likert', 'mod_satisfactionsurvey')
        );
        $copies = [];
        foreach ($rows as $row) {
            $copy = clone $row;
            $copy->id = 0;
            $copy->sortorder = $this->questions->next_sortorder($surveyid);
            $copy->sectionname = $title;
            $copy->config[likert_matrix::KEY] = $matrixid;
            $copy->options = array_map(static fn($option) => clone $option, $row->options);
            $copies[] = $this->save($copy);
        }
        $transaction->allow_commit();
        return $copies[0];
    }

    /**
     * Delete the complete matrix in one transaction after UI confirmation.
     *
     * @param int $questionid Questionid.
     * @param int $surveyid Surveyid.
     */
    public function delete_matrix(int $questionid, int $surveyid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        foreach ($this->get_matrix($questionid, $surveyid) as $row) {
            $this->delete($row->id, $surveyid);
        }
        $transaction->allow_commit();
    }

    /**
     * Delete several visible builder items as one atomic operation.
     *
     * The client sends only the id at the head of each visible item. Matrix
     * heads are expanded from the authoritative server-side grouping, so a
     * matrix can never be partially removed by this operation.
     *
     * @param int $surveyid Owning survey id.
     * @param int[] $questionids Selected question or matrix head ids.
     * @return int Number of database question rows removed.
     * @throws coding_exception If an id is not a current item head.
     */
    public function delete_many(int $surveyid, array $questionids): int {
        global $DB;

        $requested = array_values(array_unique(array_filter(
            array_map('intval', $questionids),
            static fn(int $id): bool => $id > 0
        )));
        if (!$requested) {
            throw new coding_exception('Select at least one question to delete.');
        }

        $groups = [];
        foreach (likert_matrix::groups($this->questions->get_by_survey($surveyid)) as $group) {
            $groups[(int) $group[0]->id] = $group;
        }
        foreach ($requested as $questionid) {
            if (!isset($groups[$questionid])) {
                throw new coding_exception(
                    'A selected question does not belong to this survey or has changed. Reload the editor.'
                );
            }
        }

        $transaction = $DB->start_delegated_transaction();
        $deletedids = [];
        foreach ($requested as $questionid) {
            foreach ($groups[$questionid] as $question) {
                $this->questions->delete((int) $question->id);
                $deletedids[] = (int) $question->id;
            }
        }
        $this->audit->log('question_bulk_delete', 'survey', $surveyid, [
            'selected' => $requested,
            'deleted' => $deletedids,
        ]);
        $transaction->allow_commit();
        \cache::make('mod_satisfactionsurvey', 'surveystats')->delete($surveyid);
        return count($deletedids);
    }

    /**
     * Persist a new question ordering (drag-and-drop backend).
     *
     * @param int $surveyid Survey id.
     * @param int[] $orderedids Question ids in the new order.
     */
    public function reorder(int $surveyid, array $orderedids): void {
        $this->questions->reorder($surveyid, $orderedids);
        \cache::make('mod_satisfactionsurvey', 'surveystats')->delete($surveyid);
        $this->audit->log(
            'question_reorder',
            'survey',
            $surveyid,
            ['order' => array_values($orderedids)]
        );
    }

    /**
     * Export every question of a survey as a portable JSON structure.
     *
     * @param int $surveyid Survey id.
     * @return string JSON document.
     */
    public function export_json(int $surveyid): string {
        $export = ['schema' => self::SCHEMA_VERSION, 'questions' => []];
        foreach ($this->questions->get_by_survey($surveyid) as $question) {
            $export['questions'][] = [
                'qtype' => $question->qtype,
                'name' => $question->name,
                'description' => $question->description,
                'helptext' => $question->helptext,
                'placeholder' => $question->placeholder,
                'sectionname' => $question->sectionname,
                'required' => $question->required,
                'config' => $question->config,
                'options' => array_map(static fn(question_option $option) => [
                    'label' => $option->label, 'value' => $option->value,
                ], $question->options),
            ];
        }
        return json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Export every question as an Excel-friendly UTF-8 CSV document.
     *
     * Semicolons are used because they open correctly in spreadsheet programs
     * configured for Portuguese locales. Option values and labels use line
     * breaks within their cells, while configuration remains portable JSON.
     *
     * @param int $surveyid Survey id.
     * @return string CSV document.
     */
    public function export_csv(int $surveyid): string {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
        }
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['qtype', 'name', 'description', 'helptext', 'placeholder',
            'sectionname', 'required', 'option_values', 'option_labels', 'config_json'], ';', '"', '');
        foreach ($this->questions->get_by_survey($surveyid) as $question) {
            $values = array_map(
                static fn(question_option $option) => $option->value,
                $question->options
            );
            $labels = array_map(
                static fn(question_option $option) => $option->label,
                $question->options
            );
            fputcsv($stream, array_map([self::class, 'csv_safe_cell'], [
                $question->qtype,
                $question->name,
                $question->description ?? '',
                $question->helptext ?? '',
                $question->placeholder ?? '',
                $question->sectionname ?? '',
                (string) (int) $question->required,
                implode("\n", $values),
                implode("\n", $labels),
                json_encode($question->config, JSON_UNESCAPED_UNICODE),
            ]), ';', '"', '');
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        return $csv === false ? '' : $csv;
    }

    /**
     * Import questions from a JSON document (reuse between surveys).
     *
     * @param int $surveyid Target survey id.
     * @param string $json JSON produced by export_json (or compatible).
     * @return int Number of imported questions.
     * @throws moodle_exception On malformed input.
     */
    public function import_json(int $surveyid, string $json): int {
        $data = json_decode($json, true);
        if (!is_array($data) || !isset($data['questions']) || !is_array($data['questions'])) {
            throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
        }
        return $this->import_items($surveyid, $data['questions']);
    }

    /**
     * Import questions from a CSV document produced by export_csv().
     *
     * Comma, semicolon and tab delimiters are accepted. Column order may be
     * changed because rows are mapped by their stable machine-readable names.
     *
     * @param int $surveyid Target survey id.
     * @param string $csv CSV content.
     * @return int Number of imported questions.
     */
    public function import_csv(int $surveyid, string $csv): int {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $firstline = strtok($csv, "\r\n");
        if ($firstline === false) {
            throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
        }
        $delimiter = ';';
        $mostcolumns = 0;
        foreach ([';', ',', "\t"] as $candidate) {
            $count = count(str_getcsv($firstline, $candidate, '"', ''));
            if ($count > $mostcolumns) {
                $delimiter = $candidate;
                $mostcolumns = $count;
            }
        }
        if ($mostcolumns < 2) {
            throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
        }
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $csv);
        rewind($stream);
        $header = fgetcsv($stream, 0, $delimiter, '"', '');
        if (!is_array($header)) {
            throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
        }
        $header = array_map(static fn($value) => strtolower(trim((string) $value)), $header);
        foreach (['qtype', 'name'] as $requiredcolumn) {
            if (!in_array($requiredcolumn, $header, true)) {
                throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
            }
        }
        $items = [];
        while (($values = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            if (count(array_filter($values, static fn($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }
            $values = array_pad($values, count($header), '');
            $row = array_combine($header, array_slice($values, 0, count($header)));
            if ($row === false) {
                throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
            }
            $row = array_map([self::class, 'csv_restore_cell'], $row);
            $optionvalues = self::csv_lines((string) ($row['option_values'] ?? ''));
            $optionlabels = self::csv_lines((string) ($row['option_labels'] ?? ''));
            if (count($optionvalues) !== count($optionlabels)) {
                throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
            }
            $config = [];
            if (trim((string) ($row['config_json'] ?? '')) !== '') {
                $config = json_decode((string) $row['config_json'], true);
                if (!is_array($config)) {
                    throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
                }
            }
            $options = [];
            foreach ($optionvalues as $index => $value) {
                $options[] = ['value' => $value, 'label' => $optionlabels[$index]];
            }
            $required = strtolower(trim((string) ($row['required'] ?? '0')));
            $items[] = [
                'qtype' => trim((string) ($row['qtype'] ?? '')),
                'name' => (string) ($row['name'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'helptext' => (string) ($row['helptext'] ?? ''),
                'placeholder' => (string) ($row['placeholder'] ?? ''),
                'sectionname' => (string) ($row['sectionname'] ?? ''),
                'required' => in_array($required, ['1', 'true', 'yes', 'sim'], true) ? 1 : 0,
                'config' => $config,
                'options' => $options,
            ];
        }
        fclose($stream);
        if (!$items) {
            throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
        }
        return $this->import_items($surveyid, $items);
    }

    /**
     * Import questions from Moodle Feedback's XML export format.
     *
     * Informational labels and page breaks are ignored because they are not
     * answerable questions. A short label is retained as the section title
     * for the questions that follow it. Feedback radio scales such as
     * Mau/Razoável/Bom/Muito Bom/Excelente are converted to a SIGAQ Likert
     * matrix, while ordinary radio, checkbox and dropdown items retain their
     * respective choice semantics.
     *
     * @param int $surveyid Target survey id.
     * @param string $xml Moodle Feedback XML document.
     * @return int Number of imported questions.
     * @throws moodle_exception On malformed or unsupported input.
     */
    public function import_xml(int $surveyid, string $xml): int {
        $xml = preg_replace('/^\xEF\xBB\xBF/', '', $xml) ?? $xml;
        if (trim($xml) === '' || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
        }

        $previouserrors = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $document = simplexml_load_string(
                $xml,
                \SimpleXMLElement::class,
                LIBXML_NONET | LIBXML_NOCDATA
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previouserrors);
        }

        if (
            !$document || strtoupper($document->getName()) !== 'FEEDBACK'
                || !isset($document->ITEMS)
        ) {
            throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
        }

        $items = [];
        $sectionname = '';
        foreach ($document->ITEMS->ITEM as $xmlitem) {
            $feedbacktype = strtolower(trim((string) $xmlitem['TYPE']));

            if ($feedbacktype === 'label') {
                $label = self::feedback_plain_text((string) $xmlitem->PRESENTATION);
                $sectionname = ($label !== '' && mb_strlen($label) <= 120) ? $label : '';
                continue;
            }
            if (in_array($feedbacktype, ['pagebreak', 'info', 'captcha'], true)) {
                continue;
            }

            $name = self::feedback_plain_text((string) $xmlitem->ITEMTEXT);
            if ($name === '') {
                $name = self::feedback_plain_text((string) $xmlitem->ITEMLABEL);
            }
            if ($name === '') {
                continue;
            }

            $required = (int) ((string) $xmlitem['REQUIRED'] === '1');
            $presentation = trim((string) $xmlitem->PRESENTATION);
            $type = question_type::SHORTTEXT;
            $options = [];
            $config = [];

            if (in_array($feedbacktype, ['multichoice', 'multichoicerated'], true)) {
                [$mode, $labels] = self::feedback_choices($presentation);
                if (!$labels) {
                    throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
                }

                if (self::feedback_is_yes_no($labels)) {
                    $type = question_type::YESNO;
                } else if ($mode === 'c') {
                    $type = question_type::MULTICHOICE;
                } else if ($mode === 'd') {
                    $type = question_type::DROPDOWN;
                } else if (self::feedback_is_likert_scale($labels)) {
                    $type = question_type::LIKERT;
                    $matrixkey = sha1($sectionname . "\n" . implode("\n", $labels));
                    $config[likert_matrix::KEY] = 'feedback-' . $matrixkey;
                } else {
                    $type = question_type::SINGLECHOICE;
                }

                if (in_array($type, question_type::OPTION_TYPES, true)) {
                    foreach ($labels as $index => $label) {
                        $options[] = ['value' => (string) ($index + 1), 'label' => $label];
                    }
                }
            } else if (in_array($feedbacktype, ['textarea', 'editor'], true)) {
                $type = question_type::LONGTEXT;
            } else if ($feedbacktype === 'numeric') {
                $type = question_type::NUMERIC;
                $bounds = array_map('trim', explode('|', $presentation));
                if (isset($bounds[0]) && is_numeric($bounds[0])) {
                    $config['min'] = (float) $bounds[0];
                }
                if (isset($bounds[1]) && is_numeric($bounds[1])) {
                    $config['max'] = (float) $bounds[1];
                }
            } else if ($feedbacktype !== 'textfield') {
                // Unknown Feedback item types are intentionally skipped so a
                // portable file can still import every supported question.
                continue;
            }

            $items[] = [
                'qtype' => $type,
                'name' => $name,
                'description' => '',
                'helptext' => '',
                'placeholder' => '',
                'sectionname' => $sectionname,
                'required' => $required,
                'config' => $config,
                'options' => $options,
            ];
        }

        if (!$items) {
            throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
        }
        return $this->import_items($surveyid, $items);
    }

    /**
     * Convert Moodle Feedback text or HTML to a compact question label.
     *
     * @param string $value Value.
     */
    private static function feedback_plain_text(string $value): string {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    /**
     * Parse Feedback's mode>>>>>option|option presentation syntax.
     *
     * @param string $presentation Presentation.
     */
    private static function feedback_choices(string $presentation): array {
        $mode = 'r';
        $rawoptions = $presentation;
        if (preg_match('/^([rcd])>{5}(.*)$/isu', $presentation, $matches)) {
            $mode = strtolower($matches[1]);
            $rawoptions = $matches[2];
        }
        $labels = preg_split('/\s*\|\s*/u', $rawoptions) ?: [];
        $labels = array_values(array_filter(array_map(
            static fn(string $label): string => self::feedback_plain_text($label),
            $labels
        ), static fn(string $label): bool => $label !== ''));
        return [$mode, $labels];
    }

    /**
     * Whether a two-choice Feedback item is the standard Yes/No question.
     *
     * @param array $labels Labels.
     */
    private static function feedback_is_yes_no(array $labels): bool {
        if (count($labels) !== 2) {
            return false;
        }
        $normalised = array_map(static function (string $label): string {
            $label = mb_strtolower(trim($label));
            return strtr($label, ['ã' => 'a', 'á' => 'a', 'à' => 'a', 'â' => 'a',
                'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
                'ú' => 'u', 'ç' => 'c']);
        }, $labels);
        sort($normalised);
        return $normalised === ['nao', 'sim'] || $normalised === ['no', 'yes'];
    }

    /**
     * Recognise ordered satisfaction/rating scales without converting demographics.
     *
     * @param array $labels Labels.
     */
    private static function feedback_is_likert_scale(array $labels): bool {
        if (count($labels) < 3 || count($labels) > 11) {
            return false;
        }
        if (count(array_filter($labels, 'is_numeric')) === count($labels)) {
            return true;
        }
        $keywords = [
            'mau', 'razoável', 'razoavel', 'bom', 'muito bom', 'excelente',
            'péssimo', 'pessimo', 'insatisfeito', 'satisfeito', 'concordo', 'discordo',
            'poor', 'fair', 'good', 'very good', 'excellent', 'satisfied', 'agree', 'disagree',
        ];
        $matches = 0;
        foreach ($labels as $label) {
            $normalised = mb_strtolower(trim($label));
            foreach ($keywords as $keyword) {
                if (str_contains($normalised, $keyword)) {
                    $matches++;
                    break;
                }
            }
        }
        return $matches >= (int) ceil(count($labels) / 2);
    }

    /**
     * Save a validated portable question array.
     *
     * @param int $surveyid Surveyid.
     * @param array $items Items.
     */
    private function import_items(int $surveyid, array $items): int {
        foreach ($items as $item) {
            if (
                !is_array($item) || empty($item['qtype']) || !isset($item['name'])
                    || !in_array($item['qtype'], question_type::ALL, true)
            ) {
                throw new moodle_exception('err_importformat', 'mod_satisfactionsurvey');
            }
        }
        $count = 0;
        $matrixids = [];
        foreach ($items as $item) {
            $question = new question();
            $question->surveyid = $surveyid;
            $question->qtype = (string) $item['qtype'];
            $question->name = clean_param((string) $item['name'], PARAM_TEXT);
            $question->description = isset($item['description'])
                ? clean_param((string) $item['description'], PARAM_CLEANHTML) : null;
            $question->helptext = isset($item['helptext'])
                ? clean_param((string) $item['helptext'], PARAM_TEXT) : null;
            $question->placeholder = isset($item['placeholder'])
                ? clean_param((string) $item['placeholder'], PARAM_TEXT) : null;
            $question->sectionname = isset($item['sectionname'])
                ? clean_param((string) $item['sectionname'], PARAM_TEXT) : null;
            $question->required = empty($item['required']) ? 0 : 1;
            $question->config = is_array($item['config'] ?? null) ? $item['config'] : [];
            if ($question->qtype === 'likert' && !empty($question->config[likert_matrix::KEY])) {
                $oldkey = (string) $question->config[likert_matrix::KEY];
                $matrixids[$oldkey] = $matrixids[$oldkey] ?? likert_matrix::new_id();
                $question->config[likert_matrix::KEY] = $matrixids[$oldkey];
            }
            foreach ((array) ($item['options'] ?? []) as $optionitem) {
                $option = new question_option();
                $option->label = clean_param((string) ($optionitem['label'] ?? ''), PARAM_TEXT);
                $option->value = clean_param((string) ($optionitem['value'] ?? ''), PARAM_TEXT);
                $question->options[] = $option;
            }
            $this->save($question);
            $count++;
        }
        $this->audit->log('question_import', 'survey', $surveyid, ['count' => $count]);
        return $count;
    }

    /**
     * Prefix cells that spreadsheet programs would otherwise execute as formulas.
     *
     * @param mixed $value Value.
     */
    private static function csv_safe_cell(mixed $value): string {
        $value = (string) $value;
        return preg_match('/^[=+\-@]/u', $value) ? "'" . $value : $value;
    }

    /**
     * Reverse the formula-safety prefix when importing our own CSV.
     *
     * @param mixed $value Value.
     */
    private static function csv_restore_cell(mixed $value): string {
        $value = (string) $value;
        return preg_match('/^\'[=+\-@]/u', $value) ? substr($value, 1) : $value;
    }

    /**
     * Split a multiline option cell while preserving meaningful zero values.
     *
     * @param string $value Value.
     */
    private static function csv_lines(string $value): array {
        if ($value === '') {
            return [];
        }
        return preg_split('/\R/u', $value) ?: [];
    }
}
