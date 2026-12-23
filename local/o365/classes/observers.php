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
 * Event observers of local_o365 plugin.
 *
 * @package local_o365
 * @author James McQuillan <james.mcquillan@remote-learner.net>
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2014 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace local_o365;

use auth_oidc\event\user_authed;
use auth_oidc\event\user_connected;
use auth_oidc\event\user_disconnected;
use auth_oidc\event\user_loggedin;
use auth_oidc\jwt;
use backup;
use core\context\system;
use core\event\capability_assigned;
use core\event\capability_unassigned;
use core\event\config_log_created;
use core\event\course_created;
use core\event\course_deleted;
use core\event\course_restored;
use core\event\course_updated;
use core\event\enrol_instance_updated;
use core\event\role_assigned;
use core\event\role_deleted;
use core\event\role_unassigned;
use core\event\user_created;
use core\event\user_deleted;
use core\event\user_enrolment_updated;
use core\event\cohort_deleted;
use core\task\manager;
use core_user;
use local_o365\feature\coursesync\main;
use local_o365\oauth2\clientdata;
use local_o365\oauth2\token;
use local_o365\obj\o365user;
use local_o365\permissions\feature_map;
use local_o365\rest\unified;
use local_o365\task\groupmembershipsync;
use local_o365\task\processcourserequestapproval;
use local_o365\task\usergroupmembershipsync;
use moodle_exception;
use core\url;

defined('MOODLE_INTERNAL') || die();

global $CFG;

require_once($CFG->dirroot . '/lib/filelib.php');
require_once($CFG->dirroot . '/auth/oidc/lib.php');
require_once($CFG->dirroot . '/local/o365/lib.php');

/**
 * Handles events.
 */
class observers {
    /** @var bool Whether the purge of all caches has already been scheduled for the end of this request. */
    private static bool $cachepurgescheduled = false;

    /**
     * Handle an authentication-only OIDC event.
     *
     * Does the following:
     *  - Set the system API user, so store the received token appropriately.
     *
     * @param user_authed $event The triggered event.
     * @return bool Success/Failure.
     */
    public static function handle_oidc_user_authed(user_authed $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        require_login();
        require_capability('moodle/site:config', system::instance());

        $eventdata = $event->get_data();

        $action = (!empty($eventdata['other']['statedata']['action'])) ? $eventdata['other']['statedata']['action'] : null;

        switch ($action) {
            case 'adminconsent':
                // Get tenant.
                if (isset($eventdata['other']['tokenparams']['id_token'])) {
                    $idtoken = $eventdata['other']['tokenparams']['id_token'];
                    $idtoken = jwt::instance_from_encoded($idtoken);
                    if (!empty($idtoken)) {
                        $tenant = utils::get_tenant_from_idtoken($idtoken);
                        if (!empty($tenant)) {
                            $existingentratenantid = get_config('local_o365', 'entratenantid');
                            if ($existingentratenantid != $tenant) {
                                add_to_config_log('entratenantid', $existingentratenantid, $tenant, 'local_o365');
                            }

                            set_config('entratenantid', $tenant, 'local_o365');
                        }
                    }
                }

                redirect(new url('/admin/settings.php?section=local_o365'));
                break;

            case 'addtenant':
                $clientdata = clientdata::instance_from_oidc();
                $httpclient = new httpclient();
                switch (get_config('auth_oidc', 'idptype')) {
                    case AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM:
                        $token = $eventdata['other']['tokenparams']['access_token'];
                        $expiry = time() + $eventdata['other']['tokenparams']['expires_in'];
                        $rtoken = '';
                        $scope = '';
                        $res = '';
                        $token = new token($token, $expiry, $rtoken, $scope, $res, null, $clientdata, $httpclient);
                        break;

                    default:
                        $token = $eventdata['other']['tokenparams']['access_token'];
                        $expiry = $eventdata['other']['tokenparams']['expires_on'];
                        $rtoken = $eventdata['other']['tokenparams']['refresh_token'];
                        $scope = $eventdata['other']['tokenparams']['scope'];
                        $res = $eventdata['other']['tokenparams']['resource'];
                        $token = new token($token, $expiry, $rtoken, $scope, $res, null, $clientdata, $httpclient);
                        $tokenresource = unified::get_tokenresource();
                        $token = token::jump_tokenresource($token, $tokenresource, $clientdata, $httpclient);
                        break;
                }

                $apiclient = new unified($token, $httpclient);
                $domainsfetched = false;
                $domainnames = [];
                try {
                    $domainnames = $apiclient->get_all_domain_names_in_tenant();
                    if ($domainnames) {
                        $domainsfetched = true;
                    }
                } catch (moodle_exception $e) {
                    // Do nothing.
                    $domainsfetched = false;
                }

                if (!$domainsfetched) {
                    $domainnames[] = $apiclient->get_default_domain_name_in_tenant();
                }

                $idtoken = jwt::instance_from_encoded($token->get_token());
                $tenantid = utils::get_tenant_from_idtoken($idtoken);
                utils::enableadditionaltenant($tenantid, $domainnames);

                redirect(new url('/local/o365/acp.php', ['mode' => 'tenants']));
                break;

            default:
                return true;
        }

        return false;
    }

