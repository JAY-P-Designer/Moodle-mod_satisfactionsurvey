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

use context_module;
use context_system;
use core_external\util as external_util;
use mod_satisfactionsurvey\entity\question;
use mod_satisfactionsurvey\entity\value\question_type;
use mod_satisfactionsurvey\question\teacher;
use mod_satisfactionsurvey\repository\completion_repository;
use mod_satisfactionsurvey\repository\question_repository;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\service\audience_service;
use mod_satisfactionsurvey\service\course_teacher_service;
use mod_satisfactionsurvey\service\message_settings_service;
use mod_satisfactionsurvey\service\pending_service;

/**
 * Native Moodle App view for the survey activity.
 *
 * The app receives only presentation data. The external submission endpoint
 * rechecks capabilities, audience, dates, duplicates and every answer before
 * persisting anything.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mobile {
    /**
     * Initialise the native App notice and course access guard.
     *
     * The browser callback mod_satisfactionsurvey_after_require_login() does
     * not run when the official App opens a course from Web Service data. A
     * fresh server-authorised check is therefore made before course opening.
     *
     * @return array Mobile initialisation response.
     */
    public static function mobile_app_init(): array {
        return [
            'otherdata' => [
                'pendingtitle' => get_string('pendingtitle', 'mod_satisfactionsurvey'),
                'respondlabel' => get_string('respondnow', 'mod_satisfactionsurvey'),
                // When several surveys exist this action opens the chooser;
                // the concise label fits naturally beside "Answer later".
                'chooselabel' => get_string('respond', 'mod_satisfactionsurvey'),
            ],
            'javascript' => self::app_init_javascript(),
        ];
    }

    /**
     * JavaScript installed once by the Moodle App Site Plugins runtime.
     *
     * @return string Initialisation JavaScript.
     */
    private static function app_init_javascript(): string {
        return <<<'JS'
var sigaqContext = this;
var sigaqRoot = typeof globalThis !== 'undefined' ? globalThis : window;
var sigaqRegistry = sigaqRoot.__mod_satisfactionsurvey_mobile_guard__;

if (!sigaqRegistry || typeof sigaqRegistry !== 'object') {
    sigaqRegistry = {
        installed: false,
        contexts: {},
        alertOpen: false,
        lastNoticeSignature: ''
    };
    sigaqRoot.__mod_satisfactionsurvey_mobile_guard__ = sigaqRegistry;
}

var sigaqSiteId = '';
try {
    sigaqSiteId = String(sigaqContext.CoreSitesProvider.getCurrentSiteId() || 'current');
} catch (error) {
    sigaqSiteId = 'current';
}
sigaqRegistry.contexts[sigaqSiteId] = sigaqContext;

// Init handlers can be fetched again while the App process remains open.
// Always refresh the behavioural functions, but install the navigation
// interceptors and event listeners only once. This prevents an old in-memory
// implementation from continuing to choose a survey automatically after the
// server plugin has been upgraded.
var sigaqCodeVersion = 2026102200;
var sigaqFirstInstall = !sigaqRegistry.installed;
sigaqRegistry.installed = true;
sigaqRegistry.codeVersion = sigaqCodeVersion;

sigaqRegistry.getContext = function() {
        var ids = Object.keys(sigaqRegistry.contexts);
        for (var index = 0; index < ids.length; index++) {
            var candidate = sigaqRegistry.contexts[ids[index]];
            try {
                if (String(candidate.CoreSitesProvider.getCurrentSiteId()) === ids[index]) {
                    return candidate;
                }
            } catch (error) {
                // Try the next registered site context.
            }
        }
        return null;
    };

sigaqRegistry.fetchState = async function() {
        var context = sigaqRegistry.getContext();
        if (!context) {
            return null;
        }
        var site = context.CoreSitesProvider.getCurrentSite();
        if (!site) {
            return null;
        }
        return site.read('mod_satisfactionsurvey_get_pending_surveys', {}, {
            getFromCache: false,
            saveToCache: false,
            emergencyCache: false
        });
    };

sigaqRegistry.getCourseIdFromRoute = function(path, options) {
        var value = Array.isArray(path) ? path.join('/') : String(path || '');
        var match = value.match(/(?:^|\/)course\/(\d+)(?:\/|$)/);
        if (match) {
            return Number(match[1]);
        }
        // Do not infer a course from arbitrary route parameters. Native site
        // plugin pages legitimately carry courseId while opening the survey;
        // treating those as course routes would block our own Respond action.
        return 0;
    };

sigaqRegistry.isCourseBlocked = function(result, courseId) {
        if (!result || Number(result.count || 0) < 1) {
            return false;
        }
        if (result.siteblocked) {
            return true;
        }
        var blockedIds = Array.isArray(result.blockedcourseids)
            ? result.blockedcourseids.map(Number) : [];
        return blockedIds.indexOf(Number(courseId || 0)) !== -1;
    };

sigaqRegistry.guardCourse = async function(courseId) {
        var result = null;
        try {
            result = await sigaqRegistry.fetchState();
        } catch (error) {
            // Do not deny access from stale local state when the server cannot
            // authoritatively confirm that the student is blocked.
            return false;
        }
        if (!sigaqRegistry.isCourseBlocked(result, courseId)) {
            return false;
        }
        await sigaqRegistry.showNotice(true, courseId, result);
        return true;
    };

sigaqRegistry.openPending = function(title) {
        var context = sigaqRegistry.getContext();
        if (!context) {
            return;
        }
        context.CoreNavigatorService.navigateToSitePath(
            'siteplugins/content/mod_satisfactionsurvey/mobile_pending_view/0',
            {
                params: {
                    title: title || context.INIT_OTHERDATA.pendingtitle,
                    args: {},
                    ptrEnabled: true
                }
            }
        );
    };

sigaqRegistry.openSurvey = function(survey) {
        var context = sigaqRegistry.getContext();
        if (!context || !survey) {
            return;
        }
        context.CoreNavigatorService.navigateToSitePath(
            'siteplugins/content/mod_satisfactionsurvey/mobile_course_view/0',
            {
                params: {
                    title: survey.name,
                    args: {
                        cmid: Number(survey.cmid || 0),
                        courseid: Number(survey.courseid || 0)
                    },
                    ptrEnabled: true,
                    courseId: Number(survey.courseid || 0)
                }
            }
        );
    };

sigaqRegistry.getRelevantSurveys = function(result, blocking) {
        var surveys = result && Array.isArray(result.surveys) ? result.surveys : [];
        var relevant = surveys.filter(function(survey) {
            return !blocking || Boolean(survey.blocking);
        });
        return relevant.length ? relevant : surveys;
    };

sigaqRegistry.openRequiredSurvey = function(result, courseId, blocking) {
        var relevant = sigaqRegistry.getRelevantSurveys(result, blocking);
        // Never choose on the student's behalf. Direct navigation is only
        // appropriate when the notice contains exactly one applicable survey.
        if (relevant.length === 1) {
            sigaqRegistry.openSurvey(relevant[0]);
        } else {
            sigaqRegistry.openPending(result ? result.pendinglabel : '');
        }
    };

sigaqRegistry.dismissNotice = async function() {
        var context = sigaqRegistry.getContext();
        if (!context) {
            return;
        }
        var site = context.CoreSitesProvider.getCurrentSite();
        if (site) {
            await site.write('mod_satisfactionsurvey_dismiss_popup', {});
        }
    };

sigaqRegistry.escapeHtml = function(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    };

sigaqRegistry.buildNoticeMessage = function(result, blocking) {
        // A login popup uses popup wording; a denied course opening uses
        // blocked-page wording. Both come from the current server response.
        var base = blocking ? result.blockingnotice : result.popupbody;
        var count = Number(blocking ? result.blockingcount : result.count);
        var label = blocking ? result.blockingcountlabel : result.pendinglabel;

        // Keep the popup concise. The detailed survey cards belong to the
        // Pending Surveys page, which the primary action opens when more
        // than one survey must be answered.
        var total = count > 0
            ? '<strong class="ss-notice-heading"><span>' + count + '</span> '
                + sigaqRegistry.escapeHtml(label) + '</strong>'
            : '';
        return '<div class="ss-notice-summary">'
            + '<ion-icon name="clipboard-outline" aria-hidden="true"></ion-icon>'
            + '<div>' + total + '<p>' + sigaqRegistry.escapeHtml(base) + '</p></div>'
            + '</div>';
    };

sigaqRegistry.showNotice = async function(forceBlocking, courseId, knownResult) {
        if (sigaqRegistry.alertOpen) {
            return;
        }
        var context = sigaqRegistry.getContext();
        if (!context || !context.AlertController) {
            return;
        }

        var result = knownResult;
        try {
            result = result || await sigaqRegistry.fetchState();
        } catch (error) {
            return;
        }
        if (!result || Number(result.count || 0) < 1) {
            sigaqRegistry.lastNoticeSignature = '';
            return;
        }

        var blocking = Boolean(forceBlocking || result.siteblocked
            || Number(result.blockedcoursecount || 0) > 0);
        if (!blocking && !result.showpopup) {
            return;
        }

        var signature = JSON.stringify([result.count, result.siteblocked,
            result.blockedcoursecount, result.progresspercentage, result.popuptitle,
            result.popupbody, result.blockingtitle, result.blockingnotice,
            result.blockingrespondlabel, result.respondlabel, result.remindlaterlabel]);
        if (!forceBlocking && sigaqRegistry.lastNoticeSignature === signature
                && Date.now() - (sigaqRegistry.lastNoticeTime || 0) < 15000) {
            return;
        }

        var openAfterDismiss = false;
        var buttons = [];
        buttons.push({
            text: result.remindlaterlabel,
            role: 'cancel',
            cssClass: 'ss-notice-later',
            handler: function() {
                sigaqRegistry.dismissNotice().catch(function() {});
            }
        });
        buttons.push({
            text: forceBlocking ? result.blockingrespondlabel : result.respondlabel,
            cssClass: 'ss-notice-respond',
            handler: function() {
                // Navigate only after Ionic has dismissed the alert. Routing
                // while the overlay is still active is ignored on some App
                // and Android WebView versions.
                openAfterDismiss = true;
            }
        });

        sigaqRegistry.alertOpen = true;
        sigaqRegistry.lastNoticeSignature = signature;
        sigaqRegistry.lastNoticeTime = Date.now();
        try {
            var alert = await context.AlertController.create({
                header: forceBlocking ? result.blockingtitle : result.popuptitle,
                message: sigaqRegistry.buildNoticeMessage(result, Boolean(forceBlocking)),
                backdropDismiss: !blocking,
                cssClass: 'satisfactionsurvey-mobile-notice',
                buttons: buttons
            });
            await alert.present();
            await alert.onDidDismiss();
        } finally {
            sigaqRegistry.alertOpen = false;
        }
        if (openAfterDismiss) {
            sigaqRegistry.openRequiredSurvey(result, courseId, blocking);
        }
    };

if (sigaqFirstInstall) {
    // Course cards use this central service before Moodle resolves the course
    // format. Guard it so standard Dashboard and My courses links are covered.
    var courseProvider = sigaqContext.CoreCourseProvider;
    if (courseProvider && typeof courseProvider.openCourse === 'function') {
        sigaqRegistry.originalCourseOpen = courseProvider.openCourse.bind(courseProvider);
        courseProvider.openCourse = async function(course, navOptions) {
            var courseId = Number(course && course.id ? course.id : 0);
            if (courseId > 0 && await sigaqRegistry.guardCourse(courseId)) {
                return;
            }
            return sigaqRegistry.originalCourseOpen(course, navOptions);
        };
    }

    // Retain the lower-level guard for integrations that invoke the course
    // format delegate directly.
    var formatDelegate = sigaqContext.CoreCourseFormatDelegate;
    if (formatDelegate && typeof formatDelegate.openCourse === 'function') {
        sigaqRegistry.originalOpenCourse = formatDelegate.openCourse.bind(formatDelegate);
        formatDelegate.openCourse = async function(course, navOptions) {
            var courseId = Number(course && course.id ? course.id : 0);
            if (courseId > 0 && await sigaqRegistry.guardCourse(courseId)) {
                return;
            }
            return sigaqRegistry.originalOpenCourse(course, navOptions);
        };
    }

    // Deep links and secondary screens may navigate straight to a course URL
    // without either openCourse call. Guard those routes as the final layer.
    var navigator = sigaqContext.CoreNavigatorService;
    if (navigator && typeof navigator.navigate === 'function') {
        sigaqRegistry.originalNavigate = navigator.navigate.bind(navigator);
        navigator.navigate = async function(path, options) {
            var courseId = sigaqRegistry.getCourseIdFromRoute(path, options);
            if (courseId > 0 && await sigaqRegistry.guardCourse(courseId)) {
                return false;
            }
            return sigaqRegistry.originalNavigate(path, options);
        };
    }

    sigaqContext.CoreEventsProvider.on('main_home_loaded', function() {
        setTimeout(function() {
            sigaqRegistry.showNotice(false).catch(function() {});
        }, 350);
    });

    sigaqContext.CoreEventsProvider.on('activity_data_sent', function() {
        sigaqRegistry.lastNoticeSignature = '';
    });

    setTimeout(function() {
        sigaqRegistry.showNotice(false).catch(function() {});
    }, 900);
}

({});
JS;
    }

    /**
     * Refresh communication texts even when the App reuses a cached template.
     *
     * @return string Native content lifecycle JavaScript.
     */
    private static function pending_messages_javascript(): string {
        return <<<'JS'
var noticePage = this;
var noticeRequest = null;
var refreshNoticeMessages = function() {
    if (noticeRequest) {
        return noticeRequest;
    }
    var siteId = noticePage.CoreSitesProvider.getCurrentSiteId();
    var site = noticePage.CoreSitesProvider.getCurrentSite();
    if (!site) {
        return Promise.resolve();
    }
    noticeRequest = site.read('mod_satisfactionsurvey_get_pending_surveys', {}, {
        getFromCache: false,
        saveToCache: false,
        emergencyCache: false
    }).then(function(result) {
        if (!result || noticePage.CoreSitesProvider.getCurrentSiteId() !== siteId) {
            return;
        }
        var data = noticePage.CONTENT_OTHERDATA;
        data.noticetitle = result.popuptitle;
        data.noticebody = result.popupbody;
        data.blockingtitle = result.blockingtitle;
        data.blockingnotice = result.blockingnotice;
        data.haspending = Number(result.count || 0) > 0;
        data.hasblocking = Boolean(result.siteblocked || Number(result.blockedcoursecount || 0) > 0);
    }).catch(function() {
        // Retain the last rendered text while offline; never invent a block.
    }).then(function() {
        noticeRequest = null;
    });
    return noticeRequest;
};
noticePage.ionViewWillEnter = refreshNoticeMessages;
refreshNoticeMessages();
JS;
    }

    /**
     * Render the current user's pending-survey area on the Moodle App home.
     *
     * This is intentionally a native App page rather than a browser link. It
     * gives students a stable entry point even when a Site home activity is
     * hidden from the normal course section.
     *
     * @param array $args App arguments (normally userid).
     * @return array Mobile content response.
     */
    public static function mobile_pending_view(array $args): array {
        global $OUTPUT, $SITE, $USER;

        require_login(null, false);
        $args = (object) $args;
        $requesteduserid = (int) ($args->userid ?? $USER->id);
        if ($requesteduserid !== (int) $USER->id) {
            require_capability('mod/satisfactionsurvey:viewdashboard', context_system::instance());
        }

        $pending = new pending_service();
        $details = $pending->get_pending_details($requesteduserid);
        $state = $pending->get_state($requesteduserid);
        $rows = array_values($details['rows']);
        foreach ($rows as &$row) {
            $row['destinationname'] = !empty($row['sitewide'])
                ? get_string('sitewide_destination', 'mod_satisfactionsurvey')
                : (string) ($row['coursename'] ?? '');
        }
        unset($row);
        $total = max(0, (int) $details['total']);
        $done = min($total, max(0, (int) $details['done']));
        $siteblocked = $pending->is_site_blocked($requesteduserid);
        $blockedcoursecount = count($state['blockedcourses']);
        $messages = message_settings_service::get_pending_messages(
            $rows,
            $siteblocked,
            format_string($SITE->fullname)
        );

        $data = [
            'justsubmitted' => !empty($args->responseid),
            'haspending' => count($rows) > 0,
            'rows' => $rows,
            'count' => count($rows),
            'done' => $done,
            'total' => $total,
            'progressvalue' => $total > 0 ? round($done / $total, 4) : 0,
            'progresspercentage' => $total > 0 ? (int) round(($done / $total) * 100) : 0,
            'siteblocked' => $siteblocked,
            'hasblockedcourses' => $blockedcoursecount > 0,
            'blockedcoursecount' => $blockedcoursecount,
            'hasblocking' => $siteblocked || $blockedcoursecount > 0,
        ];

        return [
            'templates' => [[
                'id' => 'main',
                'html' => $OUTPUT->render_from_template(
                    'mod_satisfactionsurvey/mobileapp/mobile_pending',
                    $data
                ),
            ]],
            // Keep administrator-authored text out of the compiled Angular
            // source. The App binds and escapes these scalar values at
            // runtime, so punctuation or template-like text cannot break
            // the native page.
            'otherdata' => [
                'noticetitle' => $messages['popuptitle'],
                'noticebody' => $messages['popupbody'],
                'blockingtitle' => $messages['blockingtitle'],
                'blockingnotice' => $messages['blockingnotice'],
                'haspending' => $data['haspending'],
                'hasblocking' => $data['hasblocking'],
                'progresslabel' => get_string('mobile_progress', 'mod_satisfactionsurvey'),
                'blockinglabel' => get_string('mobile_blocking_now', 'mod_satisfactionsurvey'),
                'respondlabel' => get_string('respond', 'mod_satisfactionsurvey'),
                'responsesavedlabel' => get_string('mobile_response_saved', 'mod_satisfactionsurvey'),
                'nopendinglabel' => get_string('mobile_no_pending', 'mod_satisfactionsurvey'),
            ],
            'javascript' => $requesteduserid === (int) $USER->id ? self::pending_messages_javascript() : '',
        ];
    }

    /**
     * Render an activity inside the Moodle App.
     *
     * @param array $args App arguments (cmid, courseid and userid).
     * @return array Mobile content response.
     */
    public static function mobile_course_view(array $args): array {
        global $OUTPUT, $PAGE, $USER;

        $args = (object) $args;
        $cmid = (int) ($args->cmid ?? 0);
        $courseid = (int) ($args->courseid ?? 0);
        $requesteduserid = (int) ($args->userid ?? $USER->id);

        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'satisfactionsurvey');
        if ($courseid > 0 && $courseid !== (int) $course->id) {
            throw new \moodle_exception('invalidcoursemodule');
        }

        $survey = (new survey_repository())->get_by_id((int) $cm->instance);
        $context = context_module::instance($cm->id);
        $systemcontext = context_system::instance();

        // Institution-wide surveys may deliberately live in a hidden Site
        // home section. Authenticate without revealing that section or other
        // hidden Site home content, exactly as the dedicated web response page.
        if ($survey->is_sitewide()) {
            require_login(null, false);
            $PAGE->set_cm($cm, $course);
            require_capability('mod/satisfactionsurvey:submitglobal', $systemcontext);
        } else {
            require_login($course, true, $cm, true, true);
            require_capability('mod/satisfactionsurvey:view', $context);
        }

        // A content call may show another user's form only to a manager. It
        // can never submit on that user's behalf: the WS always uses $USER.
        if ($requesteduserid !== (int) $USER->id) {
            require_capability('mod/satisfactionsurvey:managequestions', $context);
        }

        $audienceservice = new audience_service();
        $inaudience = $audienceservice->includes($survey, (int) $USER->id);
        $cansubmit = $survey->is_sitewide()
            ? has_capability('mod/satisfactionsurvey:submitglobal', $systemcontext) && $inaudience
            : has_capability('mod/satisfactionsurvey:submit', $context) && $inaudience;
        $canmanage = has_capability('mod/satisfactionsurvey:managequestions', $context);
        $completed = (new completion_repository())->is_completed(
            $survey->id,
            (int) $USER->id
        );
        $questions = (new question_repository())->get_by_survey($survey->id);

        $showform = !$canmanage
            && $cansubmit
            && !($completed && $survey->singleresponse)
            && $survey->accepts_responses()
            && count($questions) > 0;

        [$intro, $introformat] = external_util::format_text(
            $survey->intro,
            $survey->introformat,
            $context,
            'mod_satisfactionsurvey',
            'intro',
            0
        );

        $answerdefinitions = [];
        $otherdata = [
            'cmid' => $cm->id,
            // Keep formatted HTML outside the Angular template source. The
            // App's compiler is deliberately strict and must never parse
            // administrator-authored HTML as part of its own template.
            'intro' => $intro,
        ];
        $mobilequestions = [];
        if ($showform) {
            foreach (array_values($questions) as $index => $question) {
                $mobilequestion = self::export_question(
                    $question,
                    $index,
                    $survey->id,
                    (int) $USER->id,
                    $context
                );
                if ($mobilequestion === null) {
                    continue;
                }
                $answerkey = 'answer_' . $question->id;
                $mobilequestion['modelkey'] = $answerkey;
                $definition = [
                    'questionid' => $question->id,
                    'key' => $answerkey,
                    'teacherrows' => [],
                ];

                // Every Angular ngModel expression below points to a simple,
                // statically rendered property. This avoids deep computed
                // assignment expressions, which differ across App/Angular
                // releases and previously made the whole template fail.
                if (!empty($mobilequestion['teachermultiple'])) {
                    foreach ($mobilequestion['teacherrows'] as &$teacherrow) {
                        $teacherrow['teacherkey'] = $answerkey . '_teacher_' . $teacherrow['index'];
                        $teacherrow['modekey'] = $answerkey . '_mode_' . $teacherrow['index'];
                        $otherdata[$teacherrow['teacherkey']] = '';
                        $otherdata[$teacherrow['modekey']] = '';
                        $definition['teacherrows'][] = [
                            'teacherkey' => $teacherrow['teacherkey'],
                            'modekey' => $teacherrow['modekey'],
                        ];
                    }
                    unset($teacherrow);
                } else {
                    $initialvalue = $mobilequestion['initialvalue'];
                    $otherdata[$answerkey] = is_array($initialvalue)
                        ? json_encode(
                            $initialvalue,
                            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                        )
                        : $initialvalue;
                }
                if (!empty($mobilequestion['description'])) {
                    $mobilequestion['descriptionkey'] = 'description_' . $question->id;
                    $otherdata[$mobilequestion['descriptionkey']] = $mobilequestion['description'];
                }
                unset($mobilequestion['initialvalue']);
                unset($mobilequestion['description']);
                $answerdefinitions[] = $definition;
                $mobilequestions[] = $mobilequestion;
            }
            $showform = count($mobilequestions) > 0;
        }

        $otherdata['answerdefinitions'] = json_encode(
            $answerdefinitions,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        // The submit directive is evaluated while Angular creates the
        // component. Give it a valid object immediately instead of invoking
        // response JavaScript from the template during that first render.
        // The JavaScript below keeps this object synchronised as answers are
        // changed.
        $otherdata['submitparams'] = json_encode([
            'cmid' => (int) $cm->id,
            'answersjson' => '[]',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $data = [
            'cmid' => $cm->id,
            'courseid' => (int) $course->id,
            'name' => format_string($survey->name),
            'intro' => $intro,
            'introformat' => $introformat,
            'questions' => $mobilequestions,
            'showform' => $showform,
            'showcompleted' => !$showform && $completed && (bool) $survey->singleresponse,
            'shownotavailable' => !$showform && $cansubmit && !$completed
                && !$survey->accepts_responses(),
            'shownoquestions' => !$showform && $canmanage && count($questions) === 0,
            'shownoaccess' => !$showform && !$completed
                && !($cansubmit && !$survey->accepts_responses())
                && !($canmanage && count($questions) === 0),
            'anonymous' => (bool) $survey->anonymous,
            'hasdates' => $survey->opendate > 0 || $survey->closedate > 0,
            'opendate' => $survey->opendate > 0 ? userdate($survey->opendate) : '',
            'closedate' => $survey->closedate > 0 ? userdate($survey->closedate) : '',
            'openlabel' => get_string($survey->opendate > time()
                ? 'activitydate:opens' : 'activitydate:opened', 'course'),
            'closelabel' => get_string('activitydate:due', 'mod_satisfactionsurvey'),
            'nodateslabel' => get_string('notice_nodates', 'mod_satisfactionsurvey'),
        ];

        if (!$canmanage && $cansubmit) {
            $event = \mod_satisfactionsurvey\event\course_module_viewed::create([
                'objectid' => $survey->id,
                'context' => $context,
            ]);
            $event->add_record_snapshot('course', $course);
            $event->trigger();
            $completioninfo = new \completion_info($course);
            $completioninfo->set_module_viewed($cm);
        }

        return [
            'templates' => [[
                'id' => 'main',
                'html' => $OUTPUT->render_from_template(
                    'mod_satisfactionsurvey/mobileapp/mobile_view',
                    $data
                ),
            ]],
            'javascript' => self::response_javascript(),
            'otherdata' => $otherdata,
        ];
    }

    /**
     * JavaScript used by the native App form.
     *
     * Complex values are transported as JSON strings because Moodle's mobile
     * content response accepts scalar otherdata values. The App normally
     * deserialises those values, while the defensive parser below also keeps
     * the form compatible with older supported App releases.
     *
     * @return string
     */
    private static function response_javascript(): string {
        return <<<'JS'
var surveyComponent = this;
var parseSurveyValue = function(value, fallback) {
    if (typeof value !== 'string') {
        return value;
    }
    try {
        return JSON.parse(value);
    } catch (error) {
        return fallback;
    }
};

// Never let malformed cached otherdata prevent the native page from being
// created. The App otherwise replaces the underlying exception with the
// unhelpful "Template has some errors" dialog.
if (!surveyComponent.CONTENT_OTHERDATA || typeof surveyComponent.CONTENT_OTHERDATA !== 'object') {
    surveyComponent.CONTENT_OTHERDATA = {};
}

var definitions = parseSurveyValue(surveyComponent.CONTENT_OTHERDATA.answerdefinitions, []);
surveyComponent.CONTENT_OTHERDATA.answerdefinitions = Array.isArray(definitions) ? definitions : [];

surveyComponent.CONTENT_OTHERDATA.answerdefinitions.forEach(function(definition) {
    if (!definition.teacherrows || !definition.teacherrows.length) {
        var current = surveyComponent.CONTENT_OTHERDATA[definition.key];
        if (typeof current === 'string' && (current.charAt(0) === '[' || current.charAt(0) === '{')) {
            surveyComponent.CONTENT_OTHERDATA[definition.key] = parseSurveyValue(current, current);
        }
    }
});

surveyComponent.syncSurveyAnswers = function() {
    var answers = surveyComponent.CONTENT_OTHERDATA.answerdefinitions.map(function(definition) {
        var value;
        if (definition.teacherrows && definition.teacherrows.length) {
            value = definition.teacherrows.map(function(row) {
                return {
                    teacherid: surveyComponent.CONTENT_OTHERDATA[row.teacherkey],
                    mode: surveyComponent.CONTENT_OTHERDATA[row.modekey]
                };
            });
        } else {
            value = surveyComponent.CONTENT_OTHERDATA[definition.key];
        }
        return {questionid: definition.questionid, value: value};
    });

    surveyComponent.CONTENT_OTHERDATA.submitparams = {
        cmid: Number(surveyComponent.CONTENT_OTHERDATA.cmid || 0),
        answersjson: JSON.stringify(answers)
    };
};

// Prepare a complete, valid payload after the response JavaScript is attached.
// The template itself never calls this function during component creation.
surveyComponent.syncSurveyAnswers();
JS;
    }

    /**
     * Export one question for the Ionic template.
     *
     * @param question $question Question entity.
     * @param int $index Original position.
     * @param int $surveyid Survey id.
     * @param int $userid Current user id.
     * @param context_module $context Module context.
     * @return array|null Null only for an unknown type.
     */
    private static function export_question(
        question $question,
        int $index,
        int $surveyid,
        int $userid,
        context_module $context
    ): ?array {
        $type = $question->qtype;
        if (!in_array($type, question_type::ALL, true)) {
            return null;
        }

        $data = [
            'id' => $question->id,
            'number' => $index + 1,
            'name' => format_string($question->name),
            'description' => $question->description !== null && $question->description !== ''
                ? format_text($question->description, $question->descriptionformat) : '',
            'helptext' => $question->helptext !== null && $question->helptext !== ''
                ? format_string($question->helptext) : '',
            'placeholder' => $question->placeholder !== null
                ? format_string($question->placeholder) : '',
            'sectionname' => $question->sectionname !== null
                ? format_string($question->sectionname) : '',
            'required' => (bool) $question->required,
            'initialvalue' => $type === question_type::MULTICHOICE ? [] : '',
            'isradio' => false,
            'isdropdown' => $type === question_type::DROPDOWN,
            'ismultichoice' => $type === question_type::MULTICHOICE,
            'isshorttext' => $type === question_type::SHORTTEXT,
            'islongtext' => in_array(
                $type,
                [question_type::LONGTEXT, question_type::COMMENT],
                true
            ),
            'isnumeric' => $type === question_type::NUMERIC,
            'isteacher' => $type === question_type::TEACHER,
        ];

        if (
            in_array($type, [question_type::SCALE5, question_type::SCALE10,
                question_type::STARS], true)
        ) {
            $maximum = $type === question_type::SCALE10
                ? 10
                : ($type === question_type::STARS
                    ? max(2, min(10, (int) $question->get_config('max', 5)))
                    : 5);
            $data['isradio'] = true;
            $data['options'] = [];
            for ($value = 1; $value <= $maximum; $value++) {
                $data['options'][] = [
                    'value' => (string) $value,
                    'label' => $type === question_type::STARS
                        ? str_repeat('★', $value)
                        : (string) $value,
                ];
            }
            if ($type !== question_type::STARS) {
                $data['minlabel'] = format_string((string) $question->get_config(
                    'minlabel',
                    get_string('scaleminlabel', 'mod_satisfactionsurvey')
                ));
                $data['maxlabel'] = format_string((string) $question->get_config(
                    'maxlabel',
                    get_string('scalemaxlabel', 'mod_satisfactionsurvey')
                ));
            }
        } else if (
            in_array(
                $type,
                [question_type::LIKERT, question_type::SINGLECHOICE],
                true
            )
        ) {
            $data['isradio'] = true;
            $data['options'] = self::export_options($question);
        } else if ($type === question_type::YESNO) {
            $data['isradio'] = true;
            $data['options'] = [
                ['value' => '1', 'label' => get_string('yes')],
                ['value' => '0', 'label' => get_string('no')],
            ];
        } else if (
            in_array(
                $type,
                [question_type::DROPDOWN, question_type::MULTICHOICE],
                true
            )
        ) {
            $data['options'] = self::export_options($question);
        } else if ($type === question_type::SHORTTEXT) {
            $data['maxlength'] = max(1, (int) $question->get_config('maxlength', 255));
        } else if (
            in_array(
                $type,
                [question_type::LONGTEXT, question_type::COMMENT],
                true
            )
        ) {
            $data['maxlength'] = max(1, (int) $question->get_config('maxlength', 5000));
        } else if ($type === question_type::NUMERIC) {
            $data['min'] = (float) $question->get_config('min', 0);
            $data['max'] = (float) $question->get_config('max', 100);
            $data['step'] = (float) $question->get_config('step', 1);
        } else if ($type === question_type::TEACHER) {
            $teacherservice = new course_teacher_service();
            $teachers = !has_capability('mod/satisfactionsurvey:managequestions', $context)
                    && has_capability('mod/satisfactionsurvey:submit', $context)
                ? $teacherservice->get_for_survey_user($surveyid, $userid)
                : $teacherservice->get_for_survey($surveyid);
            $data['teacherempty'] = count($teachers) === 0;
            $data['teachersingle'] = count($teachers) === 1;
            $data['teachermultiple'] = count($teachers) > 1;
            $data['supportcontacts'] = $data['teacherempty']
                ? support_contacts::get_contacts()
                : [];
            if ($data['teachersingle']) {
                $teacherid = (int) array_key_first($teachers);
                $data['teachername'] = format_string((string) reset($teachers));
                $data['initialvalue'] = [[
                    'teacherid' => $teacherid,
                    'mode' => teacher::MODE_UNSPECIFIED,
                ]];
            } else if ($data['teachermultiple']) {
                $data['teacheroptions'] = [];
                foreach ($teachers as $teacherid => $teachername) {
                    $data['teacheroptions'][] = [
                        'value' => (int) $teacherid,
                        'label' => format_string($teachername),
                    ];
                }
                $data['teacherrows'] = [];
                $data['initialvalue'] = [];
                $maximum = min(teacher::MAX_TEACHERS, count($teachers));
                for ($row = 0; $row < $maximum; $row++) {
                    $data['teacherrows'][] = [
                        'index' => $row,
                        'number' => $row + 1,
                    ];
                    $data['initialvalue'][] = ['teacherid' => '', 'mode' => ''];
                }
            }
        }

        return $data;
    }

    /**
     * Export options.
     *
     * @param question $question Question.
     * @return array<int, array{value: string, label: string}>
     */
    private static function export_options(question $question): array {
        $options = [];
        foreach ($question->options as $option) {
            $options[] = [
                'value' => (string) $option->value,
                'label' => format_string($option->label),
            ];
        }
        return $options;
    }
}
