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
 * MUC cache definitions for mod_satisfactionsurvey.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$definitions = [

    // Per-user pending surveys and blocked courses. Keyed by userid.
    // TTL kept deliberately short (20s, not the more typical 300s) because
    // this cache directly gates course-access blocking: the scheduled task
    // purges it explicitly on every real date-driven transition, but that
    // purge only happens if cron runs reliably every minute on this
    // particular host. A short TTL bounds the worst-case delay between a
    // survey's blockdate arriving and a student actually being blocked to
    // effectively zero extra minutes, independent of cron reliability,
    // which matters far more here than shaving a few extra queries per
    // page load for an already lightweight calculation.
    'pendingblock' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'ttl' => 20,
        'staticacceleration' => true,
        'staticaccelerationsize' => 10,
        'invalidationevents' => [
            'mod_satisfactionsurvey/surveyschanged',
        ],
    ],

    // Aggregated statistics per survey (reports/dashboard). Keyed by surveyid.
    'surveystats' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'ttl' => 600,
        'invalidationevents' => [
            'mod_satisfactionsurvey/surveyschanged',
        ],
    ],

    // Session-scoped pending list snapshots (popup payload).
    'pendinglist' => [
        'mode' => cache_store::MODE_SESSION,
        'simplekeys' => true,
        'simpledata' => false,
        'ttl' => 300,
    ],
];
