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

use cache;
use mod_satisfactionsurvey\entity\answer;
use mod_satisfactionsurvey\entity\survey;
use mod_satisfactionsurvey\entity\value\survey_status;
use mod_satisfactionsurvey\local\question_type_registry;
use mod_satisfactionsurvey\local\choice_scoring;
use mod_satisfactionsurvey\entity\value\question_type;
use mod_satisfactionsurvey\question\teacher as teacher_question;
use mod_satisfactionsurvey\repository\completion_repository;
use mod_satisfactionsurvey\repository\question_repository;

/**
 * Survey analytics: per-question aggregation (delegated to the question
 * type strategies), participation, indicators and Chart.js payloads.
 *
 * All statistics are computed in PHP from a single indexed answer scan, so
 * results are byte-identical on MySQL, MariaDB and PostgreSQL (the sample
 * standard deviation uses Welford's algorithm in the strategies). Results
 * are cached per survey in the surveystats MUC definition.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class statistics_service {
    /** @var audience_service|null Shared audience resolver for this request. */
    private ?audience_service $audiences = null;

    /** @var array<string, survey[]> Filtered survey sets reused during this request. */
    private array $filteredsurveyscache = [];

    /** @var array<int, int> Audience sizes already resolved during this request. */
    private array $invitedcountcache = [];

    /** @var array<int, int> Completion totals already loaded during this request. */
    private array $completedcountcache = [];

    /** @var array<string, array[]> Course breakdowns reused during this request. */
    private array $coursebreakdowncache = [];

    /**
     * Full statistics of one survey (cached).
     *
     * @param survey $survey The survey.
     * @return array {responsecount, invited, participationrate,
     *                questions: [{id, name, qtype, stats}]}.
     */
    public function get_survey_statistics(survey $survey): array {
        $muc = cache::make('mod_satisfactionsurvey', 'surveystats');
        $cached = $muc->get($survey->id);
        if (is_array($cached) && ($cached['scoringversion'] ?? 0) === 2) {
            return $cached;
        }

        $questions = (new question_repository())->get_by_survey($survey->id);
        $answersbyquestion = $this->load_scored_answers($survey->id, $questions);

        $questionstats = [];
        foreach ($questions as $question) {
            if (!question_type_registry::is_valid($question->qtype)) {
                continue;
            }
            $strategy = question_type_registry::get($question->qtype);
            $questionstats[] = [
                'id' => $question->id,
                'name' => format_string($question->name),
                'qtype' => $question->qtype,
                'isnumeric' => $question->type()->is_numeric() || choice_scoring::option_map($question) !== null,
                'ratingmax' => $this->rating_maximum($question),
                'stats' => $strategy->aggregate(
                    $answersbyquestion[$question->id] ?? []
                ),
            ];
        }

        $responsecount = (new \mod_satisfactionsurvey\repository\response_repository())
            ->count_by_survey($survey->id);
        $invited = $this->count_invited($survey);
        $completedcount = (new completion_repository())->count_by_survey($survey->id);

        $result = [
            'scoringversion' => 2,
            'responsecount' => $responsecount,
            'completedcount' => $completedcount,
            'invited' => $invited,
            'participationrate' => $invited > 0
                ? round(($completedcount / $invited) * 100, 1) : null,
            'questions' => $questionstats,
        ];
        $muc->set($survey->id, $result);
        return $result;
    }

    /**
     * Headline indicators for the reports page and PDF export.
     *
     * @param survey $survey The survey.
     * @return array[] Each: label, value.
     */
    public function get_indicators(survey $survey): array {
        $stats = $this->get_survey_statistics($survey);
        $count = 0;
        $mean = 0.0;
        $m2 = 0.0;
        $best = null;
        $worst = null;
        foreach ($stats['questions'] as $question) {
            $group = $question['stats'];
            if (!$question['isnumeric'] || ($group['mean'] ?? null) === null || !$group['count']) {
                continue;
            }
            // Merge Welford moments: includes unequal answer counts and between-question variation.
            $n = (int) $group['count'];
            $groupmean = $group['mean_unrounded'] ?? $group['mean'];
            $groupm2 = $group['m2'] ?? (($n - 1) * ($group['stddev'] ?? 0) ** 2);
            $delta = $groupmean - $mean;
            $total = $count + $n;
            $m2 += $groupm2 + $delta * $delta * $count * $n / $total;
            $mean += $delta * $n / $total;
            $count = $total;
            if ($best === null || $group['mean'] > $best['stats']['mean']) {
                $best = $question;
            }
            if ($worst === null || $group['mean'] < $worst['stats']['mean']) {
                $worst = $question;
            }
        }
        $globalmean = $count ? round($mean, 2) : null;
        $globalstddev = $count ? round($count > 1 ? sqrt(max(0.0, $m2) / ($count - 1)) : 0.0, 2) : null;

        $dash = '';
        return [
            ['label' => get_string('ind_participation', 'mod_satisfactionsurvey'),
             'value' => $stats['participationrate'] !== null
                 ? $stats['participationrate'] . '%' : $dash],
            ['label' => get_string('ind_responses', 'mod_satisfactionsurvey'),
             'value' => (string) $stats['responsecount']],
            ['label' => get_string('ind_mean', 'mod_satisfactionsurvey'),
             'description' => get_string('report_mean_help', 'mod_satisfactionsurvey'),
             'value' => $globalmean !== null ? number_format($globalmean, 2) : $dash],
            ['label' => get_string('ind_stddev', 'mod_satisfactionsurvey'),
             'description' => get_string('report_stddev_help', 'mod_satisfactionsurvey'),
             'value' => $globalstddev !== null ? number_format($globalstddev, 2) : $dash],
            ['label' => get_string('ind_best', 'mod_satisfactionsurvey'),
             'description' => get_string('report_best_help', 'mod_satisfactionsurvey'),
             'value' => $best !== null ? shorten_text($best['name'], 40) : $dash],
            ['label' => get_string('ind_worst', 'mod_satisfactionsurvey'),
             'description' => get_string('report_worst_help', 'mod_satisfactionsurvey'),
             'value' => $worst !== null ? shorten_text($worst['name'], 40) : $dash],
        ];
    }

    /**
     * Chart.js payload consumed by amd/src/reports.js AND by the reports
     * page renderable, guaranteeing canvas ids always match.
     *
     * @param survey $survey The survey.
     * @return array[] Each: canvasid, title, charttype, labels(json), datasets(json).
     */
    public function get_chart_payload(survey $survey): array {
        $stats = $this->get_survey_statistics($survey);
        $charts = [];

        // 1. Participation doughnut.
        $pending = max(0, ($stats['invited'] ?? 0) - $stats['completedcount']);
        // Avoid a zero/zero doughnut on a new survey; the page displays a
        // clear empty state instead.
        if (($stats['responsecount'] ?? 0) > 0 || ($stats['invited'] ?? 0) > 0) {
            $charts[] = $this->chart(
                'chart-participation',
                get_string('chart_participation', 'mod_satisfactionsurvey'),
                'doughnut',
                [get_string('ind_responses', 'mod_satisfactionsurvey'),
                 get_string('pendingtitle', 'mod_satisfactionsurvey')],
                [['label' => '', 'values' => [$stats['completedcount'], $pending]]]
            );
        }

        // 2/3. Per-question means: bar + radar.
        $meanlabels = [];
        $meanvalues = [];
        foreach ($stats['questions'] as $question) {
            if ($question['isnumeric'] && $question['stats']['mean'] !== null) {
                $meanlabels[] = shorten_text($question['name'], 30);
                $meanvalues[] = $question['stats']['mean'];
            }
        }
        if ($meanvalues) {
            $series = [['label' => get_string('ind_mean', 'mod_satisfactionsurvey'),
                'values' => $meanvalues]];
            $charts[] = $this->chart(
                'chart-averages',
                get_string('chart_averages', 'mod_satisfactionsurvey'),
                'bar',
                $meanlabels,
                $series
            );
            if (count($meanvalues) >= 3) {
                $charts[] = $this->chart(
                    'chart-radar',
                    get_string('chart_radar', 'mod_satisfactionsurvey'),
                    'radar',
                    $meanlabels,
                    $series
                );
            }
        }

        // Teacher selection is a first-class report dimension. Show both
        // how many submissions selected each teacher and, when the survey
        // also contains numeric/Likert answers, the overall average of those
        // ratings grouped by the selected teacher.
        foreach ($this->get_teacher_analytics($survey, $stats) as $teacherchart) {
            $charts[] = $teacherchart;
        }

        // 4. Distribution of the first scale/stars question.
        foreach ($stats['questions'] as $question) {
            $distribution = $question['stats']['distribution'] ?? null;
            if ($question['isnumeric'] && is_array($distribution) && $distribution) {
                $charts[] = $this->chart(
                    'chart-distribution',
                    get_string(
                        'chart_distribution',
                        'mod_satisfactionsurvey',
                        shorten_text($question['name'], 30)
                    ),
                    'bar',
                    array_map('strval', array_keys($distribution)),
                    [['label' => get_string('ind_responses', 'mod_satisfactionsurvey'),
                    'values' => array_values($distribution)]]
                );
                break;
            }
        }

        // 5. First choice-based distribution as a pie.
        foreach ($stats['questions'] as $question) {
            $distribution = $question['stats']['distribution'] ?? null;
            if (
                (!$question['isnumeric'] || in_array(
                    $question['qtype'],
                    [question_type::SINGLECHOICE, question_type::DROPDOWN],
                    true
                ))
                    && $question['qtype'] !== \mod_satisfactionsurvey\entity\value\question_type::TEACHER
                    && is_array($distribution) && $distribution
            ) {
                $charts[] = $this->chart(
                    'chart-choices',
                    shorten_text($question['name'], 40),
                    'pie',
                    array_map('strval', array_keys($distribution)),
                    [['label' => '', 'values' => array_values($distribution)]]
                );
                break;
            }
        }

        // 6. Responses over time (area).
        $timeline = $this->response_timeline($survey->id);
        if ($timeline) {
            $charts[] = $this->chart(
                'chart-timeline',
                get_string('chart_timeline', 'mod_satisfactionsurvey'),
                'area',
                array_keys($timeline),
                [['label' => get_string('ind_responses', 'mod_satisfactionsurvey'),
                'values' => array_values($timeline)]]
            );
        }

        return $charts;
    }

    /**
     * Charts associated with every dynamic teacher question.
     *
     * @param survey $survey Survey.
     * @param array $stats Result of get_survey_statistics().
     * @return array[] Chart payloads.
     */
    private function get_teacher_analytics(survey $survey, array $stats): array {
        $teacherquestions = array_values(array_filter(
            $stats['questions'],
            static fn(array $question): bool =>
            $question['qtype'] === \mod_satisfactionsurvey\entity\value\question_type::TEACHER
        ));
        if (!$teacherquestions) {
            return [];
        }

        $questions = (new question_repository())->get_by_survey($survey->id);
        $answersbyquestion = $this->load_scored_answers($survey->id, $questions);
        $charts = [];
        foreach ($teacherquestions as $teacherquestion) {
            $distribution = $teacherquestion['stats']['distribution'] ?? [];
            if ($distribution) {
                $charts[] = $this->chart(
                    'chart-teacher-distribution-' . $teacherquestion['id'],
                    get_string('chart_teacher_distribution', 'mod_satisfactionsurvey'),
                    'pie',
                    array_keys($distribution),
                    [['label' => get_string('ind_responses', 'mod_satisfactionsurvey'),
                      'values' => array_values($distribution)]]
                );
            }

            $responseowners = [];
            foreach ($answersbyquestion[$teacherquestion['id']] ?? [] as $answer) {
                $selections = teacher_question::decode_value($answer->value);
                if ($selections) {
                    $responseowners[$answer->responseid] = $selections;
                }
            }
            if (!$responseowners) {
                continue;
            }

            $ratingquestionids = [];
            foreach ($stats['questions'] as $questionstats) {
                if (($questionstats['ratingmax'] ?? null) !== null) {
                    $ratingquestionids[(int) $questionstats['id']] = true;
                }
            }

            $totals = [];
            $counts = [];
            foreach ($answersbyquestion as $questionid => $answers) {
                if (!isset($ratingquestionids[(int) $questionid])) {
                    continue;
                }
                foreach ($answers as $answer) {
                    if ($answer->numericvalue === null || !isset($responseowners[$answer->responseid])) {
                        continue;
                    }
                    foreach ($responseowners[$answer->responseid] as $selection) {
                        $key = $selection['teacherid'] . '|' . $selection['mode'];
                        $totals[$key] = ($totals[$key] ?? 0.0) + (float) $answer->numericvalue;
                        $counts[$key] = ($counts[$key] ?? 0) + 1;
                    }
                }
            }
            if (!$counts) {
                continue;
            }

            $teacherids = [];
            foreach (array_keys($counts) as $key) {
                [$teacherid] = explode('|', $key, 2);
                $teacherids[(int) $teacherid] = true;
            }
            $labelsbyid = (new course_teacher_service())
                ->get_labels_for_userids(array_keys($teacherids));
            $labels = [];
            $averages = [];
            foreach ($counts as $key => $count) {
                [$teacherid, $mode] = explode('|', $key, 2);
                $name = $labelsbyid[(int) $teacherid]
                    ?? get_string('teacherunavailable', 'mod_satisfactionsurvey', $teacherid);
                $modality = teacher_question::modality_label($mode);
                $labels[] = $modality === '' ? $name : $name . ' (' . $modality . ')';
                $averages[] = round($totals[$key] / $count, 2);
            }
            $charts[] = $this->chart(
                'chart-teacher-average-' . $teacherquestion['id'],
                get_string('chart_teacher_averages', 'mod_satisfactionsurvey'),
                'bar',
                $labels,
                [['label' => get_string('ind_mean', 'mod_satisfactionsurvey'),
                  'values' => $averages]]
            );
        }
        return $charts;
    }

    /**
     * Users invited to a survey: audience members with the submit capability
     * excluding exempt users.
     *
     * @param survey $survey The survey.
     * @return int
     */
    public function count_invited(survey $survey): int {
        if (array_key_exists($survey->id, $this->invitedcountcache)) {
            return $this->invitedcountcache[$survey->id];
        }
        $this->audiences ??= new audience_service();
        $this->invitedcountcache[$survey->id] = $this->audiences->count($survey);
        return $this->invitedcountcache[$survey->id];
    }

    /**
     * Count distinct students who completed at least one of the surveys.
     *
     * Each student counts once, however many of the surveys they answered.
     * Completion rows record who answered without linking to the answers,
     * so anonymous surveys are included too. Deleted accounts are ignored.
     *
     * @param survey[] $surveys Surveys in the current filtered view.
     * @return int Number of distinct respondents.
     */
    public function count_unique_respondents(array $surveys): int {
        global $DB;

        $ids = array_values(array_unique(array_map(
            static fn(survey $survey): int => (int) $survey->id,
            $surveys
        )));
        $users = [];
        foreach (array_chunk($ids, 5000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'uniq');
            $userids = $DB->get_fieldset_sql(
                "SELECT DISTINCT c.userid
                   FROM {satisfactionsurvey_completed} c
                   JOIN {user} u ON u.id = c.userid AND u.deleted = 0
                  WHERE c.surveyid $insql",
                $params
            );
            foreach ($userids as $userid) {
                $users[(int) $userid] = true;
            }
        }
        return count($users);
    }

    /**
     * Completion totals for a survey set, loaded in one grouped query and
     * retained for the rest of the request.
     *
     * @param survey[] $surveys Surveys keyed by id or in a numeric array.
     * @return array<int, int> surveyid => completed responses.
     */
    public function get_completed_counts(array $surveys): array {
        global $DB;

        $ids = array_values(array_unique(array_map(
            static fn(survey $survey): int => (int) $survey->id,
            $surveys
        )));
        $missing = array_values(array_filter(
            $ids,
            fn(int $id): bool => !array_key_exists($id, $this->completedcountcache)
        ));

        if ($missing) {
            foreach ($missing as $id) {
                $this->completedcountcache[$id] = 0;
            }
            [$insql, $params] = $DB->get_in_or_equal($missing, SQL_PARAMS_NAMED, 'completed');
            $records = $DB->get_records_sql(
                "SELECT surveyid, COUNT(id) AS completed
                   FROM {satisfactionsurvey_completed}
                  WHERE surveyid $insql
               GROUP BY surveyid",
                $params
            );
            foreach ($records as $record) {
                $this->completedcountcache[(int) $record->surveyid] = (int) $record->completed;
            }
        }

        $counts = [];
        foreach ($ids as $id) {
            $counts[$id] = $this->completedcountcache[$id] ?? 0;
        }
        return $counts;
    }

    /**
     * Question ranking of one survey: numeric questions ordered by mean.
     *
     * @param survey $survey The survey.
     * @return array[] Each: position, name, mean, count.
     */
    public function get_question_ranking(survey $survey): array {
        $stats = $this->get_survey_statistics($survey);
        $rankable = [];
        foreach ($stats['questions'] as $question) {
            if ($question['isnumeric'] && $question['stats']['mean'] !== null) {
                $rankable[] = $question;
            }
        }
        usort($rankable, static fn(array $a, array $b): int =>
            $b['stats']['mean'] <=> $a['stats']['mean']);
        $rows = [];
        foreach ($rankable as $index => $question) {
            $rows[] = [
                'position' => $index + 1,
                'name' => $question['name'],
                'mean' => number_format($question['stats']['mean'], 2),
                'count' => $question['stats']['count'],
            ];
        }
        return $rows;
    }

    /**
     * Surveys matching the dashboard filters.
     *
     * @param \stdClass $filters filter_form::get_filters() object.
     * @return survey[] Keyed by id (audience groups not hydrated - not
     *                  needed for aggregate views).
     */
    public function get_filtered_surveys(\stdClass $filters): array {
        global $DB;
        $cachekey = $this->filters_cache_key($filters);
        if (array_key_exists($cachekey, $this->filteredsurveyscache)) {
            return $this->filteredsurveyscache[$cachekey];
        }
        $where = ['1 = 1'];
        $params = [];
        if (!empty($filters->periodid)) {
            // Period = top-level category: match courses whose category is
            // the period itself OR any descendant of it.
            $periodcat = \core_course_category::get((int) $filters->periodid, IGNORE_MISSING);
            if ($periodcat) {
                $childids = array_keys($periodcat->get_all_children_ids());
                $childids[] = (int) $filters->periodid;
                [$pinsql, $pparams] = $DB->get_in_or_equal($childids, SQL_PARAMS_NAMED, 'per');
                $where[] = "c.category $pinsql";
                $params += $pparams;
            }
        }
        if (!empty($filters->categoryid)) {
            // Include the selected category itself AND every descendant
            // category, however many levels deep - a category can contain
            // subcategories which themselves contain further subcategories,
            // and courses anywhere in that subtree should match.
            $selectedcat = \core_course_category::get((int) $filters->categoryid, IGNORE_MISSING);
            if ($selectedcat) {
                $catids = array_keys($selectedcat->get_all_children_ids());
                $catids[] = (int) $filters->categoryid;
                [$catinsql, $catparams] = $DB->get_in_or_equal($catids, SQL_PARAMS_NAMED, 'cat');
                $where[] = "c.category $catinsql";
                $params += $catparams;
            } else {
                // Category no longer exists - match nothing rather than
                // silently ignoring an invalid filter.
                $where[] = 'c.category = :categoryid';
                $params['categoryid'] = (int) $filters->categoryid;
            }
        }
        if (!empty($filters->courseid)) {
            $where[] = 's.course = :courseid';
            $params['courseid'] = (int) $filters->courseid;
        }
        if (!empty($filters->surveyid)) {
            $where[] = 's.id = :surveyid';
            $params['surveyid'] = (int) $filters->surveyid;
        }
        if (!empty($filters->courseunit)) {
            $where[] = 's.courseunit = :courseunit';
            $params['courseunit'] = $filters->courseunit;
        }
        if (!empty($filters->teacherid)) {
            $where[] = 's.teacherid = :teacherid';
            $params['teacherid'] = (int) $filters->teacherid;
        }
        if (!empty($filters->year)) {
            $params['yearstart'] = make_timestamp((int) $filters->year, 1, 1);
            $params['yearend'] = make_timestamp((int) $filters->year + 1, 1, 1);
            $where[] = 's.opendate >= :yearstart AND s.opendate < :yearend';
        }
        if (isset($filters->status) && (int) $filters->status >= 0) {
            $where[] = 's.status = :status';
            $params['status'] = (int) $filters->status;
        }
        if (!empty($filters->datefrom)) {
            $where[] = 's.opendate >= :datefrom';
            $params['datefrom'] = (int) $filters->datefrom;
        }
        if (!empty($filters->dateto)) {
            $where[] = 's.opendate <= :dateto';
            $params['dateto'] = (int) $filters->dateto;
        }
        $sql = "SELECT s.* FROM {satisfactionsurvey} s
                  JOIN {course} c ON c.id = s.course
                 WHERE " . implode(' AND ', $where) . "
              ORDER BY s.opendate DESC, s.id DESC";
        $surveys = [];
        foreach ($DB->get_records_sql($sql, $params) as $record) {
            $surveys[(int) $record->id] = survey::from_record($record);
        }
        $this->filteredsurveyscache[$cachekey] = $surveys;
        return $surveys;
    }

    /**
     * Dashboard KPI cards for a filtered survey set.
     *
     * Per-user counters (pending/blocked/unblocked) are audience-aware and
     * therefore iterate the blocking surveys; the iteration is capped so a
     * pathological filter can never stall the dashboard. Invited counts use
     * count_enrolled() with the submit capability (group-audience refinement
     * is intentionally skipped here for speed - the per-survey reports remain
     * exact).
     *
     * @param \stdClass $filters filter_form::get_filters() object.
     * @return array[] Eight cards: icon, label, value, colorclass.
     */
    public function get_dashboard_kpis(\stdClass $filters): array {
        global $DB;
        $surveys = $this->get_filtered_surveys($filters);
        $cap = 500;
        $keepblock = (bool) get_config('mod_satisfactionsurvey', 'keepblockafterclose');

        $totalsurveys = count($surveys);
        $courses = [];
        // NOTE: "Unidade Curricular" is a free-text field an admin can
        // optionally type per survey; in practice it is left blank far
        // more often than not (see the survey table's own "-" placeholder
        // for it), so a KPI counting distinct values here rarely reflects
        // anything meaningful about the platform - removed on request
        // rather than showing a count that has no real effect/relevance.
        foreach ($surveys as $survey) {
            $courses[$survey->course] = true;
        }

        // Completed counts in one grouped query, shared with the table and
        // course breakdown when those are built later in the same request.
        $completedmap = $this->get_completed_counts($surveys);

        $invitedtotal = 0;
        $completedtotal = 0;
        $pendingtotal = 0;
        $blockedusers = [];
        $blockinvited = [];
        $processed = 0;
        foreach ($surveys as $survey) {
            if (++$processed > $cap) {
                break;
            }
            $completed = $completedmap[$survey->id] ?? 0;
            $completedtotal += $completed;
            $invited = $this->count_invited($survey);
            $invitedtotal += $invited;
            $pendingtotal += max(0, $invited - $completed);

            if ($survey->is_blocking($keepblock)) {
                foreach (
                    \mod_satisfactionsurvey\local\notification_helper::get_uncompleted_recipients($survey) as $userid
                ) {
                    $blockedusers[$userid] = true;
                }
                foreach (
                    $DB->get_fieldset_select(
                        'satisfactionsurvey_completed',
                        'userid',
                        'surveyid = :sid',
                        ['sid' => $survey->id]
                    ) as $userid
                ) {
                    $blockinvited[(int) $userid] = true;
                }
            }
        }
        $uniquerespondents = $this->count_unique_respondents($surveys);
        $blocked = count($blockedusers);
        $unblocked = count(array_diff_key($blockinvited, $blockedusers));
        $participation = $invitedtotal > 0
            ? round(($completedtotal / $invitedtotal) * 100, 1) . '%'
            : '';

        return [
            ['icon' => 'fa-clipboard-list', 'colorclass' => 'primary',
             'label' => get_string('kpi_totalsurveys', 'mod_satisfactionsurvey'),
             'value' => (string) $totalsurveys],
            ['icon' => 'fa-graduation-cap', 'colorclass' => 'info',
             'label' => get_string('kpi_totalcourses', 'mod_satisfactionsurvey'),
             'value' => (string) count($courses)],
            ['icon' => 'fa-chart-pie', 'colorclass' => 'success',
             'label' => get_string('ind_participation', 'mod_satisfactionsurvey'),
             'value' => $participation, 'featured' => true],
            ['icon' => 'fa-hourglass-half', 'colorclass' => 'warning',
             'label' => get_string('kpi_pending', 'mod_satisfactionsurvey'),
             'value' => (string) $pendingtotal],
            ['icon' => 'fa-circle-check', 'colorclass' => 'success',
             'label' => get_string('kpi_responded', 'mod_satisfactionsurvey'),
             'value' => (string) $completedtotal,
             'hint' => get_string('kpi_responded_hint', 'mod_satisfactionsurvey')],
            ['icon' => 'fa-user-check', 'colorclass' => 'info',
             'label' => get_string('kpi_uniquerespondents', 'mod_satisfactionsurvey'),
             'value' => (string) $uniquerespondents,
             'hint' => get_string('kpi_uniquerespondents_hint', 'mod_satisfactionsurvey')],
            ['icon' => 'fa-lock', 'colorclass' => 'danger',
             'label' => get_string('kpi_blocked', 'mod_satisfactionsurvey'),
             'value' => (string) $blocked],
            ['icon' => 'fa-lock-open', 'colorclass' => 'secondary',
             'label' => get_string('kpi_unblocked', 'mod_satisfactionsurvey'),
             'value' => (string) $unblocked],
        ];
    }

    /**
     * Per-course breakdown: how many surveys exist in each course matching
     * the current filters, with the aggregated participation indicator.
     *
     * @param \stdClass $filters filter_form::get_filters() object.
     * @return array[] Course-level metrics ordered by survey count, then name.
     */
    public function get_course_breakdown(\stdClass $filters): array {
        $cachekey = $this->filters_cache_key($filters);
        if (array_key_exists($cachekey, $this->coursebreakdowncache)) {
            return $this->coursebreakdowncache[$cachekey];
        }
        $surveys = $this->get_filtered_surveys($filters);
        $bycourse = [];
        foreach ($surveys as $survey) {
            $bycourse[$survey->course]['surveys'][] = $survey;
        }
        if (!$bycourse) {
            $this->coursebreakdowncache[$cachekey] = [];
            return [];
        }

        $rows = [];
        $completedcounts = $this->get_completed_counts($surveys);
        foreach ($bycourse as $courseid => $data) {
            $completed = 0;
            $invited = 0;
            foreach ($data['surveys'] as $breakdownsurvey) {
                $surveycompleted = (int) ($completedcounts[$breakdownsurvey->id] ?? 0);
                $completed += $surveycompleted;
                $invited += $this->count_invited($breakdownsurvey);
            }
            $course = get_course((int) $courseid);
            $participation = $invited > 0 ? round(($completed / $invited) * 100, 1) : 0;
            $rows[] = [
                'courseid' => (int) $courseid,
                'coursename' => (int) $courseid === (int) SITEID
                    ? get_string('sitewide_destination', 'mod_satisfactionsurvey')
                    : format_string($course->fullname),
                'courseshortname' => (int) $courseid === (int) SITEID
                    ? ''
                    : format_string($course->shortname),
                'surveycount' => count($data['surveys']),
                'avgparticipation' => $participation,
                'participationclass' => $participation >= 75
                    ? 'success' : ($participation >= 50 ? 'warning' : 'danger'),
            ];
        }
        usort($rows, static fn(array $a, array $b): int =>
            $b['surveycount'] <=> $a['surveycount'] ?: strcmp($a['coursename'], $b['coursename']));
        $this->coursebreakdowncache[$cachekey] = $rows;
        return $rows;
    }

    /**
     * Stable request-local key for a dashboard filter object.
     *
     * @param \stdClass $filters Dashboard filters.
     * @return string
     */
    private function filters_cache_key(\stdClass $filters): string {
        $values = get_object_vars($filters);
        ksort($values);
        return sha1(serialize($values));
    }

    /**
     * Analytics section for the dashboard: status, completion, participation
     * bands, scope, top courses and an aggregate response timeline. Every
     * definition is derived from the exact filtered survey set used by the
     * KPI cards, so changing a dashboard filter updates the whole story.
     *
     * @param \stdClass $filters filter_form::get_filters() object.
     * @return array[] Chart definitions (same wire format as get_report_data).
     */
    /**
     * Overall Satisfaction Index: a single headline 0-100% score derived
     * from every scored (fixed-scale) answer across the filtered
     * surveys - the one number an executive dashboard should lead with,
     * distinct from the survey-count/participation metrics the rest of
     * the KPIs already cover. Fixed scales and recognised scored choices are
     * included (each normalised against its own known fixed maximum before averaging); yesno (boolean, not a graded
     * scale) and numeric (an arbitrary, uncapped range with no single
     * correct normalisation) are deliberately excluded rather than
     * risking a misleading blended score.
     *
     * @param \stdClass $filters filter_form::get_filters() object.
     * @return array {score: float|null, label: string, colorclass: string,
     *               samplesize: int} - score is null (label "Sem dados
     *               suficientes") when no scored answers exist yet.
     */
    public function get_satisfaction_index(\stdClass $filters): array {
        global $DB;
        $surveys = $this->get_filtered_surveys($filters);

        if (!$surveys) {
            return $this->build_satisfaction_index_result(null, 0);
        }

        // Three bulk reads, independent of survey count; do not resolve audiences for a score-only KPI.
        [$surveysql, $params] = $DB->get_in_or_equal(array_keys($surveys), SQL_PARAMS_NAMED, 'sat_s');
        [$typesql, $typeparams] = $DB->get_in_or_equal([question_type::SCALE5, question_type::SCALE10,
            question_type::STARS, question_type::LIKERT, question_type::SINGLECHOICE,
            question_type::DROPDOWN], SQL_PARAMS_NAMED, 'sat_t');
        $records = $DB->get_records_sql("SELECT q.* FROM {satisfactionsurvey_question} q
            WHERE q.surveyid $surveysql AND q.qtype $typesql", $params + $typeparams);
        if (!$records) {
            return $this->build_satisfaction_index_result(null, 0);
        }
        [$questionsql, $questionparams] = $DB->get_in_or_equal(array_keys($records), SQL_PARAMS_NAMED, 'sat_q');
        $options = [];
        foreach (
            $DB->get_records_select(
                'satisfactionsurvey_option',
                "questionid $questionsql",
                $questionparams,
                'questionid ASC, sortorder ASC, id ASC'
            ) as $record
        ) {
            $options[(int) $record->questionid][] = \mod_satisfactionsurvey\entity\question_option::from_record($record);
        }
        $questions = [];
        foreach ($records as $id => $record) {
            $question = \mod_satisfactionsurvey\entity\question::from_record($record, $options[$id] ?? []);
            $max = $this->rating_maximum($question);
            if ($max !== null && $max > 0) {
                $questions[$id] = ['max' => $max,
                    'map' => choice_scoring::option_map($question)];
            }
        }
        $sum = 0.0;
        $count = 0;
        $rows = $DB->get_recordset_sql("SELECT a.id, a.questionid, a.value, a.numericvalue
            FROM {satisfactionsurvey_answer} a
            JOIN {satisfactionsurvey_response} r ON r.id = a.responseid
            JOIN {satisfactionsurvey_question} q ON q.id = a.questionid AND q.surveyid = r.surveyid
            WHERE r.surveyid $surveysql AND q.qtype $typesql", $params + $typeparams);
        try {
            foreach ($rows as $row) {
                $rating = $questions[(int) $row->questionid] ?? null;
                if ($rating === null) {
                    continue;
                }
                if ($rating['map'] !== null) {
                    $value = $rating['map'][(string) $row->value] ?? null;
                } else {
                    $value = $row->numericvalue;
                    if ($value === null && is_numeric($row->value)) {
                        $value = (float) $row->value;
                    }
                }
                if ($value !== null && is_finite((float) $value)) {
                    $sum += min(1, max(0, (float) $value / $rating['max']));
                    $count++;
                }
            }
        } finally {
            $rows->close();
        }

        if ($count === 0) {
            return $this->build_satisfaction_index_result(null, 0);
        }

        $score = round(($sum / $count) * 100, 1);
        return $this->build_satisfaction_index_result($score, $count);
    }

    /**
     * Band a satisfaction score into a label + Bootstrap colour class.
     *
     * @param float|null $score 0-100, or null when there is no data yet.
     * @param int $samplesize Number of scored answers behind the score.
     * @return array {score, label, colorclass, samplesize}
     */
    private function build_satisfaction_index_result(?float $score, int $samplesize): array {
        if ($score === null) {
            return [
                'score' => null,
                'label' => get_string('satindex_nodata', 'mod_satisfactionsurvey'),
                'colorclass' => 'secondary',
                'samplesize' => 0,
            ];
        }

        [$label, $colorclass] = match (true) {
            $score >= 85 => [get_string('satindex_excellent', 'mod_satisfactionsurvey'), 'success'],
            $score >= 70 => [get_string('satindex_good', 'mod_satisfactionsurvey'), 'primary'],
            $score >= 50 => [get_string('satindex_fair', 'mod_satisfactionsurvey'), 'warning'],
            default      => [get_string('satindex_poor', 'mod_satisfactionsurvey'), 'danger'],
        };

        return [
            'score' => $score,
            'label' => $label,
            'colorclass' => $colorclass,
            'samplesize' => $samplesize,
        ];
    }

    /**
     * Get analytics charts.
     *
     * @param \stdClass $filters
     * @return array
     */
    public function get_analytics_charts(\stdClass $filters): array {
        $surveys = $this->get_filtered_surveys($filters);
        $charts = [];
        if (!$surveys) {
            return $charts;
        }

        // 1. Status distribution (doughnut).
        $statuslabels = [
            survey_status::DRAFT => get_string('status_draft', 'mod_satisfactionsurvey'),
            survey_status::OPEN => get_string('status_open', 'mod_satisfactionsurvey'),
            survey_status::BLOCKING => get_string('status_blocking', 'mod_satisfactionsurvey'),
            survey_status::CLOSED => get_string('status_closed', 'mod_satisfactionsurvey'),
        ];
        $statuscounts = array_fill_keys(array_keys($statuslabels), 0);
        foreach ($surveys as $survey) {
            $statuscounts[$survey->effective_status()->code()]++;
        }
        $charts[] = $this->chart(
            'chart-analytics-status',
            get_string('analytics_statusdist', 'mod_satisfactionsurvey'),
            'doughnut',
            array_values($statuslabels),
            [[
                'label' => '',
                'values' => array_values($statuscounts),
                // Semantic colours remain attached to each status even when
                // filters change their counts: draft, active, blocked, closed.
                'backgroundColors' => ['#94a3b8', '#22c55e', '#ef4444', '#475569'],
                'borderColors' => ['#64748b', '#15803d', '#b91c1c', '#1e293b'],
            ]]
        );

        // 2. Overall completion: answered invitations versus responses still
        // pending. This is intentionally invitation-based (not unique users),
        // because one student may legitimately owe responses to several
        // different filtered surveys.
        $completedcounts = $this->get_completed_counts($surveys);
        $totalcompleted = 0;
        $totalinvited = 0;
        $participationbands = [0, 0, 0, 0, 0];
        $scopecounts = [0, 0];
        foreach ($surveys as $survey) {
            $completed = $completedcounts[$survey->id] ?? 0;
            $invited = $this->count_invited($survey);
            $totalcompleted += $completed;
            $totalinvited += $invited;
            $scopecounts[$survey->is_sitewide() ? 1 : 0]++;

            if ($invited <= 0) {
                $participationbands[4]++;
                continue;
            }
            $percentage = ($completed / $invited) * 100;
            $band = $percentage >= 75 ? 3 : ($percentage >= 50 ? 2 : ($percentage >= 25 ? 1 : 0));
            $participationbands[$band]++;
        }
        if ($totalinvited > 0) {
            $charts[] = $this->chart(
                'chart-analytics-completion',
                get_string('analytics_completion', 'mod_satisfactionsurvey'),
                'doughnut',
                [
                    get_string('analytics_completed', 'mod_satisfactionsurvey'),
                    get_string('analytics_pending', 'mod_satisfactionsurvey'),
                ],
                [[
                    'label' => '',
                    'values' => [$totalcompleted, max(0, $totalinvited - $totalcompleted)],
                ]]
            );
        }

        $charts[] = $this->chart(
            'chart-analytics-participationbands',
            get_string('analytics_participationbands', 'mod_satisfactionsurvey'),
            'bar',
            [
                get_string('analytics_band_0_24', 'mod_satisfactionsurvey'),
                get_string('analytics_band_25_49', 'mod_satisfactionsurvey'),
                get_string('analytics_band_50_74', 'mod_satisfactionsurvey'),
                get_string('analytics_band_75_100', 'mod_satisfactionsurvey'),
                get_string('analytics_band_noaudience', 'mod_satisfactionsurvey'),
            ],
            [[
                'label' => get_string('kpi_totalsurveys', 'mod_satisfactionsurvey'),
                'values' => $participationbands,
            ]]
        );

        $charts[] = $this->chart(
            'chart-analytics-scope',
            get_string('analytics_scope', 'mod_satisfactionsurvey'),
            'doughnut',
            [
                get_string('analytics_scope_courses', 'mod_satisfactionsurvey'),
                get_string('analytics_scope_site', 'mod_satisfactionsurvey'),
            ],
            [['label' => '', 'values' => $scopecounts]]
        );

        // 5/6. Top 5 courses by survey count, and by participation.
        $breakdown = $this->get_course_breakdown($filters);
        if ($breakdown) {
            $bycount = $breakdown;
            usort($bycount, static fn(array $a, array $b): int => $b['surveycount'] <=> $a['surveycount']);
            $top = array_slice($bycount, 0, 5);
            $charts[] = $this->chart(
                'chart-analytics-topcourses',
                get_string('analytics_topcourses', 'mod_satisfactionsurvey'),
                'bar',
                array_map(static fn(array $r) => $r['coursename'], $top),
                [['label' => get_string('manage_surveycount', 'mod_satisfactionsurvey'),
                'values' => array_map(
                    static fn(array $r) => $r['surveycount'],
                    $top
                )]]
            );

            $bypart = $breakdown;
            usort($bypart, static fn(array $a, array $b): int =>
                $b['avgparticipation'] <=> $a['avgparticipation']);
            $topp = array_slice($bypart, 0, 5);
            $charts[] = $this->chart(
                'chart-analytics-topparticipation',
                get_string('analytics_topparticipation', 'mod_satisfactionsurvey'),
                'bar',
                array_map(static fn(array $r) => $r['coursename'], $topp),
                [['label' => get_string('ind_participation', 'mod_satisfactionsurvey'),
                'values' => array_map(
                    static fn(array $r) => $r['avgparticipation'],
                    $topp
                )]]
            );
        }

        // 7. Aggregate response timeline across every filtered survey.
        global $DB;
        $ids = array_keys($surveys);
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $times = $DB->get_fieldset_select(
            'satisfactionsurvey_response',
            'timecreated',
            "surveyid $insql",
            $params
        );
        if ($times) {
            $perday = [];
            foreach ($times as $time) {
                $key = date('Y-m-d', (int) $time);
                $perday[$key] = ($perday[$key] ?? 0) + 1;
            }
            ksort($perday);
            $perday = array_slice($perday, -30, null, true);
            $labels = [];
            $values = [];
            foreach ($perday as $day => $count) {
                $labels[] = date('d/m', strtotime($day));
                $values[] = $count;
            }
            $charts[] = $this->chart(
                'chart-analytics-timeline',
                get_string('analytics_timeline', 'mod_satisfactionsurvey'),
                'area',
                $labels,
                [['label' => get_string('ind_responses', 'mod_satisfactionsurvey'),
                'values' => $values]]
            );
        }

        return $charts;
    }

    /**
     * Comparison charts for the dashboard: satisfaction mean grouped by
     * course, by teacher and by year (opendate).
     *
     * @param \stdClass $filters filter_form::get_filters() object.
     * @return array[] Chart definitions (same wire format as the reports).
     */
    public function get_comparison_payload(\stdClass $filters): array {
        $surveys = $this->get_filtered_surveys($filters);
        $bycourse = [];
        $byteacher = [];
        $byyear = [];
        $processed = 0;
        foreach ($surveys as $survey) {
            if (++$processed > 200) {
                break; // Bound the aggregate work per page load.
            }
            $stats = $this->get_survey_statistics($survey);
            $means = [];
            foreach ($stats['questions'] as $question) {
                if ($question['isnumeric'] && $question['stats']['mean'] !== null) {
                    $means[] = $question['stats']['mean'];
                }
            }
            if (!$means) {
                continue;
            }
            $surveymean = array_sum($means) / count($means);

            $coursename = $survey->is_sitewide()
                ? get_string('sitewide_destination', 'mod_satisfactionsurvey')
                : format_string(get_course($survey->course)->shortname);
            $bycourse[$coursename][] = $surveymean;

            if (
                $survey->teacherid
                    && ($teacher = \core_user::get_user($survey->teacherid))
            ) {
                $byteacher[fullname($teacher)][] = $surveymean;
            }
            if ($survey->opendate) {
                $byyear[date('Y', $survey->opendate)][] = $surveymean;
            }
        }

        $charts = [];
        $build = function (
            string $canvasid,
            string $title,
            array $groups,
            string $type
        ) use (&$charts): void {
            if (count($groups) < 2) {
                return; // A comparison needs at least two groups.
            }
            ksort($groups);
            $labels = [];
            $values = [];
            foreach ($groups as $label => $groupmeans) {
                $labels[] = shorten_text((string) $label, 25);
                $values[] = round(array_sum($groupmeans) / count($groupmeans), 2);
            }
            $charts[] = $this->chart(
                $canvasid,
                $title,
                $type,
                $labels,
                [['label' => get_string('ind_mean', 'mod_satisfactionsurvey'),
                'values' => $values]]
            );
        };
        $build(
            'chart-cmp-course',
            get_string('cmp_bycourse', 'mod_satisfactionsurvey'),
            $bycourse,
            'bar'
        );
        $build(
            'chart-cmp-teacher',
            get_string('cmp_byteacher', 'mod_satisfactionsurvey'),
            $byteacher,
            'bar'
        );
        $build(
            'chart-cmp-year',
            get_string('cmp_byyear', 'mod_satisfactionsurvey'),
            $byyear,
            'line'
        );
        return $charts;
    }

    /**
     * Data cube used by the interactive dashboard comparison explorer.
     *
     * Each available dimension contains the same four indicators, allowing
     * the browser to switch the grouping, metric, order and visible result
     * count instantly without another database request. Satisfaction is
     * weighted by completed responses; participation is calculated from the
     * aggregated completed/invited totals rather than averaging percentages.
     *
     * @param \stdClass $filters Current dashboard filters.
     * @return array Comparison dimensions, metrics and defaults.
     */
    public function get_comparison_explorer_payload(\stdClass $filters): array {
        $surveys = $this->get_filtered_surveys($filters);
        $groups = [
            'course' => [],
            'survey' => [],
            'teacher' => [],
            'year' => [],
        ];
        $coursecache = [];

        $addtogroup = static function (
            array &$target,
            string $key,
            string $label,
            ?float $satisfaction,
            int $completed,
            int $invited,
            string $url = ''
): void {
            if (!isset($target[$key])) {
                $target[$key] = [
                    'label' => $label,
                    'surveys' => 0,
                    'responses' => 0,
                    'invited' => 0,
                    'satisfactionsum' => 0.0,
                    'satisfactionweight' => 0,
                    'url' => $url,
                ];
            }
            $target[$key]['surveys']++;
            $target[$key]['responses'] += $completed;
            $target[$key]['invited'] += $invited;
            if ($satisfaction !== null) {
                $weight = max(1, $completed);
                $target[$key]['satisfactionsum'] += $satisfaction * $weight;
                $target[$key]['satisfactionweight'] += $weight;
            }
        };

        $processed = 0;
        foreach ($surveys as $survey) {
            if (++$processed > 200) {
                break;
            }

            $stats = $this->get_survey_statistics($survey);
            $means = [];
            foreach ($stats['questions'] as $question) {
                if ($question['isnumeric'] && $question['stats']['mean'] !== null) {
                    $means[] = (float) $question['stats']['mean'];
                }
            }
            $satisfaction = $means
                ? array_sum($means) / count($means)
                : null;
            $completed = (int) ($stats['completedcount'] ?? 0);
            $invited = (int) ($stats['invited'] ?? 0);

            if ($survey->is_sitewide()) {
                $coursekey = 'sitewide';
                $courselabel = get_string('sitewide_destination', 'mod_satisfactionsurvey');
            } else {
                $coursekey = (string) $survey->course;
                if (!isset($coursecache[$survey->course])) {
                    $course = get_course($survey->course);
                    $coursecache[$survey->course] = format_string($course->fullname);
                }
                $courselabel = $coursecache[$survey->course];
            }
            $addtogroup(
                $groups['course'],
                $coursekey,
                $courselabel,
                $satisfaction,
                $completed,
                $invited
            );

            $reporturl = '';
            try {
                [, $cm] = get_course_and_cm_from_instance(
                    $survey->id,
                    'satisfactionsurvey',
                    $survey->course
                );
                $modulecontext = \context_module::instance($cm->id);
                if (has_capability('mod/satisfactionsurvey:viewreports', $modulecontext)) {
                    $reporturl = (new \moodle_url(
                        '/mod/satisfactionsurvey/reports.php',
                        ['id' => $cm->id]
                    ))->out(false);
                }
            } catch (\moodle_exception $e) {
                // Keep the comparison usable if an orphaned activity exists.
                debugging($e->getMessage(), DEBUG_DEVELOPER);
            }
            $surveylabel = format_string($survey->name) . ' (' . $courselabel . ')';
            $addtogroup(
                $groups['survey'],
                (string) $survey->id,
                $surveylabel,
                $satisfaction,
                $completed,
                $invited,
                $reporturl
            );

            if (
                $survey->teacherid
                    && ($teacher = \core_user::get_user($survey->teacherid))
            ) {
                $addtogroup(
                    $groups['teacher'],
                    (string) $survey->teacherid,
                    fullname($teacher),
                    $satisfaction,
                    $completed,
                    $invited
                );
            }

            if ($survey->opendate) {
                $year = date('Y', $survey->opendate);
                $addtogroup(
                    $groups['year'],
                    $year,
                    $year,
                    $satisfaction,
                    $completed,
                    $invited
                );
            }
        }

        $normalise = static function (array $source): array {
            $items = [];
            foreach ($source as $key => $group) {
                $items[] = [
                    'key' => (string) $key,
                    'label' => $group['label'],
                    'values' => [
                        'satisfaction' => $group['satisfactionweight'] > 0
                            ? round($group['satisfactionsum'] / $group['satisfactionweight'], 2)
                            : null,
                        'participation' => $group['invited'] > 0
                            ? round(($group['responses'] / $group['invited']) * 100, 1)
                            : 0,
                        'responses' => $group['responses'],
                        'surveys' => $group['surveys'],
                    ],
                    'url' => $group['url'] ?? '',
                    'hasurl' => !empty($group['url']),
                ];
            }
            usort($items, static fn(array $a, array $b): int =>
                strcasecmp($a['label'], $b['label']));
            return $items;
        };

        $dimensionlabels = [
            'course' => get_string('comparison_dimension_course', 'mod_satisfactionsurvey'),
            'survey' => get_string('comparison_dimension_survey', 'mod_satisfactionsurvey'),
            'teacher' => get_string('comparison_dimension_teacher', 'mod_satisfactionsurvey'),
            'year' => get_string('comparison_dimension_year', 'mod_satisfactionsurvey'),
        ];
        $dimensions = [];
        foreach ($groups as $key => $group) {
            $items = $normalise($group);
            // A single selected survey is still useful as an analytical
            // drill-down. Other dimensions remain true comparisons and
            // therefore require at least two elements.
            if (count($items) < 2 && $key !== 'survey') {
                continue;
            }
            $dimensions[] = [
                'key' => $key,
                'label' => $dimensionlabels[$key],
                'selected' => !empty($filters->surveyid)
                    ? $key === 'survey'
                    : count($dimensions) === 0,
                'items' => $items,
            ];
        }

        $hassatisfaction = false;
        foreach ($dimensions as $dimension) {
            foreach ($dimension['items'] as $item) {
                if ($item['values']['satisfaction'] !== null) {
                    $hassatisfaction = true;
                    break 2;
                }
            }
        }
        $defaultmetric = $hassatisfaction ? 'satisfaction' : 'participation';
        $metrics = [
            [
                'key' => 'satisfaction',
                'label' => get_string('comparison_metric_satisfaction', 'mod_satisfactionsurvey'),
                'suffix' => '',
                'decimals' => 2,
                'selected' => $defaultmetric === 'satisfaction',
            ],
            [
                'key' => 'participation',
                'label' => get_string('comparison_metric_participation', 'mod_satisfactionsurvey'),
                'suffix' => '%',
                'decimals' => 1,
                'selected' => $defaultmetric === 'participation',
            ],
            [
                'key' => 'responses',
                'label' => get_string('comparison_metric_responses', 'mod_satisfactionsurvey'),
                'suffix' => '',
                'decimals' => 0,
                'selected' => false,
            ],
            [
                'key' => 'surveys',
                'label' => get_string('comparison_metric_surveys', 'mod_satisfactionsurvey'),
                'suffix' => '',
                'decimals' => 0,
                'selected' => false,
            ],
        ];

        return [
            'dimensions' => $dimensions,
            'metrics' => $metrics,
            'defaultdimension' => $dimensions[0]['key'] ?? '',
            'defaultmetric' => $defaultmetric,
        ];
    }

    /**
     * One chart definition in the wire format of get_report_data.
     *
     * @param string $canvasid Canvas element id.
     * @param string $title Localised title.
     * @param string $charttype bar|pie|line|radar|area|doughnut.
     * @param string[] $labels Category labels.
     * @param array $datasets Each: {label, values}.
     * @return array
     */
    private function chart(
        string $canvasid,
        string $title,
        string $charttype,
        array $labels,
        array $datasets
    ): array {
        return [
            'canvasid' => $canvasid,
            'title' => $title,
            'charttype' => $charttype,
            'labels' => json_encode(array_values($labels), JSON_UNESCAPED_UNICODE),
            'datasets' => json_encode(array_values($datasets), JSON_UNESCAPED_UNICODE),
        ];
    }

    /**
     * Recover historical scores in memory, without updating submitted answers.
     *
     * @param int $surveyid Surveyid.
     * @param array $questions Questions.
     */
    private function load_scored_answers(int $surveyid, array $questions): array {
        $grouped = $this->load_answers($surveyid);
        foreach ($questions as $question) {
            $ischoice = in_array(
                $question->qtype,
                [question_type::SINGLECHOICE, question_type::DROPDOWN, question_type::LIKERT],
                true
            );
            $map = $ischoice ? choice_scoring::option_map($question) : null;
            foreach ($grouped[$question->id] ?? [] as $index => $answer) {
                $projected = clone $answer;
                if ($ischoice && ($map !== null || !$question->type()->is_numeric())) {
                    $projected->numericvalue = $map[(string) $answer->value] ?? null;
                } else if (
                    $question->type()->is_numeric() && $answer->numericvalue === null
                        && is_numeric($answer->value)
                ) {
                    $projected->numericvalue = question_type_registry::get($question->qtype)
                        ->numeric_value($answer->value, $question);
                }
                $grouped[$question->id][$index] = $projected;
            }
        }
        return $grouped;
    }

    /**
     * Known maxima for satisfaction/teacher comparisons; arbitrary numeric/text fields are excluded.
     *
     * @param \mod_satisfactionsurvey\entity\question $question Question.
     */
    private function rating_maximum(\mod_satisfactionsurvey\entity\question $question): ?float {
        if (in_array($question->qtype, [question_type::SCALE5, question_type::STARS], true)) {
            return 5.0;
        }
        if ($question->qtype === question_type::SCALE10) {
            return 10.0;
        }
        $map = choice_scoring::option_map($question);
        if ($map === null) {
            return null;
        }
        $scores = array_values(array_filter($map, static fn($score): bool => $score !== null));
        return $scores && min($scores) >= 0 && max($scores) > 0 ? max($scores) : null;
    }

    /**
     * Every answer of a survey grouped by question, in one indexed scan.
     *
     * @param int $surveyid Survey id.
     * @return array<int, answer[]> questionid => answers.
     */
    private function load_answers(int $surveyid): array {
        global $DB;
        $rows = $DB->get_recordset_sql(
            "SELECT a.id, a.responseid, a.questionid, a.value, a.numericvalue
               FROM {satisfactionsurvey_answer} a
               JOIN {satisfactionsurvey_response} r ON r.id = a.responseid
              WHERE r.surveyid = :surveyid",
            ['surveyid' => $surveyid]
        );
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row->questionid][] = answer::from_record($row);
        }
        $rows->close();
        return $grouped;
    }

    /**
     * Responses per day over the last 30 days with activity.
     *
     * @param int $surveyid Survey id.
     * @return array<string, int> 'dd/mm' => count, chronological.
     */
    private function response_timeline(int $surveyid): array {
        global $DB;
        $times = $DB->get_fieldset_select(
            'satisfactionsurvey_response',
            'timecreated',
            'surveyid = :sid',
            ['sid' => $surveyid]
        );
        if (!$times) {
            return [];
        }
        $perday = [];
        foreach ($times as $time) {
            $key = date('Y-m-d', (int) $time);
            $perday[$key] = ($perday[$key] ?? 0) + 1;
        }
        ksort($perday);
        $perday = array_slice($perday, -30, null, true);
        $timeline = [];
        foreach ($perday as $day => $count) {
            $timeline[date('d/m', strtotime($day))] = $count;
        }
        return $timeline;
    }
}