    /**
     * Handle an existing Moodle user connecting to OpenID Connect.
     *
     * @param user_connected $event The triggered event.
     * @return bool Success/Failure.
     */
    public static function handle_oidc_user_connected(user_connected $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        global $DB;

        if (utils::is_connected() !== true) {
            return false;
        }

        // Get additional tokens for the user.
        $eventdata = $event->get_data();
        if (!empty($eventdata['userid'])) {
            try {
                $userid = $eventdata['userid'];
                // Create local_o365_objects record.
                if (!empty($eventdata['other']['oidcuniqid'])) {
                    $userobject = $DB->get_record('local_o365_objects', ['type' => 'user', 'moodleid' => $userid]);
                    $userrecord = core_user::get_user($userid);
                    $isguestuser = false;
                    if (stripos($userrecord->username, '_ext_') !== false) {
                        $isguestuser = true;
                    }

                    if (empty($userobject)) {
                        try {
                            $apiclient = utils::get_api();
                            $userdata = $apiclient->get_user($eventdata['other']['oidcuniqid'], $isguestuser);
                            if (is_null($userdata)) {
                                utils::debug('Failed to get user data using Graph API.', __METHOD__);
                                return true;
                            }
                        } catch (moodle_exception $e) {
                            utils::debug('Exception: ' . $e->getMessage(), __METHOD__, $e);
                            return true;
                        }

                        $tenant = utils::get_tenant_for_user($eventdata['userid']);
                        $metadata = '';
                        if (!empty($tenant)) {
                            // Additional tenant - get ODB url.
                            $odburl = utils::get_odburl_for_user($eventdata['userid']);
                            if (!empty($odburl)) {
                                $metadata = json_encode(['odburl' => $odburl]);
                            }
                        }

                        // Create userobject if it does not exist.
                        $now = time();
                        $userobjectdata = (object)[
                            'type' => 'user',
                            'subtype' => '',
                            'objectid' => $userdata['objectId'],
                            'o365name' => $userdata['userPrincipalName'],
                            'moodleid' => $userid,
                            'tenant' => $tenant,
                            'metadata' => $metadata,
                            'timecreated' => $now,
                            'timemodified' => $now,
                        ];
                        $userobjectdata->id = $DB->insert_record('local_o365_objects', $userobjectdata);

                        // Enrol user to all courses he was enrolled prior to connecting.
                        // Do nothing if sync direction is Teams to Moodle.
                        $courseusersyncdirection = get_config('local_o365', 'courseusersyncdirection');
                        if ($courseusersyncdirection != COURSE_USER_SYNC_DIRECTION_TEAMS_TO_MOODLE) {
                            if ($userobjectdata->id && \local_o365\feature\coursesync\utils::is_enabled() === true) {
                                $courses = enrol_get_users_courses($userid, true);

                                foreach ($courses as $courseid => $course) {
                                    if (\local_o365\feature\coursesync\utils::is_course_sync_enabled($courseid) == true) {
                                        \local_o365\feature\coursesync\utils::sync_user_role_in_course_group(
                                            $userid,
                                            $courseid,
                                            $userobjectdata->id
                                        );
                                    }
                                }
                            }
                        }
                    }
                } else {
                    utils::debug('no oidcuniqid received', __METHOD__, $eventdata);
                }

                return true;
            } catch (moodle_exception $e) {
                utils::debug($e->getMessage(), __METHOD__, $e);
                return false;
            }
        }

        return false;
    }

