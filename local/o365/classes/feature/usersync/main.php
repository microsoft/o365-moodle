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
 * User sync feature.
 *
 * @package local_o365
 * @author James McQuillan <james.mcquillan@remote-learner.net>
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2014 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace local_o365\feature\usersync;

use core\context\user;
use core_text;
use core_user;
use local_o365\oauth2\clientdata;
use local_o365\httpclient;
use local_o365\oauth2\token;
use local_o365\obj\o365user;
use local_o365\rest\unified;
use local_o365\utils;
use moodle_exception;
use stdClass;

use function get_file_storage;

defined('MOODLE_INTERNAL') || die();

global $CFG;

require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/user/profile/lib.php');
require_once($CFG->dirroot . '/local/o365/lib.php');
require_once($CFG->dirroot . '/auth/oidc/lib.php');
require_once($CFG->libdir . '/gdlib.php');

/**
 * User sync feature.
 */
class main {
    /**
     * User preference holding the time a user was suspended by the user sync.
     */
    public const SUSPENDED_TIME_PREFERENCE = 'local_o365_suspendedtime';

    /**
     * @var clientdata|null
     */
    protected $clientdata = null;
    /**
     * @var httpclient|null
     */
    protected $httpclient = null;

    /**
     * Pre-fetched full user records keyed by Moodle user ID, populated during batch sync.
     *
     * @var array
     */
    protected array $fullusersbymoodleid = [];

    /**
     * IDs of Moodle users that are flagged as deleted but still referenced by a local_o365_objects record.
     *
     * Populated during batch sync. These users are excluded from $fullusersbymoodleid so they are never updated.
     *
     * @var array
     */
    protected array $deletedmoodleuserids = [];

    /**
     * Pre-fetched connection records keyed by Entra ID UPN, populated during batch sync.
     *
     * @var array
     */
    protected array $connectionsbyentraidupn = [];

    /**
     * Pre-fetched connection records keyed by Moodle user ID, populated during batch sync.
     *
     * @var array
     */
    protected array $connectionsbymoodleid = [];

    /**
     * Pre-fetched O365 object records keyed by object ID, populated during batch sync.
     *
     * @var array
     */
    protected array $o365objectsbyobjectid = [];

    /**
     * Pre-fetched O365 object records keyed by Moodle user ID, populated during batch sync.
     *
     * @var array
     */
    protected array $o365objectsbymoodleid = [];

    /**
     * Pre-fetched auth_oidc_token records keyed by Moodle user ID, populated during batch sync.
     * Each user ID maps to an array of token records (may be multiple).
     *
     * @var array
     */
    protected array $tokensbymoodleid = [];

    /**
     * Cache object for storing one-time query results across batches.
     *
     * @var stdClass|null
     */
    protected ?stdClass $synccache = null;

    /**
     * Constructor
     *
     * @param clientdata|null $clientdata $clientdata The client data to use for API construction.
     * @param httpclient|null $httpclient $httpclient The HTTP client to use for API construction.
     *
     * @throws moodle_exception
     */
    public function __construct(?clientdata $clientdata = null, ?httpclient $httpclient = null) {
        if (!empty($clientdata)) {
            // Always accept explicitly-injected clientdata (including test mocks).
            $this->clientdata = $clientdata;
        } else if (!PHPUNIT_TEST && !defined('BEHAT_SITE_RUNNING')) {
            // Only fall back to config-derived clientdata outside test context.
            $this->clientdata = clientdata::instance_from_oidc();
        }

        if (!empty($httpclient)) {
            // Always accept explicitly-injected httpclient (including test mocks).
            $this->httpclient = $httpclient;
        } else if (!PHPUNIT_TEST && !defined('BEHAT_SITE_RUNNING')) {
            // Only fall back to a real httpclient outside test context.
            $this->httpclient = new httpclient();
        }
    }

    /**
     * Determine whether any sync-related options are enabled.
     *
     * @return bool Enabled/disabled.
     */
    public static function is_enabled() {
        $usersyncsettings = get_config('local_o365', 'usersync');
        if (empty($usersyncsettings)) {
            return false;
        }

        $usersyncsettings = explode(',', $usersyncsettings);
        $realsyncoptions = ['create', 'update', 'suspend', 'reenable', 'disabledsyncsuspend', 'disabledsyncreenable',
            'match', 'matchswitchauth', 'appassign', 'photosync', 'tzsync'];

        return !empty(array_intersect($usersyncsettings, $realsyncoptions));
    }

    /**
     * Construct a user API client, accounting for Microsoft Graph API presence, and fall back to system api user if desired.
     *
     * @return unified A constructed unified API client, or false if error.
     * @throws moodle_exception
     */
    public function construct_user_api() {
        $tokenresource = unified::get_tokenresource();
        $token = utils::get_application_token($tokenresource, $this->clientdata, $this->httpclient);
        if (empty($token)) {
            throw new moodle_exception('errornotokenforusersync', 'local_o365');
        }

        return new unified($token, $this->httpclient);
    }

    /**
     * Get information on the app.
     *
     * @return array|null Array of app service information, or null if failure.
     */
    public function get_application_serviceprincipal_info() {
        $apiclient = $this->construct_user_api();
        return $apiclient->get_application_serviceprincipal_info();
    }

    /**
     * Assign user to application.
     *
     * @param int $muserid The Moodle user ID.
     * @param string $userobjectid Object ID of user.
     * @return array|null Array of user information, or null if failure.
     */
    public function assign_user($muserid, $userobjectid) {
        // Not supported in unit tests at the moment.
        if (PHPUNIT_TEST || defined('BEHAT_SITE_RUNNING')) {
            return null;
        }

        $this->mtrace('Assigning Moodle user ' . $muserid . ' (objectid ' . $userobjectid . ') to application');

        // Get object ID on first call.
        static $appobjectid = null;
        if (empty($objectid)) {
            $appinfo = $this->get_application_serviceprincipal_info();
            if (empty($appinfo)) {
                return null;
            }

            $appobjectid = (unified::is_configured())
                ? $appinfo['value'][0]['id']
                : $appinfo['value'][0]['objectId'];
        }

        $apiclient = $this->construct_user_api();
        $result = $apiclient->assign_user($muserid, $userobjectid, $appobjectid);
        if (!empty($result['odata.error'])) {
            $error = '';
            $code = '';
            if (!empty($result['odata.error']['code'])) {
                $code = $result['odata.error']['code'];
            }

            if (!empty($result['odata.error']['message']['value'])) {
                $error = $result['odata.error']['message']['value'];
            }

            $user = core_user::get_user($muserid);
            $this->mtrace('Error assigning users "' . $user->username . '" Reason: ' . $code . ' ' . $error);
        } else {
            $this->mtrace('User assigned to application.');
        }

        return $result;
    }

    /**
     * Apply a pre-fetched photo to a user.
     *
     * @param int $muserid The Moodle user ID
     * @param mixed $photodata The photo data (binary string or false for no photo)
     * @param bool $printtrace Whether to output trace messages
     * @param int|null $appassignid Pre-fetched local_o365_appassign record ID, or null to look it up.
     * @param int|null $currentpicture Pre-fetched user.picture value, or null to look it up.
     * @param string|null $photohash Pre-fetched photo hash, or null to look it up.
     * @return bool True if photo was updated, false otherwise
     */
    protected function apply_photo(
        int $muserid,
        $photodata,
        bool $printtrace = false,
        ?int $appassignid = null,
        ?int $currentpicture = null,
        ?string $photohash = null
    ) {
        global $DB, $CFG;

        $result = false;

        // Use the pre-fetched picture value from the batch query when available,
        // avoiding a per-user DB round-trip just to read the picture field.
        if ($currentpicture !== null) {
            $muser = new stdClass();
            $muser->id = $muserid;
            $muser->picture = $currentpicture;
        } else {
            $muser = core_user::get_user($muserid, 'id, picture', MUST_EXIST);
        }

        $context = user::instance($muserid);

        if (!$photodata || $photodata === false) {
            // No profile photo found in M365.
            if ($printtrace) {
                $this->mtrace('No photo received.');
            }

            // Return true (state changed) only when there was an existing picture to clear.
            // Returning false when the picture was already absent avoids spurious "changed" counts.
            $result = !empty($muser->picture);

            if ($result) {
                // User had a photo; clear it now.
                $fs = get_file_storage();
                $fs->delete_area_files($context->id, 'user', 'icon');
                $DB->set_field('user', 'picture', 0, ['id' => $muser->id]);

                if ($printtrace) {
                    $this->mtrace('Profile photo cleared.');
                }
            }

            // Update appassign regardless of whether a picture existed, so that photoupdated
            // reflects when M365 was last checked (enabling the expiry logic to skip future
            // re-fetches) and any stale photohash is cleared to avoid false "unchanged" matches.
            if ($appassignid !== null) {
                $record = new stdClass();
                $record->id = $appassignid;
                $record->photoupdated = time();
                $record->photohash = null;
                $DB->update_record('local_o365_appassign', $record);
            } else {
                $record = $DB->get_record('local_o365_appassign', ['muserid' => $muserid]);
                if (empty($record)) {
                    $record = new stdClass();
                    $record->muserid = $muserid;
                    $record->assigned = 0;
                }
                $record->photoupdated = time();
                $record->photohash = null;
                if (empty($record->id)) {
                    $DB->insert_record('local_o365_appassign', $record);
                } else {
                    $DB->update_record('local_o365_appassign', $record);
                }
            }
        } else if ($photohash !== null) {
            // Photo hash provided: check if photo actually changed by comparing hashes.
            $appassign = null;
            if ($appassignid !== null) {
                $appassign = $DB->get_record('local_o365_appassign', ['id' => $appassignid]);
            } else {
                $appassign = $DB->get_record('local_o365_appassign', ['muserid' => $muserid]);
            }

            // If the stored photo hash matches the new hash, photo hasn't changed.
            if ($appassign && $appassign->photohash === $photohash) {
                if ($printtrace) {
                    $this->mtrace('Photo unchanged (same hash).');
                }
                $result = false;
            } else {
                // Hash is different or no previous hash stored: photo has changed.
                // Process and store the new photo.
                $result = $this->process_new_photo($muserid, $photodata, $printtrace, $muser, $context, $photohash, $appassignid);
            }
        } else {
            // Both get_photo() and get_photos_batch() guarantee that $photodata is valid
            // binary image data at this point (validated via is_valid_photo_binary() in
            // unified.php), so no JSON-error guard is needed here.
            $result = $this->process_new_photo($muserid, $photodata, $printtrace, $muser, $context, $photohash, $appassignid);
        }

        return $result;
    }

    /**
     * Process new photo data by storing it and updating user record.
     *
     * @param int $muserid The Moodle user ID
     * @param string $photodata Binary photo data
     * @param bool $printtrace Whether to output trace messages
     * @param stdClass $muser User object with id and picture fields
     * @param context_user $context User context
     * @param string|null $photohash SHA256 hash of the photo data
     * @param int|null $appassignid ID of the appassign record
     * @return bool True if photo was updated, false otherwise
     */
    protected function process_new_photo(
        int $muserid,
        string $photodata,
        bool $printtrace,
        stdClass $muser,
        $context,
        ?string $photohash,
        ?int $appassignid
    ): bool {
        global $DB, $CFG;

        $tempfile = tempnam($CFG->tempdir . '/', 'profileimage') . '.jpg';
        if (!$fp = fopen($tempfile, 'w+b')) {
            @unlink($tempfile);
            return false;
        }

        fwrite($fp, $photodata);
        fclose($fp);

        $newpicture = process_new_icon($context, 'user', 'icon', 0, $tempfile);
        $iconprocessingfailed = ($newpicture === false);
        $result = false;
        if (!$iconprocessingfailed && $newpicture != $muser->picture) {
            $DB->set_field('user', 'picture', $newpicture, ['id' => $muser->id]);
            $result = true;
        }

        @unlink($tempfile);

        if ($printtrace) {
            if ($iconprocessingfailed) {
                $this->mtrace('Photo processing failed.');
            } else if ($result) {
                $this->mtrace('Photo applied.');
            } else {
                $this->mtrace('Photo unchanged.');
            }
        }

        // Update appassign record whenever an attempt was made, whether or not the photo actually
        // changed in Moodle. This keeps photoupdated accurate (so the expiry logic in the sync task
        // can skip re-fetching too often) and ensures a record always exists to reflect sync status,
        // even when process_new_icon() fails to process the downloaded image (e.g. corrupt data or
        // an unsupported format/size). The photohash is only stored on success. If it were stored
        // after a failed attempt, a later run would see the hash still matches the (unchanged) M365
        // photo and treat that as "already applied", permanently skipping retries for a photo that
        // was never actually applied.
        if ($appassignid !== null) {
            $record = new stdClass();
            $record->id = $appassignid;
            $record->photoupdated = time();
            if (!$iconprocessingfailed && $photohash !== null) {
                $record->photohash = $photohash;
            }
            $DB->update_record('local_o365_appassign', $record);
        } else {
            $record = $DB->get_record('local_o365_appassign', ['muserid' => $muserid]);
            if (empty($record)) {
                $record = new stdClass();
                $record->muserid = $muserid;
                $record->assigned = 0;
            }
            $record->photoupdated = time();
            if (!$iconprocessingfailed && $photohash !== null) {
                $record->photohash = $photohash;
            }
            if (empty($record->id)) {
                $DB->insert_record('local_o365_appassign', $record);
            } else {
                $DB->update_record('local_o365_appassign', $record);
            }
        }

        return $result;
    }

    /**
     * Assign a profile photo to a user.
     * Fetches the photo from Microsoft Graph and applies it.
     *
     * @param int $muserid The Moodle user ID
     * @param bool $printtrace Whether to output trace messages
     * @return bool True if photo was updated, false otherwise
     */
    public function assign_photo(int $muserid, bool $printtrace = false) {
        global $DB;

        $result = false;
        $apiclient = $this->construct_user_api();
        $oidcusername = $DB->get_field('local_o365_objects', 'o365name', ['moodleid' => $muserid, 'type' => 'user']);
        if (!$oidcusername) {
            return false;
        }

        try {
            $image = $apiclient->get_photo($oidcusername);
            // Compute the hash the same way the batch photo sync does, so that the photohash is stored on login too.
            $result = $this->apply_photo($muserid, $image, $printtrace, null, null, hash('sha256', $image));
        } catch (moodle_exception $e) {
            if ($e->getMessage() === get_string('erroro365nophoto', 'local_o365')) {
                // User has no photo - apply false to handle cleanup.
                $result = $this->apply_photo($muserid, false, false);
                if ($printtrace) {
                    $this->mtrace('No photo received.');
                }
            }
        }

        return $result;
    }

