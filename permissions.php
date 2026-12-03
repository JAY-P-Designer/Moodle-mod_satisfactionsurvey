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
 * Site-administrator-only capability matrix for mod_satisfactionsurvey.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/accesslib.php');
require_once($CFG->dirroot . '/admin/roles/lib.php');

require_login(null, false);
$context = context_system::instance();

require_capability('mod/satisfactionsurvey:managepermissions', $context);

$PAGE->set_url('/mod/satisfactionsurvey/permissions.php');
$PAGE->set_context($context);
$PAGE->set_title(get_string('permissions_title', 'mod_satisfactionsurvey'));
$PAGE->set_heading(get_string('permissions_title', 'mod_satisfactionsurvey'));
$PAGE->set_pagelayout('standard');
$PAGE->navbar->add(
    get_string('dashboardtitle', 'mod_satisfactionsurvey'),
    new moodle_url('/mod/satisfactionsurvey/dashboard.php')
);
$PAGE->navbar->add(get_string('permissions_title', 'mod_satisfactionsurvey'));

$profileservice = new \mod_satisfactionsurvey\service\permission_profile_service();
$qualityroleexisted = $DB->record_exists('role', [
    'shortname' => $profileservice::QUALITY_ROLE_SHORTNAME,
]);
$qualityroleid = $profileservice->ensure_quality_role();
if (!$qualityroleexisted) {
    (new \mod_satisfactionsurvey\service\audit_service())->log(
        'permissions_quality_role_created',
        'role',
        $qualityroleid,
        [
            'roleid' => $qualityroleid,
            'shortname' => $profileservice::QUALITY_ROLE_SHORTNAME,
        ]
    );
}

// Administrators may configure the plugin-owned Quality role or any existing
// Moodle role. Keeping the selected role in the URL makes the page stable
// across saves, redirects and browser refreshes.
$roles = $DB->get_records('role', null, 'sortorder ASC, name ASC');
$roles = array_filter($roles, static fn($role) => !str_starts_with(
    $role->shortname,
    \mod_satisfactionsurvey\service\user_permission_service::ROLE_PREFIX
));
$selectedroleid = optional_param('roleid', $qualityroleid, PARAM_INT);
if (!isset($roles[$selectedroleid])) {
    throw new invalid_parameter_exception('Unknown role.');
}
$selectedrole = $roles[$selectedroleid];
$selectedrolename = role_get_name($selectedrole, $context, ROLENAME_BOTH);
$section = optional_param('section', 'quality', PARAM_ALPHA);
if (!in_array($section, ['quality', 'roles'], true)) {
    $section = 'quality';
}
$roleoptions = [];
foreach ($roles as $role) {
    $roleoptions[(int) $role->id] = role_get_name($role, $context, ROLENAME_BOTH);
}

$qualityselector = core_role_get_potential_user_selector($context, 'qualityuserids', [
    'context' => $context,
    'roleid' => $qualityroleid,
]);
$qualityselector->set_multiselect(true);

if (data_submitted() && optional_param('assignqualityusers', 0, PARAM_BOOL)) {
    require_sesskey();
    $selectedusers = $qualityselector->get_selected_users();
    $addeduserids = $profileservice->assign_quality_users(array_keys($selectedusers));
    (new \mod_satisfactionsurvey\service\audit_service())->log(
        'permissions_quality_assign',
        'role',
        $qualityroleid,
        [
            'roleid' => $qualityroleid,
            'count' => count($addeduserids),
            'userids' => $addeduserids,
        ]
    );
    redirect(
        new moodle_url('/mod/satisfactionsurvey/permissions.php', ['section' => 'quality']),
        get_string(
            'permissions_qualityusersadded',
            'mod_satisfactionsurvey',
            count($addeduserids)
        )
    );
}

if (data_submitted() && optional_param('removequalityuser', 0, PARAM_BOOL)) {
    require_sesskey();
    $userid = required_param('userid', PARAM_INT);
    $removed = $profileservice->unassign_quality_user($userid);
    (new \mod_satisfactionsurvey\service\audit_service())->log(
        'permissions_quality_unassign',
        'user',
        $userid,
        [
            'roleid' => $qualityroleid,
            'userid' => $userid,
            'removed' => $removed,
        ]
    );
    redirect(
        new moodle_url('/mod/satisfactionsurvey/permissions.php', ['section' => 'quality']),
        get_string($removed ? 'permissions_qualityuserremoved' :
            'permissions_qualityusernotassigned', 'mod_satisfactionsurvey')
    );
}