    /**
     * Handle a user being created.
     *
     * Does the following:
     *  - Check if user is using OpenID Connect auth plugin.
     *  - If so, gets additional information from Microsoft Entra ID and updates the user.
     *
     * @param user_created $event The triggered event.
     * @return bool Success/Failure.
     */
    public static function handle_user_created(user_created $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        global $DB;

        if (utils::is_connected() !== true) {
            return false;
        }

        $eventdata = $event->get_data();

        if (empty($eventdata['objectid'])) {
            return false;
        }

        $createduserid = $eventdata['objectid'];

        $user = $DB->get_record('user', ['id' => $createduserid]);
        if (!empty($user) && isset($user->auth) && $user->auth === 'oidc') {
            static::get_additional_user_info($createduserid);
        }

        return true;
    }

    /**
     * Handle an existing Moodle user disconnecting from OpenID Connect.
     *
     * @param user_disconnected $event The triggered event.
     * @return bool Success/Failure.
     */
    public static function handle_oidc_user_disconnected(user_disconnected $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        global $DB;

        $eventdata = $event->get_data();
        if (!empty($eventdata['userid'])) {
            $DB->delete_records('local_o365_token', ['user_id' => $eventdata['userid']]);
            $DB->delete_records('local_o365_objects', ['type' => 'user', 'moodleid' => $eventdata['userid']]);
            $DB->delete_records('local_o365_connections', ['muserid' => $eventdata['userid']]);
            $DB->delete_records('local_o365_appassign', ['muserid' => $eventdata['userid']]);
        }

        return true;
    }

    /**
     * Handle user logins.
     *
     * Does the following:
     *  - If the user uses auth_oidc, uses the received auth code to get tokens for the other resources we use.
     *  - If the user is connected to Microsoft 365, sync user profiles.
     *
     * @param user_loggedin $event The triggered event.
     * @return bool Success/Failure.
     */
    public static function handle_oidc_user_loggedin(user_loggedin $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        if (utils::is_connected() !== true) {
            return false;
        }

        // Get additional tokens for the user.
        $eventdata = $event->get_data();
        if (!empty($eventdata['other']['username']) && !empty($eventdata['userid'])) {
            static::get_additional_user_info($eventdata['userid']);
        }

        return true;
    }

    /**
     * Get additional information about a user from Microsoft Entra ID.
     *
     * @param int $userid The ID of the user we want more information about.
     * @return bool Success/Failure.
     */
    public static function get_additional_user_info(int $userid): bool {
        global $DB, $USER;

        try {
            // Graph API must be configured for us to fetch data.
            if (unified::is_configured() !== true) {
                return true;
            }

            $o365user = o365user::instance_from_muserid($userid);
            if (empty($o365user)) {
                // No OIDC token for this user and resource - maybe not a Microsoft Entra ID user.
                return false;
            }

            if (!$existinguserdata = core_user::get_user($userid)) {
                // Moodle user doesn't exist, nothing to do.
                return false;
            }

            $userobject = $DB->get_record('local_o365_objects', ['type' => 'user', 'moodleid' => $userid]);

            if (empty($userobject)) {
                // Create o365_object record if it does not exist.
                $tenant = utils::get_tenant_for_user($userid);
                $metadata = '';
                if (!empty($tenant)) {
                    // Additional tenant - get ODB url.
                    $odburl = utils::get_odburl_for_user($userid);
                    if (!empty($odburl)) {
                        $metadata = json_encode(['odburl' => $odburl]);
                    }
                }

                $now = time();
                $userobjectdata = (object)[
                    'type' => 'user',
                    'subtype' => '',
                    'objectid' => $o365user->objectid,
                    'o365name' => str_replace('#ext#', '#EXT#', $o365user->useridentifier),
                    'moodleid' => $userid,
                    'tenant' => $tenant,
                    'metadata' => $metadata,
                    'timecreated' => $now,
                    'timemodified' => $now,
                ];
                $userobjectdata->id = $DB->insert_record('local_o365_objects', $userobjectdata);
            }

            // Sync profile photo and timezone.
            $usersyncsettings = get_config('local_o365', 'usersync');
            $usersyncsettings = array_flip(explode(',', $usersyncsettings));
            $usersync = new feature\usersync\main();
            if (isset($usersyncsettings['photosynconlogin'])) {
                $usersync->assign_photo($userid);

                // The session user object was loaded before the photo changed; refresh the picture so that
                // the new photo is shown immediately instead of after the next login.
                if (!empty($USER->id) && $USER->id == $userid) {
                    $USER->picture = $DB->get_field('user', 'picture', ['id' => $userid]);
                }
            }

            if (isset($usersyncsettings['tzsynconlogin'])) {
                $usersync->sync_timezone($userid);
            }

            return true;
        } catch (moodle_exception $e) {
            utils::debug($e->getMessage(), __METHOD__, $e);
        }

        return false;
    }