    /**
     * Apply a pre-fetched timezone to a Moodle user.
     *
     * @param int $muserid
     * @param array $remotetimezone Timezone data from Graph API
     * @param bool $printtrace
     * @param string|null $currenttimezone Pre-fetched user.timezone value for early-exit comparison.
     * @return array Array with keys 'changed' (bool) and 'timezone' (string IANA name, empty if invalid).
     */
    protected function apply_timezone(
        int $muserid,
        array $remotetimezone,
        bool $printtrace = false,
        ?string $currenttimezone = null
    ): array {
        if (!is_array($remotetimezone) || empty($remotetimezone['value'])) {
            if ($printtrace) {
                $this->mtrace('No timezone received.');
            }
            return ['changed' => false, 'timezone' => ''];
        }

        $remotetimezonesetting = $remotetimezone['value'];
        $moodletimezone = \core_date::normalise_timezone($remotetimezonesetting);

        $etcgmttimezonemappings = [
            'Etc/GMT+12' => 'Pacific/Fiji',
            'Etc/GMT+11' => 'Pacific/Pago_Pago',
            'Etc/GMT+10' => 'Pacific/Honolulu',
            'Etc/GMT+9' => 'America/Anchorage',
            'Etc/GMT+8' => 'America/Los_Angeles',
            'Etc/GMT+7' => 'America/Denver',
            'Etc/GMT+6' => 'America/Chicago',
            'Etc/GMT+5' => 'America/New_York',
            'Etc/GMT+4' => 'America/Antigua',
            'Etc/GMT+3' => 'America/Buenos_Aires',
            'Etc/GMT+2' => 'Atlantic/Noronha',
            'Etc/GMT+1' => 'Atlantic/Cape_Verde',
            'Etc/GMT' => 'Europe/London',
            'Etc/GMT-1' => 'Europe/Paris',
            'Etc/GMT-2' => 'Europe/Helsinki',
            'Etc/GMT-3' => 'Asia/Qatar',
            'Etc/GMT-4' => 'Asia/Baku',
            'Etc/GMT-5' => 'Asia/Karachi',
            'Etc/GMT-6' => 'Asia/Dhaka',
            'Etc/GMT-7' => 'Asia/Bangkok',
            'Etc/GMT-8' => 'Asia/Hong_Kong',
            'Etc/GMT-9' => 'Asia/Tokyo',
            'Etc/GMT-10' => 'Pacific/Guam',
            'Etc/GMT-11' => 'Asia/Sakhalin',
            'Etc/GMT-12' => 'Pacific/Auckland',
            'Etc/GMT-13' => 'Pacific/Tongatapu',
            'Etc/GMT-14' => 'Pacific/Kiritimati',
        ];
        if (isset($etcgmttimezonemappings[$moodletimezone])) {
            $moodletimezone = $etcgmttimezonemappings[$moodletimezone];
        }

        $moodletimezone = clean_param($moodletimezone, PARAM_TIMEZONE);

        if (!$moodletimezone) {
            return ['changed' => false, 'timezone' => ''];
        }

        // When the caller provides the current timezone (e.g. from the batch query),
        // we can short-circuit here and skip fetching the full user record.
        if ($currenttimezone !== null && $moodletimezone === $currenttimezone) {
            return ['changed' => false, 'timezone' => $moodletimezone];
        }

        $existinguser = core_user::get_user($muserid);
        $existinguser->timezone = $moodletimezone;
        \core\user::update_user($existinguser, false, true);

        if ($printtrace) {
            $this->mtrace('Timezone applied.');
        }

        return ['changed' => true, 'timezone' => $moodletimezone];
    }

    /**
     * Public wrapper to apply photo to a user (for use by photosync task).
     *
     * @param int $muserid The Moodle user ID
     * @param mixed $photodata The photo data (binary string or false for no photo)
     * @param int|null $appassignid Pre-fetched local_o365_appassign record ID, or null to look it up.
     * @param int|null $currentpicture Pre-fetched user.picture value, or null to look it up.
     * @param string|null $photohash Pre-fetched photo hash, or null to look it up.
     * @return bool True if photo was updated, false otherwise
     */
    public function apply_photo_public(
        int $muserid,
        $photodata,
        ?int $appassignid = null,
        ?int $currentpicture = null,
        ?string $photohash = null
    ): bool {
        return $this->apply_photo($muserid, $photodata, false, $appassignid, $currentpicture, $photohash);
    }

    /**
     * Public wrapper to apply timezone to a user (for use by photosync task).
     *
     * @param int $muserid The Moodle user ID
     * @param array $remotetimezone The timezone data from Microsoft Graph
     * @param string|null $currenttimezone Pre-fetched user.timezone value for early-exit comparison.
     * @return array Array with 'changed' (bool) and 'timezone' (string) keys.
     */
    public function apply_timezone_public(
        int $muserid,
        array $remotetimezone,
        ?string $currenttimezone = null
    ): array {
        return $this->apply_timezone($muserid, $remotetimezone, false, $currenttimezone);
    }

    /**
     * Sync timezone of user from Outlook to Moodle.
     *
     * @param int $muserid
     * @param bool $printtrace
     */
    public function sync_timezone(int $muserid, bool $printtrace = false) {
        global $DB;

        $tokenresource = unified::get_tokenresource();
        $token = utils::get_application_token($tokenresource, $this->clientdata, $this->httpclient);
        if (empty($token)) {
            throw new moodle_exception('errornotokenforusersync', 'local_o365');
        }

        $apiclient = new unified($token, $this->httpclient);
        $oidcusername = $DB->get_field('local_o365_objects', 'o365name', ['moodleid' => $muserid, 'type' => 'user']);
        if (!$oidcusername) {
            return false;
        }

        $remotetimezone = $apiclient->get_timezone($oidcusername);
        if (is_array($remotetimezone)) {
            $this->apply_timezone($muserid, $remotetimezone, $printtrace);
        } else {
            if ($printtrace) {
                $this->mtrace('No timezone received.');
            }
        }
    }

    /**
     * Extract a parameter value from a URL.
     *
     * @param string $link A URL.
     * @param string $param Parameter name.
     * @return string|null The extracted deltalink value, or null if none found.
     */
    protected function extract_param_from_link($link, $param) {
        $link = parse_url($link);
        if (isset($link['query'])) {
            $output = [];
            parse_str($link['query'], $output);
            if (isset($output[$param])) {
                return $output[$param];
            }
        }

        return null;
    }

    /**
     * Get Entra ID data for a single user.
     *
     * @param string $objectid
     * @param bool $guestuser if the user is a guest user in Microsoft tenant
     *
     * @return array|null Array of user information, or null if failure.
     */
    public function get_user(string $objectid, bool $guestuser = false) {
        $apiclient = $this->construct_user_api();
        $result = $apiclient->get_user($objectid, $guestuser);
        if (!empty($result) && is_array($result)) {
            return $result;
        }

        return [];
    }

    /**
     * Process users in batches with a callback function.
     * This method retrieves 500 users per API call and processes them immediately,
     * reducing memory usage by not loading all users into memory at once.
     *
     * @param callable $callback Function to call for each batch of users. Receives array of users as parameter.
     * @param string|array $params User fields to select (use 'default' for default fields)
     * @return int Total number of users processed
     * @throws moodle_exception
     */
    public function process_users_batched(callable $callback, $params = 'default'): int {
        $apiclient = $this->construct_user_api();

        $groupfilter = $this->get_usersync_group_filter();
        if (!empty($groupfilter)) {
            $totalprocessed = $apiclient->process_group_members_batched($this->get_usersync_group_filter_ids(), $callback, $params);
        } else {
            $totalprocessed = $apiclient->process_users_batched($callback, $params);
        }

        $this->warn_about_dropped_custom_claim_fields($apiclient);

        return $totalprocessed;
    }

    /**
     * Process users delta in batches with a callback function.
     * This method retrieves 500 users per API call and processes them immediately,
     * reducing memory usage by not loading all users into memory at once.
     *
     * @param callable $callback Function to call for each batch of users. Receives array of users as parameter.
     * @param string|array $params User fields to select (use 'default' for default fields)
     * @param string|null $deltatoken Delta token from previous sync
     * @return array [total number of users processed, new delta token, bool fields mapping changed]
     * @throws moodle_exception
     */
    public function process_users_delta_batched(callable $callback, $params = 'default', ?string $deltatoken = null): array {
        $apiclient = $this->construct_user_api();

        $groupfilter = $this->get_usersync_group_filter();
        if (!empty($groupfilter)) {
            $result = $apiclient->process_group_members_delta_batched(
                $this->get_usersync_group_filter_ids(),
                $callback,
                $params,
                $deltatoken
            );
        } else {
            $result = $apiclient->process_users_delta_batched($callback, $params, $deltatoken);
        }

        $this->warn_about_dropped_custom_claim_fields($apiclient);

        return $result;
    }

    /**
     * Log a warning naming any configured custom claim fields that were requested from Microsoft
     * Graph during the last batched user query but never returned for any user — how Graph
     * typically responds to a $select property it does not recognise, rather than an API error.
     *
     * Custom claims are read from the identity provider's tokens at login. Since the sync task has
     * no user token to read from, a custom claim can only be synced this way when its name also
     * happens to be a selectable Graph user property (for example a directory extension attribute).
     *
     * @param unified $apiclient
     * @return void
     */
    protected function warn_about_dropped_custom_claim_fields(unified $apiclient): void {
        $droppedfields = $apiclient->get_and_clear_dropped_custom_claim_fields();
        if (empty($droppedfields)) {
            return;
        }

        self::mtrace(
            'Warning: custom claim field(s) "' . implode(', ', $droppedfields) . '" could not be retrieved from ' .
            'Microsoft Graph during user sync (not a valid Graph user property) and were skipped for this run. ' .
            'Custom claims are only synced during user sync when they also correspond to a selectable Graph ' .
            'property, such as a directory extension attribute.'
        );
    }

    /**
     * Process users in batches with minimal fields (id and accountEnabled only).
     * This method is optimized for suspend/reenable operations that only need user IDs.
     *
     * NOTE: This method intentionally does NOT apply the usersyncgroupfilter setting.
     * Enabled-status sync (suspend/reenable/delete) operates across all Entra users so
     * that accounts disabled or deleted in Microsoft 365 are always suspended in Moodle,
     * even when the user was never in the configured sync group. This is a deliberate
     * safety-net behaviour and is documented in the settings_usersyncgroupfilter_details
     * language string. If you need group-filtered status checks, call
     * process_users_batched() with the appropriate callback instead.
     *
     * @param callable $callback Function to call for each batch of users. Receives array of users as parameter.
     * @param array $extraselect Additional Graph user resource fields to include in the query's $select.
     * @return int Total number of users processed
     * @throws moodle_exception
     */
    public function process_users_minimal_batched(callable $callback, array $extraselect = []): int {
        $apiclient = $this->construct_user_api();
        return $apiclient->process_users_minimal_batched($callback, $extraselect);
    }

    /**
     * Return the $field of the manager of the Microsoft 365 user with the given oid.
     *
     * @param string $userobjectid
     * @param string $field
     *
     * @return mixed|string
     */
    public function get_user_manager(string $userobjectid, string $field = 'displayName') {
        $apiclient = $this->construct_user_api();
        $result = $apiclient->get_user_manager($userobjectid);
        if ($result && isset($result[$field])) {
            return $result[$field];
        } else {
            return '';
        }
    }

    /**
     * Return the names of groups that the Microsoft 365 user with the given oid are in, joined by comma.
     *
     * @param string $userobjectid
     *
     * @return string
     */
    public function get_user_group_names($userobjectid) {
        $apiclient = $this->construct_user_api();
        $usergroups = $apiclient->get_user_groups($userobjectid);
        $groupnames = [];
        foreach ($usergroups as $usergroup) {
            $groupnames[] = $usergroup['displayName'];
        }

        return join(',', $groupnames);
    }

    /**
     * Return the names of teams that the Microsoft 365 user with the given oid are in, joined by comma.
     *
     * @param string $userobjectid
     *
     * @return string
     */
    public function get_user_teams($userobjectid) {
        $apiclient = $this->construct_user_api();

        $userteams = $apiclient->get_user_teams($userobjectid);
        $teamnames = [];
        foreach ($userteams as $userteam) {
            $teamnames[] = $userteam['displayName'];
        }

        return join(',', $teamnames);
    }

    /**
     * Return the names of roles that the Microsoft 365 user with the given oid has, joined by comma.
     *
     * @param string $userobjectid
     *
     * @return string
     */
    public function get_user_roles($userobjectid) {
        $apiclient = $this->construct_user_api();
        $objectsids = $apiclient->get_user_objects($userobjectid);
        $roles = [];
        if (!empty($objectsids)) {
            $results = $apiclient->get_directory_objects($objectsids);
            foreach ($results as $result) {
                if (stripos($result['@odata.type'], 'role') !== false) {
                    $roles[] = $result['displayName'];
                }
            }
        }

        return join(',', $roles);
    }

    /**
     * Return the preferred name of the Microsoft 365 user with the given oid.
     *
     * @param string $userobjectid
     *
     * @return mixed
     */
    public function get_preferred_name($userobjectid) {
        $apiclient = $this->construct_user_api();
        $result = $apiclient->get_user($userobjectid);
        if (isset($result['preferredName'])) {
            return $result['preferredName'];
        }
    }