$capabilities = $DB->get_records('capabilities', ['component' => 'mod_satisfactionsurvey'], 'name ASC');

// Load existing overrides once instead of querying once per table cell.
$existingrecords = $DB->get_records_sql(
    "SELECT rc.*
       FROM {role_capabilities} rc
       JOIN {capabilities} c ON c.name = rc.capability
      WHERE rc.contextid = :contextid
        AND c.component = :component",
    ['contextid' => $context->id, 'component' => 'mod_satisfactionsurvey']
);
$existingmap = [];
foreach ($existingrecords as $record) {
    $existingmap[$record->roleid . ':' . $record->capability] = (int) $record->permission;
}

$configuredroles = [];
foreach ($roles as $role) {
    $allowed = [];
    $prevented = [];
    foreach ($capabilities as $capability) {
        $value = $existingmap[$role->id . ':' . $capability->name] ?? CAP_INHERIT;
        if ($value === CAP_ALLOW) {
            $allowed[] = get_capability_string($capability->name);
        } else if ($value === CAP_PREVENT || $value === CAP_PROHIBIT) {
            $prevented[] = get_capability_string($capability->name);
        }
    }
    if ($allowed || $prevented) {
        $configuredroles[] = (object) [
            'id' => (int) $role->id,
            'name' => role_get_name($role, $context, ROLENAME_BOTH),
            'allowed' => $allowed,
            'prevented' => $prevented,
        ];
    }
}

if (data_submitted() && optional_param('savepermissions', 0, PARAM_BOOL)) {
    require_sesskey();
    $changes = [];
    foreach ($capabilities as $capability) {
        $fieldname = 'roleperm_' . str_replace([':', '/'], '_', $capability->name);
        $newvalue = optional_param($fieldname, CAP_INHERIT, PARAM_INT);
        if (!in_array($newvalue, [CAP_INHERIT, CAP_ALLOW, CAP_PREVENT, CAP_PROHIBIT], true)) {
            throw new invalid_parameter_exception('Invalid capability permission value.');
        }

        $mapkey = $selectedroleid . ':' . $capability->name;
        $currentvalue = $existingmap[$mapkey] ?? CAP_INHERIT;
        if ($newvalue === $currentvalue) {
            continue;
        }

        if ($newvalue === CAP_INHERIT) {
            unassign_capability($capability->name, $selectedroleid, $context->id);
        } else {
            assign_capability(
                $capability->name,
                $newvalue,
                $selectedroleid,
                $context->id,
                true
            );
        }
        $changes[] = [
            'roleid' => $selectedroleid,
            'capability' => $capability->name,
            'before' => $currentvalue,
            'after' => $newvalue,
        ];
    }

    if ($changes) {
        accesslib_clear_all_caches(false);
        (new \mod_satisfactionsurvey\service\audit_service())->log(
            'permissions_update',
            'system',
            $context->id,
            [
                'roleid' => $selectedroleid,
                'rolename' => $selectedrolename,
                'count' => count($changes),
                'changes' => $changes,
            ]
        );
    }

    redirect(
        new moodle_url('/mod/satisfactionsurvey/permissions.php', [
            'section' => 'roles', 'roleid' => $selectedroleid,
        ]),
        get_string('permissions_saved', 'mod_satisfactionsurvey', count($changes))
    );
}

echo $OUTPUT->header();
echo html_writer::link(
    new moodle_url('/mod/satisfactionsurvey/user_permissions.php'),
    get_string('permissions_individual', 'mod_satisfactionsurvey'),
    ['class' => 'btn btn-outline-primary mb-3']
);
echo html_writer::div(
    html_writer::tag('i', '', ['class' => 'fa fa-circle-info me-2',
        'aria-hidden' => 'true'])
        . s(get_string('permissions_intro', 'mod_satisfactionsurvey')),
    'alert alert-light border mb-4'
);