    /**
     * Handle user_enrolment_updated event.
     *
     * Does the following:
     *  - remove user from Microsoft Teams when they are suspended but still enrolled.
     *  - add user to Microsoft Teams when they are unsuspended.
     *
     * @param user_enrolment_updated $event The triggered event.
     * @return bool Success/Failure.
     */
    public static function handle_user_enrolment_updated(user_enrolment_updated $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        // Do nothing if sync direction is Teams to Moodle.
        $courseusersyncdirection = get_config('local_o365', 'courseusersyncdirection');
        if ($courseusersyncdirection == COURSE_USER_SYNC_DIRECTION_TEAMS_TO_MOODLE) {
            return false;
        }

        if (
            utils::is_connected() !== true || \local_o365\feature\coursesync\utils::is_enabled() !== true ||
            \local_o365\feature\coursesync\utils::is_course_sync_enabled($event->courseid) !== true
        ) {
            return false;
        }

        $task = new usergroupmembershipsync();
        $task->set_custom_data(['userid' => $event->relateduserid, 'courseid' => $event->courseid, 'excluderoleid' => 0]);
        manager::queue_adhoc_task($task, true);
        return true;
    }

    /**
     * Handle enrol_instance_updated event.
     *
     * Does the following:
     *  - check all users enrolled using the updated enrolment method, and update ownership/membership in the Microsoft 365 group
     * connected to the Moodle course.
     *
     * @param enrol_instance_updated $event
     * @return bool
     */
    public static function handle_enrol_instance_updated(enrol_instance_updated $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        global $DB;

        // Do nothing if sync direction is Teams to Moodle.
        $courseusersyncdirection = get_config('local_o365', 'courseusersyncdirection');
        if ($courseusersyncdirection == COURSE_USER_SYNC_DIRECTION_TEAMS_TO_MOODLE) {
            return false;
        }

        $courseid = $event->courseid;

        if (empty($courseid)) {
            return false;
        }

        if (
            utils::is_connected() !== true || \local_o365\feature\coursesync\utils::is_enabled() !== true ||
            \local_o365\feature\coursesync\utils::is_course_sync_enabled($courseid) !== true
        ) {
            return false;
        }

        // Ensure course is connected.
        $coursegroupobjectrecordid = \local_o365\feature\coursesync\utils::get_group_object_record_id_by_course_id($courseid);
        if (!$coursegroupobjectrecordid) {
            return false;
        }

        // If the course is an SDS course and the SDS enrolment sync option is off, don't update enrolment.
        if ($DB->record_exists('local_o365_objects', ['type' => 'sdssection', 'moodleid' => $courseid])) {
            // SDS course.
            if (!get_config('local_o365', 'sdssyncenrolmenttosds')) {
                return false;
            }
        }

        // Use recordset instead of get_records to reduce memory usage.
        $userenrolmentsrecordset = $DB->get_recordset('user_enrolments', ['enrolid' => $event->objectid]);

        foreach ($userenrolmentsrecordset as $userenrolment) {
            $task = new usergroupmembershipsync();
            $task->set_custom_data(
                [
                    'userid' => $userenrolment->userid,
                    'courseid' => $courseid,
                    'excluderoleid' => 0,
                    'coursegroupobjectrecordid' => $coursegroupobjectrecordid,
                    'sdscoursechecked' => true,
                ]
            );
            manager::queue_adhoc_task($task, true);
        }

        $userenrolmentsrecordset->close();

        return true;
    }

