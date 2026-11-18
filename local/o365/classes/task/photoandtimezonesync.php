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
 * Microsoft Entra ID user photo and timezone sync scheduled task.
 *
 * @package local_o365
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2014 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace local_o365\task;

use core\task\scheduled_task;
use local_o365\feature\usersync\main;
use local_o365\utils;
use moodle_exception;

/**
 * Scheduled task to sync user photos and timezones with Microsoft Entra ID.
 */
class photoandtimezonesync extends scheduled_task {
    /**
     * Get a descriptive name for this task (shown to admins).
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_syncusersphotostimezones', 'local_o365');
    }

    /**
     * Print debugging information using mtrace.
     *
     * @param string $msg
     * @param int $additionallevel
     */
    protected function mtrace(string $msg, int $additionallevel = 0) {
        utils::mtrace($msg, 2 + $additionallevel);
    }

    /**
     * Do the job.
     */
    public function execute() {
        if (\local_o365\utils::skip_task_for_idp_type()) {
            return true;
        }
        global $DB, $CFG;

        if (utils::is_connected() !== true) {
            $this->mtrace('Microsoft 365 not configured');
            return false;
        }

        // Check if photo or timezone sync is enabled.
        $photosyncenabled = main::sync_option_enabled('photosync');
        $tzsynceenabled = main::sync_option_enabled('tzsync');

        if (!$photosyncenabled && !$tzsynceenabled) {
            $this->mtrace('Photo and timezone sync disabled. Nothing to do.');
            return true;
        }

        $this->mtrace('Starting photo and timezone sync.');

        // Display enabled sync options.
        $this->display_sync_options($photosyncenabled, $tzsynceenabled);

        raise_memory_limit(MEMORY_HUGE);

        // Do not time out when syncing.
        @set_time_limit(0);

        // Get batch size from config (default: 5000).
        $batchsize = get_config('local_o365', 'photosync_batchsize');
        if (empty($batchsize) || !is_numeric($batchsize) || $batchsize < 1) {
            $batchsize = 5000;
        }
        $this->mtrace('Batch size: ' . $batchsize . ' users.', 1);

        // Get photo expiration setting (in hours).
        $photoexpire = get_config('local_o365', 'photoexpire');
        if (empty($photoexpire) || !is_numeric($photoexpire)) {
            $photoexpire = 24;
        }
        $photoexpiresec = $photoexpire * 3600;
        $currenttime = time();

        if (main::sync_option_enabled('photosync')) {
            $this->mtrace('Photo expiry: ' . $photoexpire . ' hours.', 1);
        }

        $usersync = new main();

        // Check for group filter.
        $groupfilter = $usersync->get_usersync_group_filter();
        $groupmembersupns = null;

        if (!empty($groupfilter)) {
            $this->mtrace('Group filter enabled: ' . $groupfilter);
            $this->mtrace('Fetching group members...');

            try {
                $apiclient = $usersync->construct_user_api();
                $groupmembersupns = [];

                // Fetch group members and owners.
                $memberhandler = function ($userbatch) use (&$groupmembersupns) {
                    foreach ($userbatch as $user) {
                        if (!empty($user['userPrincipalName'])) {
                            $groupmembersupns[strtolower($user['userPrincipalName'])] = true;
                        }
                    }
                };

                $apiclient->process_group_members_batched(
                    $usersync->get_usersync_group_filter_ids(),
                    $memberhandler,
                    ['id', 'userPrincipalName']
                );
                $this->mtrace(
                    'Group filter has ' . count($groupmembersupns) . ' members (including nested group members and owners).'
                );
            } catch (moodle_exception $e) {
                $this->mtrace('Error fetching group members: ' . $e->getMessage());
                $this->mtrace('');
                $this->mtrace('NOTE: Group filter is enabled (Group ID(s): ' . $groupfilter . ')');
                $this->mtrace('This error may indicate:');
                $this->mtrace('  - A group ID is invalid or does not exist');
                $this->mtrace('  - The application does not have permission to access a group');
                $this->mtrace('  - A group was deleted or its ID changed');
                $this->mtrace('Please verify the group IDs are correct and the application has the necessary permissions.');
                utils::debug($e->getMessage(), __METHOD__, $e);
                return true;
            }
            $this->mtrace('');
        }

        // Count total users to process.
        $countsql = "SELECT COUNT(obj.moodleid)
                       FROM {local_o365_objects} obj
                       JOIN {user} u ON u.id = obj.moodleid
                      WHERE obj.type = 'user'
                        AND u.deleted = 0
                        AND u.suspended = 0
                        AND obj.o365name IS NOT NULL
                        AND obj.o365name != ''";

        $totalusers = $DB->count_records_sql($countsql);

        if (empty($totalusers)) {
            $this->mtrace('No Microsoft 365 users found.');
            return true;
        }

        $this->mtrace('Total Microsoft 365 users: ' . $totalusers . '.');
        $this->mtrace('');

        // Track totals across all batches.
        $totalphotoschanged = 0;
        $totaltimezoneschanged = 0;
        $totalusersforphotosync = 0;
        $totalusersfortzsync = 0;

        // Check for in-progress sync (resumable).
        $syncprogress = get_config('local_o365', 'photosync_progress');
        $startbatch = 0;

        if (!empty($syncprogress)) {
            $progressdata = json_decode($syncprogress, true);
            if (is_array($progressdata) && isset($progressdata['batch'])) {
                $startbatch = $progressdata['batch'];
                $totalphotoschanged = $progressdata['photos_changed'] ?? 0;
                $totaltimezoneschanged = $progressdata['timezones_changed'] ?? 0;
                $totalusersforphotosync = $progressdata['photos_requested'] ?? 0;
                $totalusersfortzsync = $progressdata['tz_users'] ?? 0;

                $this->mtrace('Resuming from batch ' . ($startbatch + 1) . '...', 1);
            }
        }

        // Process users in batches.
        $numbatches = ceil($totalusers / $batchsize);
        $this->mtrace('Processing in ' . $numbatches . ' batch(es)...');
        $this->mtrace('');

        for ($batchnum = $startbatch; $batchnum < $numbatches; $batchnum++) {
            $offset = $batchnum * $batchsize;

            $this->mtrace('Batch ' . ($batchnum + 1) . '/' . $numbatches . ' (offset: ' . $offset . ')...');

            // Azure AD Object ID (GUID) is used as the photo/timezone API identifier because
            // o365name may contain a bare username on some installations, which Graph rejects
            // with HTTP 400. A GUID is always a valid user identifier for the Graph API.
            // LEFT JOIN with appassign to get the photo sync metadata (id, photoupdated)
            // needed for the expiry check and apply_photo call; muserid has a UNIQUE index,
            // so a direct LEFT JOIN is safe.
            $sql = "SELECT obj.moodleid AS muserid,
                           obj.objectid,
                           obj.o365name AS upn,
                           u.username,
                           u.picture AS currentpicture,
                           u.timezone AS currenttimezone,
                           assign.id AS appassignid,
                           assign.photoupdated AS photoupdated
                      FROM {local_o365_objects} obj
                      JOIN {user} u ON u.id = obj.moodleid
                 LEFT JOIN {local_o365_appassign} assign ON assign.muserid = obj.moodleid
                     WHERE obj.type = 'user'
                       AND u.deleted = 0
                       AND u.suspended = 0
                       AND obj.objectid IS NOT NULL
                       AND obj.objectid != ''
                       AND obj.o365name IS NOT NULL
                       AND obj.o365name != ''
                  ORDER BY obj.moodleid";

            $users = $DB->get_records_sql($sql, null, $offset, $batchsize);

            if (empty($users)) {
                $this->mtrace('No users in this batch.', 1);
                continue;
            }

            $this->mtrace('Loaded ' . count($users) . ' users from database.', 1);

            // Separate users by what needs updating.
            // Both photos and timezones use objectid (GUID) as the API identifier.
            $objectidsforphotosync = [];
            $objectidsfortzsync = [];
            $usersforprocessing = 0;
            $photosyncskipped = 0;

            foreach ($users as $user) {
                // Skip user if group filter is active and user is not in the group.
                if ($groupmembersupns !== null && !isset($groupmembersupns[strtolower($user->upn)])) {
                    continue;
                }

                $usersforprocessing++;

                // Sync photos if enabled.
                if ($photosyncenabled) {
                    // Skip re-fetching the photo when it was synced within the expiry window.
                    if (!empty($user->photoupdated) && ($user->photoupdated + $photoexpiresec) > $currenttime) {
                        $photosyncskipped++;
                    } else {
                        $objectidsforphotosync[] = $user->objectid;
                    }
                }

                // Always sync timezone if enabled (no expiration check for timezone).
                if ($tzsynceenabled) {
                    $objectidsfortzsync[] = $user->objectid;
                }
            }

            if (!empty($groupfilter)) {
                $this->mtrace('Users in group: ' . $usersforprocessing, 1);
            }

            if ($photosyncenabled) {
                $this->mtrace('Users for photo sync: ' . count($objectidsforphotosync) .
                    ($photosyncskipped > 0 ? ' (' . $photosyncskipped . ' skipped — photo fresh within expiry window)' : ''), 1);
                $totalusersforphotosync += count($objectidsforphotosync);
            }

            if ($tzsynceenabled) {
                $this->mtrace('Users for timezone sync: ' . count($objectidsfortzsync), 1);
                $totalusersfortzsync += count($objectidsfortzsync);
            }

            // Construct the API client once per batch. Both the timezone and photo
            // fetches share the same client so we pay the token lookup cost only once.
            $apiclient = null;

            // Batch fetch timezones for users that need it.
            $timezonesbyobjectid = [];
            if ($tzsynceenabled && !empty($objectidsfortzsync) && !PHPUNIT_TEST && !defined('BEHAT_SITE_RUNNING')) {
                try {
                    $this->mtrace('Fetching timezones...', 1);
                    $apiclient = $usersync->construct_user_api();
                    $timezonesbyobjectid = $apiclient->get_timezones_batch($objectidsfortzsync);
                    $this->mtrace('Fetched ' . count(array_filter($timezonesbyobjectid)) . ' timezones from API.', 2);
                } catch (moodle_exception $e) {
                    $this->mtrace('Error fetching timezones: ' . $e->getMessage(), 1);
                    utils::debug($e->getMessage(), __METHOD__, $e);
                }
            }

            // Batch fetch photos for all users, keyed by objectid.
            $photosbyobjectid = [];
            $photofetchstats = [
                'success' => 0,
                'not_found' => 0,
                'error' => 0,
                'invalid_data' => 0,
                'batch_error' => 0,
            ];

            if ($photosyncenabled && !empty($objectidsforphotosync) && !PHPUNIT_TEST && !defined('BEHAT_SITE_RUNNING')) {
                try {
                    $this->mtrace('Fetching photos...', 1);
                    if ($apiclient === null) {
                        $apiclient = $usersync->construct_user_api();
                    }
                    $photosbyobjectid = $apiclient->get_photos_batch($objectidsforphotosync);

                    // Count results by status.
                    foreach ($photosbyobjectid as $response) {
                        if (is_array($response) && isset($response['status'])) {
                            $status = $response['status'];
                            if (isset($photofetchstats[$status])) {
                                $photofetchstats[$status]++;
                            }
                        }
                    }

                    // Log detailed fetch results.
                    $this->mtrace('Photo fetch results:', 2);
                    $this->mtrace('Successful: ' . $photofetchstats['success'], 2);
                    $this->mtrace('Not found (no photo in M365): ' . $photofetchstats['not_found'], 2);
                    if ($photofetchstats['error'] > 0) {
                        $this->mtrace('Errors (permissions/rate limit/server): ' . $photofetchstats['error'], 2);
                    }
                    if ($photofetchstats['invalid_data'] > 0) {
                        $this->mtrace('Invalid photo data: ' . $photofetchstats['invalid_data'], 2);
                    }
                    if ($photofetchstats['batch_error'] > 0) {
                        $this->mtrace('Missing from batch response: ' . $photofetchstats['batch_error'] .
                            ' (requested: ' . count($objectidsforphotosync) . ')', 2);
                    }
                } catch (moodle_exception $e) {
                    $this->mtrace('Error fetching photos: ' . $e->getMessage(), 1);
                    utils::debug($e->getMessage(), __METHOD__, $e);
                }
            }

            // Apply photos and timezones to users in this batch.
            $batchphotoschanged = 0;
            $batchphotosnochange = 0;
            $batchtimezoneschanged = 0;

            if ($photosyncenabled && !empty($photosbyobjectid)) {
                $this->mtrace('Applying photos...', 1);

                foreach ($users as $user) {
                    // Apply photo if available, successful, or needs clearing.
                    if (isset($photosbyobjectid[$user->objectid])) {
                        $response = $photosbyobjectid[$user->objectid];
                        // Handle new format (status array).
                        $shouldapply = false;
                        $photodata = false;
                        $photohash = null;
                        $isremoval = false;

                        if (is_array($response) && isset($response['status'])) {
                            $status = $response['status'];
                            if ($status === 'success') {
                                $photodata = $response['data'];
                                $photohash = $response['hash'] ?? null;
                                $shouldapply = true;
                            } else if ($status === 'not_found') {
                                $photodata = false;
                                $shouldapply = true;
                                $isremoval = true;
                            }
                        } else if ($response !== false) {
                            // Fallback for old format compatibility.
                            $photodata = $response;
                            $shouldapply = true;
                        }

                        if ($shouldapply) {
                            try {
                                $photoactuallychanged = $usersync->apply_photo_public(
                                    $user->muserid,
                                    $photodata,
                                    $user->appassignid ?? null,
                                    $user->currentpicture ?? null,
                                    $photohash
                                );
                                if ($photoactuallychanged) {
                                    // Log per-user when state actually changed, with a message
                                    // specific to the outcome so the reason is clear in the log.
                                    $changemsg = $isremoval
                                        ? 'Photo removed (not found in M365).'
                                        : 'Photo updated from M365.';
                                    $this->mtrace('User "' . $user->username . '": ' . $changemsg, 2);
                                    $batchphotoschanged++;
                                } else {
                                    // Photo was checked but state is unchanged (hash matched or
                                    // picture was already absent). Count for the batch summary
                                    // so admins can diagnose runs where nothing changes.
                                    $batchphotosnochange++;
                                }
                            } catch (moodle_exception $e) {
                                $this->mtrace('User "' . $user->username . '": Error applying photo - ' .
                                    $e->getMessage(), 2);
                                utils::debug($e->getMessage(), __METHOD__, $e);
                            }
                        }
                    }
                }
            }

            if ($tzsynceenabled && !empty($timezonesbyobjectid)) {
                $this->mtrace('Applying timezones...', 1);

                foreach ($users as $user) {
                    // Apply timezone if available. Pass the current timezone from the batch
                    // query so apply_timezone_public can short-circuit without fetching the
                    // full user record when the value has not changed. Normalisation and the
                    // Etc/GMT mapping live only in apply_timezone, eliminating the duplicate
                    // logic that previously existed here.
                    if (isset($timezonesbyobjectid[$user->objectid]) && $timezonesbyobjectid[$user->objectid] !== false) {
                        try {
                            $result = $usersync->apply_timezone_public(
                                $user->muserid,
                                $timezonesbyobjectid[$user->objectid],
                                $user->currenttimezone
                            );
                            if ($result['changed']) {
                                $this->mtrace('User "' . $user->username . '": Timezone changed from ' .
                                    ($user->currenttimezone ?: '(not set)') . ' to ' . $result['timezone'] . '.', 2);
                                $batchtimezoneschanged++;
                            }
                        } catch (moodle_exception $e) {
                            $this->mtrace('User "' . $user->username . '": Error applying timezone - ' .
                                $e->getMessage(), 2);
                            utils::debug($e->getMessage(), __METHOD__, $e);
                        }
                    }
                }
            }

            // Update totals.
            $totalphotoschanged += $batchphotoschanged;
            $totaltimezoneschanged += $batchtimezoneschanged;

            // Show batch summary.
            if ($photosyncenabled) {
                $summary = 'Batch photos changed: ' . $batchphotoschanged;
                if ($batchphotosnochange > 0) {
                    $summary .= ', no change: ' . $batchphotosnochange;
                }
                $this->mtrace($summary, 1);
            }
            if ($tzsynceenabled) {
                $this->mtrace('Batch timezones changed: ' . $batchtimezoneschanged, 1);
            }

            $this->mtrace('');

            // Save progress after each batch (for resumability).
            $progressdata = [
                'batch' => $batchnum + 1,
                'photos_changed' => $totalphotoschanged,
                'timezones_changed' => $totaltimezoneschanged,
                'photos_requested' => $totalusersforphotosync,
                'tz_users' => $totalusersfortzsync,
                'timestamp' => time(),
            ];
            set_config('photosync_progress', json_encode($progressdata), 'local_o365');

            // Free memory.
            unset($users, $photosbyobjectid, $timezonesbyobjectid);
            unset($objectidsforphotosync, $objectidsfortzsync, $apiclient);
            gc_collect_cycles();
        }

        // Clear progress tracking (sync completed successfully).
        unset_config('photosync_progress', 'local_o365');

        // Show final summary.
        $this->mtrace('=== Summary ===');

        if ($photosyncenabled) {
            $this->mtrace('Total users for photo sync: ' . $totalusersforphotosync);
            $this->mtrace('Total photos changed: ' . $totalphotoschanged);
        }

        if ($tzsynceenabled) {
            $this->mtrace('Total users for timezone sync: ' . $totalusersfortzsync);
            $this->mtrace('Total timezones changed: ' . $totaltimezoneschanged);
        }

        $this->mtrace('');
        $this->mtrace('Photo and timezone sync completed.');

        return true;
    }

    /**
     * Display the sync options enabled for this task.
     *
     * @param bool $photosyncenabled Whether photo sync is enabled
     * @param bool $tzsynceenabled Whether timezone sync is enabled
     */
    protected function display_sync_options(bool $photosyncenabled, bool $tzsynceenabled): void {
        $syncoptions = main::get_sync_options();

        $this->mtrace('Sync options:', 1);

        if ($photosyncenabled && isset($syncoptions['photosync'])) {
            $this->mtrace('photosync - Sync Microsoft 365 profile photos to Moodle', 2);
        }

        if ($photosyncenabled && isset($syncoptions['photosynconlogin'])) {
            $this->mtrace('photosynconlogin - Sync Microsoft 365 profile photos to Moodle on login', 2);
        }

        if ($tzsynceenabled && isset($syncoptions['tzsync'])) {
            $this->mtrace('tzsync - Sync Outlook timezone to Moodle', 2);
        }

        if ($tzsynceenabled && isset($syncoptions['tzsynconlogin'])) {
            $this->mtrace('tzsynconlogin - Sync Outlook timezone to Moodle on login', 2);
        }
    }
}
