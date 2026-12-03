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

use advanced_testcase;
use moodle_exception;

/**
 * Tests for rate_limiter.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\service\rate_limiter
 */
final class rate_limiter_test extends advanced_testcase {
    /**
     * allow() permits requests up to the configured limit and denies the
     * next one within the same window.
     */
    public function test_allow_denies_after_limit_reached(): void {
        $this->resetAfterTest();
        set_config('ratelimitwindow', 60, 'mod_satisfactionsurvey');
        set_config('ratelimitsubmit', 3, 'mod_satisfactionsurvey');
        $limiter = new rate_limiter();

        $this->assertTrue($limiter->allow(rate_limiter::ACTION_SUBMIT, 1));
        $this->assertTrue($limiter->allow(rate_limiter::ACTION_SUBMIT, 1));
        $this->assertTrue($limiter->allow(rate_limiter::ACTION_SUBMIT, 1));
        $this->assertFalse($limiter->allow(rate_limiter::ACTION_SUBMIT, 1));
    }

    /**
     * Counters are independent per user and per action.
     */
    public function test_allow_counters_independent_per_user_and_action(): void {
        $this->resetAfterTest();
        set_config('ratelimitwindow', 60, 'mod_satisfactionsurvey');
        set_config('ratelimitsubmit', 1, 'mod_satisfactionsurvey');
        set_config('ratelimitreport', 1, 'mod_satisfactionsurvey');
        $limiter = new rate_limiter();

        $this->assertTrue($limiter->allow(rate_limiter::ACTION_SUBMIT, 1));
        $this->assertFalse($limiter->allow(rate_limiter::ACTION_SUBMIT, 1));
        // Different user, same action: independent counter.
        $this->assertTrue($limiter->allow(rate_limiter::ACTION_SUBMIT, 2));
        // Same user, different action: independent counter.
        $this->assertTrue($limiter->allow(rate_limiter::ACTION_REPORT, 1));
    }

    /**
     * A limit of 0 disables rate limiting for that action entirely.
     */
    public function test_zero_limit_disables_limiting(): void {
        $this->resetAfterTest();
        set_config('ratelimitwindow', 60, 'mod_satisfactionsurvey');
        set_config('ratelimitexport', 0, 'mod_satisfactionsurvey');
        $limiter = new rate_limiter();

        for ($i = 0; $i < 20; $i++) {
            $this->assertTrue($limiter->allow(rate_limiter::ACTION_EXPORT, 1));
        }
    }

    /**
     * assert() throws a moodle_exception once the limit is exceeded.
     */
    public function test_assert_throws_when_limit_exceeded(): void {
        $this->resetAfterTest();
        set_config('ratelimitwindow', 60, 'mod_satisfactionsurvey');
        set_config('ratelimitsubmit', 1, 'mod_satisfactionsurvey');
        $limiter = new rate_limiter();
        $limiter->assert(rate_limiter::ACTION_SUBMIT, 1);

        $this->expectException(moodle_exception::class);
        $limiter->assert(rate_limiter::ACTION_SUBMIT, 1);
    }
}