    /**
     * Apply the configured field map.
     *
     * @param array $entraiduserdata User data from Microsoft Entra ID.
     * @param stdClass $user Moodle user data.
     * @param string $eventtype 'login', 'create' or 'usersync'
     *
     * @return stdClass Modified Moodle user data.
     */
    public static function apply_configured_fieldmap(array $entraiduserdata, stdClass $user, $eventtype) {
        global $CFG;

        require_once($CFG->dirroot . '/auth/oidc/lib.php');

        if (PHPUNIT_TEST || defined('BEHAT_SITE_RUNNING')) {
            $fieldmappings = [
                'firstname' => [
                    'field_map' => 'givenName',
                    'field_lock' => 'unlocked',
                    'update_local' => 'always',
                ],
                'lastname' => [
                    'field_map' => 'surname',
                    'field_lock' => 'unlocked',
                    'update_local' => 'always',
                ],
                'email' => [
                    'field_map' => 'mail',
                    'field_lock' => 'unlocked',
                    'update_local' => 'always',
                ],
                'idnumber' => [
                    'field_map' => 'userPrincipalName',
                    'field_lock' => 'unlocked',
                    'update_local' => 'always',
                ],
                'city' => [
                    'field_map' => 'city',
                    'field_lock' => 'unlocked',
                    'update_local' => 'always',
                ],
                'country' => [
                    'field_map' => 'country',
                    'field_lock' => 'unlocked',
                    'update_local' => 'always',
                ],
                'department' => [
                    'field_map' => 'department',
                    'field_lock' => 'unlocked',
                    'update_local' => 'always',
                ],
                'profile_field_oidchiredate' => [
                    'field_map' => 'employeeHireDate',
                    'field_lock' => 'unlocked',
                    'update_local' => 'always',
                ],
            ];
        } else {
            $fieldmappings = auth_oidc_get_field_mappings();
        }

        if (isset($user->lang)) {
            $originallangsetting = $user->lang;
        } else {
            $originallangsetting = $CFG->lang;
        }

        if (unified::is_configured() && (array_key_exists('id', $entraiduserdata) && $entraiduserdata['id'])) {
            $objectidfieldname = 'id';
            $userobjectid = $entraiduserdata['id'];
        } else if (array_key_exists('objectId', $entraiduserdata) && $entraiduserdata['objectId']) {
            $objectidfieldname = 'objectId';
            $userobjectid = $entraiduserdata['objectId'];
        } else {
            $objectidfieldname = 'userPrincipalName';
            $userobjectid = $entraiduserdata['userPrincipalName'];
        }

        if (empty($entraiduserdata['mail'])) {
            $upn = $entraiduserdata['userPrincipalName'] ?? null;
            $fallbackemail = auth_oidc_upn_as_email($upn);
            if (!empty($fallbackemail)) {
                $entraiduserdata['mail'] = $fallbackemail;
            } else {
                $dummyemail = auth_oidc_generate_dummy_email($upn, $userobjectid);
                if (!empty($dummyemail)) {
                    $entraiduserdata['mail'] = $dummyemail;
                    $message = 'No email address was received from Microsoft for user "' . ($upn ?? '') . '"; using ' .
                        'generated placeholder email address "' . $dummyemail . '" instead.';
                    if (CLI_SCRIPT) {
                        // This function also runs during interactive OIDC login, where mtrace() would echo
                        // straight into the page response, so only trace here when running as a CLI task.
                        static::mtrace($message);
                    }
                    \auth_oidc\utils::debug(
                        $message,
                        'local_o365\feature\usersync\main::apply_configured_fieldmap',
                        ['userPrincipalName' => $upn, 'objectId' => $userobjectid]
                    );
                }
            }
        }

        $usersync = new self();

        $countrymapping = get_string_manager()->get_list_of_countries();
        foreach ($countrymapping as $code => $country) {
            $country = strtolower($country);
            $country = preg_replace('/\s*\([^)]*\)/', '', $country);
            $country = preg_replace('/\s*(the\s+)?republic\s+of/', '', $country);
            $countrymapping[$code] = $country;
        }

        foreach ($fieldmappings as $localfield => $fieldmapping) {
            $remotefield = $fieldmapping['field_map'];
            $behavior = $fieldmapping['update_local'];

            if (!auth_oidc_fieldmap_applies_to_event($behavior, $eventtype)) {
                // Field mapping doesn't apply to this event type.
                continue;
            }

            if ($remotefield == 'objectId') {
                $remotefield = $objectidfieldname;
            }

            // Use array_key_exists() rather than isset() so that a field explicitly cleared in
            // Microsoft Entra ID (returned as null by Graph, since it was included in $select)
            // is applied as an empty value instead of being skipped, which previously left the
            // stale Moodle value in place. See MDL bug report / GitHub issue #2281.
            if (array_key_exists($remotefield, $entraiduserdata)) {
                switch ($remotefield) {
                    case 'country':
                        // Update country with two-letter country code.
                        $incoming = strtoupper((string) $entraiduserdata[$remotefield]);
                        $countrycode = '';
                        if ($incoming !== '') {
                            if (isset($countrymapping[$incoming])) {
                                $countrycode = $incoming;
                            } else {
                                $incominglower = strtolower($incoming);
                                foreach ($countrymapping as $code => $country) {
                                    if (
                                        stripos($country, $incominglower) !== false ||
                                        stripos($incominglower, $country) !== false
                                    ) {
                                        $countrycode = $code;
                                        break;
                                    }
                                }
                            }
                        }

                        $user->$localfield = (!empty($countrycode)) ? $countrycode : '';
                        break;
                    case 'businessPhones':
                        $user->$localfield = implode(', ', (array) $entraiduserdata[$remotefield]);
                        break;
                    case 'accountEnabled':
                        $user->$localfield = $entraiduserdata[$remotefield] ? '1' : '0';
                        break;
                    default:
                        $user->$localfield = $entraiduserdata[$remotefield] ?? '';
                }
            }

            if (!PHPUNIT_TEST && !defined('BEHAT_SITE_RUNNING')) {
                switch ($remotefield) {
                    case 'manager':
                        $user->$localfield = $usersync->get_user_manager($userobjectid, 'displayName');
                        break;
                    case 'manager_email':
                        $user->$localfield = $usersync->get_user_manager($userobjectid, 'mail');
                        break;
                    case 'groups':
                        $user->$localfield = $usersync->get_user_group_names($userobjectid);
                        break;
                    case 'teams':
                        $user->$localfield = $usersync->get_user_teams($userobjectid);
                        break;
                    case 'roles':
                        $user->$localfield = $usersync->get_user_roles($userobjectid);
                        break;
                    case 'preferredName':
                        if (!isset($entraiduserdata[$remotefield])) {
                            if (stripos($entraiduserdata['userPrincipalName'], '_ext_') !== false) {
                                $user->$localfield = $usersync->get_preferred_name($userobjectid);
                            }
                        }
                        break;
                    default:
                        if (substr($remotefield, 0, 18) == 'extensionAttribute') {
                            $extensionattributeid = substr($remotefield, 18);
                            if (ctype_digit($extensionattributeid) && $extensionattributeid >= 1 && $extensionattributeid <= 15) {
                                // Use array_key_exists() rather than isset() so that an extension
                                // attribute cleared in Microsoft Entra ID (returned as null by
                                // Graph) is applied as an empty value instead of being skipped.
                                // Guard with is_array() first: onPremisesExtensionAttributes itself
                                // can be present but null (e.g. cloud-only users), and passing null
                                // as the array_key_exists() haystack throws a TypeError in PHP 8.
                                if (
                                    array_key_exists('onPremisesExtensionAttributes', $entraiduserdata) &&
                                    is_array($entraiduserdata['onPremisesExtensionAttributes']) &&
                                    array_key_exists($remotefield, $entraiduserdata['onPremisesExtensionAttributes'])
                                ) {
                                    $user->$localfield = $entraiduserdata['onPremisesExtensionAttributes'][$remotefield] ?? '';
                                }
                            }
                        }
                }
            }

            if (isset($user->$localfield)) {
                $user->$localfield = auth_oidc_convert_datetime_profile_field_value($localfield, $user->$localfield);
            }

            if (isset($user->$localfield)) {
                // Trim the value to fit the local field's database column, if applicable, to avoid database write errors.
                $user->$localfield = auth_oidc_trim_user_field_value($localfield, $user->$localfield);
            }
        }

        // Validate language sync.
        if (
            array_key_exists('lang', $fieldmappings) &&
            auth_oidc_fieldmap_applies_to_event($fieldmappings['lang']['update_local'], $eventtype)
        ) {
            if (!get_string_manager()->translation_exists($originallangsetting, false)) {
                $originallangsetting = $CFG->lang;
            }

            if (!isset($user->lang) || !$user->lang) {
                // If the user's new language setting is empty, use original setting.
                $user->lang = $originallangsetting;
            } else {
                $newlangsetting = strtolower(str_replace('-', '_', $user->lang));
                $newlangsettingwp = $newlangsetting . '_wp';
                $newlangsettingsimple = substr($newlangsetting, 0, 2);

                $validlangsettings = [];
                if (!get_string_manager()->translation_exists($newlangsettingwp, false)) {
                    $newlangsettingwp = null;
                } else {
                    $validlangsettings[] = 'newlangsettingwp';
                }

                if (!get_string_manager()->translation_exists($newlangsetting, false)) {
                    $newlangsetting = null;
                } else {
                    $validlangsettings[] = 'newlangsetting';
                }

                if (!get_string_manager()->translation_exists($newlangsettingsimple, false)) {
                    $newlangsettingsimple = null;
                } else {
                    $validlangsettings[] = 'newlangsettingsimple';
                }

                if (!$validlangsettings) {
                    // No version of the new language setting exists, keep existing setting.
                    $user->lang = $originallangsetting;
                } else {
                    // At least one version exists, update settings.
                    if ($newlangsettingwp && $originallangsetting == $newlangsettingwp) {
                        $user->lang = $newlangsettingwp;
                    } else if ($newlangsetting) {
                        $user->lang = $newlangsetting;
                    } else {
                        $user->lang = $newlangsettingsimple;
                    }

                    if (!$user->lang) {
                        $user->lang = $originallangsetting;
                    }
                }
            }
        }

        return $user;
    }