    /**
     * Handle course_created event.
     *
     * Does the following:
     *  - process custom course request from Microsoft Teams approval.
     *  - enable sync on the new courses if course sync is "custom", and the option to enable sync on new courses by default is set.
     *
     * @param course_created $event The triggered event.
     * @return bool Success/Failure.
     */
    public static function handle_course_created(course_created $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        global $DB;

        if (utils::is_connected() !== true) {
            return false;
        }

        $coursecreatedfromcustomcourserequest = false;

        // Process course request approval.
        $courseid = $event->objectid;
        $course = get_course($courseid);
        $shortnametocheck = $course->shortname;

        // First, try to get a record with an exact match on shortname.
        $customrequest = $DB->get_record(
            'local_o365_course_request',
            ['courseshortname' => $shortnametocheck, 'requeststatus' => feature\courserequest\main::COURSE_REQUEST_STATUS_PENDING]
        );

        // If no exact match, try removing the suffix _(number).
        if (!$customrequest && preg_match('/^(.+)_(\d+)$/', $course->shortname, $matches)) {
            $shortnametocheck = $matches[1];
            $customrequest = $DB->get_record('local_o365_course_request', ['courseshortname' => $shortnametocheck,
                'requeststatus' => feature\courserequest\main::COURSE_REQUEST_STATUS_PENDING]);
        }

        if ($customrequest && $DB->record_exists('course_request', ['shortname' => $shortnametocheck])) {
            $coursecreatedfromcustomcourserequest = true;
            $task = new processcourserequestapproval();
            $task->set_custom_data(['customrequest' => $customrequest, 'courseid' => $courseid, 'shortname' => $shortnametocheck]);
            $task->set_next_run_time(time() + 1);
            manager::queue_adhoc_task($task);
        }

        // Enable team sync for newly created courses if the create teams setting is "custom",
        // and the option to enable sync on new courses by default is on.
        if (!$coursecreatedfromcustomcourserequest) {
            $syncnewcoursesetting = get_config('local_o365', 'sync_new_course');
            if ((get_config('local_o365', 'coursesync') === 'oncustom') && $syncnewcoursesetting) {
                \local_o365\feature\coursesync\utils::set_course_sync_enabled($event->objectid, true);
            }
        }

        return true;
    }

    /**
     * Handle course_restored event.
     *
     * Does the following:
     *  - enable sync on new courses if course sync is "custom", and the option to enable sync on new courses by default is set.
     *
     * @param course_restored $event
     *
     * @return bool
     */
    public static function handle_course_restored(course_restored $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        if (utils::is_connected() !== true) {
            return false;
        }

        $eventdata = $event->get_data();

        // Enable team sync for newly restored courses if the create teams setting is "custom",
        // and the option to enable sync on new courses by default is on.
        $syncnewcoursesetting = get_config('local_o365', 'sync_new_course');
        if ((get_config('local_o365', 'coursesync') === 'oncustom') && $syncnewcoursesetting) {
            if (
                isset($eventdata['other']) && isset($eventdata['other']['target']) &&
                $eventdata['other']['target'] == backup::TARGET_NEW_COURSE
            ) {
                \local_o365\feature\coursesync\utils::set_course_sync_enabled($event->objectid, true);
            }
        }

        return true;
    }

    /**
     * Handle course_updated event.
     *
     * Does the following:
     *  - update Teams name, if the options are enabled.
     *
     * @param course_updated $event The triggered event.
     * @return bool Success/Failure.
     */
    public static function handle_course_updated(course_updated $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        if (utils::is_connected() !== true) {
            return false;
        }

        $courseid = $event->objectid;
        $eventdata = $event->get_data();
        if (!empty($eventdata['other'])) {
            // Update Teams names.
            $teamsyncenabled = get_config('local_o365', 'team_name_sync');

            if ($teamsyncenabled && \local_o365\feature\coursesync\utils::is_enabled() === true) {
                $apiclient = \local_o365\feature\coursesync\utils::get_graphclient();
                $coursesycnmain = new main($apiclient, true);

                if (\local_o365\feature\coursesync\utils::is_course_sync_enabled($courseid)) {
                    $coursesycnmain->update_team_name($courseid);
                }
            }
        }

        return true;
    }

