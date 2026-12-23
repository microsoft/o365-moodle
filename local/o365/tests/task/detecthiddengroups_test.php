<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Unit tests for the adhoc task that finds whether the groups used by user sync have hidden membership.
 *
 * @package local_o365
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2026 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace local_o365\task;

use advanced_testcase;
use moodle_exception;

/**
 * Unit tests for the class detecthiddengroups.
 *
 * @group local_o365
 * @group office365
 * @coversDefaultClass \local_o365\task\detecthiddengroups
 */
final class detecthiddengroups_test extends advanced_testcase {
    /**
     * Build the task with a stub Microsoft Graph API client.
     *
     * @param array $hiddengroups Object IDs or names of the groups whose membership is hidden.
     * @param bool $throw Whether the API client throws an exception, as when Microsoft Graph can't be reached.
     * @param callable|null $onlookup Called when groups are looked up by ID, to change the settings during the lookup.
     * @return detecthiddengroups
     */
    private function get_task(array $hiddengroups, bool $throw = false, ?callable $onlookup = null): detecthiddengroups {
        $apiclient = new class ($hiddengroups, $throw, $onlookup) {
            /** @var array Object IDs or names of the groups whose membership is hidden. */
            private array $hiddengroups;

            /** @var bool Whether to throw an exception. */
            private bool $throw;

            /** @var callable|null Called when groups are looked up by ID. */
            private $onlookup;

            /**
             * Constructor.
             *
             * @param array $hiddengroups Object IDs or names of the groups whose membership is hidden.
             * @param bool $throw Whether to throw an exception.
             * @param callable|null $onlookup Called when groups are looked up by ID.
             */
            public function __construct(array $hiddengroups, bool $throw, ?callable $onlookup) {
                $this->hiddengroups = $hiddengroups;
                $this->throw = $throw;
                $this->onlookup = $onlookup;
            }

            /**
             * Return the groups with the given object IDs.
             *
             * @param array $ids Object IDs.
             * @return array
             */
            public function get_groups_batch(array $ids): array {
                if ($this->throw) {
                    throw new moodle_exception('invalidresponse', 'debug');
                }
                if ($this->onlookup !== null) {
                    ($this->onlookup)();
                }
                $groups = [];
                foreach ($ids as $id) {
                    $visibility = in_array($id, $this->hiddengroups) ? 'HiddenMembership' : 'Private';
                    $groups[$id] = ['id' => $id, 'visibility' => $visibility];
                }
                return $groups;
            }

            /**
             * Return the group with the given name.
             *
             * @param string $name The name of the group.
             * @return array
             */
            public function get_group_by_name(string $name): array {
                return [
                    'id' => 'id-' . $name,
                    'displayName' => $name,
                    'visibility' => in_array($name, $this->hiddengroups) ? 'HiddenMembership' : 'Public',
                ];
            }
        };

        $task = new class extends detecthiddengroups {
            /** @var object Stub API client. */
            public object $testapiclient;

            /**
             * Return the stub API client.
             *
             * @return object
             */
            protected function get_api_client() {
                return $this->testapiclient;
            }
        };
        $task->testapiclient = $apiclient;

        return $task;
    }

    /**
     * The task records which group settings use a group with hidden membership.
     *
     * @return void
     * @covers ::execute
     */
    public function test_execute_records_hidden_membership(): void {
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('usersyncgroupfilter', 'aaaa,bbbb', 'local_o365');
        set_config('usersynccreationrestriction', serialize(['remotefield' => 'o365group', 'value' => 'Staff']), 'local_o365');

        $this->expectOutputRegex('/hidden membership: yes/');
        $this->get_task(['bbbb'])->execute();
        $this->assertSame('1', get_config('local_o365', 'usersyncgroupfilterhidden'));
        $this->assertEmpty(get_config('local_o365', 'usersynccreationrestrictionhidden'));

        $this->get_task(['Staff'])->execute();
        $this->assertEmpty(get_config('local_o365', 'usersyncgroupfilterhidden'));
        $this->assertSame('1', get_config('local_o365', 'usersynccreationrestrictionhidden'));

        $restriction = ['remotefield' => 'o365groupid', 'value' => 'cccc, dddd'];
        set_config('usersynccreationrestriction', serialize($restriction), 'local_o365');
        $this->get_task(['dddd'])->execute();
        $this->assertSame('1', get_config('local_o365', 'usersynccreationrestrictionhidden'));
    }

