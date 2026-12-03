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
 * Set an explicit opening date for the selection using Moodle's native date selector.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bulk_opening_form extends \core_form\dynamic_form {
    /**
     * Convert the validated sequence into the exact, unique selection.
     *
     * @param string $sequence Sequence.
     */
    private static function ids(string $sequence): array {
        return $sequence === '' ? [] : array_values(array_unique(array_map('intval', explode(',', $sequence))));
    }

    /**
     * Native selector honours the same timezone as the other plugin date forms.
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
        $mform->addElement('static', 'openinghelp', '', get_string('bulk_opening_help', 'mod_satisfactionsurvey'));
        $timezone = satisfactionsurvey_input_timezone();
        $mform->addElement(
            'date_time_selector',
            'opendate',
            get_string('opendate', 'mod_satisfactionsurvey'),
            ['optional' => false, 'timezone' => $timezone]
        );
        $mform->addElement(
            'static',
            'timezone',
            get_string('bulk_opening_timezone', 'mod_satisfactionsurvey'),
            $timezone === 99 ? \core_date::get_user_timezone($USER) : (string) $timezone
        );
    }

    /**
     * Show all-or-nothing date conflicts inside the form, before any write.
     *
     * @param mixed $data Data.
     * @param mixed $files Files.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!$errors) {
            try {
                (new survey_bulk_service())->validate_opening_date(
                    self::ids((string) ($data['surveyids'] ?? '')),
                    (int) ($data['opendate'] ?? 0)
                );
            } catch (\moodle_exception $exception) {
                $errors['opendate'] = $exception->getMessage();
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
        $data = $this->get_data();
        $updated = (new survey_bulk_service())->set_opening_date(
            self::ids((string) $data->surveyids),
            (int) $data->opendate
        );
        return ['updated' => $updated, 'message' => get_string(
            $updated ? 'bulk_opening_saved' : 'bulk_opening_unchanged',
            'mod_satisfactionsurvey',
            (object) ['count' => $updated,
            'date' => satisfactionsurvey_userdate(
                (int) $data->opendate,
                '%d-%m-%Y %H:%M'
            )]
        )];
    }

    /**
     * Set data for dynamic submission.
     */
    public function set_data_for_dynamic_submission(): void {
        $this->set_data(['surveyids' => $this->optional_param('surveyids', '', PARAM_SEQUENCE), 'opendate' => time()]);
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
