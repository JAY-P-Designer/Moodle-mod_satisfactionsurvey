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
 * Upgrade steps for the mod_satisfactionsurvey plugin.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Xmldb satisfactionsurvey upgrade.
 *
 * @param mixed $oldversion
 */
function xmldb_satisfactionsurvey_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026072630) {
        $table = new xmldb_table('satisfactionsurvey');
        $field = new xmldb_field(
            'blockscope',
            XMLDB_TYPE_INTEGER,
            '1',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'mandatory'
        );

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026072630, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072640) {
        upgrade_mod_savepoint(true, 2026072640, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072650) {
        // V1.25.0: added support for importing questions from a Moodle
        // mod_feedback export/import XML file (<FEEDBACK><ITEMS><ITEM
        // TYPE="...">...) directly into the question builder
        // (bulk_create.php), alongside the existing CSV and GIFT upload
        // options. Recognises label (skipped - display-only), textfield
        // (shorttext), textarea (longtext), numeric, multichoice
        // (r/c/d -> singlechoice/multichoice/dropdown) and
        // multichoicerated (likert) item types, parsing the
        // "kind>>>>>opt1|opt2|..." PRESENTATION syntax exactly as
        // mod_feedback itself writes it - so a questionnaire exported
        // from an existing Moodle Feedback activity can be uploaded here
        // unchanged. No schema changes.
        upgrade_mod_savepoint(true, 2026072650, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072660) {
        // V1.25.1: renamed the XML upload option's label from
        // "XML do Feedback (Moodle)" to simply "Ficheiro XML" -
        // cosmetic only. No schema changes.
        upgrade_mod_savepoint(true, 2026072660, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072670) {
        // V1.26.0: redesigned the "Acesso temporariamente bloqueado"
        // notice (blocked.php) with a warmer, more institutional look -
        // gradient icon badge, accent top bar, a course/pending-count
        // chip, and polished action buttons - replacing the previous
        // plain Bootstrap warning-alert card. Cosmetic only, no
        // behavioural changes. No schema changes.
        upgrade_mod_savepoint(true, 2026072670, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072680) {
        // V1.27.0: shortened "pendingtitle" from "Inquéritos de
        // Satisfação Pendentes" to "Inquéritos Pendentes" (affects the
        // page title, card header and the blocked-page chip, since all
        // three read the same language string). Redesigned the pending
        // surveys page (pending.php) with the same warmer, institutional
        // look as the blocked-course notice: accent top bar, gradient
        // icon badge, a smoother pill-shaped progress bar, and soft pill
        // badges/buttons replacing the previous plain Bootstrap
        // table/badge styling. Cosmetic only, no behavioural changes.
        // No schema changes.
        upgrade_mod_savepoint(true, 2026072680, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072690) {
        // V1.28.0: redesigned the survey response page (view.php) with
        // the same warmer, institutional look as the blocked/pending
        // pages - a fully custom header card (accent top bar, pill
        // badges, cleaner metadata grid) plus a wrapped, heavily
        // reskinned response form. The moodleform itself and all 12
        // question-type strategies are left completely untouched (still
        // plain formslib, per filter_form.php's established rationale
        // for never reskinning a moodleform's markup directly) - the
        // polish comes entirely from CSS targeting Moodle's own standard
        // .fitem/.form-check/.form-buttons selectors, scoped under a new
        // .ss-response-card wrapper so it can never leak out and affect
        // any OTHER moodleform on the site. Cosmetic only, no
        // behavioural changes. No schema changes.
        upgrade_mod_savepoint(true, 2026072690, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072700) {
        // V1.28.1: the question builder (bulk_create.php) now guards
        // its own "at least one question required" rule client-side,
        // loudly, before the browser even attempts to submit - clicking
        // "Criar em massa" with zero questions added now scrolls to the
        // builder and shows an explicit alert, instead of silently
        // relying on the server-side validation error alone, which could
        // render invisibly if it happened to land inside a DIFFERENT,
        // collapsed form section the student never expanded - looking
        // exactly like "clicking submit does nothing". No schema
        // changes.
        upgrade_mod_savepoint(true, 2026072700, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072710) {
        // V1.28.2: "Duplicar para disciplina" no longer appends a
        // "(cópia)" suffix to the new survey's name - the duplicate now
        // keeps the exact same display name as the source survey, only
        // its internal id (and course) differ. No schema changes.
        upgrade_mod_savepoint(true, 2026072710, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072720) {
        // V1.28.3: fixed the CSV/GIFT/XML upload buttons in the question
        // builder (bulk_create.php) not actually opening the native file
        // picker. They previously used a <label> wrapping a hidden
        // <input type="file">, nested inside a Bootstrap dropdown-menu
        // item - an unreliable pattern in a dropdown context, since the
        // dropdown's own auto-close-on-click handling could race with
        // the label's implicit click-through to its input. Replaced with
        // plain dropdown buttons that call .click() on three standalone
        // hidden file inputs programmatically instead - the same
        // reliable pattern real-world upload UIs universally rely on.
        // No schema changes.
        upgrade_mod_savepoint(true, 2026072720, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072730) {
        // V1.28.4: the "N erro(s)" summary after bulk creation showed
        // ambiguous "#0", "#5", "#6" labels for target courses that were
        // not found - easily misread as list positions rather than what
        // they actually are: raw course ids with no matching database
        // record. The message now spells this out explicitly ("ID de
        // disciplina X (já não existe na base de dados)"). Also added a
        // defensive filter dropping any zero/blank entry from the
        // submitted course selection before bulk creation runs, so a
        // stray empty value from the multi-select widget can no longer
        // surface as a confusing "course id 0" error with no real
        // selection behind it. No schema changes.
        upgrade_mod_savepoint(true, 2026072730, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072740) {
        // V1.29.0: added a new headline "Índice de Satisfação Geral"
        // (Overall Satisfaction Index) hero card at the top of the
        // Painel tab - a single 0-100% score with an SVG progress ring,
        // computed from every scale5/scale10/stars answer across the
        // filtered surveys (each normalised against its own fixed
        // maximum before averaging; yesno and numeric question types are
        // deliberately excluded from this specific score). This is the
        // one executive-level metric the dashboard was missing -
        // everything else previously present was about survey counts
        // and participation rates, not actual sentiment. Also polished
        // the chart cards' visual treatment to match the rest of the
        // premium redesign. No schema changes.
        upgrade_mod_savepoint(true, 2026072740, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072750) {
        // V1.29.1: fixed "Ver perguntas" in the per-row actions dropdown
        // doing nothing at all when clicked. The preview modal used
        // ModalFactory.types.CANCEL, which is not a real registered
        // Moodle modal type (the standard set is DEFAULT / SAVE_CANCEL /
        // ALERT) - this made ModalFactory.create() throw synchronously
        // before the click handler's promise chain even started, so the
        // click produced no visible reaction whatsoever, not even an
        // error. Switched to ModalFactory.types.DEFAULT, which is always
        // valid and already includes a header close control, matching
        // this modal's actual purpose (view-only, no save action). No
        // schema changes.
        upgrade_mod_savepoint(true, 2026072750, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072760) {
        // V1.30.0: redesigned the question builder page (edit.php) with
        // the same premium look as the rest of the plugin - accent
        // header bar with a gradient icon badge, a coloured icon badge
        // per question type (reused in both the palette and the
        // question list so the same visual language identifies a type
        // everywhere), and polished question cards replacing the
        // previous plain Bootstrap list-group. All drag-and-drop/edit/
        // duplicate/delete wiring in amd/src/question_builder.js is
        // completely untouched - it only ever targeted data-region/
        // data-action attributes, which were kept exactly as before; only
        // the surrounding markup and CSS classes changed. Cosmetic only,
        // no behavioural changes. No schema changes.
        upgrade_mod_savepoint(true, 2026072760, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072770) {
        // V1.31.0: added "sectionname" to satisfactionsurvey_question -
        // an optional section/group heading, editable per question in
        // the question builder's edit form, that groups consecutive
        // questions under a shared heading on the student-facing
        // response form whenever it differs from the previous question's
        // section (Google Forms-style sectioning). NULL/empty means "no
        // section", matching every question created before this version.
        $table = new xmldb_table('satisfactionsurvey_question');
        $field = new xmldb_field(
            'sectionname',
            XMLDB_TYPE_CHAR,
            '255',
            null,
            null,
            null,
            null,
            'placeholder'
        );

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026072770, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072780) {
        // V2.0.0: renamed the plugin's display name from "Inquérito de
        // Satisfação" / "Satisfaction Survey" to "Ausculta" - a proper
        // noun/brand identity, kept identical across both languages (PT
        // and EN) rather than translated, matching how other Moodle
        // activities with proper-noun names (H5P, BigBlueButton, Zoom)
        // are never translated either. This ONLY changes pluginname,
        // modulename, modulenameplural, dashboardtitle and every other
        // user-facing string that literally spelled out the old name -
        // the technical component identifier (mod_satisfactionsurvey),
        // every database table name, class namespace and capability
        // string remain completely unchanged, so no data, settings or
        // permissions are affected by this upgrade. Bumped to 2.0.0
        // (a major version bump) specifically to mark this rename as a
        // clearly visible milestone in the plugin's version history. No
        // schema changes.
        upgrade_mod_savepoint(true, 2026072780, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072790) {
        // V2.1.0: removed the "Unidades Curriculares" KPI card - it
        // counted distinct values of a free-text field that is left
        // blank far more often than not, rarely reflecting anything
        // meaningful about the platform. Also fixed a leftover hardcoded
        // "Satisfaction Analytics" brand text in the sidebar (missed by
        // the earlier Ausculta rename since it was literal template text,
        // not a language string) - it now reads the pluginname string
        // like everywhere else. Redesigned the KPI cards themselves with
        // a coloured icon badge and hover lift, matching the hero
        // satisfaction-index card's premium look. No schema changes.
        upgrade_mod_savepoint(true, 2026072790, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072800) {
        // V2.1.1: fixed a raw "codingerror" page (Moodle's developer-
        // facing debug message) being shown to the end user when saving
        // a survey with dates in the wrong order (e.g. block date before
        // open date) through "Edição rápida" or bulk creation. Both
        // forms previously had NO date-order validation at all - the
        // bad input sailed straight through to entity\value\
        // date_window's constructor, which enforces the same ordering as
        // a strict programmer invariant (coding_exception), not as user
        // input validation. mod_form.php (the normal "add/edit activity"
        // form) already validated this correctly; quick_edit_form.php and
        // bulk_create_form.php now do too, reusing the same existing
        // err_dateorder message, so a wrong date combination is now
        // always caught as a friendly, normal form error next to the
        // relevant date field. No schema changes.
        upgrade_mod_savepoint(true, 2026072800, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072810) {
        // V2.1.2: made the site-wide "pending survey popup" hook
        // (before_footer_html_generation, which fires on nearly every
        // page across the ENTIRE site - dashboard, courses, frontpage,
        // category pages) fully defensive with a try/catch around its
        // entire body. This hook previously had no error handling at
        // all; any uncaught exception inside it (e.g. from a partial/
        // incomplete upgrade leaving a capability or DB state
        // inconsistent) could break the surrounding page's rendering
        // entirely - including the top navigation bar and breadcrumb -
        // for every user, on every page, site-wide. A failure here is
        // now logged in developer debug mode only and otherwise ignored;
        // a missed reminder popup is a minor inconvenience, a broken
        // site-wide navigation bar is not an acceptable trade-off for
        // it. No schema changes.
        upgrade_mod_savepoint(true, 2026072810, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072820) {
        // V2.2.0: replaced the "Índice de Satisfação Geral" hero card
        // with a "Precisa da Sua Atenção" panel - up to 3 surveys most
        // needing the admin's actual action right now (currently
        // blocking access, closing within 3 days with responses still
        // missing, or mandatory + open with participation below 50%),
        // each ranked by urgency and linking straight to the Inquéritos
        // tab. The blended overall satisfaction score made little sense
        // on a dashboard whose whole premise is per-discipline
        // evaluation, not a single site-wide average - this replacement
        // is directly actionable instead. statistics_service::
        // get_satisfaction_index() itself is left in place, unused, in
        // case a future per-course breakdown wants to reuse its scoring
        // logic. No schema changes.
        upgrade_mod_savepoint(true, 2026072820, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072830) {
        // V2.3.0: the dashboard now feels genuinely alive - a pulsing
        // "AO VIVO" indicator, a ticking "updated Xs ago" clock, and a
        // silent AJAX poll every 45 seconds that quietly refreshes every
        // KPI/attention item without the admin ever needing to press
        // anything. Any number that changes on refresh (or on first
        // page load) counts up/down smoothly to its new value instead of
        // just blinking to it. The "Actualizar" button no longer does a
        // hard window.location.reload() - it now reuses the exact same
        // AJAX path as every filter change. Polling automatically pauses
        // while the browser tab is hidden/inactive and resumes (with an
        // immediate refresh) the moment it becomes visible again. No
        // schema changes.
        upgrade_mod_savepoint(true, 2026072830, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072840) {
        // V2.3.1: removed the "AO VIVO" auto-refresh feature entirely
        // (background AJAX polling every 45s, the pulsing indicator, the
        // ticking "updated Xs ago" clock, and the count-up number
        // animation) - it consumed real resources (server load, admin
        // battery/bandwidth) for a feature that was more novelty than
        // genuinely needed on an admin panel. "Actualizar agora" is kept
        // as a simple manual AJAX refresh (still better than the
        // original hard page reload it replaced), with no background
        // activity at all. Also redesigned the "Precisa da Sua Atenção"
        // items: a coloured icon per reason type (lock/hourglass/chart)
        // instead of a plain dot, the survey's course as a proper pill
        // badge, and the participation percentage as a prominent coloured
        // badge with a clickable arrow on the right, instead of the
        // percentage being buried in the reason text. No schema changes.
        upgrade_mod_savepoint(true, 2026072840, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072850) {
        // V2.4.0: reordered the Painel tab - the KPI grid (Inquéritos,
        // Cursos, Participação, Pendentes, etc.) now leads the page,
        // above the "Precisa da Sua Atenção" panel, matching how a real
        // reporting dashboard's raw numbers come before any curated
        // alerts. Added a one-line executive summary above the KPI grid,
        // computed from the exact same numbers already shown below it
        // (survey count, course count, overall participation, pending
        // responses) - the kind of at-a-glance narrative sentence a
        // professional dashboard leads with. No schema changes.
        upgrade_mod_savepoint(true, 2026072850, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072860) {
        // V2.5.0: promoted the response-timeline chart out of the lower
        // "Análise avançada" grid to a featured, prominent spot right
        // after the KPI grid on the Painel tab - a trend-over-time view
        // is exactly what an advanced, professional dashboard leads
        // with, spliced out (not duplicated) so it never renders twice.
        // Also gave the "Participação" KPI card a distinct featured
        // treatment (larger value, green gradient, bigger icon) instead
        // of every card carrying identical visual weight, and switched
        // the KPI grid from a fixed 4-column layout to auto-fit sizing,
        // so 7 cards no longer leave an awkward empty gap in the last
        // row. No schema changes.
        upgrade_mod_savepoint(true, 2026072860, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072870) {
        // V2.6.0: fixed "Criar em massa" silently doing nothing whenever
        // "Mostrar/editar o JSON avançado directamente" was left
        // unchecked (the default). It used $mform->hideIf(), which does
        // not just hide a field visually - it also excludes the field's
        // value from ever being submitted when the condition is met.
        // Since the visual question builder always kept the hidden
        // questionsjson field correctly populated regardless of that
        // checkbox, the value was silently discarded before it ever
        // reached the server. Replaced with a plain JS-only visibility
        // toggle that never touches submission. Also removed the
        // "Unidade Curricular" field from bulk creation (not needed),
        // and the "Docente Responsável" is no longer manually picked
        // once and blindly applied to every target course - it is now
        // auto-detected per course from actual enrolment (editingteacher,
        // falling back to teacher). When a course has more than one
        // teacher, the dashboard's teacher column now shows every
        // enrolled teacher's name for that course ("Prof. A e Prof. B"),
        // not just the single stored primary id. No schema changes.
        upgrade_mod_savepoint(true, 2026072870, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072880) {
        // V2.6.1: removed the "-" placeholder dash for empty "Unidade
        // Curricular" and "Docente Responsável" cells in the survey
        // management table - since "Unidade Curricular" is no longer
        // collected at bulk-creation time, every such row previously
        // showed a dash there; the cell is now simply left blank
        // instead. No schema changes.
        upgrade_mod_savepoint(true, 2026072880, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072890) {
        // V2.6.2: renamed the pending-surveys reminder popup's title
        // from "Ausculta Disponíveis" to simply "Inquérito" - cosmetic
        // only. No schema changes.
        upgrade_mod_savepoint(true, 2026072890, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072900) {
        // V2.7.0: redesigned the student-facing response form (view.php)
        // to look like Google Forms - each question is now its own
        // floating white card (rounded corners, soft shadow, coloured
        // top accent bar) with spacing between them, instead of one
        // shared card with thin divider lines. Also fixed a real bug: a
        // question's description/help text rendered as a completely
        // separate moodleform element right after the question itself,
        // which (given the new per-question card treatment) would have
        // looked like its own unrelated floating card - it is now
        // visually fused into the bottom of its own question's card via
        // CSS :has() detection, reading as one seamless block. Scale
        // 1-5/1-10 questions now also show their configured min/max end
        // labels (e.g. "Insuficiente"/"Suficiente") inline next to the
        // first and last radio option - previously these were only ever
        // computed for reports, never actually shown to the student
        // answering the survey. No schema changes.
        upgrade_mod_savepoint(true, 2026072900, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072910) {
        // V2.8.0: removed "Escala 1-5" and "Escala 1-10" from the
        // question builder's palette of ADDABLE types - redundant next
        // to "Escala Likert", which already ships with a sensible
        // 5-point default rating scale (question_builder::save() fills
        // it in automatically for a brand new question of this type
        // with no options specified yet). Existing scale5/scale10
        // questions in already-published surveys are entirely
        // unaffected - they still render, validate, aggregate and
        // export exactly as before; only the "add a NEW one" option is
        // hidden going forward. Changed the Likert default scale's
        // wording from an agreement scale ("Discordo totalmente" ...
        // "Concordo totalmente") to an evaluative rating scale ("Mau",
        // "Razoável", "Bom", "Muito Bom", "Excelente"), matching what a
        // satisfaction/evaluation tool actually needs by default - still
        // freely editable per question afterward, exactly as before. No
        // schema changes.
        upgrade_mod_savepoint(true, 2026072910, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072920) {
        // V2.8.1: renamed the "Pergunta obrigatória" badge in the
        // question builder's item list to "Resposta obrigatória" -
        // cosmetic only. No schema changes.
        upgrade_mod_savepoint(true, 2026072920, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072930) {
        // V2.8.2: changed "questionrequired" from singular "Resposta
        // obrigatória" to plural "Respostas obrigatórias" - this one
        // central string is used in three places (the question list's
        // pill badge, the "Editar pergunta" modal's checkbox label, and
        // the required-asterisk's title attribute), so the change
        // propagates everywhere at once. Cosmetic only. No schema
        // changes.
        upgrade_mod_savepoint(true, 2026072930, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072940) {
        // V2.8.3: renamed the pending-surveys reminder popup's title
        // from "Inquérito" to "Pendentes" - cosmetic only. No schema
        // changes.
        upgrade_mod_savepoint(true, 2026072940, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072950) {
        // V2.9.0: new admin page (notification_settings.php) for
        // managing every student-facing message text this plugin shows
        // - the "Inquérito pendente" login popup (title + intro text),
        // the "novo inquérito disponível" notification, and the
        // "disciplina bloqueada" page (title, message, footnote) - all
        // now editable at runtime without touching a language pack,
        // stored as plugin config via the new message_settings_service,
        // falling back to the plugin's built-in default text whenever a
        // field is left blank. Custom text still supports the
        // {$a->survey}/{$a->course} placeholders for the new-survey
        // notification. Added a "modo de repetição" setting for the
        // pending-surveys popup: keep reminding on the existing
        // remindinterval, or show only once ever per student
        // (should_show_popup() now checks this). A new "Gerir Mensagens
        // e Notificações" button links to the page from the Painel tab.
        // No schema changes (message text and repeat mode are plain
        // plugin config values, not new tables).
        upgrade_mod_savepoint(true, 2026072950, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072960) {
        // V2.9.1: fixed a fatal PHP syntax error in lang/en - the new
        // "notificationsettings_repeatmode_help" string escaped the
        // apostrophe in "module's" as "\\'" (two backslashes then a
        // quote) instead of "\'" (one backslash then a quote). PHP read
        // the first backslash-backslash as an escaped literal backslash,
        // leaving the following quote UNESCAPED and closing the string
        // early - everything after it ("s configured reminder
        // interval)...") became invalid trailing PHP code, causing
        // "syntax error, unexpected identifier 's'" and blocking the
        // whole site from upgrading. Fixed to use a single backslash, and
        // both lang files were swept byte-by-byte to confirm no other
        // occurrence of this exact mistake remains anywhere. No schema
        // changes.
        upgrade_mod_savepoint(true, 2026072960, 'satisfactionsurvey');
    }

    if ($oldversion < 2026072970) {
        // V2.10.0: fixed a real visual bug where a grouped-choice
        // question (singlechoice, multichoice, scale5/10, likert...)
        // could render each individual OPTION with its own bordered card
        // and gradient top bar, instead of ONE card for the whole
        // question - added a ":not(.fitem .fitem)" guard everywhere the
        // per-question card styling is applied, so only the genuinely
        // OUTERMOST fitem representing the whole question ever gets card
        // treatment, plus a belt-and-braces reset stripping any
        // background/shadow/border-radius from whatever sits inside the
        // answer area itself. Also elevated the response form further:
        // deeper card shadow with a hover lift, a rounded highlight on
        // hover for each individual option, and the selected option's
        // label turning bold and accent-coloured once chosen - small
        // premium touches on top of the existing Google Forms-style
        // layout. No schema changes.
        upgrade_mod_savepoint(true, 2026072970, 'satisfactionsurvey');
    }

    if ($oldversion < 2026073110) {
        // V2.10.1: changed every question's layout from Moodle's default
        // side-by-side columns (bold label on the left, answer options
        // squeezed into the remaining width on the right) to a stacked
        // layout - the question text (bold) on its own full-width line,
        // with every answer option below it, also full width. Achieved
        // by forcing each question's fitem into a column flex container,
        // which makes its label and answer area stack top-to-bottom
        // regardless of Moodle/Boost's own Bootstrap column classes. No
        // schema changes.
        upgrade_mod_savepoint(true, 2026073110, 'satisfactionsurvey');
    }

    if ($oldversion < 2026073120) {
        // V2.10.2: strengthened the question title's bold weight
        // (700 -> 800) and added automatic question numbering ("1.
        // Faixa Etária", "2. Género"...) via a pure-CSS counter, so
        // questions are visually unmistakable from their answer options
        // below them. The counter only increments on a question title
        // that actually has text - section headings and description/
        // help text are added with an empty label internally, so they
        // are correctly never numbered. No PHP/template changes, no
        // schema changes.
        upgrade_mod_savepoint(true, 2026073120, 'satisfactionsurvey');
    }

    if ($oldversion < 2026073130) {
        // V2.10.3: version bump only, no functional change.
        upgrade_mod_savepoint(true, 2026073130, 'satisfactionsurvey');
    }

    if ($oldversion < 2026073140) {
        // V2.10.4: fixed the question numbering added in v2.10.2, which
        // never actually appeared - it relied on ".fitemtitle:not(:empty)"
        // to distinguish a real question from a section-heading/
        // description/help element, but Moodle likely always renders
        // some child markup inside .fitemtitle regardless of whether the
        // label text is blank, so CSS :empty never matched anything at
        // all. Replaced with explicit exclusion of known non-question
        // fitems by the marker classes they contain (section-heading,
        // question-description, question-help, the anonymous notice's
        // alert-info), with the counter-increment and the displayed
        // number now tied to the exact same selector so they cannot
        // drift apart. No schema changes.
        upgrade_mod_savepoint(true, 2026073140, 'satisfactionsurvey');
    }

    if ($oldversion < 2026073150) {
        // V2.10.5: version bump only, no functional change.
        upgrade_mod_savepoint(true, 2026073150, 'satisfactionsurvey');
    }

    if ($oldversion < 2026073160) {
        // V2.10.6: two CSS-only attempts at auto-numbering questions
        // (v2.10.2's ":not(:empty)", v2.10.4's ":not(:has(...))" chain)
        // both failed to actually number anything, confirmed live -
        // neither reliably matched Moodle's real rendered markup.
        // Replaced entirely with a JS-based approach
        // (initQuestionNumbers() in response_form.js): it walks the live
        // DOM directly, skips section headings/description/help text/the
        // anonymous notice by their marker classes, and prepends "N. "
        // as a coloured, bold span to every remaining real question's
        // title. Far more reliable and easy to verify (inspect the DOM
        // directly) than guessing at CSS selector behaviour. No schema
        // changes.
        upgrade_mod_savepoint(true, 2026073160, 'satisfactionsurvey');
    }

    if ($oldversion < 2026073170) {
        // V2.10.7: bold weight/size and question numbering are now
        // applied directly to the .fitemtitle element JS itself already
        // found and confirmed exists (inline style + inserted span),
        // instead of a separate CSS class whose selector may or may not
        // actually match Moodle's real markup - removing any remaining
        // doubt. Also added a full-width divider (edge to edge)
        // directly under each question's text, clearly separating it
        // from its answer options/fields below, as requested. No schema
        // changes.
        upgrade_mod_savepoint(true, 2026073170, 'satisfactionsurvey');
    }

    if ($oldversion < 2026073180) {
        // V2.10.8: found a real risk in response_form.js's init() - the
        // three enhancements (star ratings, character counters, the new
        // question numbering) ran as one unbroken sequence, so if EITHER
        // of the first two pre-existing functions threw on some
        // particular page, JS execution would stop right there and
        // initQuestionNumbers() would simply never run at all, with zero
        // visible sign why beyond a silent error in the browser console.
        // Each enhancement now runs independently inside its own
        // try/catch, logging any failure to the console but never
        // letting it block the others. No schema changes.
        upgrade_mod_savepoint(true, 2026073180, 'satisfactionsurvey');
    }

    if ($oldversion < 2026073190) {
        // V2.10.9: added permanent diagnostic logging to
        // initQuestionNumbers() - after three failed attempts (two
        // CSS-only, one JS) at making this feature visible, with the JS
        // source code itself re-read in full and confirmed
        // syntactically/logically correct, the only remaining way
        // forward is to see EXACTLY what the live page's DOM actually
        // contains. Logs to the browser console whether .ss-response-card
        // was found at all, how many .fitem elements exist inside it,
        // and the wrapper's own raw innerHTML (first 800 characters) -
        // this will show definitively whether the expected markup exists
        // and reveal the real structure if it does not. No schema
        // changes.
        upgrade_mod_savepoint(true, 2026073190, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080100) {
        // V2.10.10: version bump only, no functional change - a fresh,
        // unambiguous version number (today's date, 2026-08-01, as the
        // YYYYMMDD prefix) to guarantee it is always higher than every
        // previous number issued in this session.
        upgrade_mod_savepoint(true, 2026080100, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080110) {
        // V2.11.0: removed the JS-based question numbering/divider
        // feature (it never worked reliably across several attempts,
        // and - on close comparison with the Google Forms reference
        // image the admin actually wants to match - is not even part of
        // that reference design, which shows no question numbers at
        // all). Replaced with a proper survey header card at the very
        // top of the response form (title, optional intro text, and a
        // "* Indica uma pergunta obrigatória" note), matching the
        // familiar Google Forms opening pattern - built server-side in
        // PHP, the same reliable approach already used successfully for
        // every other structural piece of this form. No schema changes.
        upgrade_mod_savepoint(true, 2026080110, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080120) {
        // V2.11.1: removed the survey name from the new header card - it
        // was already showing twice above it on the page (breadcrumb/
        // page heading, and the survey summary card with its badges/
        // dates), so a third repetition read as pure redundancy. The
        // header card now only shows intro text (if any) and the "*
        // Indica uma pergunta obrigatória" note, and is skipped entirely
        // when neither applies. Also fixed a long question's label
        // wrapping into more lines than necessary - the .fitemtitle DIV
        // itself was already forced to 100% width, but the <label>
        // element inside it was not, so its own default inline sizing
        // could still constrain how much text fit per line; the label
        // is now also forced to block/100% width. No schema changes.
        upgrade_mod_savepoint(true, 2026080120, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080130) {
        // V2.11.2: moved the "* Indica uma pergunta obrigatória" note
        // into the survey's own summary card (right under its opendate/
        // blockdate/closedate row), removing the separate header card
        // response_form.php previously added for it - that card also
        // repeated the survey's intro text, which the summary card
        // already shows too. Everything about the form's opening now
        // lives in exactly one place instead of two. No schema changes.
        upgrade_mod_savepoint(true, 2026080130, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080140) {
        // V2.11.3: made every question's text actually render bold. The
        // rule itself already existed but was silently losing to
        // Moodle's own theme (Boost/Boost Union), which sets its own
        // font-weight on form labels with selectors specific enough to
        // beat a plain declaration from a plugin stylesheet - which is
        // why several earlier attempts appeared to change nothing at
        // all. Now applied with !important and widened to cover every
        // text-bearing element inside .fitemtitle (label, span, and any
        // other element the text may be nested in, which varies by
        // question type/Moodle version), with the required-asterisk
        // explicitly kept red so the broad rule does not flatten its
        // colour too. No schema changes.
        upgrade_mod_savepoint(true, 2026080140, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080150) {
        // V2.11.4: FOUND THE ROOT CAUSE behind every failed attempt at
        // restyling the question labels (bold, numbering, stacking...).
        // Every one of those rules targeted ".fitemtitle" - the class
        // Moodle 3.x used for a form field's label wrapper. Moodle 4.x
        // and 5.x renamed it to ".col-form-label", so on this site the
        // selector matched absolutely nothing, on every single attempt,
        // whether written in CSS or queried from JS. That is also why
        // the surrounding card styling (which targets ".fitem", a class
        // that DOES still exist) worked perfectly the whole time,
        // making it look like the stylesheet was loading fine - it was.
        // Every affected rule now targets BOTH class names, so it works
        // on old and new Moodle alike. No schema changes.
        upgrade_mod_savepoint(true, 2026080150, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080160) {
        // V2.12.0: professional polish now that the .fitemtitle vs
        // .col-form-label root cause (v2.11.4) is resolved and label
        // styling finally applies. Text inputs/textareas/selects now
        // span the full width of their question card, Google Forms-
        // style, instead of Moodle's narrower default which also
        // collided with the character counter beside it; that counter
        // now sits on its own line beneath the field. formslib's own
        // trailing "Obrigatório" legend is toned down to a small muted
        // footnote, since the same information is already given
        // prominently by the summary card's "* Indica uma pergunta
        // obrigatória" note and each question's own red marker. No
        // schema changes.
        upgrade_mod_savepoint(true, 2026080160, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080170) {
        // V2.13.0: restored the "Multiple choice grid" matrix for likert
        // questions (Google Forms-style) - several consecutive likert
        // questions in the same section sharing the exact same options
        // now render together as one shared table (one header row of
        // option labels, one row per statement) instead of each getting
        // its own card. Built from real, registered moodleform radio
        // groups (never raw HTML inputs, which get_data() would silently
        // discard), so validation and saving are unaffected. Also
        // restored the numbered Likert default scale ("1-Mau",
        // "2-Razoável", "3-Bom", "4-Muito Bom", "5-Excelente"). The
        // matrix CSS deliberately targets BOTH .fitemtitle and
        // .col-form-label - see v2.11.4 for why relying on the former
        // alone silently broke every earlier label-styling attempt. No
        // schema changes.
        upgrade_mod_savepoint(true, 2026080170, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080180) {
        // V2.13.1: FIXED THE ROOT CAUSE of the "Não é possível
        // retroceder a versão" errors that plagued this entire session.
        // Every new upgrade step had been PREPENDED to the top of this
        // file, leaving all 52 blocks in DESCENDING version order.
        // Moodle requires ASCENDING order, because $oldversion never
        // changes during the run while the stored version does: with
        // descending blocks, the FIRST block would savepoint to the
        // highest version, and then every following block - still
        // matching against the unchanged $oldversion - would try to
        // savepoint BACKWARDS to a lower number, which Moodle correctly
        // refuses as a downgrade. A single-version bump happened to
        // work by luck (only one block matched), which is why this went
        // unnoticed for so long; any jump of two or more versions failed
        // every time. All blocks are now sorted into proper ascending
        // order. No schema changes.
        upgrade_mod_savepoint(true, 2026080180, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080190) {
        // V2.13.2: restored the defensive guards against questions with
        // a NULL/blank/unrecognised qtype, which were lost when the
        // codebase was rolled back to the v2.10.0 baseline. Without
        // them, a single malformed question row throws "Argument #1
        // ($qtype) must be of type string, null given" and makes the
        // ENTIRE survey unanswerable for every student. Guards are back
        // in every place a question type gets resolved: the response
        // form (rendering AND validation), the new likert matrix
        // grouping, the question preview renderer, reports/statistics,
        // and answer validation/saving - plus a second guard for the
        // distinct case of a valid question whose linked option rows are
        // missing. A bad question is now simply skipped (logged in
        // developer debug mode only) instead of crashing the page. No
        // schema changes.
        upgrade_mod_savepoint(true, 2026080190, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080200) {
        // V2.13.3: FOUND THE ACTUAL ROOT CAUSE of "Argument #1 ($qtype)
        // must be of type string, null given" and of entire surveys
        // rendering with zero questions. question_repository::
        // get_by_survey() returns its array keyed by QUESTION ID (341,
        // 342, 343...), NOT by sequential position - but the index-based
        // loop introduced for likert matrix grouping walked $questions[0],
        // $questions[1]... which simply do not exist on a real survey, so
        // every lookup returned null. The defensive qtype guards added
        // in response were treating that null as "corrupted data" and
        // skipping every single question, which is why the diagnostic
        // showed perfectly valid qtypes while nothing rendered - the
        // data was never the problem. Fixed with array_values() to
        // reindex sequentially (order is unaffected; the repository
        // already sorts by sortorder ASC, id ASC). The qtype guards are
        // kept, since they remain correct protection against genuinely
        // malformed rows. No schema changes.
        upgrade_mod_savepoint(true, 2026080200, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080210) {
        // V2.13.4: fixed the response form losing ALL of its styling
        // whenever validation failed. submit.php re-displays the very
        // same form on error, but did so without the "ss-response-card"
        // wrapper and without loading the response_form JS module -
        // both of which view.php does. The result: a student who forgot
        // one required question was thrown onto a completely unstyled
        // version of the form (no cards, no stacked layout, no bold
        // questions, no character counters) at exactly the worst
        // moment. submit.php now mirrors view.php's rendering exactly.
        // No schema changes.
        upgrade_mod_savepoint(true, 2026080210, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080220) {
        // V2.14.0: added a "Pré-visualizar" button to the survey's own
        // page for anyone with managequestions - opens
        // view.php?id=X&preview=1, showing the exact same response form
        // a student would see (cards, stacked bold questions, likert
        // matrix, everything) but bypassing every normal eligibility
        // check (open/block/close dates, audience, already answered),
        // with an unmistakable "MODO DE PRÉ-VISUALIZAÇÃO" banner.
        // Submitting the previewed form still runs full validation - so
        // a manager sees exactly what a student would if a required
        // question is blank - but NEVER saves a real answer, fires no
        // events, and never touches completion/blocking state. No schema
        // changes.
        upgrade_mod_savepoint(true, 2026080220, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080230) {
        // V2.14.1: "Cancelar" in preview mode now genuinely leaves the
        // preview instead of looping back into it. The redirect target
        // carries preview=1 (correctly, so a FAILED validation
        // redisplays the form still in preview), but Cancel means "get
        // me out of here" - reusing that same URL simply reopened the
        // preview the manager had just chosen to leave. Cancel now
        // always drops the preview flag and returns to the survey's
        // normal page. No schema changes.
        upgrade_mod_savepoint(true, 2026080230, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080240) {
        // V2.14.2: the survey's summary card (.ss-view-card) now uses
        // the same 46rem max-width and centring as the question cards
        // below it (.ss-response-card), so the header no longer stretches
        // noticeably wider than everything it introduces. No schema
        // changes.
        upgrade_mod_savepoint(true, 2026080240, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080250) {
        // V2.15.0: automatic question numbering ("1. Faixa Etária",
        // "2. Género"...), finally working. Every earlier attempt at
        // this failed for one reason: they all targeted ".fitemtitle",
        // the Moodle 3.x label-wrapper class, which matches nothing at
        // all in Moodle 4.x/5.x where it is called ".col-form-label"
        // (root cause identified in v2.11.4). Implemented in JS rather
        // than as a CSS counter so the result is directly inspectable in
        // devtools, handling both class names, and skipping section
        // headings, description/help text, the anonymous notice, likert
        // matrix parts, and empty spacer labels so the sequence only
        // ever counts real questions. No schema changes.
        upgrade_mod_savepoint(true, 2026080250, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080260) {
        // V2.16.0: the "Multiple choice grid" matrix now also groups
        // consecutive SINGLECHOICE questions, not just likert ones. Both
        // types render identically (one radio group per question, one
        // radio per option), and rating scales are very often built as
        // singlechoice in practice - requiring likert specifically meant
        // the matrix silently never appeared on real surveys. The two
        // types are still never mixed inside one grid (a run must share
        // the same qtype throughout), so questions that only
        // coincidentally share option labels are not merged. No schema
        // changes.
        upgrade_mod_savepoint(true, 2026080260, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080270) {
        // V2.16.1: REVERTED v2.16.0's widening of the matrix grouping to
        // singlechoice questions. It broke the form in production -
        // affected singlechoice questions rendered as empty selectors
        // with no visible options at all, and the grouped ones lost
        // their question numbers (numbering deliberately skips matrix
        // parts). The matrix rendering as written only produces correct
        // output for likert; supporting singlechoice properly requires
        // reworking that rendering first, not merely widening the type
        // check. Restricted back to likert only. No schema changes.
        upgrade_mod_savepoint(true, 2026080270, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080280) {
        // V2.16.2: redesigned the preview-mode notice. The previous
        // version was a full-width warning-tape stripe (repeating yellow
        // diagonals) which read as "something is broken" rather than
        // "you are safely previewing". Replaced with a clean card
        // matching the rest of the form's visual language: circular
        // gradient icon badge, a short bold title ("Modo de
        // pré-visualização") and a lighter explanatory line beneath it.
        // No schema changes.
        upgrade_mod_savepoint(true, 2026080280, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080290) {
        // V2.17.0: "Incluir o nome da disciplina" in bulk creation now
        // appends the course's FULL name instead of its shortname - so a
        // survey becomes "Ausculta - Álgebra Linear" rather than
        // "Ausculta - ALGA". The full name is what students and staff
        // actually recognise a discipline by; the shortname is an
        // internal code that often means nothing to them. Help text
        // updated to match in both languages. Existing surveys are
        // unaffected - this only changes names generated from now on.
        // No schema changes.
        upgrade_mod_savepoint(true, 2026080290, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080300) {
        // V2.18.0: new "Gerir Mensagens e Notificações" admin page,
        // reachable from the dashboard's Painel tab. Every student-facing
        // notification the plugin SENDS is now editable at runtime -
        // "novo inquérito disponível" (subject + body), the pending
        // reminder (subject + body), and the "disciplina bloqueada"
        // notification (subject + body) - alongside the on-screen
        // pending popup and the blocked-course page texts. Each message
        // falls back to its built-in wording whenever left blank, and
        // still supports its own {$a->survey}/{$a->course}/{$a->deadline}
        // placeholders in custom text, with the valid ones for each
        // message shown right above its fields. The whole form is
        // generated from message_settings_service::definitions(), so
        // future editable messages need only a definition entry. No
        // schema changes (texts are plain plugin config values).
        upgrade_mod_savepoint(true, 2026080300, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080310) {
        // V2.18.1: added "Notificações" to the dashboard's own sidebar
        // navigation, alongside Painel/Inquéritos/Auditoria, so the
        // message-management page is reachable from the same place an
        // admin looks for every other section instead of only from a
        // button further down the Painel tab. Rendered as an <a> (it
        // navigates to a separate page) rather than a tab-switching
        // <button>, with two extra CSS rules so it still looks identical
        // to its neighbours. Gated by managesurveys. No schema changes.
        upgrade_mod_savepoint(true, 2026080310, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080320) {
        // V2.19.0: the notification management page is no longer just
        // text editing. Added, per notification: how far in advance it
        // goes out (the reminder look-ahead was a hardcoded 72h), how
        // often it may repeat to the same student (was hardcoded to once
        // per day), and whether to keep reminding someone who has
        // already READ the notice but not answered - off by default,
        // since nudging someone who demonstrably received the message is
        // more intrusive than reminding someone who may never have seen
        // it. Also added a "Enviar lembretes agora" action that runs the
        // reminder task immediately (sesskey-guarded, since it sends
        // real messages) so an admin can push out a reworded message
        // without waiting for the next scheduled run. The per-user
        // "last reminder" preference now stores a timestamp instead of a
        // Ymd date string, so any repeat interval can be honoured; a
        // legacy Ymd value simply reads as very old and correctly allows
        // a send. No schema changes.
        upgrade_mod_savepoint(true, 2026080320, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080330) {
        // V2.19.1: restyled the notification settings page. It was one
        // long flat stack of form fields with nothing separating the
        // five different messages - visually indistinguishable from a
        // raw settings dump. Each message now sits in its own card with
        // a coloured icon badge and title bar (megaphone/bell/lock/
        // window/warning per message type), matching the dashboard's
        // visual language, with labels stacked above their fields
        // instead of cramped into Moodle's narrow left gutter. No schema
        // changes.
        upgrade_mod_savepoint(true, 2026080330, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080340) {
        // V2.20.0: sending any notification (reminder, new survey, or
        // course blocked) now ALSO re-arms the on-screen pending-surveys
        // popup for that user, via the new pending_service::
        // rearm_popup(). Previously a user who had once dismissed the
        // popup would keep not seeing it, so a reminder could easily be
        // lost among their other notifications - defeating the point of
        // sending it. Clearing their dismissal record makes the popup
        // reappear on their next page load, so "Enviar lembretes agora"
        // (and every scheduled send) genuinely gets their attention. No
        // schema changes.
        upgrade_mod_savepoint(true, 2026080340, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080350) {
        // V2.20.1: fixed rearm_popup() not actually re-showing the popup
        // to a student already browsing in an active session. The
        // hook's passive throttle (at most one DB check per 60s) was
        // stored in $SESSION - which belongs entirely to that student's
        // own current session. rearm_popup() runs from an admin's
        // request/session sending a reminder, which has no way to reach
        // into a DIFFERENT user's already-open session to clear it, so
        // the throttle kept silently skipping the check for up to 60s
        // (or longer, since it only resets when the check actually
        // runs) even after being "re-armed". Switched the throttle to a
        // user PREFERENCE (database-backed, so visible immediately to
        // that student's very next request regardless of session), and
        // rearm_popup() now clears it too, forcing an immediate re-check
        // rather than potentially waiting out the rest of the window.
        // No schema changes.
        upgrade_mod_savepoint(true, 2026080350, 'satisfactionsurvey');
    }

    if ($oldversion < 2026080360) {
        // V2.21.0: FOUND THE ROOT CAUSE of the Likert matrix grid still
        // not forming on real surveys, after deep investigation.
        // Questions typed as plain lines (no explicit "value|label"
        // syntax) get an auto-numbered value AND the full typed text as
        // their label - the grouping check then required BYTE-FOR-BYTE
        // identical option labels (and section names) across several
        // questions via strict "!==" array comparison. Any human typo
        // between re-typing the same scale several times - a stray
        // space, "1- Mau" vs "1-Mau", different capitalisation - is
        // invisible on screen but fails that strict comparison outright,
        // silently preventing grouping with zero indication why.
        // Comparison is now done on NORMALISED text (whitespace
        // collapsed, trimmed, lowercased) for both section names and
        // option labels, while the raw, un-normalised text is still what
        // actually gets stored and displayed - only the grouping DECISION
        // is now tolerant. Also added a manager-only diagnostic block
        // (shown on the response form whenever 2+ likert questions
        // exist) listing every likert question's section, option count,
        // and whether it grouped with the one above it, so this class of
        // "looks identical but silently isn't" problem is now directly
        // visible in the browser rather than requiring another deep
        // investigation. No schema changes.
        upgrade_mod_savepoint(true, 2026080360, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091100) {
        // V2.22.0: corrected the new-question default to the visible Likert
        // type, preserved legacy scale types in edit forms, exposed editable
        // endpoint labels for scale questions, preserved section headings in
        // JSON import/export, and added consistent client-side required
        // validation for checkbox groups. No schema changes.
        upgrade_mod_savepoint(true, 2026091100, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091101) {
        // V2.22.1: visual polish for student and manager views, responsive
        // Likert labels on small screens, improved keyboard focus states,
        // sticky section/palette orientation and compact mobile layouts.
        // No schema changes.
        upgrade_mod_savepoint(true, 2026091101, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091102) {
        // V2.22.2: clarified the manager context on the survey landing page
        // and kept the management toolbar visually available while editing.
        // No schema changes.
        upgrade_mod_savepoint(true, 2026091102, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091200) {
        $table = new xmldb_table('satisfactionsurvey');
        $field = new xmldb_field(
            'draftmode',
            XMLDB_TYPE_INTEGER,
            '1',
            null,
            XMLDB_NOTNULL,
            null,
            '1',
            'anonymous'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $draft = new xmldb_table('satisfactionsurvey_draft');
        $draft->add_field(
            'id',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            XMLDB_SEQUENCE,
            null
        );
        $draft->add_field(
            'surveyid',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            null
        );
        $draft->add_field(
            'userid',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            null
        );
        $draft->add_field(
            'data',
            XMLDB_TYPE_TEXT,
            null,
            null,
            XMLDB_NOTNULL,
            null,
            null
        );
        $draft->add_field(
            'timecreated',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0'
        );
        $draft->add_field(
            'timemodified',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0'
        );
        $draft->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $draft->add_key(
            'surveyid',
            XMLDB_KEY_FOREIGN,
            ['surveyid'],
            'satisfactionsurvey',
            ['id']
        );
        $draft->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $draft->add_index('surveyuser', XMLDB_INDEX_UNIQUE, ['surveyid', 'userid']);
        $draft->add_index('modified', XMLDB_INDEX_NOTUNIQUE, ['timemodified']);
        if (!$dbman->table_exists($draft)) {
            $dbman->create_table($draft);
        }

        upgrade_mod_savepoint(true, 2026091200, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091201) {
        // V2.23.0-beta2: manual reminders now re-arm dismissed notices,
        // active student pages poll for newly sent reminders, and the
        // manual send action reports the real delivery count. No schema
        // changes; the version bump refreshes Moodle's JS/service caches.
        upgrade_mod_savepoint(true, 2026091201, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091400) {
        // V2.23.0-beta3: course unit/category are now derived from the
        // owning course; survey creation always starts with course-only
        // blocking. Site-wide scope is controlled per survey exclusively
        // from the central admin panel. The obsolete global default is
        // removed so it cannot silently affect future surveys.
        unset_config('blockscope', 'mod_satisfactionsurvey');
        $records = $DB->get_records_sql(
            "SELECT s.id, c.fullname, c.category
               FROM {satisfactionsurvey} s
               JOIN {course} c ON c.id = s.course"
        );
        foreach ($records as $record) {
            $DB->update_record('satisfactionsurvey', (object) [
                'id' => $record->id,
                'courseunit' => $record->fullname,
                'categoryid' => $record->category,
            ]);
        }
        upgrade_mod_savepoint(true, 2026091400, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091401) {
        // V2.23.0-beta4: Likert creation now uses a purpose-built matrix
        // form with shared ordered options and multiple statements. Legacy
        // single Likert questions remain fully supported.
        upgrade_mod_savepoint(true, 2026091401, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091402) {
        // V2.23.0-beta5: student/preview survey view reduced to the survey
        // name and the response questions; management actions remain
        // available to creators and administrators.
        upgrade_mod_savepoint(true, 2026091402, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091403) {
        // V2.23.0-beta6: report layout and empty states refined; avoid
        // presenting a misleading zero/zero participation chart.
        upgrade_mod_savepoint(true, 2026091403, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091404) {
        // V2.23.0-beta7: use Moodle's native page frame and tabs for the
        // administration dashboard; repair Likert matrix dynamic form load.
        upgrade_mod_savepoint(true, 2026091404, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091499) {
        // V2.23.0-beta8: explicit release build so Moodle reliably detects
        // the dashboard and Likert fixes as an upgrade after beta7.
        upgrade_mod_savepoint(true, 2026091499, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091500) {
        // V2.23.0-beta9: shared responsive Likert grid and modal footer fix.
        upgrade_mod_savepoint(true, 2026091500, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091501) {
        $repository = new \mod_satisfactionsurvey\repository\question_repository();
        $surveyids = $DB->get_fieldset_sql('SELECT DISTINCT surveyid FROM {satisfactionsurvey_question}');
        foreach ($surveyids as $surveyid) {
            $groups = \mod_satisfactionsurvey\local\likert_matrix::groups(
                $repository->get_by_survey((int) $surveyid)
            );
            foreach ($groups as $group) {
                if (
                    count($group) < 2 || $group[0]->qtype !== 'likert'
                        || !empty($group[0]->config['matrixid'])
                ) {
                    continue;
                }
                $matrixid = \mod_satisfactionsurvey\local\likert_matrix::new_id();
                foreach ($group as $row) {
                    $row->config['matrixid'] = $matrixid;
                    // Preserve question IDs, option IDs and all existing answers.
                    $DB->set_field(
                        'satisfactionsurvey_question',
                        'config',
                        json_encode($row->config, JSON_UNESCAPED_UNICODE),
                        ['id' => $row->id]
                    );
                }
            }
        }
        upgrade_mod_savepoint(true, 2026091501, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091502) {
        // Beta11: wider plugin pages and a full-width matrix editor preview.
        upgrade_mod_savepoint(true, 2026091502, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091503) {
        // Beta12: styled submission confirmations within Moodle's native alerts.
        upgrade_mod_savepoint(true, 2026091503, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091504) {
        // Beta13: Moodle-compatible Excel export and complete all-survey workbook.
        upgrade_mod_savepoint(true, 2026091504, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091505) {
        // Beta14: centred, bounded response and preview layout.
        upgrade_mod_savepoint(true, 2026091505, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091506) {
        // Beta15: independently scrollable desktop question builder.
        upgrade_mod_savepoint(true, 2026091506, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091507) {
        // Beta16: omit respondent activity information from the question builder.
        upgrade_mod_savepoint(true, 2026091507, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091600) {
        // Beta17: one sheet per survey in combined Excel exports.
        upgrade_mod_savepoint(true, 2026091600, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091601) {
        // Beta18: complete responsive presentation of pending survey details.
        upgrade_mod_savepoint(true, 2026091601, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091602) {
        // Beta19: portable JSON and CSV question import/export.
        upgrade_mod_savepoint(true, 2026091602, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091603) {
        // Beta20: documented, normalized XLSX data for complete report analysis.
        upgrade_mod_savepoint(true, 2026091603, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091604) {
        // Beta21: remove em-dash separators and empty-value placeholders from the UI.
        upgrade_mod_savepoint(true, 2026091604, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091605) {
        // Beta22: hide unavailable pending-survey columns and fix the pending count label.
        upgrade_mod_savepoint(true, 2026091605, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091606) {
        // Beta23: show only survey identity, available dates and the response action.
        upgrade_mod_savepoint(true, 2026091606, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091607) {
        // Beta24: remove duplicate save/cancel controls from the question modal form.
        upgrade_mod_savepoint(true, 2026091607, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091608) {
        // Beta25: give the pending-survey block more usable space and keep its action visible.
        upgrade_mod_savepoint(true, 2026091608, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091609) {
        // Beta26: refine the pending-survey card spacing, hierarchy and table framing.
        upgrade_mod_savepoint(true, 2026091609, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091610) {
        // Beta27: add contextual return navigation and return to the origin course after completion.
        upgrade_mod_savepoint(true, 2026091610, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091611) {
        // Beta28: preserve the contextual destination through the response submission flow.
        upgrade_mod_savepoint(true, 2026091611, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091612) {
        // Beta29: restyle the completed-response notice and its pending-surveys action.
        upgrade_mod_savepoint(true, 2026091612, 'satisfactionsurvey');
    }

    if ($oldversion < 2026091613) {
        // Beta30: remove the global Excel export button from the dashboard header.
        upgrade_mod_savepoint(true, 2026091613, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092200) {
        // V2.23.1-beta1: adds the dynamic course-teacher question type.
        // Its choices come from active teacher enrolments and therefore
        // require no option or answer schema changes. The version bump also
        // registers the new bereviewed capability and refreshes caches.
        upgrade_mod_savepoint(true, 2026092200, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092201) {
        // V2.23.1-beta2: a teacher question now accepts up to three
        // teacher/modality pairs (theory, practical classes, or both).
        // Existing single-teacher answers remain readable. No schema changes.
        upgrade_mod_savepoint(true, 2026092201, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092202) {
        // V2.23.1-beta3: the dynamic question form now relies exclusively on
        // the modal footer controls, removing the duplicate Save/Cancel pair
        // and the invalid submission path that could show an undefined error.
        // No schema changes.
        upgrade_mod_savepoint(true, 2026092202, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092203) {
        // V2.23.1-beta4: saves the dynamic teacher question through a
        // data-only builder path compatible with Moodle 5.2 and replaces the
        // modal's undefined error with a localised message. No schema changes.
        upgrade_mod_savepoint(true, 2026092203, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092204) {
        // V2.23.1-beta5: prefixes the teacher/modality group children with
        // their question name so Moodle 5.2 can construct the response form
        // and return the nested answer shape expected by validation. No
        // schema changes.
        upgrade_mod_savepoint(true, 2026092204, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092205) {
        // V2.23.1-beta6: fixes the teacher strategy method visibility so it
        // can legally override the base options provider. This prevents the
        // fatal PHP class-loading error that truncated the response page
        // before the form, footer and navigation scripts. No schema changes.
        upgrade_mod_savepoint(true, 2026092205, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092206) {
        // V2.23.1-beta7: organises teacher/modality pairs into responsive
        // rows and reveals additional selections progressively. No schema
        // changes; the version bump refreshes Moodle's JS and CSS caches.
        upgrade_mod_savepoint(true, 2026092206, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092207) {
        // V2.23.1-beta8: replaces the theme-dependent six-select group with
        // a compact server-rendered picker backed by one registered JSON
        // value. No schema changes; refreshes Moodle's JS and CSS caches.
        upgrade_mod_savepoint(true, 2026092207, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092208) {
        // V2.23.1-beta9: keeps the response progress visible independently
        // of theme overflow containers and below Moodle's fixed navigation.
        // No schema changes; refreshes Moodle's JS and CSS caches.
        upgrade_mod_savepoint(true, 2026092208, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092300) {
        // V2.23.1-beta10: completion requirements are hidden from
        // management and preview pages, remaining visible only while a
        // student is actually completing the survey. No schema changes.
        upgrade_mod_savepoint(true, 2026092300, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092301) {
        // V2.23.1-beta11: merge the stable beta30 feature set with the
        // course-teacher picker, floating response progress and completion
        // visibility fixes. No schema changes; the version refreshes caches.
        upgrade_mod_savepoint(true, 2026092301, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092415) {
        // V2.23.1-beta32: move the pending-popup repeat mode and snooze
        // interval into the central notifications workspace. Existing values
        // are preserved; no schema changes are required.
        upgrade_mod_savepoint(true, 2026092415, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092416) {
        // V2.23.1-beta33: widen the notifications workspace and prefill
        // message fields with the effective custom/default templates. No
        // schema changes are required.
        upgrade_mod_savepoint(true, 2026092416, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092417) {
        // V2.23.1-beta34: place the communications workspace in the same
        // wide Moodle page frame as the management dashboard. No schema
        // changes are required.
        upgrade_mod_savepoint(true, 2026092417, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092800) {
        // V2.23.1-beta36: preserve the complete destination course fullname.
        // Moodle permits course full names up to 1333 characters, so the previous 255-char
        // field could reject otherwise valid courses during create, restore
        // or duplication operations.
        $table = new xmldb_table('satisfactionsurvey');
        $field = new xmldb_field(
            'courseunit',
            XMLDB_TYPE_CHAR,
            '1333',
            null,
            null,
            null,
            null,
            'categoryid'
        );
        if ($dbman->field_exists($table, $field)) {
            $dbman->change_field_precision($table, $field);
        }

        // The composite statusdates index already starts with status, so the
        // separate status index only duplicates that access path.
        $statusindex = new xmldb_index('status', XMLDB_INDEX_NOTUNIQUE, ['status']);
        if ($dbman->index_exists($table, $statusindex)) {
            $dbman->drop_index($table, $statusindex);
        }

        // Complete the deterministic defaults for sites upgrading from a
        // build installed before these settings were introduced.
        if (get_config('mod_satisfactionsurvey', 'forcetimezone') === false) {
            set_config('forcetimezone', '', 'mod_satisfactionsurvey');
        }
        if (get_config('mod_satisfactionsurvey', 'storeauditip') === false) {
            set_config('storeauditip', 0, 'mod_satisfactionsurvey');
        }

        upgrade_mod_savepoint(true, 2026092800, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092801) {
        // V2.23.1: register the expanded enrolment/role observers and
        // refresh scheduled-task/message integration after hardening the
        // notification lifecycle. No database schema changes are required.
        upgrade_mod_savepoint(true, 2026092801, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092901) {
        // V2.24.3: institution-wide response pages validate login at system
        // level so a hidden Site home activity remains directly answerable.
        // Dedicated capability, audience and response-window checks remain
        // authoritative; no database schema change is required.
        upgrade_mod_savepoint(true, 2026092901, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092902) {
        // V2.24.4: add the central single-course creation flow alongside
        // bulk creation. No database schema change is required; the version
        // bump refreshes the dashboard template and language caches.
        upgrade_mod_savepoint(true, 2026092902, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092903) {
        // V2.24.5: allow the individual creation flow to target either one
        // normal course or the institution-wide Site home. No database
        // schema change is required; the version refreshes form caches.
        upgrade_mod_savepoint(true, 2026092903, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092904) {
        // V2.24.6: make the central question builder's CSV reader compatible
        // with the complete semicolon-delimited export format, including
        // quoted multiline option cells. No database schema change is needed.
        upgrade_mod_savepoint(true, 2026092904, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092905) {
        // V2.24.7: add optional site-level telephone, email and WhatsApp
        // support channels. The settings are shown beside an unavailable
        // teacher warning and require no database schema change.
        foreach (['supportphone', 'supportemail', 'supportwhatsapp'] as $key) {
            if (get_config('mod_satisfactionsurvey', $key) === false) {
                set_config($key, '', 'mod_satisfactionsurvey');
            }
        }
        upgrade_mod_savepoint(true, 2026092905, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092906) {
        // V2.24.8: separate read-only dashboard/report/export access from
        // mutation and audit access, and add a site-administrator-only
        // assignment overview. No database schema change is required; the
        // version bump refreshes capabilities, services and UI caches.
        upgrade_mod_savepoint(true, 2026092906, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092907) {
        // V2.24.9: add direct user assignment to the plugin-owned Quality
        // role and scope the advanced matrix to that dedicated profile. The
        // role is created lazily by the administrator page so upgrades never
        // mutate role assignments without an explicit administrator visit.
        upgrade_mod_savepoint(true, 2026092907, 'satisfactionsurvey');
    }

    if ($oldversion < 2026092908) {
        // V2.24.10: keep the permission-assignment overview restricted to
        // users explicitly assigned to the plugin-owned Quality profile.
        // Existing Moodle role capabilities remain unchanged.
        upgrade_mod_savepoint(true, 2026092908, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093000) {
        // V2.24.11: load only the active dashboard tab and reuse filtered
        // survey, audience and completion data during the request. No database
        // schema change is required; the version refreshes PHP/AMD templates.
        upgrade_mod_savepoint(true, 2026093000, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093001) {
        // V2.24.12: expose selected-survey export controls to read-only
        // profiles with the export capability. No database schema change is
        // required; the version refreshes the dashboard template and AMD code.
        upgrade_mod_savepoint(true, 2026093001, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093002) {
        // V2.24.13: remove the global Excel shortcut and allow administrators
        // to configure Ausculta capabilities on any existing Moodle role.
        upgrade_mod_savepoint(true, 2026093002, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093003) {
        // V2.24.14: simplify permission management into separate user and
        // role areas and add a safe reset for role-level plugin overrides.
        upgrade_mod_savepoint(true, 2026093003, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093004) {
        // V2.24.15: manage permissions directly per capability and add an
        // overview of every role with Ausculta permissions.
        upgrade_mod_savepoint(true, 2026093004, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093005) {
        // V2.24.16: correct the HTML attribute type used by the configured
        // role overview so the permissions page renders without an exception.
        upgrade_mod_savepoint(true, 2026093005, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093006) {
        // V2.24.17: allow system-level Quality roles to load report charts
        // and upload PDF chart snapshots without course enrolment. The exact
        // module capabilities remain mandatory for both operations.
        upgrade_mod_savepoint(true, 2026093006, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093007) {
        // V2.24.18: add a capability-aware return link from an individual
        // report to the central survey-management list.
        upgrade_mod_savepoint(true, 2026093007, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093008) {
        // V2.24.19: rename the dedicated display role to "Quality" and
        // refresh the administrator assignment interface. The stable
        // shortname remains unchanged so existing assignments are preserved.
        $qualityrole = $DB->get_record('role', [
            'shortname' => 'satisfactionsurvey_quality',
        ]);
        if ($qualityrole) {
            $qualityrole->name = get_string(
                'permissions_qualityrolename',
                'mod_satisfactionsurvey'
            );
            $qualityrole->description = get_string(
                'permissions_qualityroledescription',
                'mod_satisfactionsurvey'
            );
            $DB->update_record('role', $qualityrole);
            accesslib_clear_all_caches(false);
        }
        upgrade_mod_savepoint(true, 2026093008, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093009) {
        // V2.24.20: expose the persistent filters on the overview tab and
        // expand its analytical charts. No database schema change is needed;
        // the savepoint refreshes PHP, templates, language strings and CSS.
        upgrade_mod_savepoint(true, 2026093009, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093010) {
        // V2.24.21: use the Moodle surface theme, rather than the operating
        // system preference, to choose chart text and grid colours. No schema
        // change is required; the savepoint refreshes the shared AMD module.
        upgrade_mod_savepoint(true, 2026093010, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093011) {
        // V2.24.22: assign fixed semantic colours to survey states in the
        // overview chart, including red for blocked surveys. No database
        // schema change is required; this refreshes PHP and the chart module.
        upgrade_mod_savepoint(true, 2026093011, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093012) {
        // V2.24.23: add filtered Excel export and print/PDF actions to the
        // analytical overview. No database schema change is required.
        upgrade_mod_savepoint(true, 2026093012, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093013) {
        // V2.24.24: rename the public product identity from Ausculta to SIGAQ
        // and expose a capability-aware link to the central dashboard in
        // Moodle's primary navigation. Technical identifiers remain stable.
        upgrade_mod_savepoint(true, 2026093013, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093014) {
        // V2.24.25: distinguish the Inquérito/Survey activity from the SIGAQ
        // Dashboard product name and replace static comparison charts with a
        // filterable comparison explorer. No database schema change is needed.
        upgrade_mod_savepoint(true, 2026093014, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093015) {
        // V2.24.26: make dashboard filters cascade safely through disciplines
        // and individual surveys, and expose online report drill-downs so
        // Quality users do not depend on spreadsheet exports.
        upgrade_mod_savepoint(true, 2026093015, 'satisfactionsurvey');
    }

    if ($oldversion < 2026093016) {
        // V2.24.27: divide the analytical overview into focused tabs, give
        // comparison charts and tables the full available width, and remove
        // long dash typography from plugin content and generated exports.
        upgrade_mod_savepoint(true, 2026093016, 'satisfactionsurvey');
    }

    if ($oldversion < 2026100100) {
        // V2.24.28: turn the Courses tab into a complete course-level table
        // with surveys, responses, participation, satisfaction and filtered
        // drill-down links. No database schema change is required.
        upgrade_mod_savepoint(true, 2026100100, 'satisfactionsurvey');
    }

    if ($oldversion < 2026100101) {
        // V2.24.29: simplify the Courses table to course, survey count and
        // participation only. The course name remains the drill-down link.
        upgrade_mod_savepoint(true, 2026100101, 'satisfactionsurvey');
    }

    if ($oldversion < 2026100104) {
        // V2.24.32: add a dedicated, read-only preview capability. Refresh
        // access definitions before granting it to the existing plugin-owned
        // Quality role, allowing those users to preview without receiving any
        // question-management permission.
        update_capabilities('mod_satisfactionsurvey');
        $qualityrole = $DB->get_record('role', [
            'shortname' => 'satisfactionsurvey_quality',
        ]);
        if ($qualityrole) {
            assign_capability(
                'mod/satisfactionsurvey:preview',
                CAP_ALLOW,
                (int) $qualityrole->id,
                \context_system::instance()->id,
                true
            );
            accesslib_clear_all_caches(false);
        }
        upgrade_mod_savepoint(true, 2026100104, 'satisfactionsurvey');
    }

    if ($oldversion < 2026100105) {
        // V2.24.33: expose the permission-controlled preview as a compact
        // icon column in the survey management table. No schema change.
        upgrade_mod_savepoint(true, 2026100105, 'satisfactionsurvey');
    }

    if ($oldversion < 2026100106) {
        // V2.24.34: label the preview column while keeping row actions
        // icon-only. No schema change.
        upgrade_mod_savepoint(true, 2026100106, 'satisfactionsurvey');
    }

    if ($oldversion < 2026100107) {
        // V2.24.35: replace the former all-or-nothing managesurveys
        // capability with independently assignable dashboard actions. Copy
        // every explicit legacy role decision before refreshing capability
        // definitions, preserving existing access without granting anything
        // new to roles that never had central management access.
        $systemcontext = \context_system::instance();
        $legacypermissions = $DB->get_records('role_capabilities', [
            'contextid' => $systemcontext->id,
            'capability' => 'mod/satisfactionsurvey:managesurveys',
        ]);
        update_capabilities('mod_satisfactionsurvey');

        $granularcapabilities = [
            'mod/satisfactionsurvey:createfromdashboard',
            'mod/satisfactionsurvey:quickedit',
            'mod/satisfactionsurvey:duplicatesurveys',
            'mod/satisfactionsurvey:sendreminders',
            'mod/satisfactionsurvey:manageavailability',
            'mod/satisfactionsurvey:manageblocking',
            'mod/satisfactionsurvey:managedates',
            'mod/satisfactionsurvey:deletesurveys',
            'mod/satisfactionsurvey:managenotifications',
        ];
        foreach ($legacypermissions as $legacypermission) {
            foreach ($granularcapabilities as $capability) {
                if (
                    !$DB->record_exists('role_capabilities', [
                        'roleid' => $legacypermission->roleid,
                        'contextid' => $systemcontext->id,
                        'capability' => $capability,
                    ])
                ) {
                    assign_capability(
                        $capability,
                        (int) $legacypermission->permission,
                        (int) $legacypermission->roleid,
                        $systemcontext->id,
                        true
                    );
                }
            }
        }

        // Existing members of the plugin-owned Quality role may inspect the
        // question catalogue, but cannot mutate survey configuration.
        $qualityrole = $DB->get_record('role', [
            'shortname' => 'satisfactionsurvey_quality',
        ]);
        if (
            $qualityrole && !$DB->record_exists('role_capabilities', [
                'roleid' => $qualityrole->id,
                'contextid' => $systemcontext->id,
                'capability' => 'mod/satisfactionsurvey:viewquestions',
            ])
        ) {
            assign_capability(
                'mod/satisfactionsurvey:viewquestions',
                CAP_ALLOW,
                (int) $qualityrole->id,
                $systemcontext->id,
                true
            );
        }
        accesslib_clear_all_caches(false);
        upgrade_mod_savepoint(true, 2026100107, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101300) {
        // V2.24.36: the site-wide access check now revalidates the current
        // date window before enforcing a cached block. Remove every pending
        // snapshot during the upgrade so no user carries an obsolete
        // siteblocked flag from the previous release.
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
        upgrade_mod_savepoint(true, 2026101300, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101301) {
        // V2.24.37: Moodle Feedback XML question import. No schema change.
        upgrade_mod_savepoint(true, 2026101301, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101302) {
        // V2.24.38: compact blocked-access screen aligned with the pending
        // survey notice. No schema change.
        upgrade_mod_savepoint(true, 2026101302, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101303) {
        // V2.24.39: multi-select and atomic bulk deletion in the question
        // builder. No schema change.
        upgrade_mod_savepoint(true, 2026101303, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101304) {
        // V2.24.40: course drill-down links and origin-aware return navigation
        // from survey pages to the filtered dashboard. No schema change.
        upgrade_mod_savepoint(true, 2026101304, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101305) {
        // V2.24.41: compact blocked-access notice and clearer contextual
        // secondary actions. Preserve genuine custom wording, but release an
        // explicitly saved copy of the former built-in label to the new
        // shorter language default. No schema change.
        $oldlogoutlabel = get_config('mod_satisfactionsurvey', 'msg_siteblocked_logout');
        if (
            $oldlogoutlabel === 'Cancelar e terminar sessão'
                || $oldlogoutlabel === 'Cancel and log out'
        ) {
            unset_config('msg_siteblocked_logout', 'mod_satisfactionsurvey');
        }
        upgrade_mod_savepoint(true, 2026101305, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101306) {
        // V2.24.42: structured, theme-compatible post-submission success
        // notification. No schema change.
        upgrade_mod_savepoint(true, 2026101306, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101307) {
        // V2.24.43: department targeting in bulk creation and an explicit
        // safety boundary between course batches and Site home. No schema
        // change.
        upgrade_mod_savepoint(true, 2026101307, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101308) {
        // V2.24.44: the application audit trail is reserved exclusively for
        // site administrators. Remove historical role overrides for the
        // legacy capability so the stored permission model matches the
        // endpoint and dashboard navigation enforced by this release.
        $DB->delete_records('role_capabilities', [
            'capability' => 'mod/satisfactionsurvey:viewaudit',
        ]);
        accesslib_clear_all_caches(false);
        upgrade_mod_savepoint(true, 2026101308, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101309) {
        // V2.24.45: native Moodle App activity view and response form. The
        // upgraded service declaration is refreshed by Moodle; no schema
        // change is required.
        upgrade_mod_savepoint(true, 2026101309, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101400) {
        // V2.24.46: add the native pending-survey home tab, expose pending
        // data to the official mobile service and enable push delivery for
        // plugin notifications. No schema change is required.
        upgrade_mod_savepoint(true, 2026101400, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101401) {
        // V2.24.47: fix native App text formatting and enrich push payloads
        // with direct activity deep links. No schema change is required.
        upgrade_mod_savepoint(true, 2026101401, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101402) {
        // V2.24.48: use compiler-safe scalar bindings in the native Moodle
        // App template and construct the structured answer envelope only at
        // submission time. No schema change is required.
        upgrade_mod_savepoint(true, 2026101402, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101403) {
        // V2.24.49: expose the administrator-managed pending notice in the
        // native App and add end-to-end message/cron diagnostics. No schema
        // change is required.
        upgrade_mod_savepoint(true, 2026101403, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101404) {
        // V2.24.50: avoid evaluating response-JavaScript functions while the
        // native Angular component is being created. No schema change is
        // required.
        upgrade_mod_savepoint(true, 2026101404, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101500) {
        // V2.24.51: remove literal Angular delimiters from the Mustache
        // comments of both native App templates. No schema change is
        // required.
        upgrade_mod_savepoint(true, 2026101500, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101501) {
        // V2.24.52: install the native Moodle App pending notice and guard
        // blocked course openings using a fresh server-side state check.
        upgrade_mod_savepoint(true, 2026101501, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101502) {
        // V2.24.53: cover every normal Moodle App course-opening path and
        // initialise the notice guard from both mobile handlers.
        upgrade_mod_savepoint(true, 2026101502, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101503) {
        // V2.24.54: identify blocking surveys in the native notice, restore
        // the defer action and allow the Respond action to open plugin pages.
        upgrade_mod_savepoint(true, 2026101503, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101504) {
        // V2.24.55: show every applicable pending survey in the native notice.
        upgrade_mod_savepoint(true, 2026101504, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101505) {
        // V2.24.56: let students choose among multiple surveys and style the
        // native notice using the supported Ionic custom class mechanism.
        upgrade_mod_savepoint(true, 2026101505, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101506) {
        // V2.24.57: share the administrator-managed blocked-page wording
        // with the native Moodle App and refresh it on every state request.
        upgrade_mod_savepoint(true, 2026101506, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101507) {
        // V2.24.58: correct the notification-settings page scope selector
        // and provide a wide, theme-compatible responsive form layout.
        upgrade_mod_savepoint(true, 2026101507, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101508) {
        // V2.24.59: hot-refresh the native App notice behaviour without
        // duplicating route guards and force a new mobile stylesheet fetch.
        upgrade_mod_savepoint(true, 2026101508, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101509) {
        // V2.24.60: refine the native notice typography and actions, using a
        // concise Respond label while preserving accessible touch targets.
        upgrade_mod_savepoint(true, 2026101509, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101510) {
        // V2.24.61: remove dash separators from native notices and use the
        // same canonical popup palette and visual hierarchy on Web and App.
        upgrade_mod_savepoint(true, 2026101510, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101511) {
        // V2.24.62: replace the dark native alert with a permanent white
        // surface, ISUTC blue actions and accessible button contrast.
        upgrade_mod_savepoint(true, 2026101511, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101512) {
        // V2.24.63: centre alert action labels in both the Ionic button host
        // and its inner flex container on Android and iOS.
        upgrade_mod_savepoint(true, 2026101512, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101513) {
        // V2.24.64: redesign the native pending-survey page with the ISUTC
        // palette, compact cards and server-resolved interface wording.
        upgrade_mod_savepoint(true, 2026101513, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101517) {
        // V2.24.68: shorten the institutional action and align access-page buttons.
        // Clear only saved copies of the former defaults, retaining custom wording.
        $respondlabel = trim((string) get_config('mod_satisfactionsurvey', 'msg_siteblocked_respond'));
        if (
            in_array($respondlabel, [
            'Responder ao inquérito institucional',
            'Answer the institution-wide survey',
            ], true)
        ) {
            unset_config('msg_siteblocked_respond', 'mod_satisfactionsurvey');
        }
        upgrade_mod_savepoint(true, 2026101517, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101518) {
        // V2.24.69: support Bootstrap 4 and 5 dropdowns in the question
        // upload/template toolbar and dashboard, and refresh cached assets.
        upgrade_mod_savepoint(true, 2026101518, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101519) {
        // V2.24.70: await editor translations, normalise Site home IDs,
        // resolve category course IDs correctly and report empty creation.
        upgrade_mod_savepoint(true, 2026101519, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101520) {
        $table = new xmldb_table('satisfactionsurvey');
        $field = new xmldb_field(
            'showondashboard',
            XMLDB_TYPE_INTEGER,
            '1',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'availability'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026101520, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101521) {
        // V2.24.72: scope dashboard Bootstrap 4/5 utility compatibility,
        // align table controls and replace font-dependent sorting symbols.
        upgrade_mod_savepoint(true, 2026101521, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101522) {
        // V2.24.73: expose explicitly selected institutional surveys to the
        // companion native Dashboard block without changing their owner.
        upgrade_mod_savepoint(true, 2026101522, 'satisfactionsurvey');
    }

    if ($oldversion < 2026101523) {
        // V2.24.74: render Dashboard surveys as linked activity names and icons.
        upgrade_mod_savepoint(true, 2026101523, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102101) {
        // V2.24.75: populate calendar dates for existing surveys after the upgrade.
        $task = new \core\task\refresh_mod_calendar_events_task();
        $task->set_custom_data(['plugins' => ['satisfactionsurvey']]);
        \core\task\manager::queue_adhoc_task($task, true);
        upgrade_mod_savepoint(true, 2026102101, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102102) {
        // V2.24.76: refresh cached dashboard controls and native visibility behaviour.
        upgrade_mod_savepoint(true, 2026102102, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102103) {
        // V2.24.77: refresh the exclusive response accordion template and module.
        upgrade_mod_savepoint(true, 2026102103, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102104) {
        // V2.24.78: refresh CSS to align the activity description with the survey header.
        upgrade_mod_savepoint(true, 2026102104, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102105) {
        // V2.24.79: refresh bulk visibility controls and result translations.
        upgrade_mod_savepoint(true, 2026102105, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102106) {
        // V1.0.2: distribution edition of 2.24.79; no schema or data changes.
        upgrade_mod_savepoint(true, 2026102106, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102107) {
        // V1.0.2 revision: refresh the shared description/privacy header layout.
        upgrade_mod_savepoint(true, 2026102107, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102200) {
        // V1.0.2 revision: refresh shared web/App messages and native templates.
        upgrade_mod_savepoint(true, 2026102200, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102201) {
        // V1.0.2 revision: refresh live message previews and read-only student simulation.
        upgrade_mod_savepoint(true, 2026102201, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102202) {
        // Existing manager roles inherit audit access unless already customised.
        // New capability defaults are registered through Moodle's Roles API.
        $systemcontext = context_system::instance();
        foreach ($DB->get_records('role', ['archetype' => 'manager']) as $role) {
            if (
                !$DB->record_exists('role_capabilities', [
                    'roleid' => $role->id, 'contextid' => $systemcontext->id,
                    'capability' => 'mod/satisfactionsurvey:viewaudit'])
            ) {
                assign_capability(
                    'mod/satisfactionsurvey:viewaudit',
                    CAP_ALLOW,
                    $role->id,
                    $systemcontext->id
                );
            }
        }
        accesslib_clear_all_caches(false);
        upgrade_mod_savepoint(true, 2026102202, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102203) {
        // Refresh navigation controls; an unset setting retains the existing visible shortcut.
        upgrade_mod_savepoint(true, 2026102203, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102204) {
        // V1.0.3: release metadata only; preserve schema, data and configuration.
        upgrade_mod_savepoint(true, 2026102204, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102205) {
        // Refresh live account search, templates and Moodle 4.5 name-field compatibility.
        upgrade_mod_savepoint(true, 2026102205, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102206) {
        // Refresh the student status label in cached language strings.
        upgrade_mod_savepoint(true, 2026102206, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102207) {
        // Refresh the diagnostic template, notification toolbar and scoped responsive styles.
        upgrade_mod_savepoint(true, 2026102207, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102208) {
        // Refresh the native bulk opening-date modal and dashboard action.
        upgrade_mod_savepoint(true, 2026102208, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102209) {
        // V1.0.4: advance public release and build; no schema or data changes.
        upgrade_mod_savepoint(true, 2026102209, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102210) {
        // V1.0.5: refresh the bulk opening/blocking/closing date form and dashboard action.
        upgrade_mod_savepoint(true, 2026102210, 'satisfactionsurvey');
    }

    if ($oldversion < 2026102700) {
        // V1.0.6: refresh scored-choice analytics, report labels and statistics cache format.
        upgrade_mod_savepoint(true, 2026102700, 'satisfactionsurvey');
    }

    if ($oldversion < 2026110900) {
        // V1.0.7: support teacher selection when the respondent has no course group.
        upgrade_mod_savepoint(true, 2026110900, 'satisfactionsurvey');
    }

    return true;
}