    /**
     * Handle course_deleted event.
     *
     * Does the following:
     *  - delete course connection records.
     *  - delete SDS connection records.
     *  - delete connect group if the option is enabled.
     *
     * @param course_deleted $event The triggered event.
     * @return bool Success/Failure.
     */
    public static function handle_course_deleted(course_deleted $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        global $DB;

        if (utils::is_connected() !== true) {
            return false;
        }

        $courseid = $event->objectid;

        // Delete SDS section record, or delete connected group.
        if ($DB->record_exists('local_o365_objects', ['type' => 'sdssection', 'moodleid' => $courseid])) {
            $DB->delete_records('local_o365_objects', ['type' => 'sdssection', 'moodleid' => $courseid]);
        } else {
            if (get_config('local_o365', 'delete_group_on_course_deletion')) {
                \local_o365\feature\coursesync\utils::delete_microsoft_365_group($courseid);
            }
        }

        // Delete group mapping records.
        $DB->delete_records_select(
            'local_o365_objects',
            "type = 'group' AND subtype in ('course', 'courseteam', 'teamfromgroup') AND moodleid = ?",
            [$courseid]
        );

        return true;
    }

    /**
     * Handle role_assigned event.
     *
     * Does the following:
     *  - sync group ownership/membership if the course is connected to a Microsoft 365 group.
     *
     * @param role_assigned $event The triggered event.
     * @return bool Success/Failure.
     */
    public static function handle_role_assigned(role_assigned $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        // Do nothing if sync direction is Teams to Moodle.
        $courseusersyncdirection = get_config('local_o365', 'courseusersyncdirection');
        if ($courseusersyncdirection == COURSE_USER_SYNC_DIRECTION_TEAMS_TO_MOODLE) {
            return false;
        }

        if (utils::is_connected() !== true) {
            return false;
        }

        // Update group membership.
        if (
            \local_o365\feature\coursesync\utils::is_enabled() === true &&
            \local_o365\feature\coursesync\utils::is_course_sync_enabled($event->courseid) === true
        ) {
            $task = new usergroupmembershipsync();
            $task->set_custom_data(['userid' => $event->relateduserid, 'courseid' => $event->courseid, 'excluderoleid' => 0]);
            manager::queue_adhoc_task($task, true);
            return true;
        }

        return true;
    }

    /**
     * Handle role_unassigned event.
     *
     * Does the following:
     *  - check if group sync is enabled for the course. If it does, remove the user as group owner if the user is a teacher.
     *
     * @param role_unassigned $event The triggered event.
     * @return bool Success/Failure.
     */
    public static function handle_role_unassigned(role_unassigned $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        // Do nothing if sync direction is Teams to Moodle.
        $courseusersyncdirection = get_config('local_o365', 'courseusersyncdirection');
        if ($courseusersyncdirection == COURSE_USER_SYNC_DIRECTION_TEAMS_TO_MOODLE) {
            return false;
        }

        if (utils::is_connected() !== true) {
            return false;
        }

        // Update group membership.
        if (
            \local_o365\feature\coursesync\utils::is_enabled() === true &&
            \local_o365\feature\coursesync\utils::is_course_sync_enabled($event->courseid) === true
        ) {
            $task = new usergroupmembershipsync();
            $task->set_custom_data(
                [
                    'userid' => $event->relateduserid,
                    'courseid' => $event->courseid,
                    'excluderoleid' => $event->objectid,
                ]
            );
            manager::queue_adhoc_task($task, true);
            return true;
        }

        return true;
    }

    /**
     * Handle capability_assigned or capability_unassigned events.
     * Does the following:
     *  - check if capabilities related to users' team roles in connected teams are made, queue ad-hoc task to update user team
     * roles if needed.
     *
     * @param capability_assigned|capability_unassigned $event
     * @return bool
     */
    public static function handle_capability_change($event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        $roleid = $event->objectid;

        // Resync owners and members in the groups connected to enabled Moodle courses.
        if (utils::is_connected() === true) {
            $data = $event->get_data();
            if (
                isset($data['other']['capability']) && in_array(
                    $data['other']['capability'],
                    ['local/o365:teammember', 'local/o365:teamowner']
                )
            ) {
                $existingtasks = manager::get_adhoc_tasks('\local_o365\task\groupmembershipsync');
                if (empty($existingtasks)) {
                    $groupmembershipsync = new groupmembershipsync();
                    manager::queue_adhoc_task($groupmembershipsync);
                }
            }
        }

        return true;
    }