    /**
     * Without group settings, no group has hidden membership.
     *
     * @return void
     * @covers ::execute
     */
    public function test_execute_without_group_settings(): void {
        $this->resetAfterTest();
        set_config('usersyncgroupfilterhidden', 1, 'local_o365');
        set_config('usersynccreationrestriction', serialize(['remotefield' => 'department', 'value' => 'Staff']), 'local_o365');

        $this->expectOutputRegex('/hidden membership: no/');
        $this->get_task([], true)->execute();
        $this->assertEmpty(get_config('local_o365', 'usersyncgroupfilterhidden'));
        $this->assertEmpty(get_config('local_o365', 'usersynccreationrestrictionhidden'));
    }

    /**
     * On a site that is not connected to Microsoft 365, the groups are not looked up, and the recorded values are kept.
     *
     * @return void
     * @covers ::execute
     */
    public function test_execute_on_site_not_connected(): void {
        $this->resetAfterTest();
        set_config('usersyncgroupfilter', 'aaaa', 'local_o365');
        set_config('usersyncgroupfilterhidden', 1, 'local_o365');

        $this->expectOutputRegex('/not connected/');
        $this->get_task([], true)->execute();
        $this->assertSame('1', get_config('local_o365', 'usersyncgroupfilterhidden'));
    }

    /**
     * A group setting saved again while its groups are looked up keeps what was recorded for its new value.
     *
     * @return void
     * @covers ::execute
     */
    public function test_execute_keeps_result_of_setting_saved_meanwhile(): void {
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('usersyncgroupfilter', 'aaaa', 'local_o365');

        // The group filter is saved with another group, whose hidden membership the save records, during the lookup.
        $onlookup = function () {
            set_config('usersyncgroupfilter', 'bbbb', 'local_o365');
            set_config('usersyncgroupfilterhidden', 1, 'local_o365');
        };
        $this->expectOutputRegex('/changed while its groups were checked/');
        $this->get_task([], false, $onlookup)->execute();
        $this->assertSame('1', get_config('local_o365', 'usersyncgroupfilterhidden'));
    }

    /**
     * The task is queued only once while it hasn't started, however many times it is asked for, and again once it is running,
     * as it may have read the settings before they were saved again.
     *
     * @return void
     * @covers ::queue
     */
    public function test_queue(): void {
        global $DB;
        $this->resetAfterTest();
        detecthiddengroups::queue();
        detecthiddengroups::queue();
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(detecthiddengroups::class));

        // The task starts.
        $DB->set_field('task_adhoc', 'timestarted', time(), ['classname' => '\\' . detecthiddengroups::class]);
        detecthiddengroups::queue();
        detecthiddengroups::queue();
        $this->assertCount(2, \core\task\manager::get_adhoc_tasks(detecthiddengroups::class));
    }

    /**
     * If Microsoft Graph can't be reached, the task fails so that it is run again, and the recorded values are kept.
     *
     * @return void
     * @covers ::execute
     */
    public function test_execute_fails_when_graph_unreachable(): void {
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('usersyncgroupfilter', 'aaaa', 'local_o365');
        set_config('usersyncgroupfilterhidden', 1, 'local_o365');

        try {
            $this->get_task([], true)->execute();
            $this->fail('The task should fail when Microsoft Graph cannot be reached.');
        } catch (moodle_exception $e) {
            $this->assertSame('1', get_config('local_o365', 'usersyncgroupfilterhidden'));
        }
    }
}