$qualitytaburl = new moodle_url('/mod/satisfactionsurvey/permissions.php', [
    'section' => 'quality',
]);
$rolestaburl = new moodle_url('/mod/satisfactionsurvey/permissions.php', [
    'section' => 'roles', 'roleid' => $selectedroleid,
]);
echo html_writer::start_tag('ul', ['class' => 'nav nav-tabs mb-4', 'role' => 'tablist']);
echo html_writer::tag('li', html_writer::link(
    $qualitytaburl,
    html_writer::tag('i', '', ['class' => 'fa fa-users me-2', 'aria-hidden' => 'true'])
        . get_string('permissions_tabusers', 'mod_satisfactionsurvey'),
    ['class' => 'nav-link' . ($section === 'quality' ? ' active' : '')]
), ['class' => 'nav-item', 'role' => 'presentation']);
echo html_writer::tag('li', html_writer::link(
    $rolestaburl,
    html_writer::tag('i', '', ['class' => 'fa fa-user-shield me-2', 'aria-hidden' => 'true'])
        . get_string('permissions_tabroles', 'mod_satisfactionsurvey'),
    ['class' => 'nav-link' . ($section === 'roles' ? ' active' : '')]
), ['class' => 'nav-item', 'role' => 'presentation']);
echo html_writer::end_tag('ul');

if ($section === 'roles') {
    echo html_writer::start_div('card shadow-sm mb-4 ss-permissions-role-selector');
    echo html_writer::start_div('card-header d-flex align-items-center gap-2');
    echo html_writer::tag('i', '', ['class' => 'fa fa-user-shield text-primary',
    'aria-hidden' => 'true']);
    echo html_writer::tag('strong', get_string(
        'permissions_roleconfiguration',
        'mod_satisfactionsurvey'
    ));
    echo html_writer::end_div();
    echo html_writer::start_div('card-body');
    echo html_writer::tag('p', get_string(
        'permissions_roleconfiguration_desc',
        'mod_satisfactionsurvey'
    ), ['class' => 'mb-3']);
    echo html_writer::start_tag('form', [
    'method' => 'get',
    'action' => (new moodle_url('/mod/satisfactionsurvey/permissions.php'))->out(false),
    'class' => 'row g-3 align-items-end',
    ]);
    echo html_writer::empty_tag('input', [
    'type' => 'hidden', 'name' => 'section', 'value' => 'roles',
    ]);
    echo html_writer::start_div('col-lg-8');
    echo html_writer::tag('label', get_string(
        'permissions_selectrole',
        'mod_satisfactionsurvey'
    ), [
        'for' => 'id_roleid', 'class' => 'form-label fw-semibold',
    ]);
    echo html_writer::select($roleoptions, 'roleid', $selectedroleid, false, [
    'id' => 'id_roleid', 'class' => 'form-select',
    ]);
    echo html_writer::end_div();
    echo html_writer::start_div('col-lg-4');
    echo html_writer::tag(
        'button',
        html_writer::tag('i', '', ['class' => 'fa fa-arrow-right me-1',
        'aria-hidden' => 'true'])
        . get_string('permissions_loadrole', 'mod_satisfactionsurvey'),
        ['type' => 'submit', 'class' => 'btn btn-outline-primary']
    );
    echo html_writer::end_div();
    echo html_writer::end_tag('form');

    echo html_writer::div(
        html_writer::tag('strong', get_string(
            'permissions_selectedrole',
            'mod_satisfactionsurvey'
        )) . ' ' . s($selectedrolename),
        'alert alert-light border mt-3 mb-2'
    );
    if ($selectedroleid !== $qualityroleid) {
        echo html_writer::div(
            html_writer::tag('i', '', ['class' => 'fa fa-triangle-exclamation me-2',
            'aria-hidden' => 'true'])
            . s(get_string(
                'permissions_existingrolewarning',
                'mod_satisfactionsurvey',
                $selectedrolename
            )),
            'alert alert-warning mt-3 mb-3'
        );
    }

    echo html_writer::end_div();
    echo html_writer::end_div();
}

