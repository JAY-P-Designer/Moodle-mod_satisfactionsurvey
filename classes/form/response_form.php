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

namespace mod_satisfactionsurvey\form;

use mod_satisfactionsurvey\entity\question;
use mod_satisfactionsurvey\local\question_type_registry;
use moodleform;

defined('MOODLE_INTERNAL') || die();

require_once($GLOBALS['CFG']->libdir . '/formslib.php');

/**
 * Dynamic response form generated from the survey question set.
 *
 * Each question is rendered by its strategy (Strategy pattern), and server
 * validation delegates back to the same strategies, so form and web-service
 * submissions share identical rules.
 *
 * Custom data: ['cm' => cm_info, 'survey' => survey, 'questions' => question[]].
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class response_form extends moodleform {
    /**
     * Build one element per question, in sort order.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $cm = $this->_customdata['cm'];
        /** @var question[] $questions */
        $questions = $this->_customdata['questions'];

        $mform->addElement('hidden', 'cmid', $cm->id);
        $mform->setType('cmid', PARAM_INT);

        // Page-level information stays outside the form: Moodle's activity
        // header owns the single survey title, while view_page.mustache places
        // the privacy notice directly beneath it. Keeping those elements out
        // of moodleform prevents them from becoming oversized question cards.

        // Group consecutive questions sharing the same non-empty
        // sectionname under one heading, Google Forms-style - a plain
        // 'static' element (a styled <div>), not an mform 'header'
        // (headers are individually collapsible and add unwanted
        // chrome; this is meant to be a simple visual divider a student
        // scrolls straight through, not something to expand/collapse).
        $currentsection = null;
        // When several CONSECUTIVE questions within the same section are
        // all "likert" AND share the exact same set of options (same
        // values/labels, same order), they are rendered together as ONE
        // "Multiple choice grid" matrix instead of each getting its own
        // separate card - exactly like Google Forms groups several
        // rating statements under one shared scale. Each row still
        // submits under its own "q<id>" field name via a properly
        // registered radio group, so validation and saving are entirely
        // unaffected; this is purely a presentation grouping.
        // CRITICAL: question_repository::get_by_survey() returns its
        // array keyed by QUESTION ID (341, 342, 343...), not by
        // sequential position. The index-based loop below (needed to
        // look ahead when grouping consecutive likert questions into a
        // matrix) requires 0,1,2..., so $questions[0] would otherwise be
        // null on a real survey - which is exactly what produced
        // "Argument #1 ($qtype) must be of type string, null given" and
        // made entire surveys unanswerable. array_values() reindexes
        // without changing the order (the repository already sorts by
        // sortorder ASC, id ASC).
        $questions = array_values($questions);
        $index = 0;
        $count = count($questions);
        while ($index < $count) {
            $question = $questions[$index];

            if (
                $question->sectionname !== null && $question->sectionname !== ''
                    && $question->sectionname !== $currentsection
            ) {
                $currentsection = $question->sectionname;
                $mform->addElement(
                    'static',
                    'section_' . $question->id,
                    '',
                    \html_writer::tag(
                        'div',
                        format_string($currentsection),
                        ['class' => 'satisfactionsurvey-section-heading']
                    )
                );
            } else if ($question->sectionname === null || $question->sectionname === '') {
                // Leaving the current section resets grouping, so a later
                // question that happens to reuse an earlier section's
                // exact name still gets its own fresh heading rather than
                // silently being treated as a continuation of a section
                // several questions back.
                $currentsection = null;
            }

            // Defensive guard: a question whose qtype is NULL/blank or
            // simply unrecognised must never be able to bring down the
            // ENTIRE response form for every other question in the
            // survey. Without this, one malformed row throws
            // "Argument #1 ($qtype) must be of type string, null given"
            // and the whole survey becomes unanswerable for everyone.
            if (empty($question->qtype) || !question_type_registry::is_valid($question->qtype)) {
                debugging(
                    'mod_satisfactionsurvey: skipping question id ' . $question->id
                    . ' with invalid/missing qtype (' . var_export($question->qtype, true) . ')',
                    DEBUG_DEVELOPER
                );
                $index++;
                continue;
            }

            $strategy = question_type_registry::get($question->qtype);

            // Second, distinct corruption case: the question row itself
            // is valid, but the linked OPTION rows it builds its radios/
            // checkboxes from are missing. Handing zero elements to
            // moodleform's addGroup() throws internally, so this must be
            // caught for exactly the same reason as the guard above.
            if ($strategy->supports_options() && empty($question->options)) {
                debugging(
                    'mod_satisfactionsurvey: skipping question id ' . $question->id
                    . ' (qtype ' . $question->qtype . ') with zero linked options',
                    DEBUG_DEVELOPER
                );
                $index++;
                continue;
            }

            $gridquestions = $this->collect_matrix_group($questions, $index);
            if (\mod_satisfactionsurvey\local\likert_matrix::is_matrix($gridquestions)) {
                $this->add_matrix_grid($mform, $gridquestions);
                $index += count($gridquestions);
                continue;
            }

            $strategy->add_form_element($mform, $question);
            $this->add_question_metadata($question);
            $index++;
        }

        $this->add_action_buttons(
            true,
            get_string('submitresponse', 'mod_satisfactionsurvey')
        );
    }

    /**
     * From position $startindex, collect as many CONSECUTIVE "likert"
     * questions as share the exact same options (same values/labels, in
     * the same order) AND the same section - the run that can safely be
     * merged into one "Multiple choice grid" matrix. Returns a run of 1
     * (meaning "no grouping here") when no merge is possible; the caller
     * only renders a grid when this returns 2 or more.
     *
     * @param question[] $questions Every question, in display order.
     * @param int $startindex Index to start scanning from.
     * @return question[] The matched run (always at least one question).
     */
    /**
     * Normalise text for GROUPING comparisons only (never for storage or
     * display) - collapses internal whitespace runs to a single space,
     * trims the ends, and lowercases. Real-world question data is
     * hand-typed, often the same scale re-typed several times across
     * different questions, and a single stray space or inconsistent
     * capitalisation ("1- Mau" vs "1-Mau" vs "1- MAU") is invisible to
     * an admin proof-reading the form but fails a byte-for-byte strict
     * comparison outright - which is exactly what silently prevented
     * the matrix from ever forming on real surveys, with no visible
     * sign why. This trades a small amount of strictness for the grid
     * actually working on real, human-typed data.
     *
     * @param string $text Raw text.
     * @return string Normalised for comparison.
     */
    private function normalize_for_grouping(string $text): string {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
    }

    /**
     * Same normalisation applied to an entire options menu (value =>
     * label), so two menus that are only cosmetically different group
     * together. Values are compared as-is (they are internal, not
     * hand-typed for display), only labels are normalised.
     *
     * @param array $menu value => label.
     * @return array value => normalised label.
     */
    private function normalize_options_for_grouping(array $menu): array {
        return array_map(fn($label) => $this->normalize_for_grouping((string) $label), $menu);
    }

    /**
     * Collect matrix group.
     *
     * @param array $questions
     * @param int $startindex
     * @return array
     */
    private function collect_matrix_group(array $questions, int $startindex): array {
        return \mod_satisfactionsurvey\local\likert_matrix::collect($questions, $startindex);
    }

    /**
     * Render several likert questions sharing identical options as ONE
     * "Multiple choice grid" matrix (Google Forms-style): one shared
     * header row of the option labels, then one row per question with
     * its statement on the left and radio buttons aligned under each
     * column.
     *
     * Built from REAL, properly registered moodleform radio groups (one
     * per question), NOT raw hand-written HTML inputs - this matters
     * enormously: moodleform's get_data() only ever returns values for
     * elements registered via addElement()/addGroup(), so raw HTML
     * radios injected through a 'static' element would never appear in
     * the submitted data at all, silently losing every answer in the
     * grid. Using addGroup() per row keeps each question's own "q<id>"
     * field fully registered and processed exactly like every other
     * question type.
     *
     * A single scroll container encloses the header and registered groups.
     * Each group remains a native Moodle fieldset for validation and drafts.
     *
     * @param \MoodleQuickForm $mform The form.
     * @param question[] $rows The matrix's rows, sharing identical options.
     */
    private function add_matrix_grid(\MoodleQuickForm $mform, array $rows): void {
        $strategy = question_type_registry::get($rows[0]->qtype);
        $options = $strategy->get_options_menu($rows[0]);
        $columncount = count($options);

        $mform->addElement('html', '<div class="satisfactionsurvey-matrix-scroll" tabindex="0"'
            . ' role="region" aria-label="' . s(get_string('qtype_likert', 'mod_satisfactionsurvey')) . '">'
            . '<div class="satisfactionsurvey-matrix" style="--matrix-cols: ' . $columncount
            . '; --matrix-min-width: ' . (192 + 88 * $columncount) . 'px;">');
        $headerhtml = '<div class="satisfactionsurvey-matrix-part satisfactionsurvey-matrix-header" aria-hidden="true">'
            . '<div class="satisfactionsurvey-matrix-header-corner">'
            . s(get_string('likertmatrix_statementheader', 'mod_satisfactionsurvey'))
            . '</div>';
        foreach ($options as $label) {
            $headerhtml .= '<div class="satisfactionsurvey-matrix-header-cell">' . s($label) . '</div>';
        }
        $headerhtml .= '</div>';
        $mform->addElement('html', $headerhtml);

        foreach ($rows as $row) {
            $name = $strategy->element_name($row);
            $radios = [];
            foreach ($options as $value => $label) {
                $radios[] = $mform->createElement(
                    'radio',
                    $name,
                    '',
                    '<span class="satisfactionsurvey-matrix-option-text">' . s($label) . '</span>',
                    $value,
                    ['class' => 'satisfactionsurvey-matrix-radio',
                    'aria-label' => format_string($row->name) . ' (' . $label . ')']
                );
            }
            $rowlabel = '<span class="satisfactionsurvey-matrix-part satisfactionsurvey-matrix-rowmarker'
                . '">'
                . s(format_string($row->name)) . '</span>';
            $mform->addGroup($radios, $name . 'grp', $rowlabel, '', false);
            // Same pattern abstract_question_type::decorate_element()
            // uses for every other single-question type - only add the
            // client-side "required" rule when this specific row is
            // actually marked required.
            if ($row->required) {
                $mform->addRule(
                    $name . 'grp',
                    get_string('err_required', 'mod_satisfactionsurvey'),
                    'required',
                    null,
                    'client'
                );
            }
        }
        $mform->addElement('html', '</div></div>');
    }

    /**
     * Manager-only diagnostic: for every "likert" question, shows its
     * section and a fingerprint of its (normalised) options, so an
     * admin can immediately see WHY two questions that look identical
     * did or did not group into one matrix - e.g. two questions in
     * different sections, or with a genuinely different option count,
     * are clearly distinguishable here even when their visible text
     * looks the same. Shown unconditionally to managers (not only in
     * preview mode) since this is exactly the information needed while
     * BUILDING a survey, before ever getting to preview it.
     *
     * @param \MoodleQuickForm $mform The form.
     * @param question[] $questions Every question, in display order.
     */
    private function add_matrix_diagnostic(\MoodleQuickForm $mform, array $questions): void {
        $cm = $this->_customdata['cm'];
        if (!has_capability('mod/satisfactionsurvey:managequestions', \context_module::instance($cm->id))) {
            return;
        }
        $likert = array_values(array_filter(
            $questions,
            static fn($q) => $q->qtype === 'likert'
        ));
        if (count($likert) < 2) {
            return;
        }

        $rows = '';
        $previoussignature = null;
        foreach ($likert as $q) {
            $strategy = question_type_registry::get($q->qtype);
            $optionsmenu = $strategy->get_options_menu($q);
            $normalizedsection = $this->normalize_for_grouping((string) $q->sectionname);
            $normalizedoptions = $this->normalize_options_for_grouping($optionsmenu);
            $signature = $normalizedsection . '|' . implode('¦', $normalizedoptions);
            $matchesprevious = $previoussignature !== null && $signature === $previoussignature;
            $rows .= '<tr' . ($matchesprevious ? ' class="table-success"' : '') . '>'
                . '<td>' . s(format_string($q->name)) . '</td>'
                . '<td>' . s((string) $q->sectionname) . '</td>'
                . '<td>' . count($optionsmenu) . '</td>'
                . '<td>' . ($matchesprevious
                    ? '✅ ' . get_string('err_diagnosticgrouped', 'mod_satisfactionsurvey')
                    : '') . '</td></tr>';
            $previoussignature = $signature;
        }

        $mform->addElement(
            'static',
            'matrixdiagnostic',
            '',
            \html_writer::div(
                '<strong>' . get_string('err_matrixdiagnosticheader', 'mod_satisfactionsurvey') . '</strong>'
                . '<p class="small text-muted mb-2">'
                . get_string('err_matrixdiagnostichint', 'mod_satisfactionsurvey') . '</p>'
                . '<table class="table table-sm"><thead><tr>'
                . '<th>' . get_string('name') . '</th>'
                . '<th>' . get_string('sectionname', 'mod_satisfactionsurvey') . '</th>'
                . '<th>' . get_string('err_diagnosticoptioncount', 'mod_satisfactionsurvey') . '</th>'
                . '<th></th></tr></thead><tbody>' . $rows . '</tbody></table>',
                'alert alert-secondary small mt-3'
            )
        );
    }

    /**
     * Render description and help text below a question element.
     *
     * @param question $question The question.
     */
    private function add_question_metadata(question $question): void {
        $mform = $this->_form;
        $parts = [];
        if ($question->description !== null && $question->description !== '') {
            $parts[] = \html_writer::div(
                format_text($question->description, $question->descriptionformat),
                'satisfactionsurvey-question-description text-muted small'
            );
        }
        if ($question->helptext !== null && $question->helptext !== '') {
            $parts[] = \html_writer::div(
                format_string($question->helptext),
                'satisfactionsurvey-question-help form-text'
            );
        }
        if ($parts) {
            $mform->addElement(
                'static',
                'meta' . $question->id,
                '',
                implode('', $parts)
            );
        }
    }

    /**
     * Delegate validation to the question strategies.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors keyed by element name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $mform = $this->_form;
        /** @var question[] $questions */
        $questions = $this->_customdata['questions'];

        foreach ($questions as $question) {
            // Skipped for the same reason as in definition() - a
            // malformed row must not break validation for every other
            // question in the survey.
            if (!question_type_registry::is_valid($question->qtype)) {
                continue;
            }
            $element = 'q' . $question->id;
            $value = $data[$element] ?? null;
            $strategy = question_type_registry::get($question->qtype);
            $questionerrors = $strategy->validate($value, $question);
            if ($questionerrors) {
                // Grouped elements (radios/checkboxes) report errors on the
                // group name; the teacher picker reports them beside its
                // visible widget instead of the hidden registered JSON value.
                if (
                    $question->qtype === 'teacher'
                        && $mform->elementExists($element . 'widget')
                ) {
                    $target = $element . 'widget';
                } else {
                    $target = $mform->elementExists($element . 'grp')
                        ? $element . 'grp' : $element;
                }
                $errors[$target] = reset($questionerrors);
            }
        }
        return $errors;
    }
}
