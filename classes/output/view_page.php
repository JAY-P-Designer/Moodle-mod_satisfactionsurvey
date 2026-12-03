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
use moodle_url;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Survey view page renderable (header card + notices + teacher toolbar).
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class view_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     * @param cm_info $cm The course module.
     * @param bool $canmanage User can manage questions.
     * @param bool $cansubmit User can submit responses.
     * @param bool $completed User already completed this survey.
     * @param int $questioncount Number of questions.
     * @param bool $hasrequired Whether the survey has a required question.
     * @param bool $canpreview Whether the viewer may open preview mode.
     * @param string $dashboardreturnurl Dashboard URL only when opened from it.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
        /** @var cm_info The course module. */
        private readonly cm_info $cm,
        /** @var bool Manage capability. */
        private readonly bool $canmanage,
        /** @var bool Submit capability. */
        private readonly bool $cansubmit,
        /** @var bool Already completed. */
        private readonly bool $completed,
        /** @var int Question count. */
        private readonly int $questioncount,
        /** @var bool Whether at least one question is marked required -
         *  drives the "* Indica uma pergunta obrigatória" note shown
         *  right here in the summary card, instead of a separate section
         *  further down the page repeating information already shown
         *  here (survey name, badges, dates). Added at the END of this
         *  parameter list, not alongside $questioncount above - every
         *  existing call to this constructor (view.php) passes arguments
         *  POSITIONALLY, so a new parameter anywhere but the very end
         *  would silently shift everything after it into the wrong
         *  property. */
        private readonly bool $hasrequired = false,
        /** @var bool Whether the viewer may open the non-persistent preview. */
        private readonly bool $canpreview = false,
        /** @var string Contextual dashboard return URL. */
        private readonly string $dashboardreturnurl = '',
    ) {
    }

    /**
     * Export for the view_page template.
     *
     * @param renderer_base $output The renderer.
     * @return stdClass
     */
    public function export_for_template(renderer_base $output): stdClass {
        $survey = $this->survey;
        $status = $survey->effective_status();

        $data = new stdClass();
        // Keep Moodle's formatting, filters and pluginfile URLs. The surrounding
        // layout belongs to the survey, independently of the theme's header.
        $data->description = trim((string) $survey->intro) !== ''
            ? format_module_intro('satisfactionsurvey', (object) [
                'intro' => $survey->intro,
                'introformat' => $survey->introformat,
                'id' => $survey->id,
            ], $this->cm->id)
            : '';
        $data->courseunit = $survey->courseunit !== null && $survey->courseunit !== ''
            ? format_string($survey->courseunit) : null;
        $data->teachername = null;
        if ($survey->teacherid) {
            $teacher = \core_user::get_user($survey->teacherid);
            if ($teacher) {
                $data->teachername = fullname($teacher);
            }
        }
        $data->statuslabel = get_string(
            $status->get_string_identifier(),
            'mod_satisfactionsurvey'
        );
        $data->statusclass = $status->get_badge_class();
        $data->anonymous = (bool) $survey->anonymous;
        $data->showanonymousdraftnotice = $data->anonymous
            && $survey->draftmode === survey::DRAFT_SERVER;
        // The activity name belongs to Moodle's native activity header. This
        // card exists only when it has useful privacy or management content.
        $data->showdashboardreturn = $this->dashboardreturnurl !== '';
        $data->dashboardurl = $this->dashboardreturnurl;
        $data->showheadercard = $data->anonymous || $this->canmanage || $this->canpreview
            || $data->showdashboardreturn;
        $data->mandatory = (bool) $survey->mandatory;
        $data->opendate = $survey->opendate > 0 ? userdate($survey->opendate) : null;
        $data->closedate = $survey->closedate > 0 ? userdate($survey->closedate) : null;
        $data->openlabel = get_string($survey->opendate > time()
            ? 'activitydate:opens' : 'activitydate:opened', 'course');
        $data->hasdates = (bool) ($data->opendate || $data->closedate);
        $data->questioncount = $this->questioncount;
        $data->hasrequired = $this->hasrequired;
        $data->canmanage = $this->canmanage;
        $data->canpreview = $this->canpreview;
        $data->showmanagerfooter = $this->canmanage || $this->canpreview
            || $data->showdashboardreturn;
        $data->completed = $this->completed;
        $draftstrings = [
            survey::DRAFT_NONE => 'draftmode_none',
            survey::DRAFT_BROWSER => 'draftmode_browser',
            survey::DRAFT_SERVER => 'draftmode_server',
        ];
        $data->draftmodelabel = get_string(
            $draftstrings[$survey->draftmode] ?? 'draftmode_browser',
            'mod_satisfactionsurvey'
        );

        $navigationparams = ['id' => $this->cm->id];
        if ($this->dashboardreturnurl !== '') {
            $navigationparams['returnurl'] = $this->dashboardreturnurl;
        }
        $data->editurl = (new moodle_url(
            '/mod/satisfactionsurvey/edit.php',
            $navigationparams
        ))->out(false);
        $data->reportsurl = (new moodle_url(
            '/mod/satisfactionsurvey/reports.php',
            $navigationparams
        ))->out(false);
        $data->previewurl = (new moodle_url(
            '/mod/satisfactionsurvey/view.php',
            ['preview' => 1] + $navigationparams
        ))->out(false);
        $data->pendingurl = (new moodle_url('/mod/satisfactionsurvey/pending.php', [
            'returnurl' => (new moodle_url('/course/view.php', ['id' => $this->cm->course]))->out(false),
        ]))->out(false);

        $data->showcompletednotice = !$this->canmanage && $this->completed
            && (bool) $survey->singleresponse;
        $data->shownotacceptingnotice = !$this->canmanage && $this->cansubmit
            && !$data->showcompletednotice && !$survey->accepts_responses();
        $data->shownoquestions = $this->canmanage && $this->questioncount === 0;
        return $data;
    }
}