if ($section === 'quality') {
    echo html_writer::start_div('card shadow-sm mb-4 ss-permissions-profile');
    echo html_writer::start_div('card-header ss-quality-header');
    echo html_writer::div(
        html_writer::tag('i', '', ['class' => 'fa fa-user-check', 'aria-hidden' => 'true']),
        'ss-quality-header-icon'
    );
    echo html_writer::start_div('ss-quality-header-copy');
    echo html_writer::tag('strong', get_string(
        'permissions_qualitytitle',
        'mod_satisfactionsurvey'
    ), ['class' => 'ss-quality-header-title']);
    echo html_writer::tag('span', get_string(
        'permissions_qualityintro',
        'mod_satisfactionsurvey'
    ), ['class' => 'ss-quality-header-subtitle']);
    echo html_writer::end_div();
    echo html_writer::span(get_string(
        'permissions_qualitybadge',
        'mod_satisfactionsurvey'
    ), 'badge rounded-pill text-bg-primary ss-quality-badge');
    echo html_writer::end_div();
    echo html_writer::start_div('card-body');
    echo html_writer::start_div('row g-3 ss-quality-summary');
    echo html_writer::start_div('col-md-6');
    echo html_writer::div(
        html_writer::tag(
            'strong',
            html_writer::tag('i', '', ['class' => 'fa fa-circle-check me-2',
            'aria-hidden' => 'true'])
            . get_string('permissions_qualityallows', 'mod_satisfactionsurvey')
        )
        . html_writer::alist([
        get_string('permissions_quality_viewdashboard', 'mod_satisfactionsurvey'),
        get_string('permissions_quality_preview', 'mod_satisfactionsurvey'),
        get_string('permissions_quality_viewreports', 'mod_satisfactionsurvey'),
        get_string('permissions_quality_export', 'mod_satisfactionsurvey'),
        ], ['class' => 'mb-0 mt-2 ps-3']),
        'ss-quality-scope ss-quality-scope-allowed h-100'
    );
    echo html_writer::end_div();
    echo html_writer::start_div('col-md-6');
    echo html_writer::div(
        html_writer::tag(
            'strong',
            html_writer::tag('i', '', ['class' => 'fa fa-shield-halved me-2',
            'aria-hidden' => 'true'])
            . get_string('permissions_qualitydenies', 'mod_satisfactionsurvey')
        )
        . html_writer::alist([
        get_string('permissions_quality_nocreate', 'mod_satisfactionsurvey'),
        get_string('permissions_quality_nochange', 'mod_satisfactionsurvey'),
        get_string('permissions_quality_noaudit', 'mod_satisfactionsurvey'),
        ], ['class' => 'mb-0 mt-2 ps-3']),
        'ss-quality-scope ss-quality-scope-limited h-100'
    );
    echo html_writer::end_div();
    echo html_writer::end_div();
    echo html_writer::div(
        html_writer::tag('i', '', ['class' => 'fa fa-circle-info',
        'aria-hidden' => 'true'])
        . html_writer::span(get_string(
            'permissions_qualitywarning',
            'mod_satisfactionsurvey'
        )),
        'ss-quality-note'
    );

    echo html_writer::start_div('ss-quality-assignment');
    echo html_writer::tag('h4', get_string(
        'permissions_qualityassigntitle',
        'mod_satisfactionsurvey'
    ), ['class' => 'h5 mb-1']);
    echo html_writer::tag('p', get_string(
        'permissions_qualityassignintro',
        'mod_satisfactionsurvey'
    ), ['class' => 'text-muted mb-3']);

    echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => (new moodle_url('/mod/satisfactionsurvey/permissions.php'))->out(false),
    'class' => 'row g-3 align-items-end ss-quality-assignment-form',
    ]);
    echo html_writer::empty_tag('input', [
    'type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey(),
    ]);
    echo html_writer::empty_tag('input', [
    'type' => 'hidden', 'name' => 'assignqualityusers', 'value' => '1',
    ]);
    echo html_writer::empty_tag('input', [
    'type' => 'hidden', 'name' => 'roleid', 'value' => $selectedroleid,
    ]);
    echo html_writer::start_div('col-lg-9');
    echo html_writer::tag('label', get_string(
        'permissions_qualityselectusers',
        'mod_satisfactionsurvey'
    ), [
    'for' => 'id_qualityuserids', 'class' => 'form-label fw-semibold',
    ]);
    $qualityselector->display();
    echo html_writer::end_div();
    echo html_writer::start_div('col-lg-3');
    echo html_writer::tag(
        'button',
        html_writer::tag('i', '', ['class' => 'fa fa-user-plus me-1', 'aria-hidden' => 'true'])
        . get_string('permissions_qualityassign', 'mod_satisfactionsurvey'),
        ['type' => 'submit', 'class' => 'btn btn-primary w-100']
    );
    echo html_writer::end_div();
    echo html_writer::end_tag('form');
    echo html_writer::end_div();

    $qualityusers = $DB->get_records_sql(
        "SELECT u.id, u.firstname, u.lastname, u.email, u.firstnamephonetic,
            u.lastnamephonetic, u.middlename, u.alternatename
       FROM {role_assignments} ra
       JOIN {user} u ON u.id = ra.userid
      WHERE ra.roleid = :roleid
        AND ra.contextid = :contextid
        AND u.deleted = 0
   ORDER BY u.lastname ASC, u.firstname ASC",
        ['roleid' => $qualityroleid, 'contextid' => $context->id]
    );
    echo html_writer::start_div('d-flex flex-wrap align-items-center justify-content-between gap-2 mt-4 mb-2');
    echo html_writer::tag('h4', get_string(
        'permissions_qualityassignedusers',
        'mod_satisfactionsurvey'
    ), ['class' => 'h5 mb-0']);
    echo html_writer::span(
        get_string(
            'permissions_qualitymemberscount',
            'mod_satisfactionsurvey',
            count($qualityusers)
        ),
        'badge rounded-pill text-bg-light border'
    );
    echo html_writer::end_div();
    if (!$qualityusers) {
        echo html_writer::div(get_string(
            'permissions_qualitynoassignedusers',
            'mod_satisfactionsurvey'
        ), 'ss-quality-empty');
    } else {
        echo html_writer::start_div('table-responsive border rounded ss-quality-members');
        echo html_writer::start_tag('table', ['class' => 'table table-hover align-middle mb-0']);
        echo html_writer::start_tag('thead', ['class' => 'table-light']);
        echo html_writer::start_tag('tr');
        echo html_writer::tag('th', get_string('user'), ['scope' => 'col']);
        echo html_writer::tag('th', get_string('email'), ['scope' => 'col']);
        echo html_writer::tag('th', get_string('actions'), ['scope' => 'col',
        'class' => 'text-end']);
        echo html_writer::end_tag('tr');
        echo html_writer::end_tag('thead');
        echo html_writer::start_tag('tbody');
        foreach ($qualityusers as $qualityuser) {
            echo html_writer::start_tag('tr');
            echo html_writer::start_tag('td');
            echo html_writer::start_div('d-flex align-items-center gap-2');
            echo html_writer::span(
                html_writer::tag('i', '', ['class' => 'fa fa-user',
                'aria-hidden' => 'true']),
                'ss-quality-member-avatar'
            );
            echo html_writer::link(
                new moodle_url('/user/profile.php', ['id' => $qualityuser->id]),
                fullname($qualityuser),
                ['class' => 'fw-semibold']
            );
            echo html_writer::end_div();
            echo html_writer::end_tag('td');
            echo html_writer::tag('td', s($qualityuser->email));
            echo html_writer::start_tag('td', ['class' => 'text-end']);
            echo html_writer::start_tag('form', [
                'method' => 'post',
                'action' => (new moodle_url('/mod/satisfactionsurvey/permissions.php'))->out(false),
                'class' => 'd-inline',
            ]);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey',
                'value' => sesskey()]);
            echo html_writer::empty_tag('input', ['type' => 'hidden',
                'name' => 'removequalityuser', 'value' => '1']);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'roleid',
                'value' => $selectedroleid]);
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'userid',
                'value' => $qualityuser->id]);
            echo html_writer::tag(
                'button',
                html_writer::tag('i', '', ['class' => 'fa fa-user-minus me-1',
                'aria-hidden' => 'true'])
                . get_string('permissions_qualityremove', 'mod_satisfactionsurvey'),
                ['type' => 'submit', 'class' => 'btn btn-sm btn-outline-danger']
            );
            echo html_writer::end_tag('form');
            echo html_writer::end_tag('td');
            echo html_writer::end_tag('tr');
        }
        echo html_writer::end_tag('tbody');
        echo html_writer::end_tag('table');
        echo html_writer::end_div();
    }
    echo html_writer::end_div();
    echo html_writer::end_div();
}

