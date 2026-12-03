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
 * CLI diagnostic: checks whether the plugin's generic callbacks are
 * correctly discovered by Moodle core, and whether a given user should be
 * blocked from a given course right now - without needing a browser.
 *
 * Usage:
 *   php mod/satisfactionsurvey/cli/diagnose_blocking.php --userid=2 --courseid=5
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\service\pending_service;

[$options, $unrecognized] = cli_get_params(
    ['userid' => 0, 'courseid' => 0, 'help' => false],
    ['h' => 'help']
);

if ($options['help'] || (!$options['userid'] && !$options['courseid'])) {
    cli_writeln("Diagnóstico do sistema de bloqueio - mod_satisfactionsurvey\n");
    cli_writeln("Uso:");
    cli_writeln("  php diagnose_blocking.php --userid=<id> --courseid=<id>");
    cli_writeln("  php diagnose_blocking.php --userid=<id>   (todos os cursos do utilizador)\n");
    exit(0);
}

// 1. Confirm core callback discovery.
cli_writeln("=== 1. Deteção de callbacks pelo core do Moodle ===");
$plugins = get_plugins_with_function('after_require_login', 'lib.php');
$found = false;
foreach ($plugins as $type => $functions) {
    foreach ($functions as $component => $function) {
        if (
            str_contains((string) $component, 'satisfactionsurvey')
                || str_contains((string) $function, 'satisfactionsurvey')
        ) {
            $found = true;
            cli_writeln("  OK: '{$function}' foi encontrado pelo core (tipo: {$type}).");
        }
    }
}
if (!$found) {
    cli_writeln("  ERRO: nenhum callback 'after_require_login' de mod_satisfactionsurvey foi " .
        "encontrado pelo core. O bloqueio NUNCA será acionado. Purgue as caches " .
        "(Administração do site -> Desenvolvimento -> Purgar todas as caches) e execute " .
        "este diagnóstico novamente.");
}

// 2. Per-survey raw status.
cli_writeln("\n=== 2. Inquéritos e o seu estado calculado agora ===");
global $DB;
$now = time();
$sql = "SELECT s.* FROM {satisfactionsurvey} s";
if ($options['courseid']) {
    $sql .= " WHERE s.course = :courseid";
}
$params = $options['courseid'] ? ['courseid' => (int) $options['courseid']] : [];
$repository = new survey_repository();
foreach ($DB->get_records_sql($sql, $params) as $record) {
    $survey = $repository->get_by_id((int) $record->id);
    $keepblock = (bool) get_config('mod_satisfactionsurvey', 'keepblockafterclose');
    cli_writeln(sprintf(
        "  [id=%d] \"%s\" (curso %d) | mandatory=%s availability=%s | " .
        "opendate=%s blockdate=%s closedate=%s | efetivo=%s | is_blocking()=%s",
        $survey->id,
        $survey->name,
        $survey->course,
        var_export((int) $survey->mandatory === 1, true),
        var_export((int) $survey->availability === 1, true),
        $survey->opendate ? userdate($survey->opendate, '%d-%m-%Y %H:%M') : '(não definida)',
        $survey->blockdate ? userdate($survey->blockdate, '%d-%m-%Y %H:%M') : '(não definida)',
        $survey->closedate ? userdate($survey->closedate, '%d-%m-%Y %H:%M') : '(não definida)',
        $survey->effective_status($now)->code(),
        var_export($survey->is_blocking($keepblock, $now), true)
    ));
}

// 3. Per-user calculation (bypassing cache).
if ($options['userid']) {
    cli_writeln("\n=== 3. Estado calculado para o utilizador {$options['userid']} (sem cache) ===");
    $pending = new pending_service();
    $pending->invalidate((int) $options['userid']);
    $state = $pending->calculate((int) $options['userid']);
    cli_writeln("  Pendentes: " . implode(', ', $state['pendingids'] ?: ['nenhum']));
    cli_writeln("  Cursos bloqueados: " . implode(', ', $state['blockedcourses'] ?: ['nenhum']));
    cli_writeln("  Concluídos: {$state['done']} / {$state['total']}");

    if ($options['courseid']) {
        $scope = get_config('mod_satisfactionsurvey', 'blockscope') ?: 'course';
        $blocked = $pending->is_course_blocked((int) $options['userid'], (int) $options['courseid']);
        cli_writeln("\n  Âmbito de bloqueio configurado: {$scope}");
        cli_writeln("  is_course_blocked(userid={$options['userid']}, courseid={$options['courseid']}) = " .
            var_export($blocked, true));
    }
}

cli_writeln("\nDiagnóstico concluído.");
