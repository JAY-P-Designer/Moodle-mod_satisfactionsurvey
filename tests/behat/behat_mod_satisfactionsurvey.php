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

// NOTE: no MOODLE_INTERNAL guard and no strict_types here - Behat step
// definition files are loaded directly by Behat's autoloader outside of a
// normal Moodle bootstrap, which is the standard convention for these files.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Gherkin\Node\TableNode;
use Behat\Mink\Exception\ExpectationException;

/**
 * Plugin-specific Behat step definitions for mod_satisfactionsurvey.
 *
 * Covers actions the generic Moodle steps cannot express: forcing a
 * survey's date window into a given lifecycle state (rather than waiting
 * real time or relying on the cron), and asserting the automatic pending
 * popup / course blocking notice.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_satisfactionsurvey extends behat_base {
    /**
     * Force the date window of a survey (identified by activity name) so
     * its effective status becomes the given one, without waiting for real
     * time to pass or running cron.
     *
     * @Given /^satisfaction survey "(?P<activity_name>(?:[^"]|\\")*)" is "(?P<status>draft|open|blocking|closed)"$/
     * @param string $activityname The activity's name.
     * @param string $status One of draft|open|blocking|closed.
     */
    public function satisfaction_survey_has_status(string $activityname, string $status): void {
        global $DB;
        $name = $this->unescape_double_quotes($activityname);
        $survey = $DB->get_record('satisfactionsurvey', ['name' => $name], '*', MUST_EXIST);
        $now = time();

        [$open, $block, $close, $statuscode] = match ($status) {
            'draft' => [$now + DAYSECS, 0, 0, \mod_satisfactionsurvey\entity\value\survey_status::DRAFT],
            'open' => [$now - DAYSECS, 0, 0, \mod_satisfactionsurvey\entity\value\survey_status::OPEN],
            'blocking' => [$now - (2 * DAYSECS), $now - HOURSECS, $now + DAYSECS,
                \mod_satisfactionsurvey\entity\value\survey_status::BLOCKING],
            'closed' => [$now - (3 * DAYSECS), $now - (2 * DAYSECS), $now - HOURSECS,
                \mod_satisfactionsurvey\entity\value\survey_status::CLOSED],
        };

        $survey->opendate = $open;
        $survey->blockdate = $block;
        $survey->closedate = $close;
        $survey->status = $statuscode;
        $DB->update_record('satisfactionsurvey', $survey);
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
    }

    /**
     * Assert that the current page shows the "access temporarily blocked"
     * notice rather than normal course content.
     *
     * @Then /^I should see the satisfaction survey blocked notice$/
     * @throws ExpectationException When the notice is not present.
     */
    public function i_should_see_the_blocked_notice(): void {
        $this->execute(
            'behat_general::assert_page_contains_text',
            [get_string('blockedtitle', 'mod_satisfactionsurvey')]
        );
    }

    /**
     * Assert that the automatic pending-surveys popup is visible.
     *
     * @Then /^I should see the pending surveys popup$/
     */
    public function i_should_see_the_pending_popup(): void {
        $this->execute(
            'behat_general::assert_page_contains_text',
            [get_string('popuptitle', 'mod_satisfactionsurvey')]
        );
    }
}