if ($section === 'roles') {
    echo html_writer::tag('h3', get_string('permissions_advancedmatrix', 'mod_satisfactionsurvey'), [
    'class' => 'h5 mt-4',
    ]);
    echo html_writer::tag('p', get_string(
        'permissions_advancedmatrix_desc',
        'mod_satisfactionsurvey',
        $selectedrolename
    ), [
    'class' => 'text-muted',
    ]);

    echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => (new moodle_url('/mod/satisfactionsurvey/permissions.php'))->out(false),
    ]);
    echo html_writer::empty_tag('input', [
    'type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey(),
    ]);
    echo html_writer::empty_tag('input', [
    'type' => 'hidden', 'name' => 'savepermissions', 'value' => '1',
    ]);
    echo html_writer::empty_tag('input', [
    'type' => 'hidden', 'name' => 'roleid', 'value' => $selectedroleid,
    ]);
    echo html_writer::empty_tag('input', [
    'type' => 'hidden', 'name' => 'section', 'value' => 'roles',
    ]);

    echo html_writer::start_div('table-responsive card shadow-sm');
    echo html_writer::start_tag('table', [
    'class' => 'table table-bordered table-sm mb-0 align-middle',
    ]);
    echo html_writer::start_tag('thead', ['class' => 'table-light']);
    echo html_writer::start_tag('tr');
    echo html_writer::tag(
        'th',
        get_string('permissions_capability', 'mod_satisfactionsurvey'),
        ['scope' => 'col', 'style' => 'min-width:16rem']
    );
    echo html_writer::tag('th', s($selectedrolename), [
    'scope' => 'col', 'class' => 'text-center', 'style' => 'width:15rem',
    ]);
    echo html_writer::end_tag('tr');
    echo html_writer::end_tag('thead');
    echo html_writer::start_tag('tbody');

    foreach ($capabilities as $capability) {
        echo html_writer::start_tag('tr');
        echo html_writer::start_tag('th', ['scope' => 'row']);
        echo html_writer::div(s(get_capability_string($capability->name)), 'fw-semibold');
        echo html_writer::end_tag('th');

        $fieldname = 'roleperm_'
        . str_replace([':', '/'], '_', $capability->name);
        $fieldid = 'id_' . $fieldname;
        $currentvalue = $existingmap[$selectedroleid . ':' . $capability->name]
        ?? CAP_INHERIT;
        $selectlabel = get_string(
            'permissions_selectlabel',
            'mod_satisfactionsurvey',
            (object) [
            'capability' => get_capability_string($capability->name),
            'role' => $selectedrolename,
            ]
        );

        echo html_writer::start_tag('td', ['class' => 'text-center']);
        echo html_writer::tag('label', s($selectlabel), [
            'for' => $fieldid, 'class' => 'visually-hidden',
        ]);
        echo html_writer::select([
            CAP_INHERIT => get_string('permissions_state_remove', 'mod_satisfactionsurvey'),
            CAP_ALLOW => get_string('permissions_state_assign', 'mod_satisfactionsurvey'),
            CAP_PREVENT => get_string('permissions_state_block', 'mod_satisfactionsurvey'),
            CAP_PROHIBIT => get_string('prohibit', 'role'),
        ], $fieldname, $currentvalue, false, [
        'id' => $fieldid,
        'class' => 'form-select form-select-sm',
        ]);
        echo html_writer::end_tag('td');
        echo html_writer::end_tag('tr');
    }

    echo html_writer::end_tag('tbody');
    echo html_writer::end_tag('table');
    echo html_writer::end_div();

    echo html_writer::start_div('mt-3 d-flex gap-2');
    echo html_writer::tag(
        'button',
        html_writer::tag('i', '', ['class' => 'fa fa-floppy-disk me-1', 'aria-hidden' => 'true'])
        . get_string('savechanges'),
        ['type' => 'submit', 'class' => 'btn btn-primary']
    );
    echo html_writer::link(
        new moodle_url('/mod/satisfactionsurvey/dashboard.php'),
        get_string('back'),
        ['class' => 'btn btn-outline-secondary']
    );
    echo html_writer::end_div();
    echo html_writer::end_tag('form');

    echo html_writer::tag('h3', get_string(
        'permissions_configuredroles',
        'mod_satisfactionsurvey'
    ), ['class' => 'h5 mt-5 mb-2']);
    echo html_writer::tag('p', get_string(
        'permissions_configuredroles_desc',
        'mod_satisfactionsurvey'
    ), ['class' => 'text-muted mb-3']);

    if (!$configuredroles) {
        echo html_writer::div(get_string(
            'permissions_noconfiguredroles',
            'mod_satisfactionsurvey'
        ), 'alert alert-light border');
    } else {
        echo html_writer::start_div('table-responsive card shadow-sm mb-4');
        echo html_writer::start_tag('table', [
        'class' => 'table table-hover align-middle mb-0',
        ]);
        echo html_writer::start_tag('thead', ['class' => 'table-light']);
        echo html_writer::start_tag('tr');
        echo html_writer::tag('th', get_string('role'), ['scope' => 'col']);
        echo html_writer::tag('th', get_string(
            'permissions_assigned',
            'mod_satisfactionsurvey'
        ), ['scope' => 'col']);
        echo html_writer::tag('th', get_string(
            'permissions_blocked',
            'mod_satisfactionsurvey'
        ), ['scope' => 'col']);
        echo html_writer::tag('th', get_string('actions'), [
        'scope' => 'col', 'class' => 'text-end',
        ]);
        echo html_writer::end_tag('tr');
        echo html_writer::end_tag('thead');
        echo html_writer::start_tag('tbody');

        foreach ($configuredroles as $configuredrole) {
            echo html_writer::start_tag('tr');
            echo html_writer::tag('th', s($configuredrole->name), ['scope' => 'row']);

            echo html_writer::start_tag('td');
            if ($configuredrole->allowed) {
                $items = array_map(static function (string $label): string {
                    return html_writer::tag('li', s($label));
                }, $configuredrole->allowed);
                echo html_writer::tag(
                    'details',
                    html_writer::tag('summary', get_string(
                        'permissions_itemscount',
                        'mod_satisfactionsurvey',
                        count($configuredrole->allowed)
                    ))
                    . html_writer::tag('ul', implode('', $items), [
                    'class' => 'small mt-2 mb-0',
                    ])
                );
            } else {
                echo html_writer::span(get_string('none'), 'text-muted');
            }
            echo html_writer::end_tag('td');

            echo html_writer::start_tag('td');
            if ($configuredrole->prevented) {
                $items = array_map(static function (string $label): string {
                    return html_writer::tag('li', s($label));
                }, $configuredrole->prevented);
                echo html_writer::tag(
                    'details',
                    html_writer::tag('summary', get_string(
                        'permissions_itemscount',
                        'mod_satisfactionsurvey',
                        count($configuredrole->prevented)
                    ))
                    . html_writer::tag('ul', implode('', $items), [
                    'class' => 'small mt-2 mb-0',
                    ])
                );
            } else {
                echo html_writer::span(get_string('none'), 'text-muted');
            }
            echo html_writer::end_tag('td');

            echo html_writer::tag('td', html_writer::link(
                new moodle_url('/mod/satisfactionsurvey/permissions.php', [
                'section' => 'roles', 'roleid' => $configuredrole->id,
                ]),
                get_string('permissions_configurerole', 'mod_satisfactionsurvey'),
                ['class' => 'btn btn-sm btn-outline-primary']
            ), ['class' => 'text-end']);
            echo html_writer::end_tag('tr');
        }

        echo html_writer::end_tag('tbody');
        echo html_writer::end_tag('table');
        echo html_writer::end_div();
    }
}

echo $OUTPUT->footer();