    /**
     * Check if any of the fields in the field map configuration would require calling Graph API function to get user details.
     *
     * @param string $eventtype
     *
     * @return bool
     */
    public static function fieldmap_require_graph_api_call($eventtype) {
        global $CFG;

        require_once($CFG->dirroot . '/auth/oidc/lib.php');

        // Microsoft Identity Platform can only get user profile from Graph API.
        if (get_config('auth_oidc', 'idptype') == AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM) {
            return true;
        } else {
            $fieldmappings = auth_oidc_get_field_mappings();
            $idtokenfields = ['givenName', 'surname', 'mail', 'objectId', 'userPrincipalName', 'bindingusernameclaim'];

            foreach ($fieldmappings as $fieldmapping) {
                $remotefield = $fieldmapping['field_map'];
                if (!in_array($remotefield, $idtokenfields)) {
                    if (auth_oidc_fieldmap_applies_to_event($fieldmapping['update_local'], $eventtype)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Check the configured user creation restriction and determine whether a user can be created.
     *
     * @param array $entraiduserdata Array of user data from Microsoft Entra ID.
     * @return bool Whether the user can be created.
     */
    protected function check_usercreationrestriction($entraiduserdata) {
        $restriction = get_config('local_o365', 'usersynccreationrestriction');
        if (empty($restriction)) {
            return true;
        }

        $restriction = unserialize_array($restriction);
        if (empty($restriction) || !is_array($restriction)) {
            return true;
        }

        if (empty($restriction['remotefield']) || empty($restriction['value'])) {
            return true;
        }

        $useregex = (!empty($restriction['useregex'])) ? true : false;

        if ($restriction['remotefield'] === 'o365group') {
            if (unified::is_configured() !== true) {
                utils::debug('graph api is not configured.', __METHOD__);

                return false;
            }

            $apiclient = $this->construct_user_api();

            try {
                $group = $apiclient->get_group_by_name($restriction['value']);
                if (empty($group) || !isset($group['id'])) {
                    utils::debug('Could not find group (1)', __METHOD__, $group);

                    return false;
                }

                $usergroups = $apiclient->get_user_transitive_groups($entraiduserdata['id']);

                foreach ($usergroups as $usergroup) {
                    if ($group['id'] === $usergroup) {
                        return true;
                    }
                }

                return false;
            } catch (moodle_exception $e) {
                utils::debug('Could not find group (2)', __METHOD__, $e);

                return false;
            }
        } else if ($restriction['remotefield'] === 'o365groupid') {
            if (unified::is_configured() !== true) {
                utils::debug('graph api is not configured.', __METHOD__);

                return false;
            }

            $apiclient = $this->construct_user_api();

            try {
                // Support one group ID (legacy behavior) or a comma-separated list.
                $groupids = array_values(array_filter(array_map('trim', explode(',', $restriction['value']))));
                if (empty($groupids)) {
                    return false;
                }

                // Object IDs are case-insensitive GUIDs. Normalize both sides before comparison.
                $groupids = array_map('strtolower', $groupids);
                $usergroups = $apiclient->get_user_transitive_groups($entraiduserdata['id']);
                if (empty($usergroups)) {
                    return false;
                }
                $usergroups = array_flip(array_map('strtolower', $usergroups));

                foreach ($groupids as $groupid) {
                    if (isset($usergroups[$groupid])) {
                        return true;
                    }
                }

                return false;
            } catch (moodle_exception $e) {
                utils::debug('Could not check group membership', __METHOD__, $e);

                return false;
            }
        } else if (substr($restriction['remotefield'], 0, 18) == 'extensionAttribute') {
            $extensionattributeid = substr($restriction['remotefield'], 18);
            if (ctype_digit($extensionattributeid) && $extensionattributeid >= 1 && $extensionattributeid <= 15) {
                if (
                    isset($entraiduserdata['onPremisesExtensionAttributes']) &&
                    isset($entraiduserdata['onPremisesExtensionAttributes'][$restriction['remotefield']])
                ) {
                    $fieldval = $entraiduserdata['onPremisesExtensionAttributes'][$restriction['remotefield']];
                    $restrictionval = $restriction['value'];

                    if ($useregex === true) {
                        $count = @preg_match('/' . $restrictionval . '/', $fieldval, $matches);
                        if (!empty($count)) {
                            return true;
                        }
                    } else {
                        if ($fieldval === $restrictionval) {
                            return true;
                        }
                    }
                }

                return false;
            } else {
                utils::debug('Invalid extension attribute ID', __METHOD__);
                return false;
            }
        } else {
            if (!isset($entraiduserdata[$restriction['remotefield']])) {
                return false;
            }

            $fieldval = $entraiduserdata[$restriction['remotefield']];
            $restrictionval = $restriction['value'];

            if ($useregex === true) {
                $count = @preg_match('/' . $restrictionval . '/', $fieldval, $matches);
                if (!empty($count)) {
                    return true;
                }
            } else {
                if ($fieldval === $restrictionval) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Create a Moodle user from Microsoft Entra ID user data.
     *
     * @param array $entraiduserdata Array of Microsoft Entra ID user data.
     * @param array $syncoptions
     * @return stdClass|bool An object representing the created Moodle user.
     */
    public function create_user_from_entra_id_data($entraiduserdata, $syncoptions) {
        global $CFG, $DB;

        $creationallowed = $this->check_usercreationrestriction($entraiduserdata);

        if ($creationallowed !== true) {
            $this->mtrace('Cannot create user because they do not meet the configured user creation restrictions.');
            return false;
        }

        $username = $entraiduserdata['useridentifier'];
        if (isset($entraiduserdata['convertedidentifier']) && $entraiduserdata['convertedidentifier']) {
            $username = $entraiduserdata['convertedidentifier'];
        }

        $newuser = (object)[
            'auth' => 'oidc',
            'username' => trim(core_text::strtolower($username)),
            'confirmed' => 1,
            'timecreated' => time(),
            'mnethostid' => $CFG->mnet_localhost_id,
        ];

        // Determine if the newly created user needs to be suspended.
        if (isset($syncoptions['disabledsyncsuspend'])) {
            if (isset($entraiduserdata['accountEnabled']) && $entraiduserdata['accountEnabled'] == false) {
                $newuser->suspended = 1;
            }
        }

        $newuser = static::apply_configured_fieldmap($entraiduserdata, $newuser, 'create');

        $password = '';

        if (!empty($newuser->email)) {
            if (email_is_not_allowed($newuser->email)) {
                unset($newuser->email);
            }
        }

        $newuser->timemodified = $newuser->timecreated;
        $newuser->id = \core\user::create_user($newuser, false, false);

        // Save user profile data.
        profile_save_data($newuser);

        $user = get_complete_user_data('id', $newuser->id);
        // Set the password.
        update_internal_user_password($user, $password);

        // Add o365 object.
        if (!$DB->record_exists('local_o365_objects', ['type' => 'user', 'moodleid' => $newuser->id])) {
            if (unified::is_configured()) {
                $userobjectid = $entraiduserdata['id'];
            } else {
                $userobjectid = $entraiduserdata['objectId'];
            }

            $now = time();
            $userobjectdata = (object)[
                'type' => 'user',
                'subtype' => '',
                'objectid' => $userobjectid,
                'o365name' => $entraiduserdata['useridentifier'],
                'moodleid' => $newuser->id,
                'tenant' => '',
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            $userobjectdata->id = $DB->insert_record('local_o365_objects', $userobjectdata);
        }

        // Trigger event.
        \core\event\user_created::create_from_userid($newuser->id)->trigger();

        return $user;
    }

    /**
     * Updates a Moodle user from Microsoft Entra ID user data.
     *
     * @param array $entraiduserdata Array of Microsoft Entra ID user data.
     * @param object $fullexistinguser
     *
     * @return bool An boolean indicating that was created Moodle user.
     */
    public function update_user_from_entra_id_data($entraiduserdata, $fullexistinguser) {
        $existinguser = static::apply_configured_fieldmap($entraiduserdata, $fullexistinguser, 'usersync');

        if (!empty($existinguser->email)) {
            if (email_is_not_allowed($existinguser->email)) {
                unset($existinguser->email);
            }
        } else {
            // Email is originally pulled (optionally) from UPN, so an empty email should not wipe out Moodle email.
            unset($existinguser->email);
        }

        $existinguser->timemodified = time();

        // Update a user with a user object (will compare against the ID).
        \core\user::update_user($existinguser, false, false);

        // Save user profile data.
        profile_save_data($existinguser);

        // Trigger event.
        \core\event\user_updated::create_from_userid($existinguser->id)->trigger();

        return true;
    }

    /**
     * Selectively run mtrace.
     *
     * @param string $msg The message.
     */
    public static function mtrace(string $msg) {
        if (!PHPUNIT_TEST && !defined('BEHAT_SITE_RUNNING')) {
            utils::mtrace($msg, 3);
        }
    }

    /**
     * Get an array of sync options.
     *
     * @return array Sync options
     */
    public static function get_sync_options() {
        $usersyncsettings = get_config('local_o365', 'usersync');
        $usersyncsettings = array_flip(explode(',', $usersyncsettings));
        return $usersyncsettings;
    }

    /**
     * Determine whether a sync option is enabled.
     *
     * @param string $option The option to check.
     * @return bool Whether the option is enabled.
     */
    public static function sync_option_enabled($option) {
        $options = static::get_sync_options();
        return isset($options[$option]);
    }

    /**
     * Get the Microsoft Graph user resource field whose value is stored as the Moodle username, based on the configured
     * auth_oidc binding username claim.
     *
     * Only returns a field when the Moodle username can be matched against a single Graph user attribute, i.e. when the
     * admin has selected one of upn, oid, email or samaccountname, or "auto". The user sync treats "auto" as the user
     * principal name, so it maps to userPrincipalName here too; because the effective claim of an individual account can
     * differ at login time, accounts that do not match by user principal name are also compared against the Entra mail
     * address and object ID, and accounts whose username cannot be resolved are left alone
     * (see {@see self::is_auto_binding_claim()}). Returns null for:
     *  - sub, unique_name, preferred_username - not Graph user resource fields;
     *  - a custom claim name.
     * In those cases the Moodle username cannot be resolved back to a single Entra ID account.
     *
     * @return string|null The Graph field name, or null if the binding claim cannot be mapped to one.
     */
    public static function get_binding_graph_field(): ?string {
        $claim = auth_oidc_get_binding_username_claim();
        switch ($claim) {
            case 'auto':
            case 'upn':
                return 'userPrincipalName';
            case 'oid':
                return 'id';
            case 'email':
                return 'mail';
            case 'samaccountname':
                return 'onPremisesSamAccountName';
            default:
                return null;
        }
    }

    /**
     * Determine whether the auth_oidc binding username claim is set to "auto".
     *
     * With "auto" the claim that became the Moodle username is chosen per sign-in: the preferred username or email address,
     * and when those are empty the object ID (oid) or the opaque subject (sub). A username is therefore not guaranteed to be
     * the Entra user principal name. Matching of accounts without a stored Microsoft link then also considers the Entra mail
     * address and object ID, and leaves alone accounts whose username is neither an email-like name nor an object ID (such
     * as a subject), so that only accounts that can be resolved and match nothing are treated as missing from Entra ID.
     *
     * @return bool Whether the binding username claim is "auto".
     */
    public static function is_auto_binding_claim(): bool {
        return auth_oidc_get_binding_username_claim() === 'auto';
    }

    /**
     * Determine whether a value has the format of a GUID, such as a Microsoft Entra ID object ID.
     *
     * @param string $value The value to check.
     * @return bool Whether the value is a GUID.
     */
    private static function is_guid(string $value): bool {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value);
    }

    /**
     * Sync Moodle users with the configured Microsoft Entra ID users.
     *
     * @param array $entraidusers Array of Microsoft Entra ID users.
     * @param string $bindingusernameclaim
     * @return bool Success/Failure
     */
    public function sync_users(array $entraidusers = [], string $bindingusernameclaim = 'userPrincipalName') {
        global $DB, $CFG;

        $usersyncsettings = $this->get_sync_options();
        $switchauthminupnsplit0 = get_config('local_o365', 'switchauthminupnsplit0');
        if ($switchauthminupnsplit0 === false || $switchauthminupnsplit0 === '' || !is_numeric($switchauthminupnsplit0)) {
            // Not configured, or a legacy non-numeric value saved before this setting used PARAM_INT; fall back to
            // the default.
            $switchauthminupnsplit0 = 10;
        } else {
            // A configured value of 0 is left as-is so admins can deliberately disable the minimum length
            // protection. Negative values are clamped to 0.
            $switchauthminupnsplit0 = max(0, (int) $switchauthminupnsplit0);
        }

        $usernames = [];
        $useridentifiers = [];

        $guestsync = array_key_exists('guestsync', $usersyncsettings);

        foreach ($entraidusers as $i => $user) {
            if (!isset($user[$bindingusernameclaim])) {
                // User doesn't have the binding username claim, should be deleted users.
                $userobjectid = $user['id'] ?? ($user['objectId'] ?? 'unknown');
                $this->mtrace('Microsoft Entra ID user missing binding username claim "' . $bindingusernameclaim . '" (' .
                    $userobjectid . '); skipping...');
                unset($entraidusers[$i]);
                continue;
            }

            if (!$guestsync || $bindingusernameclaim != 'userPrincipalName') {
                if (strpos($user['userPrincipalName'], '#EXT#') !== false) {
                    // The user is a guest user, and either guest sync is disabled, or the configured binding
                    // username claim is not userPrincipalName (guest users can only be matched by UPN). Skip
                    // processing the user.
                    $skipreason = (!$guestsync)
                        ? 'guest sync is disabled'
                        : 'the binding username claim is not userPrincipalName';
                    $this->mtrace('Microsoft Entra ID guest user ' . $user['userPrincipalName'] .
                        ' received, but ' . $skipreason . '; skipping...');
                    unset($entraidusers[$i]);
                    continue;
                }
            }

            $entraidusers[$i]['useridentifier'] = $user[$bindingusernameclaim];

            $useridentifierlower = core_text::strtolower($user[$bindingusernameclaim]);
            $entraidusers[$i]['useridentifierlower'] = $useridentifierlower;

            $usernames[] = $useridentifierlower;
            $useridentifiers[] = $useridentifierlower;

            if ($bindingusernameclaim == 'userPrincipalName') {
                $upnsplit = explode('@', $useridentifierlower);
                if (!empty($upnsplit[0])) {
                    $entraidusers[$i]['upnsplit0'] = $upnsplit[0];
                    $usernames[] = $upnsplit[0];
                }

                // Convert upn for guest users.
                if (stripos($useridentifierlower, '#ext#') !== false) {
                    $useridentifierlower = core_text::strtolower($user['mail']);

                    $usernames[] = $useridentifierlower;
                    $useridentifiers[] = $useridentifierlower;

                    $upnsplit = explode('@', $useridentifierlower);
                    if (!empty($upnsplit[0])) {
                        $usernames[] = $upnsplit[0];
                    }
                }
            }
        }

        if (!$entraidusers) {
            return true;
        }

        // In order to find existing user accounts using isset($existingusers[$entraidupn]) we have to index the array
        // by email address if we match Entra ID UPNs against Moodle email addresses!
        $basesql = " u.id as muserid,
                     u.auth,
                     u.suspended,
                     tok.id as tokid,
                     conn.id as existingconnectionid,
                     assign.assigned assigned,
                     assign.photoid photoid,
                     assign.photohash photohash,
                     assign.photoupdated photoupdated,
                     obj.id AS objectid,
                     obj.objectid AS o365objectid
                FROM {user} u
           LEFT JOIN {auth_oidc_token} tok ON tok.userid = u.id
           LEFT JOIN {local_o365_connections} conn ON conn.muserid = u.id
           LEFT JOIN {local_o365_appassign} assign ON assign.muserid = u.id
           LEFT JOIN {local_o365_objects} obj ON obj.type = ? AND obj.moodleid = u.id
               WHERE u.mnethostid = ? AND u.deleted = ? ";
        $orderbysql = " ORDER BY CONCAT(u.username, '~')"; // Sort john.smith@email.com before john.smith.

        $fallbackusers = [];
        if (isset($usersyncsettings['emailsync'])) {
            $select = "SELECT LOWER(u.email) AS email, LOWER(u.username) AS username, ";

            // Use cached duplicate emails if available, otherwise fetch fresh.
            if (isset($this->synccache) && $this->synccache->duplicateemailaddresses !== null) {
                $duplicateemailaddresses = $this->synccache->duplicateemailaddresses;
            } else {
                $duplicateemailaddresses = local_o365_get_duplicate_emails();
                // Cache for subsequent batches if cache is available.
                if (isset($this->synccache)) {
                    $this->synccache->duplicateemailaddresses = $duplicateemailaddresses;
                }
            }
            if ($duplicateemailaddresses) {
                // Match by email, but duplicate email exists, revert to match by username.
                $fallbackselect = "SELECT LOWER(u.username) AS username, LOWER(u.email) AS email, ";
                [$duplicateemailsql, $duplicateemailparams] = $DB->get_in_or_equal($duplicateemailaddresses);
                $fallbackadditionalcondition = " AND LOWER(u.email) {$duplicateemailsql} ";
                $sql = $fallbackselect . $basesql . $fallbackadditionalcondition . $orderbysql;
                $fallbackparams = array_merge(['user'], [$CFG->mnet_localhost_id, '0'], $duplicateemailparams);
                $fallbackusers = $DB->get_records_sql($sql, $fallbackparams);
            }
        } else {
            $select = "SELECT LOWER(u.username) AS username, LOWER(u.email) AS email, ";
        }

        if ($fallbackusers) {
            [$duplicateemailsql, $duplicateemailparams] = $DB->get_in_or_equal(
                $duplicateemailaddresses,
                SQL_PARAMS_QM,
                'param',
                false
            );
            $sql = $select . $basesql . " AND LOWER(u.email) {$duplicateemailsql} " . $orderbysql;
            $params = array_merge(['user'], [$CFG->mnet_localhost_id, '0'], $duplicateemailparams);
        } else {
            $sql = $select . $basesql . $orderbysql;
            $params = array_merge(['user'], [$CFG->mnet_localhost_id, '0']);
        }

        $existingusers = $DB->get_records_sql($sql, $params);
        $existingusers = $existingusers + $fallbackusers;

        foreach ($existingusers as $id => $existinguser) {
            if (isset($usersyncsettings['emailsync'])) {
                if (!in_array($existinguser->email, $usernames)) {
                    unset($existingusers[$id]);
                }
            } else {
                if (!in_array($existinguser->username, $usernames)) {
                    unset($existingusers[$id]);
                }
            }
        }

        // Fetch linked Entra ID user accounts.
        if ($useridentifiers && $usernames) {
            [$useridentifiersql, $useridentifierparams] = $DB->get_in_or_equal($useridentifiers);
            [$usernamesql, $usernameparams] = $DB->get_in_or_equal($usernames, SQL_PARAMS_QM, 'param', false);
            $sql = 'SELECT tok.oidcusername,
                       u.username as username,
                       u.id as muserid,
                       u.auth,
                       u.suspended,
                       tok.id as tokid,
                       conn.id as existingconnectionid,
                       assign.assigned assigned,
                       assign.photoid photoid,
                       assign.photohash photohash,
                       assign.photoupdated photoupdated,
                       obj.id AS objectid,
                       obj.objectid AS o365objectid
                  FROM {user} u
             LEFT JOIN {auth_oidc_token} tok ON tok.userid = u.id
             LEFT JOIN {local_o365_connections} conn ON conn.muserid = u.id
             LEFT JOIN {local_o365_appassign} assign ON assign.muserid = u.id
             LEFT JOIN {local_o365_objects} obj ON obj.type = ? AND obj.moodleid = u.id
                 WHERE tok.oidcusername ' . $useridentifiersql . ' AND u.username ' . $usernamesql . ' AND u.mnethostid = ?
                    AND u.deleted = ? ';
            $params = array_merge(['user'], $useridentifierparams, $usernameparams, [$CFG->mnet_localhost_id, '0']);
            $linkedexistingusers = $DB->get_records_sql($sql, $params);

            $existingusers = $existingusers + $linkedexistingusers;
        }

        // Pre-fetch all data needed for user sync to avoid N+1 query problems.
        $entraiduserids = [];
        $moodleuserids = [];
        foreach ($entraidusers as $entraiduser) {
            if (unified::is_configured()) {
                $entraiduserids[] = $entraiduser['id'];
            } else {
                $entraiduserids[] = $entraiduser['objectId'];
            }
        }
        foreach ($existingusers as $existinguser) {
            if (isset($existinguser->muserid)) {
                $moodleuserids[] = $existinguser->muserid;
            }
        }

        // Bulk fetch local_o365_objects records by objectid.
        $this->o365objectsbyobjectid = [];
        $this->o365objectsbymoodleid = [];
        if ($entraiduserids) {
            [$objectidsql, $objectidparams] = $DB->get_in_or_equal($entraiduserids);
            $o365objects = $DB->get_records_select(
                'local_o365_objects',
                "type = ? AND objectid $objectidsql",
                array_merge(['user'], $objectidparams)
            );
            foreach ($o365objects as $o365object) {
                $this->o365objectsbyobjectid[$o365object->objectid] = $o365object;
                $this->o365objectsbymoodleid[$o365object->moodleid] = $o365object;
                // Include users known by object ID even if their username no longer matches (e.g. after a UPN rename).
                if (!in_array($o365object->moodleid, $moodleuserids)) {
                    $moodleuserids[] = $o365object->moodleid;
                }
            }
        }

        // Bulk fetch local_o365_connections records.
        $this->connectionsbymoodleid = [];
        $this->connectionsbyentraidupn = [];
        if ($moodleuserids) {
            [$museridssql, $museridsparams] = $DB->get_in_or_equal($moodleuserids);
            $connections = $DB->get_records_select('local_o365_connections', "muserid $museridssql", $museridsparams);
            foreach ($connections as $connection) {
                $this->connectionsbymoodleid[$connection->muserid] = $connection;
            }
        }
        if ($useridentifiers) {
            [$entraidupnsql, $entraidupnparams] = $DB->get_in_or_equal($useridentifiers);
            $connectionsbyupn = $DB->get_records_select('local_o365_connections', "entraidupn $entraidupnsql", $entraidupnparams);
            foreach ($connectionsbyupn as $connection) {
                $this->connectionsbyentraidupn[$connection->entraidupn] = $connection;
            }
        }

        // Bulk fetch auth_oidc_token records.
        // Store all tokens per user (may be multiple) to avoid N+1 queries later.
        $this->tokensbymoodleid = [];
        if ($moodleuserids) {
            [$museridssql, $museridsparams] = $DB->get_in_or_equal($moodleuserids);
            $tokens = $DB->get_records_select('auth_oidc_token', "userid $museridssql", $museridsparams);
            foreach ($tokens as $token) {
                if (!isset($this->tokensbymoodleid[$token->userid])) {
                    $this->tokensbymoodleid[$token->userid] = [];
                }
                $this->tokensbymoodleid[$token->userid][] = $token;
            }
        }

        // Bulk fetch full user records.
        // Accounts flagged as deleted are kept out of the list, so they are never updated (renamed, retokenised).
        $this->fullusersbymoodleid = [];
        $this->deletedmoodleuserids = [];
        if ($moodleuserids) {
            [$museridssql, $museridsparams] = $DB->get_in_or_equal($moodleuserids);
            $fullusers = $DB->get_records_select('user', "id $museridssql", $museridsparams);
            foreach ($fullusers as $fulluser) {
                if (!empty($fulluser->deleted)) {
                    $this->deletedmoodleuserids[$fulluser->id] = $fulluser->id;
                    continue;
                }

                $this->fullusersbymoodleid[$fulluser->id] = $fulluser;
            }
        }

        $processedusers = [];

        $supportuseridentifierchangeconfig = get_config('local_o365', 'support_user_identifier_change');

        $totalusers = count($entraidusers);
        $currentuserindex = 0;

        foreach ($entraidusers as $entraiduser) {
            $currentuserindex++;
            if (unified::is_configured()) {
                $userobjectid = $entraiduser['id'];
            } else {
                $userobjectid = $entraiduser['objectId'];
            }

            if (empty($entraiduser['useridentifierlower'])) {
                $this->mtrace('Microsoft Entra ID user missing identifier (' . $userobjectid . '); skipping...');
                continue;
            }

            $outputmessage = 'Syncing user ' . $entraiduser['useridentifierlower'];
            if ($bindingusernameclaim != 'userPrincipalName') {
                $outputmessage .= ' (UPN: ' . $entraiduser['userPrincipalName'] . ')';
            }

            $this->mtrace($outputmessage);

            // Process guest users.
            $entraiduser['convertedidentifier'] = $entraiduser['useridentifierlower'];
            if (
                $guestsync && $bindingusernameclaim == 'userPrincipalName' &&
                stripos($entraiduser['userPrincipalName'], '#EXT#') !== false
            ) {
                $entraiduser['convertedidentifier'] = strtolower($entraiduser['mail']);
            }

            if (in_array($entraiduser['convertedidentifier'], $processedusers)) {
                $this->mtrace('User already processed; skipping...');
                continue;
            } else {
                $processedusers[] = $entraiduser['convertedidentifier'];
            }

            // Skip users whose connected Moodle account is deleted. Do not update the account or its connection records,
            // and do not create a new account while the stale connection exists.
            if (
                !empty($entraiduser['id']) &&
                ($deletedconnection = ($this->o365objectsbyobjectid[$entraiduser['id']] ?? null)) &&
                isset($this->deletedmoodleuserids[$deletedconnection->moodleid])
            ) {
                $this->mtrace('The connected Moodle account (#' . $deletedconnection->moodleid . ') is deleted; skipping...');
                continue;
            }

            $needsyncprofile = false;
            $connected = false;
            if (
                !isset($existingusers[$entraiduser['useridentifierlower']]) &&
                (!isset($entraiduser['upnsplit0']) || !isset($existingusers[$entraiduser['upnsplit0']])) &&
                !isset($existingusers[$entraiduser['convertedidentifier']])
            ) {
                // Check if the user has been renamed.
                $renamewashandled = false;
                if (
                    isset($entraiduser['id']) && $entraiduser['id'] &&
                    $existingusermatching = ($this->o365objectsbyobjectid[$entraiduser['id']] ?? null)
                ) {
                    // This is a previously connected user who has been renamed in Microsoft.
                    $needsyncprofile = true;

                    $renamedmoodleuser = $this->fullusersbymoodleid[$existingusermatching->moodleid] ?? null;
                    if ($renamedmoodleuser) {
                        $renamewashandled = true;
                        $this->mtrace('The user has been renamed in Microsoft...');

                        if ($supportuseridentifierchangeconfig == 1) {
                            // Check if manually matched users, who shouldn't be renamed.
                            if (isset($this->connectionsbymoodleid[$renamedmoodleuser->id])) {
                                $this->mtrace('The user is manually matched, skipping renaming...');
                            } else {
                                $this->mtrace('Updating Moodle username...');

                                // Update user record.
                                $username = $entraiduser['useridentifier'];
                                if (isset($entraiduser['convertedidentifier']) && $entraiduser['convertedidentifier']) {
                                    $username = $entraiduser['convertedidentifier'];
                                }

                                $username = trim(core_text::strtolower($username));
                                $renamedmoodleuser->username = $username;
                                \core\user::update_user($renamedmoodleuser, false);

                                // Update connection record.
                                $existingusermatching->o365name = $entraiduser['useridentifierlower'];
                                $DB->update_record('local_o365_objects', $existingusermatching);

                                // Update token record.
                                $usertokens = $this->tokensbymoodleid[$renamedmoodleuser->id] ?? [];
                                if (!empty($usertokens)) {
                                    $existingtoken = reset($usertokens);
                                    $existingtoken->useridentifier = $entraiduser['useridentifier'];
                                    $existingtoken->username = $username;
                                    $bindingusernameclaim = auth_oidc_get_binding_username_claim();
                                    if (in_array($bindingusernameclaim, ['upn', 'auto'])) {
                                        $existingtoken->oidcusername = $entraiduser['useridentifier'];
                                    }

                                    $DB->update_record('auth_oidc_token', $existingtoken);
                                }

                                if (in_array($username, [$entraiduser['useridentifierlower'], $entraiduser['upnsplit0']])) {
                                    $exactmatch = true;
                                } else {
                                    $exactmatch = false;
                                }

                                $existinguserrecord = new stdClass();
                                $existinguserrecord->muserid = $renamedmoodleuser->id;
                                $existinguserrecord->objectid = $existingusermatching->id;
                                $existinguserrecord->username = $username;
                                $existinguserrecord->suspended = $renamedmoodleuser->suspended;
                                $existinguserrecord->auth = $renamedmoodleuser->auth;

                                $connected = $this->sync_existing_user(
                                    $usersyncsettings,
                                    $entraiduser,
                                    $existinguserrecord,
                                    $exactmatch
                                );
                                $existinguser = $renamedmoodleuser;
                            }
                        } else {
                            $this->mtrace('The option to update Moodle username is disabled...');
                            // Even though we're not updating the Moodle username, we should update the o365name
                            // and token record so that future syncs and OIDC logins work correctly.
                            $existingusermatching->o365name = $entraiduser['useridentifierlower'];
                            $DB->update_record('local_o365_objects', $existingusermatching);

                            // Update token record to prevent OIDC login failures.
                            $usertokens = $this->tokensbymoodleid[$renamedmoodleuser->id] ?? [];
                            if (!empty($usertokens)) {
                                $existingtoken = reset($usertokens);
                                $existingtoken->useridentifier = $entraiduser['useridentifier'];
                                $bindingusernameclaim = auth_oidc_get_binding_username_claim();
                                if (in_array($bindingusernameclaim, ['upn', 'auto'])) {
                                    $existingtoken->oidcusername = $entraiduser['useridentifier'];
                                }

                                $DB->update_record('auth_oidc_token', $existingtoken);
                            }

                            $this->mtrace('Updated o365name and token to maintain sync and OIDC login mapping.');
                        }
                    }
                }

                if (!$renamewashandled) {
                    // Not handled as a rename of a previously connected user. Hand off to sync_new_user(), which
                    // creates the Moodle account when "Create accounts in Moodle" is enabled and otherwise logs why
                    // the user is skipped. Previously this branch was skipped entirely when account creation was
                    // disabled, leaving the sync output silent for Entra ID users with no linked Moodle account.
                    $this->sync_new_user(
                        $usersyncsettings,
                        $entraiduser,
                        isset($usersyncsettings['guestsync'])
                    );
                }
            } else {
                // Entra ID user details match existing user record.
                $needsyncprofile = true;

                // First check if this is a previously connected user who has been renamed in Microsoft, but the new username
                // matches an existing Moodle account.
                $userrenamefailed = false;
                $userrenamed = false;
                $syncexistinguser = true;
                if (
                    isset($entraiduser['id']) && $entraiduser['id'] &&
                    $existingusermatching = ($this->o365objectsbyobjectid[$entraiduser['id']] ?? null)
                ) {
                    $possibleo365names = [$entraiduser['useridentifierlower'], $entraiduser['convertedidentifier'],
                        $entraiduser['useridentifier']];
                    if (isset($entraiduser['upnsplit0'])) {
                        $possibleo365names[] = $entraiduser['upnsplit0'];
                    }

                    if (!in_array($existingusermatching->o365name, $possibleo365names)) {
                        $syncexistinguser = false;
                        $this->mtrace('The user has been renamed in Microsoft...');
                        if ($supportuseridentifierchangeconfig == 1) {
                            // Check if the user is manually matched, which shouldn't be renamed.
                            if (isset($this->connectionsbymoodleid[$existingusermatching->moodleid])) {
                                $this->mtrace('The user is manually matched, skipping renaming...');
                            } else {
                                // This is a previously connected user who has been renamed in Microsoft.
                                $this->mtrace('Updating Moodle username...');
                                $renamedmoodleuser = $this->fullusersbymoodleid[$existingusermatching->moodleid] ?? null;
                                if ($renamedmoodleuser) {
                                    // Update user record.
                                    $username = $entraiduser['useridentifier'];
                                    if (isset($entraiduser['convertedidentifier']) && $entraiduser['convertedidentifier']) {
                                        $username = $entraiduser['convertedidentifier'];
                                    }

                                    $username = trim(core_text::strtolower($username));
                                    // Check if existing user with same username exists.
                                    $userwithduplicateusername = core_user::get_user_by_username($username);
                                    if ($userwithduplicateusername) {
                                        // User with same username exists, cannot rename.
                                        $this->mtrace('User with same username exists; cannot rename.');
                                        $userrenamefailed = true;
                                        $needsyncprofile = false;
                                    } else {
                                        $userrenamed = true;

                                        $renamedmoodleuser->username = $username;
                                        \core\user::update_user($renamedmoodleuser, false);

                                        // Update connection record.
                                        $existingusermatching->o365name = $entraiduser['useridentifierlower'];
                                        $DB->update_record('local_o365_objects', $existingusermatching);

                                        // Update token record.
                                        $usertokens = $this->tokensbymoodleid[$renamedmoodleuser->id] ?? [];
                                        if (!empty($usertokens)) {
                                            $existingtoken = reset($usertokens);
                                            $existingtoken->useridentifier = $entraiduser['useridentifier'];
                                            $existingtoken->username = $username;
                                            $DB->update_record('auth_oidc_token', $existingtoken);
                                        }
                                    }
                                }
                            }
                        } else {
                            $this->mtrace('The option to update Moodle username is disabled...');
                            // Even though we're not updating the Moodle username, we should update the o365name
                            // and token record so that future syncs and OIDC logins work correctly.
                            $existingusermatching->o365name = $entraiduser['useridentifierlower'];
                            $DB->update_record('local_o365_objects', $existingusermatching);

                            // Update token record to prevent OIDC login failures.
                            $renamedmoodleuser = $this->fullusersbymoodleid[$existingusermatching->moodleid] ?? null;
                            if ($renamedmoodleuser) {
                                $usertokens = $this->tokensbymoodleid[$renamedmoodleuser->id] ?? [];
                                if (!empty($usertokens)) {
                                    $existingtoken = reset($usertokens);
                                    $existingtoken->useridentifier = $entraiduser['useridentifier'];
                                    $bindingusernameclaim = auth_oidc_get_binding_username_claim();
                                    if (in_array($bindingusernameclaim, ['upn', 'auto'])) {
                                        $existingtoken->oidcusername = $entraiduser['useridentifier'];
                                    }

                                    $DB->update_record('auth_oidc_token', $existingtoken);
                                }
                            }

                            $this->mtrace('Updated o365name and token to maintain sync and OIDC login mapping.');
                        }
                    }
                }

                if (!$userrenamefailed || $userrenamed) {
                    $existinguser = null;
                    if (isset($existingusers[$entraiduser['useridentifierlower']])) {
                        $existinguser = $existingusers[$entraiduser['useridentifierlower']];
                        $exactmatch = true;
                    } else if (isset($entraiduser['upnsplit0']) && ($existingusers[$entraiduser['upnsplit0']])) {
                        $existinguser = $existingusers[$entraiduser['upnsplit0']];
                        $exactmatch = strlen($entraiduser['upnsplit0']) >= $switchauthminupnsplit0;
                    } else if (isset($existingusers[$entraiduser['convertedidentifier']])) {
                        $existinguser = $existingusers[$entraiduser['convertedidentifier']];
                        $exactmatch = true;
                    }

                    // Process guest users.
                    if (stripos($entraiduser['userPrincipalName'], '_ext_') !== false) {
                        $this->mtrace('The user is a guest user.');
                        if (!isset($usersyncsettings['guestsync'])) {
                            $this->mtrace('The option to sync guest users is turned off.');
                            $this->mtrace('User is already synced, but not updated.');

                            continue;
                        }
                    }

                    $connected = false;
                    if ($syncexistinguser) {
                        $connected = $this->sync_existing_user(
                            $usersyncsettings,
                            $entraiduser,
                            $existinguser,
                            $exactmatch
                        );
                    }

                    if ($connected) {
                        if ($existinguser->auth === 'oidc' || empty($existinguser->tokid)) {
                            // Create userobject if it does not exist.
                            if (empty($existinguser->objectid)) {
                                $this->mtrace('Adding o365 object record for user.');
                                $now = time();
                                $userobjectdata = (object) [
                                    'type' => 'user',
                                    'subtype' => '',
                                    'objectid' => $userobjectid,
                                    'o365name' => $entraiduser['useridentifier'],
                                    'moodleid' => $existinguser->muserid,
                                    'tenant' => '',
                                    'timecreated' => $now,
                                    'timemodified' => $now,
                                ];
                                $userobjectdata->id = $DB->insert_record('local_o365_objects', $userobjectdata);
                            }

                            // User already connected.
                            $this->mtrace('Linked to Moodle account #' . $existinguser->muserid . '.');
                        } else {
                            // The user is matched to Microsoft Entra ID but authenticates with a non-OIDC method, so
                            // there is no further account linking or profile syncing to do for them here.
                            $this->mtrace(
                                'No further action taken for this user (not using OIDC authentication, ' .
                                'and no other applicable sync options enabled).'
                            );
                        }
                    }
                }
            }

            if ($needsyncprofile) {
                // Update existing user on moodle from AD.
                if ($existinguser->auth === 'oidc' && $connected) {
                    if (isset($usersyncsettings['update'])) {
                        $fullexistinguser = get_complete_user_data('username', $existinguser->username);
                        if ($fullexistinguser) {
                            $existingusercopy = core_user::get_user_by_username($existinguser->username);
                            if ($existingusercopy) {
                                $fullexistinguser->description = $existingusercopy->description;
                                $fullexistinguser->descriptionformat = $existingusercopy->descriptionformat;
                            }
                            $this->update_user_from_entra_id_data($entraiduser, $fullexistinguser);
                            $this->mtrace('Field mapping applied.');
                        } else {
                            $this->mtrace('Update failed for user with username "' . $existinguser->username . '".');
                        }
                    }
                }
            }

            // Add blank line between users, but not after the last user in the batch.
            if ($currentuserindex < $totalusers) {
                $this->mtrace('');
            }
        }

        return true;
    }

    /**
     * Sync a Microsoft Entra ID user that hasn't been synced before - create a new Moodle account.
     *
     * @param array $syncoptions
     * @param array $entraiduserdata
     * @param bool $syncguestusers
     */
    protected function sync_new_user(
        array $syncoptions,
        array $entraiduserdata,
        bool $syncguestusers = false
    ): void {
        global $DB;

        $this->mtrace('User doesn\'t exist in Moodle');

        $newmuser = null;

        $userobjectid = (unified::is_configured())
            ? $entraiduserdata['id']
            : $entraiduserdata['objectId'];

        // Create moodle account, if enabled.
        if (!isset($syncoptions['create'])) {
            $this->mtrace('Not creating a Moodle user because that sync option is disabled.');
            return;
        }

        // Process guest users.
        if (stripos($entraiduserdata['userPrincipalName'], '_ext_') !== false) {
            $this->mtrace('The user is a guest user.');
            if (!$syncguestusers) {
                $this->mtrace('The option to sync guest users is turned off.');
                $this->mtrace('User is not created.');
                return;
            }
        }

        try {
            $newmuser = $this->create_user_from_entra_id_data($entraiduserdata, $syncoptions);
            if (!empty($newmuser)) {
                $this->mtrace('Created user #' . $newmuser->id);
            }
        } catch (moodle_exception $e) {
            if (isset($syncoptions['emailsync'])) {
                if ($DB->record_exists('user', ['username' => $entraiduserdata['useridentifier']])) {
                    $this->mtrace('Could not create user "' . $entraiduserdata['useridentifier'] .
                        '" Reason: user with same username, but different email already exists.');
                } else {
                    $this->mtrace('Could not create user with email "' . $entraiduserdata['useridentifier'] . '" Reason: ' .
                        $e->getMessage());
                }
            } else {
                $this->mtrace('Could not create user "' . $entraiduserdata['useridentifier'] . '" Reason: ' . $e->getMessage());
            }
        }

        // User app assignment.
        if (!empty($syncoptions['appassign'])) {
            try {
                if (!empty($newmuser) && !empty($userobjectid)) {
                    $this->assign_user($newmuser->id, $userobjectid);
                }
            } catch (moodle_exception $e) {
                $this->mtrace('Could not assign user "' . $entraiduserdata['useridentifier'] . '" Reason: ' . $e->getMessage());
            }
        }
    }

    /**
     * Sync a Moodle user who has been previously connected to a Microsoft Entra ID account.
     *
     * @param array $syncoptions
     * @param array $entraiduserdata
     * @param object $existinguser
     * @param bool $exactmatch
     *
     * @return bool
     */
    protected function sync_existing_user(
        array $syncoptions,
        array $entraiduserdata,
        $existinguser,
        $exactmatch
    ): bool {
        global $DB;

        $userobjectid = (unified::is_configured()) ? $entraiduserdata['id'] : $entraiduserdata['objectId'];

        // Check for user GUID changes.
        // Use pre-fetched tokens to avoid N+1 query problem.
        $oidctokenrecords = $this->tokensbymoodleid[$existinguser->muserid] ?? [];
        foreach ($oidctokenrecords as $oidctokenrecord) {
            // Check if token matches the expected useridentifier and has correct GUID.
            if (
                $oidctokenrecord->useridentifier == $existinguser->username &&
                $oidctokenrecord->oidcuniqid != $userobjectid
            ) {
                $DB->delete_records('auth_oidc_token', ['id' => $oidctokenrecord->id]);
                $this->mtrace('Deleted auth_oidc token due to conflicts.');
            }
        }

        // The stored Entra ID is usually already available from the existing user query. Fall back to the
        // pre-fetched object cache (no extra DB query) if this record was built without it, to detect a
        // changed GUID (e.g. the Entra ID account was deleted and recreated).
        if (!empty($existinguser->objectid)) {
            if (isset($existinguser->o365objectid)) {
                $storedobjectid = $existinguser->o365objectid;
            } else {
                $cachedobject = $this->o365objectsbymoodleid[$existinguser->muserid] ?? null;
                $storedobjectid = $cachedobject->objectid ?? null;
            }

            if ($storedobjectid != $userobjectid) {
                $updated = $DB->set_field('local_o365_objects', 'objectid', $userobjectid, ['id' => $existinguser->objectid]);
                if ($updated) {
                    $this->mtrace('Updated user object ID in local_o365_objects record.');
                }
            }
        }

        // Assign user to app if not already assigned.
        if (isset($syncoptions['appassign'])) {
            if (empty($existinguser->assigned)) {
                try {
                    if (!empty($existinguser->muserid) && !empty($userobjectid)) {
                        $this->assign_user($existinguser->muserid, $userobjectid);
                    }
                } catch (moodle_exception $e) {
                    $this->mtrace('Could not assign user "' . $entraiduserdata['useridentifier'] . '" Reason: ' . $e->getMessage());
                }
            }
        }

        // Match user if needed.
        if (isset($syncoptions['match']) || isset($syncoptions['matchswitchauth'])) {
            if ($existinguser->auth !== 'oidc') {
                $this->mtrace('Found a user in Microsoft Entra ID that seems to match a user in Moodle');
                $this->mtrace(sprintf(
                    'moodle username: %s, Entra ID user identifier: %s',
                    $existinguser->username,
                    $entraiduserdata['useridentifierlower']
                ));
                return $this->sync_users_matchuser($syncoptions, $entraiduserdata, $existinguser, $exactmatch);
            } else {
                $this->mtrace('The user is already using OIDC for authentication.');
                return true;
            }
        }

        return true;
    }

    /**
     * Initialize sync cache by pre-fetching all database data once.
     * This eliminates redundant queries when processing batches.
     *
     * @param string $bindingusernameclaim Binding username claim
     * @return stdClass Cache object with pre-fetched data
     */
    public function init_sync_cache(string $bindingusernameclaim): stdClass {
        global $DB, $CFG;

        $cache = new stdClass();
        $cache->usersyncsettings = $this->get_sync_options();
        $cache->bindingusernameclaim = $bindingusernameclaim;

        // Cache one-time queries that don't change per batch.
        $cache->duplicateemailaddresses = null;  // Lazy-loaded on first use.

        return $cache;
    }

    /**
     * Sync users using pre-initialized cache (eliminates redundant queries).
     *
     * @param array $entraidusers Batch of Entra ID users
     * @param stdClass $cache Pre-initialized cache
     * @param string $bindingusernameclaim Binding claim
     * @return bool Success
     */
    public function sync_users_with_cache(
        array $entraidusers,
        stdClass $cache,
        string $bindingusernameclaim = 'userPrincipalName'
    ): bool {
        // Store cache in instance variable so sync_users can access it.
        $this->synccache = $cache;

        // Call the original sync_users method.
        $result = $this->sync_users($entraidusers, $bindingusernameclaim);

        // Clear cache reference.
        $this->synccache = null;

        return $result;
    }

    /**
     * Match a Microsoft Entra ID user with a Moodle user.
     *
     * @param array $syncoptions
     * @param array $entraiduserdata
     * @param object $existinguser
     * @param bool $exactmatch
     * @return bool
     */
    protected function sync_users_matchuser($syncoptions, $entraiduserdata, $existinguser, $exactmatch) {
        global $DB;

        if (!isset($syncoptions['match'])) {
            $this->mtrace('Not matching user because that sync option is disabled.');
            return false;
        }

        if (isset($syncoptions['matchswitchauth']) && $exactmatch) {
            // Switch the user to OIDC authentication method, but only if this setting is enabled and full username matched.
            // Do not switch Moodle user to OIDC if another Moodle user is already using same Microsoft 365 account for logging in.
            $sql = 'SELECT u.username
                      FROM {user} u
                 LEFT JOIN {local_o365_objects} obj ON obj.type = ? AND obj.moodleid = u.id
                 WHERE obj.o365name = ?
                   AND u.username != ?';
            $params = ['user', $entraiduserdata['useridentifierlower'], $existinguser->username];
            $alreadylinkedusername = $DB->get_field_sql($sql, $params);

            if ($alreadylinkedusername !== false) {
                $errmsg = 'This Microsoft Entra ID user has already been linked with Moodle user %s. ' .
                    'Not switching Moodle user %s to OIDC.';
                $this->mtrace(sprintf($errmsg, $alreadylinkedusername, $existinguser->username));
                return true;
            } else {
                if (!empty($existinguser->existingconnectionid)) {
                    // Delete existing connection before linking (in case matching was performed without auth switching previously).
                    $DB->delete_records_select('local_o365_connections', "id = {$existinguser->existingconnectionid}");
                }

                $fullexistinguser = get_complete_user_data('username', $existinguser->username);
                $existinguser->id = $fullexistinguser->id;
                $existinguser->auth = 'oidc';
                \core\user::update_user($existinguser, true);
                // Clear user's password.
                $password = '';
                $existinguser->password = $fullexistinguser->password;
                update_internal_user_password($existinguser, $password);
                $this->mtrace('Switched user to OIDC.');

                // Clear force password change preference.
                unset_user_preference('auth_forcepasswordchange', $existinguser);

                return true;
            }
        } else if (!empty($existinguser->existingconnectionid)) {
            $this->mtrace('User is already matched.');
            return true;
        } else {
            // Match to o365 account, if enabled.
            if (
                $existingconnectionrecord = ($this->connectionsbyentraidupn[$entraiduserdata['useridentifierlower']] ?? null)
            ) {
                if ($existingconnectionrecord->muserid != $existinguser->muserid) {
                    $existingconnectionrecord->muserid = $existinguser->muserid;
                    $DB->update_record('local_o365_connections', $existingconnectionrecord);
                }
            } else {
                $matchrec = [
                    'muserid' => $existinguser->muserid,
                    'entraidupn' => $entraiduserdata['useridentifierlower'],
                    'uselogin' => isset($syncoptions['matchswitchauth']) ? 1 : 0,
                ];
                $DB->insert_record('local_o365_connections', $matchrec);
                if (isset($syncoptions['matchswitchauth']) && !$exactmatch) {
                    $this->mtrace('Matched user, but the username is not an exact match to the Microsoft Entra ID UPN ' .
                        'and does not meet the exact-match requirements for switching to OIDC (see the "Minimum ' .
                        'inexact username length to switch to Microsoft 365" setting); not switching to OIDC.');
                } else {
                    $this->mtrace('Matched user, but did not switch them to OIDC.');
                }
            }

            return true;
        }
    }

    /**
     * Preload user context records into the static context cache in one bulk query.
     *
     * Eliminates the per-user SELECT against {context} that context_user::instance() would
     * otherwise issue inside the user_updated event trigger loop.
     *
     * @param int[] $userids Moodle user IDs whose contexts should be preloaded.
     */
    private function preload_user_contexts(array $userids): void {
        global $DB;
        if (empty($userids)) {
            return;
        }
        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_QM);
        $sql = 'SELECT u.id, ' . \context_helper::get_preload_record_columns_sql('ctx') . '
                  FROM {user} u
                  JOIN {context} ctx ON ctx.contextlevel = ' . CONTEXT_USER . '
                                    AND ctx.instanceid = u.id
                 WHERE u.id ' . $insql;
        foreach ($DB->get_records_sql($sql, $inparams) as $rec) {
            \context_helper::preload_from_record($rec);
        }
    }

    /**
     * Update users' suspended status and trigger events.
     *
     * @param int $suspendedvalue 0 to reenable, 1 to suspend.
     * @param array $userids User IDs to update.
     */
    private function update_users_suspended(int $suspendedvalue, array $userids): void {
        global $DB;

        if (empty($userids)) {
            return;
        }

        $now = time();
        [$useridsql, $useridparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_QM);
        $sql = 'UPDATE {user} SET suspended = ?, timemodified = ? WHERE id ' . $useridsql;
        $params = array_merge([$suspendedvalue, $now], $useridparams);
        $DB->execute($sql, $params);

        if ($suspendedvalue) {
            foreach ($userids as $userid) {
                set_user_preference(self::SUSPENDED_TIME_PREFERENCE, $now, $userid);
            }
        } else {
            foreach ($userids as $userid) {
                unset_user_preference(self::SUSPENDED_TIME_PREFERENCE, $userid);
            }
        }

        $this->preload_user_contexts($userids);
        foreach ($userids as $userid) {
            \core\event\user_updated::create_from_userid($userid)->trigger();
        }
    }

    /**
     * Create a temporary table to hold Entra users with their enabled status.
     *
     * @return string The name of the created temporary table.
     */
    public function create_entra_users_temp_table(): string {
        global $DB;

        $dbman = $DB->get_manager();
        $tempname = 'o365_entra_' . uniqid();

        // Drop if exists (cleanup from previous runs).
        $table = new \xmldb_table($tempname);
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }

        // Create temp table with objectid, accountenabled status, the binding username claim value (used to match
        // Moodle accounts that have no local_o365_objects record - see suspend_unlinked_users_from_temp_table()), the Entra
        // mail address (an additional match when the binding username claim is "auto") and the user sync group membership
        // flag. The id primary key is required: without one, MySQL with sql_generate_invisible_primary_key enabled adds an
        // invisible bigint unsigned column that Moodle cannot read back from a temporary table.
        $table = new \xmldb_table($tempname);
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('objectid', XMLDB_TYPE_CHAR, 255, null, XMLDB_NOTNULL, null, null);
        $table->add_field('accountenabled', XMLDB_TYPE_INTEGER, 1, null, XMLDB_NOTNULL, null, 0);
        $table->add_field('bindingvalue', XMLDB_TYPE_CHAR, 255, null, null, null, null);
        $table->add_field('bindingmail', XMLDB_TYPE_CHAR, 255, null, null, null, null);
        $table->add_field('ingroup', XMLDB_TYPE_INTEGER, 1, null, XMLDB_NOTNULL, null, 1);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('objectid', XMLDB_INDEX_UNIQUE, ['objectid']);
        $table->add_index('bindingvalue', XMLDB_INDEX_NOTUNIQUE, ['bindingvalue']);
        $table->add_index('bindingmail', XMLDB_INDEX_NOTUNIQUE, ['bindingmail']);

        $dbman->create_temp_table($table);

        return $tempname;
    }

    /**
     * Drop a temporary Entra users table.
     *
     * @param string $temptablename The name of the table to drop.
     */
    public function drop_entra_users_temp_table(string $temptablename): void {
        global $DB;

        $dbman = $DB->get_manager();
        $table = new \xmldb_table($temptablename);
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }
    }

    /**
     * Populate the Entra users temporary table by streaming from the Entra API.
     *
     * Streams API results directly into database without accumulating in PHP memory.
     *
     * This method deliberately fetches ALL Entra users regardless of any usersyncgroupfilter
     * setting. The temporary table is consumed by the enabled-status sync task
     * (userenabledstatussync), which must be able to suspend or delete Moodle accounts for
     * users who have been disabled or removed from Entra ID — even if those users were never
     * members of the configured sync group. Scoping this query to the group would create a
     * blind spot where deleted non-member accounts are never suspended.
     *
     * See also: process_users_minimal_batched() and settings_usersyncgroupfilter_details.
     *
     * @param string $temptablename The name of the temporary table to populate.
     */
    public function populate_entra_users_temp_table(string $temptablename): void {
        global $DB;

        $apiclient = $this->construct_user_api();
        $insertcount = 0;
        $bindingcount = 0;

        // Also fetch the field that maps to the Moodle username, so accounts without a local_o365_objects record can be
        // matched to Entra. Null means the configured binding claim is not a queryable Graph field.
        $bindingfield = self::get_binding_graph_field();
        $extraselect = ($bindingfield !== null && $bindingfield !== 'id') ? [$bindingfield] : [];
        $matchmail = $bindingfield !== null && self::is_auto_binding_claim();
        if ($matchmail && !in_array('mail', $extraselect)) {
            $extraselect[] = 'mail';
        }

        // Intentionally unfiltered — see method docblock for rationale.
        $apiclient->process_users_minimal_batched(
            function (array $entrabatch) use ($DB, $temptablename, &$insertcount, &$bindingcount, $bindingfield, $matchmail) {
                $records = [];
                foreach ($entrabatch as $user) {
                    if (!empty($user['id'])) {
                        $record = new \stdClass();
                        $record->objectid = $user['id'];
                        $record->accountenabled = ($user['accountEnabled'] ?? false) ? 1 : 0;
                        $record->bindingvalue = null;
                        if ($bindingfield === 'id') {
                            $record->bindingvalue = core_text::strtolower($user['id']);
                        } else if ($bindingfield !== null && !empty($user[$bindingfield])) {
                            $record->bindingvalue = core_text::strtolower($user[$bindingfield]);
                        }
                        if ($record->bindingvalue !== null) {
                            $bindingcount++;
                        }
                        $record->bindingmail = ($matchmail && !empty($user['mail'])) ? core_text::strtolower($user['mail']) : null;
                        $records[] = $record;
                    }
                }

                if (!empty($records)) {
                    $DB->insert_records($temptablename, $records);
                    $insertcount += count($records);
                }
            },
            $extraselect
        );

        $this->mtrace('Inserted ' . $insertcount . ' Entra users into temp table (' . $bindingcount .
            ' with a usable binding value).');
    }

    /**
     * Get the lowercased domains of all additional tenants configured in local_o365, including legacy ones.
     *
     * @return array Domain names as keys.
     */
    private function get_additional_tenant_domains(): array {
        $domains = [];
        $tenants = json_decode((string) get_config('local_o365', 'multitenants'), true);
        $configureddomains = [];
        if (is_array($tenants)) {
            foreach ($tenants as $tenantdomains) {
                $configureddomains = array_merge($configureddomains, (array) $tenantdomains);
            }
        }

        // Legacy configuration is a flat array of domains.
        $legacydomains = json_decode((string) get_config('local_o365', 'legacymultitenants'), true);
        if (is_array($legacydomains)) {
            $configureddomains = array_merge($configureddomains, $legacydomains);
        }

        foreach ($configureddomains as $domain) {
            if (is_string($domain) && trim($domain) !== '') {
                $domains[core_text::strtolower(trim($domain))] = true;
            }
        }

        return $domains;
    }

    /**
     * Check whether a Moodle user belongs to an additional tenant, based on the domain of their Entra identifier.
     *
     * @param stdClass $user Record having o365name and username.
     * @param array $additionaltenantdomains Result of get_additional_tenant_domains().
     * @return bool
     */
    private function is_additional_tenant_user(stdClass $user, array $additionaltenantdomains): bool {
        if (empty($additionaltenantdomains)) {
            return false;
        }

        $identifier = !empty($user->o365name) ? $user->o365name : $user->username;
        $atpos = strrpos($identifier, '@');
        if ($atpos === false) {
            return false;
        }

        return isset($additionaltenantdomains[core_text::strtolower(substr($identifier, $atpos + 1))]);
    }

    /**
     * Flag which users in the Entra users temporary table are members or owners of the user sync group.
     *
     * Every user in the table is first flagged as not in the group, then group members and owners are flagged as in it.
     * Returns false without leaving the table in a half-marked state when no group filter is configured, the group members
     * cannot be retrieved, or the group has no members, so that callers never suspend users based on an incomplete result.
     *
     * @param string $temptablename The name of the temporary table populated by populate_entra_users_temp_table().
     * @return bool Whether group membership was marked successfully.
     */
    public function mark_group_members_in_temp_table(string $temptablename): bool {
        global $DB;

        $groupids = $this->get_usersync_group_filter_ids();
        if (empty($groupids)) {
            return false;
        }

        $memberids = [];
        try {
            $apiclient = $this->construct_user_api();
            $apiclient->process_group_members_batched($groupids, function (array $batch) use (&$memberids) {
                foreach ($batch as $user) {
                    if (!empty($user['id'])) {
                        $memberids[$user['id']] = true;
                    }
                }
            }, ['id']);
        } catch (moodle_exception $e) {
            $this->mtrace('Error retrieving user sync group members: ' . $e->getMessage());
            return false;
        }

        if (empty($memberids)) {
            return false;
        }

        $DB->execute('UPDATE {' . $temptablename . '} SET ingroup = 0');
        foreach (array_chunk(array_keys($memberids), 500) as $chunk) {
            [$idsql, $idparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_QM);
            $DB->execute('UPDATE {' . $temptablename . '} SET ingroup = 1 WHERE objectid ' . $idsql, $idparams);
        }

        return true;
    }

    /**
     * Process all user status changes in a single pass through Moodle users.
     *
     * Combines reenable and suspend logic into one query to minimize memory overhead
     * from multiple passes through the user table.
     *
     * Suspended users are deleted only after Entra's soft-delete retention has ended and, if the
     * usersync_delete_delay setting is greater than 0, that long after the suspension time stored in the
     * SUSPENDED_TIME_PREFERENCE user preference.
     *
     * @param string $temptablename The name of the temporary table with Entra users.
     * @param bool $doreenable Whether to reenable users who reappear in Entra with an enabled account.
     * @param bool $dosuspend Whether to suspend users who are no longer in Entra.
     * @param bool $dodelete Whether to delete suspended users.
     * @param bool $dodisabledsyncsuspend Whether to suspend users whose Entra account is disabled.
     * @param bool $dodisabledsyncreenable Whether to reenable users whose Entra account is (re-)enabled.
     * @param bool $dosuspendunlinked Whether to also suspend oidc accounts that have no local_o365_objects record,
     *                                matched to Entra by the binding username claim. Suspend only, never delete.
     * @param bool $dogroupsuspend Whether to suspend users who are still in Entra but flagged as not in the user sync group
     *                             (see mark_group_members_in_temp_table()). Such users are also never re-enabled.
     *
     * @return array [$reenabled, $suspended, $deleted] counts.
     */
    public function process_user_status_from_temp_table(
        string $temptablename,
        bool $doreenable,
        bool $dosuspend,
        bool $dodelete,
        bool $dodisabledsyncsuspend,
        bool $dodisabledsyncreenable,
        bool $dosuspendunlinked = false,
        bool $dogroupsuspend = false
    ): array {
        global $CFG, $DB;

        $reenabled = 0;
        $suspended = 0;
        $deleted = 0;
        $userstoreenable = [];
        $userstosuspend = [];
        $deletedelay = (int) get_config('local_o365', 'usersync_delete_delay');

        // Build set of deleted user IDs in retention (fetched in batches to minimize memory overhead).
        // Stored as sparse array: objectid => true for quick isset() checks.
        $deletedentrajsonids = [];
        if ($dodelete) {
            $apiclient = $this->construct_user_api();
            $apiclient->process_deleted_users_batched(function (array $deletedbatch) use (&$deletedentrajsonids) {
                foreach ($deletedbatch as $deleteduser) {
                    if (!empty($deleteduser['id'])) {
                        $deletedentrajsonids[$deleteduser['id']] = true;
                    }
                }
            });
        }

        // Single query: join with temp table to identify reenable candidates, and identify suspend candidates.
        $additionaltenantdomains = $this->get_additional_tenant_domains();

        $sql = 'SELECT u.id, u.username, u.suspended, etmp.accountenabled, etmp.ingroup, obj.objectid, obj.o365name,
                       pref.value AS suspendedtime,
                       CASE WHEN etmp.objectid IS NOT NULL THEN 1 ELSE 0 END AS isinentra
                  FROM {user} u
                  JOIN {local_o365_objects} obj ON obj.type = ? AND obj.moodleid = u.id
                  LEFT JOIN {user_preferences} pref ON pref.userid = u.id AND pref.name = ?
                  LEFT JOIN {' . $temptablename . '} etmp ON etmp.objectid = obj.objectid
                 WHERE u.mnethostid = ?
                   AND u.deleted = ?
                   AND u.auth = ?';
        $params = ['user', self::SUSPENDED_TIME_PREFERENCE, $CFG->mnet_localhost_id, '0', 'oidc'];

        $usersrs = $DB->get_recordset_sql($sql, $params);

        foreach ($usersrs as $user) {
            if (!$user->isinentra && $this->is_additional_tenant_user($user, $additionaltenantdomains)) {
                // The Entra user list only covers the hosting tenant, so users from additional tenants are never in it.
                continue;
            }

            if ($user->isinentra) {
                $notingroup = $dogroupsuspend && !$user->ingroup;
                if ($user->suspended) {
                    // User is in Entra and currently suspended - reenable only if their Entra account is allowed to sign in,
                    // either because they reappeared in Entra ($doreenable) or because their Entra account has been
                    // (re-)enabled ($dodisabledsyncreenable). Accounts blocked from signing in are never reenabled, and
                    // neither are users who are not in the configured user sync group.
                    if ($user->accountenabled && ($doreenable || $dodisabledsyncreenable) && !$notingroup) {
                        $userstoreenable[] = $user->id;
                        $this->mtrace('Re-enabling user ' . $user->username . '...');
                        $reenabled++;

                        if (count($userstoreenable) >= 500) {
                            $this->update_users_suspended(0, $userstoreenable);
                            $userstoreenable = [];
                        }
                    }
                } else if ($notingroup) {
                    // User is in Entra and not suspended, but is not a member or owner of the user sync group (whether or
                    // not they ever were) - suspend.
                    $userstosuspend[] = $user->id;
                    $this->mtrace('Suspended ' . $user->username . ' (not in configured user sync group)');
                    $suspended++;

                    if (count($userstosuspend) >= 500) {
                        $this->update_users_suspended(1, $userstosuspend);
                        $userstosuspend = [];
                    }
                } else if ($dodisabledsyncsuspend && !$user->accountenabled) {
                    // User is in Entra but their account has been disabled, and not already suspended - suspend,
                    // independent of $dosuspend (which only applies to users no longer in Entra at all).
                    $userstosuspend[] = $user->id;
                    $this->mtrace('Suspended ' . $user->username . ' (disabled in Entra ID)');
                    $suspended++;

                    if (count($userstosuspend) >= 500) {
                        $this->update_users_suspended(1, $userstosuspend);
                        $userstosuspend = [];
                    }
                }
            } else if ($dosuspend && !$user->suspended) {
                // User is NOT in Entra (deleted) and not suspended - suspend.
                $userstosuspend[] = $user->id;
                $this->mtrace('Suspended ' . $user->username . ' (deleted in Entra ID)');
                $suspended++;

                if (count($userstosuspend) >= 500) {
                    $this->update_users_suspended(1, $userstosuspend);
                    $userstosuspend = [];
                }
            } else if ($dosuspend && $user->suspended && $dodelete) {
                // User is NOT in Entra and already suspended - delete only when the configured delay since suspension has
                // passed and the user is not in Entra's deleted-items (soft-delete retention expired).
                if ($deletedelay > 0) {
                    $now = time();
                    $suspendedtime = (int) $user->suspendedtime;
                    if (!$suspendedtime) {
                        // Suspended before the delay was tracked - start the clock now.
                        set_user_preference(self::SUSPENDED_TIME_PREFERENCE, $now, $user->id);
                        continue;
                    }
                    if ($suspendedtime + $deletedelay > $now) {
                        continue;
                    }
                }

                if (!isset($deletedentrajsonids[$user->objectid])) {
                    $this->mtrace('Deleted ' . $user->username . ' (permanently deleted from Entra ID)');
                    $fulluser = $DB->get_record('user', ['id' => $user->id]);
                    delete_user($fulluser);
                    $deleted++;
                }
            }
        }

        $usersrs->close();

        // Flush any remaining batches.
        if (!empty($userstoreenable)) {
            $this->update_users_suspended(0, $userstoreenable);
        }
        if (!empty($userstosuspend)) {
            $this->update_users_suspended(1, $userstosuspend);
        }

        // Handle oidc accounts that have no local_o365_objects record (never synced, or the record was removed). These
        // are invisible to the query above because it inner-joins local_o365_objects. Suspend only - never delete.
        if ($dosuspendunlinked && ($dosuspend || $dodisabledsyncsuspend)) {
            $suspended += $this->suspend_unlinked_users_from_temp_table($temptablename, $dosuspend, $dodisabledsyncsuspend);
        }

        return [$reenabled, $suspended, $deleted];
    }

    /**
     * Suspend oidc Moodle accounts that have no local_o365_objects record, by matching the Moodle username against the
     * Entra binding username claim value stored in the temp table.
     *
     * These accounts carry no stored Entra object id, so this method never deletes (the soft-delete retention check in
     * process_user_status_from_temp_table() cannot be performed) and never re-enables. It only suspends:
     *  - accounts whose binding value is not present in Entra at all (treated as deleted), when $dosuspend is on;
     *  - accounts found in Entra but with accountEnabled = false, when $dodisabledsyncsuspend is on.
     *
     * Matching accounts that are already suspended are reported separately (no action taken) so the admin gets a full
     * picture of the unlinked accounts that are gone from / disabled in Entra ID.
     *
     * Guest-style usernames are skipped. If the configured binding claim cannot be mapped to a Graph field, or the temp
     * table holds no binding values at all, this is a no-op (protects against mass suspension from a misconfiguration).
     *
     * @param string $temptablename The name of the temporary table with Entra users.
     * @param bool $dosuspend Whether to suspend accounts not found in Entra.
     * @param bool $dodisabledsyncsuspend Whether to suspend accounts found in Entra but disabled.
     * @return int Number of accounts newly suspended.
     */
    private function suspend_unlinked_users_from_temp_table(
        string $temptablename,
        bool $dosuspend,
        bool $dodisabledsyncsuspend
    ): int {
        global $CFG, $DB;

        if (self::get_binding_graph_field() === null) {
            $this->mtrace('Skipping accounts with no Microsoft link: the binding username claim is not a Graph field.');
            return 0;
        }

        if (!$DB->record_exists_select($temptablename, 'bindingvalue IS NOT NULL')) {
            $this->mtrace('Skipping accounts with no Microsoft link: no binding values were returned from Entra ID.');
            return 0;
        }

        // Group by user: a binding value can (rarely) match more than one Entra account. Treat the user as present in
        // Entra if any row matched, and as enabled if any matching account is enabled (conservative - avoids suspending
        // someone who still has an active account). The temp table must be referenced only once in this query, because
        // MySQL cannot open the same temporary table twice in one statement.
        $sql = 'SELECT u.id, u.username, u.email, u.suspended,
                       MAX(CASE WHEN etmp.bindingvalue IS NOT NULL THEN 1 ELSE 0 END) AS isinentra,
                       MAX(COALESCE(etmp.accountenabled, 0)) AS accountenabled
                  FROM {user} u
             LEFT JOIN {local_o365_objects} obj ON obj.type = ? AND obj.moodleid = u.id
             LEFT JOIN {' . $temptablename . '} etmp ON etmp.bindingvalue = LOWER(u.username)
                 WHERE u.mnethostid = ?
                   AND u.deleted = ?
                   AND u.auth = ?
                   AND obj.id IS NULL
              GROUP BY u.id, u.username, u.email, u.suspended';
        $params = ['user', $CFG->mnet_localhost_id, '0', 'oidc'];

        $rs = $DB->get_recordset_sql($sql, $params);

        $count = 0;
        $tosuspend = [];
        $alreadysuspendedcount = 0;
        $alreadysuspendedsample = [];
        $samplecap = 50;

        // Suspend an account, or report it if it is already suspended.
        $apply = function (
            \stdClass $user,
            string $reason
        ) use (
            &$count,
            &$tosuspend,
            &$alreadysuspendedcount,
            &$alreadysuspendedsample,
            $samplecap
        ): void {
            if ($user->suspended) {
                // Already suspended - report only, do not touch. Keep a capped sample rather than the whole list.
                $alreadysuspendedcount++;
                if (count($alreadysuspendedsample) < $samplecap) {
                    $alreadysuspendedsample[] = $user->username . ' (' . $reason . ')';
                }
                return;
            }

            $tosuspend[] = $user->id;
            $this->mtrace('Suspended ' . $user->username . ' (' . $reason . '; no stored Microsoft link)');
            $count++;

            if (count($tosuspend) >= 500) {
                $this->update_users_suspended(1, $tosuspend);
                $tosuspend = [];
            }
        };

        // With the "auto" binding claim the username is not guaranteed to be the user principal name: it can be the preferred
        // username or email address, the object ID or the opaque subject. An account that did not match by user principal
        // name is only treated as missing from Entra when its username can be resolved (an email-like name or an object ID)
        // and neither the username nor the email address equals an Entra mail address, and the username is not an Entra
        // object ID. Accounts with an unresolvable username, such as a subject, are skipped. This can only prevent a
        // suspension, never cause one. The candidates are checked in chunks, each with one lookup of an indexed column.
        $checkmail = self::is_auto_binding_claim();
        $unresolvable = 0;
        $pending = [];
        $flushpending = function () use (&$pending, $apply, $temptablename): void {
            global $DB;

            if (empty($pending)) {
                return;
            }

            $addresses = [];
            $objectids = [];
            foreach ($pending as $candidate) {
                $username = core_text::strtolower($candidate->username);
                $addresses[$username] = true;
                if (self::is_guid($username)) {
                    $objectids[$username] = true;
                }
                if (!empty($candidate->email)) {
                    $addresses[core_text::strtolower($candidate->email)] = true;
                }
            }
            [$insql, $inparams] = $DB->get_in_or_equal(array_keys($addresses), SQL_PARAMS_QM);
            $found = array_flip($DB->get_fieldset_sql(
                'SELECT DISTINCT bindingmail FROM {' . $temptablename . '} WHERE bindingmail ' . $insql,
                $inparams
            ));

            // Usernames that are object IDs are looked up by the unique object ID column.
            $foundobjectids = [];
            if (!empty($objectids)) {
                [$insql, $inparams] = $DB->get_in_or_equal(array_keys($objectids), SQL_PARAMS_QM);
                $foundobjectids = array_flip(array_map(
                    [core_text::class, 'strtolower'],
                    $DB->get_fieldset_sql('SELECT objectid FROM {' . $temptablename . '} WHERE objectid ' . $insql, $inparams)
                ));
            }

            foreach ($pending as $candidate) {
                $username = core_text::strtolower($candidate->username);
                if (
                    isset($found[$username]) ||
                    isset($foundobjectids[$username]) ||
                    (!empty($candidate->email) && isset($found[core_text::strtolower($candidate->email)]))
                ) {
                    continue;
                }
                $apply($candidate, 'not found in Entra ID');
            }
            $pending = [];
        };

        $additionaltenantdomains = $this->get_additional_tenant_domains();
        foreach ($rs as $user) {
            // Skip guest-style accounts - their username rarely maps cleanly to a binding value.
            if (stripos($user->username, '_ext_') !== false || stripos($user->username, '#ext#') !== false) {
                continue;
            }

            // The Entra user list only covers the hosting tenant, so an account from an additional tenant that is not in it
            // is not known to be missing. The domain of the username is checked, and also the domain of the email address,
            // because a username can be an object ID or another value without a domain.
            if (
                !$user->isinentra &&
                (
                    $this->is_additional_tenant_user($user, $additionaltenantdomains) ||
                    (!empty($user->email) && $this->is_additional_tenant_user(
                        (object) ['username' => $user->email],
                        $additionaltenantdomains
                    ))
                )
            ) {
                continue;
            }

            if (!$user->isinentra && $dosuspend) {
                if ($checkmail) {
                    if (!self::is_guid($user->username) && strpos($user->username, '@') === false) {
                        // Neither an object ID nor an email-like name, for example an opaque subject, so it cannot be
                        // resolved to an Entra account safely.
                        $unresolvable++;
                        continue;
                    }
                    $pending[] = $user;
                    if (count($pending) >= 500) {
                        $flushpending();
                    }
                } else {
                    $apply($user, 'not found in Entra ID');
                }
            } else if ($user->isinentra && !$user->accountenabled && $dodisabledsyncsuspend) {
                $apply($user, 'disabled in Entra ID');
            }
        }
        $flushpending();
        $rs->close();

        if ($unresolvable > 0) {
            $this->mtrace('Skipped ' . $unresolvable . ' account(s) with no stored Microsoft link whose username is not an ' .
                'email-like name or an object ID, so it cannot be matched to a Microsoft Entra ID account.');
        }

        if (!empty($tosuspend)) {
            $this->update_users_suspended(1, $tosuspend);
        }

        if ($alreadysuspendedcount > 0) {
            $this->mtrace($alreadysuspendedcount . ' account(s) with no stored Microsoft link are missing from or ' .
                'disabled in Entra ID but are already suspended (no action taken):');
            foreach ($alreadysuspendedsample as $line) {
                $this->mtrace('  ' . $line);
            }
            if ($alreadysuspendedcount > count($alreadysuspendedsample)) {
                $this->mtrace('  ... and ' . ($alreadysuspendedcount - count($alreadysuspendedsample)) . ' more.');
            }
        }

        return $count;
    }

    /**
     * Get the configured Microsoft 365 group filter for user sync.
     *
     * @return string|null The group object IDs as a comma separated list if configured, null otherwise
     */
    public function get_usersync_group_filter(): ?string {
        $groupids = $this->get_usersync_group_filter_ids();

        return !empty($groupids) ? implode(',', $groupids) : null;
    }

    /**
     * Split a stored or submitted group filter value into a list of unique, lowercase group IDs.
     *
     * Group IDs may be separated by commas, semicolons, spaces or line breaks. The values are not validated.
     * This lives here rather than in the admin setting class, because scheduled tasks do not load the admin library.
     *
     * @param string $value The raw setting value.
     * @return array The list of group IDs, without empty entries and duplicates.
     */
    public static function split_group_ids(string $value): array {
        $ids = preg_split('/[\s,;]+/', strtolower($value), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique($ids));
    }

    /**
     * Get the Microsoft 365 group object IDs configured as the user sync group filter.
     *
     * @return array The list of group object IDs, empty if no group filter is configured
     */
    public function get_usersync_group_filter_ids(): array {
        $value = get_config('local_o365', 'usersyncgroupfilter');

        return !empty($value) ? self::split_group_ids((string) $value) : [];
    }
}
