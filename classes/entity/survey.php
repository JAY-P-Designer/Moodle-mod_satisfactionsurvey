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

namespace mod_satisfactionsurvey\entity;

use mod_satisfactionsurvey\entity\value\audience;
use mod_satisfactionsurvey\entity\value\date_window;
use mod_satisfactionsurvey\entity\value\survey_status;
use stdClass;

/**
 * Survey entity: aggregate root of the domain model.
 *
 * Maps 1:1 to the satisfactionsurvey table. Behavioural rules that depend
 * only on the entity state live here; anything requiring persistence or
 * other aggregates lives in the service layer.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class survey {
    /** Drafts disabled. */
    public const DRAFT_NONE = 0;
    /** Draft stored only in the current browser. */
    public const DRAFT_BROWSER = 1;
    /** Draft stored in Moodle and associated with the user until submission. */
    public const DRAFT_SERVER = 2;

    /** @var int Record id, 0 while unsaved. */
    public $id = 0;

    /** @var int Course id. */
    public $course = 0;

    /** @var string Survey name. */
    public $name = '';

    /** @var string Description (intro). */
    public $intro = '';

    /** @var int Intro format. */
    public $introformat = FORMAT_HTML;

    /** @var int|null Target course category. */
    public $categoryid = null;

    /** @var string|null Curricular unit. */
    public $courseunit = null;

    /** @var int|null Responsible teacher user id. */
    public $teacherid = null;

    /** @var int Materialised status (see survey_status). */
    public $status = survey_status::DRAFT;

    /** @var int Open timestamp. */
    public $opendate = 0;

    /** @var int Block timestamp. */
    public $blockdate = 0;

    /** @var int Close timestamp. */
    public $closedate = 0;

    /** @var int Mandatory flag (participates in blocking). */
    public $mandatory = 1;

    /** @var int Block scope: 0 = block only this survey's own course
     *  (default), 1 = block EVERY course the user is enrolled in
     *  site-wide once this survey enters its blocking state. Admin-only
     *  setting - see mod_form.php and bulk_create_form.php. */
    public $blockscope = 0;

    /** @var int Single response per user flag. */
    public $singleresponse = 1;

    /** @var int Anonymous responses flag. */
    public $anonymous = 1;

    /** @var int Draft policy: DRAFT_NONE|DRAFT_BROWSER|DRAFT_SERVER. */
    public $draftmode = self::DRAFT_BROWSER;

    /** @var int Audience mode (audience::ALL | audience::GROUPS). */
    public $audience = audience::ALL;

    /** @var int Availability flag. */
    public $availability = 1;

    /** @var int Show an institutional survey on the user dashboard. */
    public $showondashboard = 0;

    /** @var int Completion-on-submit flag. */
    public $completionsubmit = 0;

    /** @var int Creation timestamp. */
    public $timecreated = 0;

    /** @var int Modification timestamp. */
    public $timemodified = 0;

    /** @var int Last modifying user. */
    public $usermodified = 0;

    /** @var int[] Target group ids (loaded from satisfactionsurvey_group). */
    public $groupids = [];

    /**
     * Hydrate an entity from a database record.
     *
     * @param stdClass $record Row from the satisfactionsurvey table.
     * @param int[] $groupids Target group ids.
     * @return self
     */
    public static function from_record(stdClass $record, array $groupids = []): self {
        $survey = new self();
        $survey->id = (int) $record->id;
        $survey->course = (int) $record->course;
        $survey->name = (string) $record->name;
        $survey->intro = (string) ($record->intro ?? '');
        $survey->introformat = (int) ($record->introformat ?? FORMAT_HTML);
        $survey->categoryid = isset($record->categoryid) ? (int) $record->categoryid : null;
        $survey->courseunit = $record->courseunit ?? null;
        $survey->teacherid = isset($record->teacherid) ? (int) $record->teacherid : null;
        $survey->status = (int) $record->status;
        $survey->opendate = (int) $record->opendate;
        $survey->blockdate = (int) $record->blockdate;
        $survey->closedate = (int) $record->closedate;
        $survey->mandatory = (int) $record->mandatory;
        $survey->blockscope = (int) ($record->blockscope ?? 0);
        $survey->singleresponse = (int) $record->singleresponse;
        $survey->anonymous = (int) $record->anonymous;
        $survey->draftmode = (int) ($record->draftmode ?? self::DRAFT_BROWSER);
        $survey->audience = (int) $record->audience;
        $survey->availability = (int) $record->availability;
        $survey->showondashboard = (int) ($record->showondashboard ?? 0);
        $survey->completionsubmit = (int) ($record->completionsubmit ?? 0);
        $survey->timecreated = (int) $record->timecreated;
        $survey->timemodified = (int) $record->timemodified;
        $survey->usermodified = (int) $record->usermodified;
        $survey->groupids = array_map('intval', $groupids);
        return $survey;
    }

    /**
     * Convert the entity to a database record.
     *
     * @return stdClass
     */
    public function to_record(): stdClass {
        $record = new stdClass();
        foreach (
            ['id', 'course', 'name', 'intro', 'introformat', 'categoryid',
            'courseunit', 'teacherid', 'status', 'opendate', 'blockdate',
            'closedate', 'mandatory', 'blockscope', 'singleresponse', 'anonymous', 'draftmode',
            'audience', 'availability', 'showondashboard', 'completionsubmit', 'timecreated',
            'timemodified', 'usermodified'] as $field
        ) {
            $record->$field = $this->$field;
        }
        return $record;
    }

    /**
     * Effective status derived from the date window right now.
     *
     * @param int|null $now Reference time.
     * @return survey_status
     */
    public function effective_status(?int $now = null): survey_status {
        return $this->date_window()->status_at($now);
    }

    /**
     * The survey date window value object.
     *
     * @return date_window
     */
    public function date_window(): date_window {
        return new date_window($this->opendate, $this->blockdate, $this->closedate);
    }

    /**
     * The survey audience value object.
     *
     * @return audience
     */
    public function get_audience(): audience {
        return new audience($this->audience, $this->groupids);
    }

    /**
     * Whether this is an institution-wide survey published on Site home.
     *
     * Moodle represents its front page as the special SITEID course. Using
     * that native ownership keeps the activity compatible with backup,
     * reports, question building and the standard Activity API without a
     * second, plugin-specific kind of survey record.
     *
     * @return bool
     */
    public function is_sitewide(): bool {
        return (int) $this->course === (int) SITEID;
    }

    /**
     * Whether responses are currently accepted.
     *
     * @param int|null $now Reference time.
     * @return bool
     */
    public function accepts_responses(?int $now = null): bool {
        return (int) $this->availability === 1
            && $this->effective_status($now)->accepts_responses();
    }

    /**
     * Whether this survey currently blocks its course for non-respondents.
     *
     * @param bool $keepblockafterclose Site setting.
     * @param int|null $now Reference time.
     * @return bool
     */
    public function is_blocking(bool $keepblockafterclose = false, ?int $now = null): bool {
        return (int) $this->availability === 1
            && (int) $this->mandatory === 1
            && $this->effective_status($now)->is_blocking($keepblockafterclose);
    }
}
