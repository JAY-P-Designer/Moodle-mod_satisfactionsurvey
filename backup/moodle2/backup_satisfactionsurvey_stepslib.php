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

/**
 * Backup structure step for mod_satisfactionsurvey.
 *
 * Structure: satisfactionsurvey (+groups) -> questions -> options
 *            and, when $userinfo is requested: -> responses -> answers,
 *            plus top-level completed (participation) and draft branches.
 *
 * Anonymity note: response.userid is always backed up as stored (0 for
 * anonymous surveys) and is therefore never annotated via
 * add_related_files/annotate_ids for anonymous responses - there is no user
 * to annotate. The completed table IS annotated, since it always carries a
 * real userid (that is its purpose: tracking participation without content).
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_satisfactionsurvey_activity_structure_step extends backup_activity_structure_step {
    /**
     * Define the backup structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        // Root element: satisfactionsurvey.
        $survey = new backup_nested_element('satisfactionsurvey', ['id'], [
            'name', 'intro', 'introformat', 'categoryid', 'courseunit',
            'teacherid', 'status', 'opendate', 'blockdate', 'closedate',
            'mandatory', 'blockscope', 'singleresponse', 'anonymous', 'draftmode', 'audience',
            'availability', 'showondashboard', 'completionsubmit', 'timecreated', 'timemodified',
            'usermodified',
        ]);

        // Audience groups.
        $groups = new backup_nested_element('groups');
        $group = new backup_nested_element('group', ['id'], ['groupid']);

        // Questions and their options.
        $questions = new backup_nested_element('questions');
        $question = new backup_nested_element('question', ['id'], [
            'qtype', 'name', 'description', 'descriptionformat', 'helptext',
            'placeholder', 'sectionname', 'required', 'sortorder', 'config',
            'timecreated', 'timemodified',
        ]);
        $options = new backup_nested_element('options');
        $option = new backup_nested_element('option', ['id'], [
            'label', 'value', 'sortorder',
        ]);

        // Responses and answers (user data only).
        $responses = new backup_nested_element('responses');
        $response = new backup_nested_element('response', ['id'], [
            'userid', 'anonhash', 'ip', 'timecreated',
        ]);
        $answers = new backup_nested_element('answers');
        $answer = new backup_nested_element('answer', ['id'], [
            'questionid', 'value', 'numericvalue',
        ]);

        // Participation records (user data only).
        $completedwrap = new backup_nested_element('completed_records');
        $completed = new backup_nested_element('completed', ['id'], [
            'userid', 'timecompleted',
        ]);

        // Provisional server-side drafts (user data only).
        $draftswrap = new backup_nested_element('draft_records');
        $draft = new backup_nested_element('draft', ['id'], [
            'userid', 'data', 'timecreated', 'timemodified',
        ]);

        // Build the tree.
        $survey->add_child($groups);
        $groups->add_child($group);

        $survey->add_child($questions);
        $questions->add_child($question);
        $question->add_child($options);
        $options->add_child($option);

        $survey->add_child($responses);
        $responses->add_child($response);
        $response->add_child($answers);
        $answers->add_child($answer);

        $survey->add_child($completedwrap);
        $completedwrap->add_child($completed);

        $survey->add_child($draftswrap);
        $draftswrap->add_child($draft);

        // Define sources.
        $survey->set_source_table(
            'satisfactionsurvey',
            ['id' => backup::VAR_ACTIVITYID]
        );
        $group->set_source_table(
            'satisfactionsurvey_group',
            ['surveyid' => backup::VAR_PARENTID]
        );
        $question->set_source_table(
            'satisfactionsurvey_question',
            ['surveyid' => backup::VAR_PARENTID],
            'sortorder ASC'
        );
        $option->set_source_table(
            'satisfactionsurvey_option',
            ['questionid' => backup::VAR_PARENTID],
            'sortorder ASC'
        );

        if ($userinfo) {
            $response->set_source_table(
                'satisfactionsurvey_response',
                ['surveyid' => backup::VAR_PARENTID]
            );
            $answer->set_source_table(
                'satisfactionsurvey_answer',
                ['responseid' => backup::VAR_PARENTID]
            );
            $completed->set_source_table(
                'satisfactionsurvey_completed',
                ['surveyid' => backup::VAR_PARENTID]
            );
            $draft->set_source_table(
                'satisfactionsurvey_draft',
                ['surveyid' => backup::VAR_PARENTID]
            );
        }

        // Define id annotations.
        $survey->annotate_ids('user', 'teacherid');
        $survey->annotate_ids('user', 'usermodified');
        $group->annotate_ids('group', 'groupid');
        if ($userinfo) {
            // Only identified responses carry a real userid; annotate_ids
            // is a no-op for the 0 rows of anonymous responses.
            $response->annotate_ids('user', 'userid');
            $completed->annotate_ids('user', 'userid');
            $draft->annotate_ids('user', 'userid');
        }

        $survey->annotate_files('mod_satisfactionsurvey', 'intro', null);

        return $this->prepare_activity_structure($survey);
    }
}