    /**
     * Handle role_deleted event
     *
     * Does the following:
     *  - Unfortunately the role has already been deleted when we hear about it here, and have no way to determine the affected
     *    users. Therefore, we have to do a global sync.
     *
     * @param role_deleted $event The triggered event.
     * @return bool Success/Failure.
     */
    public static function handle_role_deleted(role_deleted $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        if (utils::is_connected() !== true) {
            return false;
        }

        // Resync owners and members in the groups connected to enabled Moodle courses.
        if (utils::is_connected() === true) {
            $existingtasks = manager::get_adhoc_tasks('\local_o365\task\groupmembershipsync');
            if (empty($existingtasks)) {
                $groupmembershipsync = new groupmembershipsync();
                manager::queue_adhoc_task($groupmembershipsync);
            }
        }

        return true;
    }

    /**
     * Handle user_deleted event.
     *
     * @param user_deleted $event The triggered event.
     * @return bool Success/Failure.
     */
    public static function handle_user_deleted(user_deleted $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        global $DB;
        $userid = $event->objectid;
        $DB->delete_records('local_o365_token', ['user_id' => $userid]);
        $DB->delete_records('local_o365_objects', ['type' => 'user', 'moodleid' => $userid]);
        $DB->delete_records('local_o365_connections', ['muserid' => $userid]);
        $DB->delete_records('local_o365_appassign', ['muserid' => $userid]);
        return true;
    }

