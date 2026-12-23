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
 * An adhoc task to find whether the groups used by user sync have hidden membership.
 *
 * @package     local_o365
 * @author      Lai Wei <lai.wei@enovation.ie>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright   (C) 2026 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace local_o365\task;

use core\task\adhoc_task;
use core\task\manager;
use local_o365\feature\usersync\main;
use local_o365\permissions\feature_map;

/**
 * Adhoc task to find whether the groups used by user sync have hidden membership.
 *
 * The members of a group with hidden membership can only be read with the Member.Read.Hidden permission, so Verify setup
 * checks it when such a group is used. This is found from the groups in Microsoft 365 when the user sync group filter or the
 * user creation restriction is saved. The task is queued on upgrade, so that sites that already use these settings don't have
 * to save them again, and when saving these settings can't reach Microsoft Graph. If Microsoft Graph can't be reached, the task
 * fails and is run again later.
 */
class detecthiddengroups extends adhoc_task {
    /**
     * Queue the task, unless it is already queued and hasn't started yet.
     *
     * A task that is running may have read the settings before they were saved again, so another task is queued to look up
     * the groups of the new values.
     *
     * @return void
     */
    public static function queue(): void {
        global $DB;

        $classname = manager::get_canonical_class_name(self::class);
        if ($DB->record_exists_select('task_adhoc', 'classname = ? AND timestarted IS NULL', [$classname])) {
            return;
        }

        $task = new self();
        $task->set_next_run_time(time() + 60);
        manager::queue_adhoc_task($task);
    }

    /**
     * Execute the task.
     */
    public function execute(): void {
        if (\local_o365\utils::skip_task_for_idp_type()) {
            return;
        }

        // Find the groups to look up from the settings, so that Microsoft Graph is only used when there is a group to check.
        $filtervalue = (string) get_config('local_o365', 'usersyncgroupfilter');
        $restrictionvalue = (string) get_config('local_o365', 'usersynccreationrestriction');
        $groupids = main::split_group_ids($filtervalue);
        $restrictionids = [];
        $restrictionname = '';
        $restriction = unserialize_array($restrictionvalue);
        if (is_array($restriction) && trim((string) ($restriction['value'] ?? '')) !== '') {
            if (($restriction['remotefield'] ?? '') === 'o365groupid') {
                $restrictionids = array_values(array_filter(array_map('trim', explode(',', $restriction['value']))));
            } else if (($restriction['remotefield'] ?? '') === 'o365group') {
                $restrictionname = trim($restriction['value']);
            }
        }

        if (!empty($groupids) || !empty($restrictionids) || $restrictionname !== '') {
            if (!feature_map::is_feature_in_use(feature_map::FEATURE_INTEGRATION)) {
                // The groups are checked again when the settings are saved on a connected site.
                mtrace('The site is not connected to Microsoft 365, so the user sync groups are not checked.');
                return;
            }
            $apiclient = $this->get_api_client();
        }

        $hidden = !empty($groupids) && feature_map::has_hidden_membership($apiclient->get_groups_batch($groupids));
        $this->set_hidden_groups('usersyncgroupfilter', $filtervalue, $hidden);

        $hidden = false;
        if (!empty($restrictionids)) {
            $hidden = feature_map::has_hidden_membership($apiclient->get_groups_batch($restrictionids));
        } else if ($restrictionname !== '') {
            $hidden = feature_map::has_hidden_membership([$apiclient->get_group_by_name($restrictionname)]);
        }
        $this->set_hidden_groups('usersynccreationrestriction', $restrictionvalue, $hidden);
    }

    /**
     * Record whether a group setting uses a group with hidden membership, unless the setting was saved again while its groups
     * were looked up, as saving it records this for the new value, or queues another task.
     *
     * @param string $name The name of the group setting.
     * @param string $value The value of the setting whose groups were looked up.
     * @param bool $hidden Whether a group of the setting has hidden membership.
     * @return void
     */
    private function set_hidden_groups(string $name, string $value, bool $hidden): void {
        if ((string) get_config('local_o365', $name) !== $value) {
            mtrace("The {$name} setting changed while its groups were checked, so the result is not recorded.");
            return;
        }
        feature_map::set_hidden_groups($name . 'hidden', $hidden);
        mtrace("The {$name} setting uses a group with hidden membership: " . ($hidden ? 'yes' : 'no'));
    }

    /**
     * Get the Microsoft Graph API client to look up the groups.
     *
     * @return object An API client exposing get_groups_batch() and get_group_by_name().
     */
    protected function get_api_client() {
        return (new main())->construct_user_api();
    }
}
