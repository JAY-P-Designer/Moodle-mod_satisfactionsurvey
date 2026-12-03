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

use mod_satisfactionsurvey\service\survey_bulk_service;

defined('MOODLE_INTERNAL') || die();
require_once($GLOBALS['CFG']->dirroot . '/mod/satisfactionsurvey/locallib.php');

/**
 * Explicitly keep, set or remove each date for the selected activities.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bulk_dates_form extends \core_form\dynamic_form {
    /** @var array Fields definition. */
    private const FIELDS = ['opendate', 'blockdate', 'closedate'];

    /**
     * Ids.
     *
     * @param string $sequence
     * @return array
     */
    private static function ids(string $sequence): array {
        return $sequence === '' ? [] : array_values(array_unique(array_map('intval', explode(',', $sequence))));
    }

    /**
     * Read only the operations explicitly chosen; never treat a hidden selector as a change.
     *
     * @param array $data Data.
     */
    private static function dates(array $data): array {
        $dates = [];
        foreach (self::FIELDS as $field) {
            $mode = $data[$field . 'mode'] ?? 'keep';
            if (!in_array($mode, ['keep', 'set', 'clear'], true)) {
                throw new \moodle_exception('bulk_dates_invalidmode', 'mod_satisfactionsurvey');
            }
            if ($mode === 'set') {
                $value = $data[$field] ?? 0;
                if ((!is_int($value) && (!is_string($value) || !ctype_digit($value))) || (int) $value <= 0) {
                    throw new \moodle_exception('bulk_dates_required', 'mod_satisfactionsurvey');
                }
                $dates[$field] = (int) $value;
            } else if ($mode === 'clear') {
                $dates[$field] = 0;
            }
        }
        return $dates;
    }

    /**
     * Definition.
     */
    protected function definition(): void {
        global $USER;
        $mform = $this->_form;
        $sequence = $this->optional_param('surveyids', '', PARAM_SEQUENCE);
        $mform->addElement('hidden', 'surveyids', $sequence);
        $mform->setType('surveyids', PARAM_SEQUENCE);
        $mform->addElement('static', 'selectedcount', '', get_string(
            'bulk_opening_selection',
            'mod_satisfactionsurvey',
            count(self::ids($sequence))
        ));
        $mform->addElement('static', 'dateshelp', '', get_string('bulk_dates_help', 'mod_satisfactionsurvey'));
        $timezone = satisfactionsurvey_input_timezone();
        $mform->addElement(
            'static',
            'timezone',
            get_string('bulk_opening_timezone', 'mod_satisfactionsurvey'),
            $timezone === 99 ? \core_date::get_user_timezone($USER) : (string) $timezone
        );
        $choices = [
            'keep' => get_string('bulk_dates_keep', 'mod_satisfactionsurvey'),
            'set' => get_string('bulk_dates_set', 'mod_satisfactionsurvey'),
            'clear' => get_string('bulk_dates_clear', 'mod_satisfactionsurvey'),
        ];
        foreach (self::FIELDS as $field) {
            $mform->addElement('select', $field . 'mode', get_string($field, 'mod_satisfactionsurvey'), $choices);
            $mform->setType($field . 'mode', PARAM_ALPHA);
            $mform->setDefault($field . 'mode', 'keep');
            $mform->addElement(
                'date_time_selector',
                $field,
                get_string('bulk_dates_new_' . $field, 'mod_satisfactionsurvey'),
                ['optional' => false, 'timezone' => $timezone]
            );
            $mform->hideIf($field, $field . 'mode', 'neq', 'set');
            $mform->disabledIf($field, $field . 'mode', 'neq', 'set');
        }
    }

    /**
     * Validation.
     *
     * @param mixed $data
     * @param mixed $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!$errors) {
            try {
                (new survey_bulk_service())->validate_dates(
                    self::ids((string) ($data['surveyids'] ?? '')),
                    self::dates($data)
                );
            } catch (\moodle_exception $exception) {
                $errors['opendatemode'] = $exception->getMessage();
            }
        }
        return $errors;
    }

    /**
     * Get context for dynamic submission.
     *
     * @return \context
     */
    protected function get_context_for_dynamic_submission(): \context {
        return \context_system::instance();
    }

    /**
     * Check access for dynamic submission.
     */
    protected function check_access_for_dynamic_submission(): void {
        require_capability('mod/satisfactionsurvey:viewdashboard', $this->get_context_for_dynamic_submission());
        require_capability('mod/satisfactionsurvey:managedates', $this->get_context_for_dynamic_submission());
    }

    /**
     * Process dynamic submission.
     *
     * @return array
     */
    public function process_dynamic_submission(): array {
        $this->check_access_for_dynamic_submission();
        $data = (array) $this->get_data();
        $updated = (new survey_bulk_service())->set_dates(
            self::ids((string) ($data['surveyids'] ?? '')),
            self::dates($data)
        );
        return ['updated' => $updated, 'message' => get_string(
            $updated ? 'bulk_dates_saved' : 'bulk_dates_unchanged',
            'mod_satisfactionsurvey',
            $updated
        )];
    }

    /**
     * Set data for dynamic submission.
     */
    public function set_data_for_dynamic_submission(): void {
        $data = ['surveyids' => $this->optional_param('surveyids', '', PARAM_SEQUENCE)];
        foreach (self::FIELDS as $field) {
            $data[$field . 'mode'] = 'keep';
            $data[$field] = time();
        }
        $this->set_data($data);
    }

    /**
     * Get page url for dynamic submission.
     *
     * @return \moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        return new \moodle_url('/mod/satisfactionsurvey/dashboard.php');
    }
}