    /**
     * Action when certain configuration are changed.
     *
     * @param config_log_created $event
     *
     * @return bool
     */
    public static function handle_config_log_created(config_log_created $event): bool {
        global $DB;

        $eventdata = $event->get_data();

        $cachespurgeneeded = false;
        $clearapptokens = false;
        $clearverifysetupresult = false;

        if ($eventdata['other']['plugin'] == 'auth_oidc') {
            // Application tokens and verify setup results were obtained with the previous values of these settings.
            if (in_array($eventdata['other']['name'], AUTH_OIDC_VERIFYSETUP_SETTINGS)) {
                // Initialising a missing certificate source to the default of text doesn't change the credentials in use.
                // auth_oidc_is_setup_complete() does this during login and connection checks, which are not requested by the
                // site admin, so the application tokens must be kept, and there is no verify setup page to send the user to.
                $isdefaultcertsourceinit = $eventdata['other']['name'] == 'clientcertsource' &&
                    ($eventdata['other']['oldvalue'] === null || $eventdata['other']['oldvalue'] === false ||
                    $eventdata['other']['oldvalue'] === '') &&
                    (string) $eventdata['other']['value'] === (string) AUTH_OIDC_AUTH_CERT_SOURCE_TEXT;

                if (!$isdefaultcertsourceinit) {
                    $clearapptokens = true;
                    $clearverifysetupresult = true;
                }
            }

            switch ($eventdata['other']['name']) {
                case 'clientid':
                    // Clear local_o365_token table.
                    $DB->delete_records('local_o365_token');

                    // The auth_oidc_token table is cleared by auth_oidc's own observer on this event.

                    // Clear local_o365_connections table.
                    $DB->delete_records('local_o365_connections');

                    // Clear user records in local_o365_objects table.
                    $DB->delete_records('local_o365_objects', ['type' => 'user']);

                    // Delete delta user token, and force a user sync task run.
                    unset_config('task_usersync_lastdeltatoken', 'local_o365');
                    if (
                        $usersynctask = $DB->get_record(
                            'task_scheduled',
                            ['component' => 'local_o365', 'classname' => '\local_o365\task\usersync']
                        )
                    ) {
                        $usersynctask->nextruntime = time();
                        $DB->update_record('task_scheduled', $usersynctask);
                    }

                    // No call to "break;" on purpose.
                case 'idptype':
                case 'clientauthmethod':
                    // Disconnecting (IdP type changed to "Not connected") invalidates the stored tokens.
                    if (
                        $eventdata['other']['name'] == 'idptype' &&
                        (int)$eventdata['other']['value'] === AUTH_OIDC_IDP_TYPE_NOT_CONNECTED
                    ) {
                        $DB->delete_records('local_o365_token');
                    }

                    // If client ID, IdP type, or authentication method has changed, Azure admin needs to provide consent again.
                    unset_config('adminconsent', 'local_o365');
            }

            // Mapping a profile field to the teams of the user, or no longer doing so, changes the permissions that Verify setup
            // checks.
            if (
                strpos($eventdata['other']['name'], 'field_map_') === 0 &&
                ($eventdata['other']['value'] === 'teams' || $eventdata['other']['oldvalue'] === 'teams')
            ) {
                $clearverifysetupresult = true;
            }
        }

        // Course requests from Teams need their own permission, and are turned on and off by this setting.
        $plugin = $eventdata['other']['plugin'] ?? null;
        if (empty($plugin) && $eventdata['other']['name'] === 'enablecourserequests') {
            $clearverifysetupresult = true;
        }

        if ($eventdata['other']['plugin'] == 'local_o365') {
            switch ($eventdata['other']['name']) {
                case 'entratenant':
                    // If Entra tenant is changed, user manual matching and connection records need to be deleted.
                    // Clear local_o365_connections table.
                    $DB->delete_records('local_o365_connections');

                    // Clear user records in local_o365_objects table.
                    $DB->delete_records('local_o365_objects', ['type' => 'user']);

                    $cachespurgeneeded = true;

                    // No call to "break;" on purpose.
                case 'entratenantid':
                    // The application tokens are cached by resource, not by tenant, so a token obtained from the previous tenant
                    // would be reused if it is not expired yet.
                    $clearapptokens = true;

                    // The verify setup results are for the previous tenant.
                    $clearverifysetupresult = true;
            }

            // The verify setup results are for the permissions that the features used before the change need.
            if (in_array($eventdata['other']['name'], feature_map::FEATURE_SETTINGS, true)) {
                $clearverifysetupresult = true;
            }

            // The user sync groups can't be checked for hidden membership before the site is connected to Microsoft Graph, so
            // check them when the setup is first verified.
            if (
                $eventdata['other']['name'] === 'verifysetupresult' &&
                empty($eventdata['other']['oldvalue']) && !empty($eventdata['other']['value']) &&
                (!empty(get_config('local_o365', 'usersyncgroupfilter')) ||
                    !empty(get_config('local_o365', 'usersynccreationrestriction')))
            ) {
                \local_o365\task\detecthiddengroups::queue();
            }
        }

        if ($clearapptokens || $clearverifysetupresult) {
            // Check this before the tokens and results are cleared, to send the site admin to the verify setup page only if
            // the site was connected to Microsoft Graph.
            $wasconnected = auth_oidc_is_graph_api_connected();

            if ($clearapptokens) {
                unset_config('apptokens', 'local_o365');
                $cachespurgeneeded = true;
            }

            if ($clearverifysetupresult) {
                unset_config('verifysetupresult', 'local_o365');
            }

            if ($wasconnected) {
                auth_oidc_request_verifysetup();
            }
        }

        // Purge caches if needed.
        if ($cachespurgeneeded) {
            self::schedule_cache_purge();
        }

        return true;
    }

    /**
     * Purge all caches once, after the request has finished saving.
     *
     * An event is fired for each changed setting, so purging in the event handler would clear the site-wide caches once per
     * changed setting when a form with several settings is saved. The purge is deferred to the end of the request, and
     * scheduled only once per request.
     *
     * @return void
     */
    private static function schedule_cache_purge(): void {
        if (self::$cachepurgescheduled) {
            return;
        }

        self::$cachepurgescheduled = true;
        \core_shutdown_manager::register_function('purge_all_caches');
    }

    /**
     * Handles actions to be performed when a cohort is deleted.
     *
     * @param cohort_deleted $event
     *
     * @return bool
     */
    public static function handle_cohort_deleted(cohort_deleted $event): bool {
        if (\local_o365\utils::is_disabled_for_idp_type()) {
            return true;
        }
        global $DB;

        $cohortid = $event->objectid;
        $DB->delete_records('local_o365_objects', ['type' => 'group', 'subtype' => 'cohort', 'moodleid' => $cohortid]);

        return true;
    }
}
