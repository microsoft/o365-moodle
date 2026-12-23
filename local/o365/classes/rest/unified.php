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
 * Manage all calls to the Microsoft Graph API.
 *
 * @package local_o365
 * @author James McQuillan <james.mcquillan@remote-learner.net>
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2014 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace local_o365\rest;

use core_date;
use core_text;
use DateTime;
use dml_exception;
use local_o365\httpclientinterface;
use local_o365\oauth2\apptoken;
use local_o365\oauth2\clientdata;
use local_o365\obj\o365user;
use local_o365\utils;
use moodle_exception;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/local/o365/lib.php');

/**
 * Client for unified Microsoft 365 API.
 */
class unified extends o365api {
    /**
     * Maximum number of records per page for Microsoft Graph API batch requests.
     * This is the Graph API maximum limit.
     *
     * @var int
     */
    const GRAPH_API_BATCH_SIZE = 999;

    /**
     * Number of groups to fetch member and owner data for in a single Microsoft Graph $batch call.
     * Graph allows 20 requests per batch and each group costs 2 (transitive members + owners).
     *
     * @var int
     */
    const GROUPS_PER_BATCH_REQUEST = 10;

    /**
     * @var string The general API area of the class.
     */
    public $apiarea = 'graph';

    /**
     * Custom claim fields requested in the most recent batched user query but never returned for
     * any user. Read and cleared via get_and_clear_dropped_custom_claim_fields().
     *
     * @var array
     */
    protected array $lastdroppedcustomclaimfields = [];

    /**
     * The Microsoft OAuth2 token resource
     */
    public const RESOURCE_URL = 'https://graph.microsoft.com';

    /**
     * The Chinese API OAuth2 token resource
     */
    public const RESOURCE_URL_CHINESE = 'https://microsoftgraph.chinacloudapi.cn';

    /**
     * Determine if the API client is configured.
     *
     * @return bool Whether the API client is configured.
     */
    public static function is_configured(): bool {
        // Since legacy APIs are removed, unified is always configured.
        return true;
    }

    /**
     * Get the API client's oauth2 resource.
     *
     * @return string The resource for oauth2 tokens.
     * @throws dml_exception
     */
    public static function get_tokenresource(): string {
        if (static::use_chinese_api() === true) {
            return self::RESOURCE_URL_CHINESE;
        }

        $oidcresource = get_config('auth_oidc', 'oidcresource');
        if (!empty($oidcresource)) {
            return $oidcresource;
        }

        return self::RESOURCE_URL;
    }

    /**
     * Get the base URI that API calls should be sent to.
     *
     * @return string The URI to send API calls to.
     * @throws dml_exception
     */
    public function get_apiuri(): string {
        return self::get_tokenresource();
    }

    /**
     * Generate an api area.
     *
     * @param string $apimethod The API method being called.
     * @return string a simplified api area string.
     */
    protected function generate_apiarea(string $apimethod): string {
        $apimethod = explode('/', $apimethod);
        foreach ($apimethod as $apicomponent) {
            $validareas = ['applications', 'groups', 'calendars', 'events', 'trendingaround', 'users'];
            $apicomponent = strtolower($apicomponent);
            $apicomponent = explode('?', $apicomponent);
            $apicomponent = reset($apicomponent);
            if (in_array($apicomponent, $validareas)) {
                return $apicomponent;
            }
        }

        return 'graph';
    }

    /**
     * Make an API call.
     *
     * @param string $httpmethod The HTTP method to use. get/post/patch/merge/delete.
     * @param string $apimethod The API endpoint/method to call.
     * @param string $params Additional parameters to include.
     * @param array $options Additional options for the request.
     * @return string|array The result of the API call.
     */
    public function betaapicall(string $httpmethod, string $apimethod, string $params = '', array $options = []) {
        if ($apimethod[0] !== '/') {
            $apimethod = '/' . $apimethod;
        }

        $apimethod = '/beta' . $apimethod;
        if (empty($options['apiarea'])) {
            $options['apiarea'] = $this->generate_apiarea($apimethod);
        }

        return parent::apicall($httpmethod, $apimethod, $params, $options);
    }

    /**
     * Make an API call.
     *
     * @param string $httpmethod The HTTP method to use. get/post/patch/merge/delete.
     * @param string $apimethod The API endpoint/method to call.
     * @param string $params Additional parameters to include.
     * @param array $options Additional options for the request.
     * @return string|array The result of the API call.
     */
    public function apicall($httpmethod, $apimethod, $params = '', $options = []) {
        if ($apimethod[0] !== '/') {
            $apimethod = '/' . $apimethod;
        }

        if (empty($options['apiarea'])) {
            $options['apiarea'] = $this->generate_apiarea($apimethod);
        }

        $apimethod = '/v1.0' . $apimethod;
        return parent::apicall($httpmethod, $apimethod, $params, $options);
    }

    /**
     * Make paginated API call.
     *
     * @param string $httpmethod The HTTP method to use. get/post/patch/merge/delete.
     * @param string $apimethod The API endpoint/method to call.
     * @param array $odataqueries The OData queries to use.
     * @param array $expectedstructure The expected structure of the response.
     * @param bool $betaapi Whether to use the beta API.
     * @param string $params Additional parameters to include.
     * @param array $options Additional options for the request.
     * @param string $skipparam The name of the skip parameter to use.
     * @param string $deltalink The parameter name of an additional parameter to return.
     * @param string $deltatokenparam The name of the additional parameter to return.
     * @return array The result of the API call.
     * @throws moodle_exception
     */
    public function paginatedapicall(
        $httpmethod,
        $apimethod,
        $odataqueries = [],
        $expectedstructure = ['value' => null],
        $betaapi = false,
        $params = '',
        $options = [],
        $skipparam = '$skiptoken',
        $deltalink = '',
        $deltatokenparam = ''
    ) {
        $content = [];

        $originalapimethod = $apimethod;

        $deltatokenvalue = null;

        $continue = true;
        $skiptoken = null;

        while ($continue) {
            if (!empty($skiptoken)) {
                $odataqueries[$skipparam] = $skiptoken;
                // Cannot send a delta token and a skip token at the same time.
                if (isset($odataqueries['$deltatoken'])) {
                    unset($odataqueries['$deltatoken']);
                }
            }

            $odataquerystring = '';
            if ($odataqueries) {
                foreach ($odataqueries as $odataqueryname => $odataqueryvalue) {
                    $odataquerystring .= $odataqueryname . '=' . $odataqueryvalue . '&';
                }
            }

            if ($odataquerystring) {
                $apimethod = $originalapimethod . '?' . rtrim($odataquerystring, '&');
            }

            if ($betaapi) {
                $response = self::betaapicall($httpmethod, $apimethod, $params, $options);
            } else {
                $response = self::apicall($httpmethod, $apimethod, $params, $options);
            }

            $result = $this->process_apicall_response($response, $expectedstructure);

            if (!empty($result) && is_array($result)) {
                if (!empty($result['value']) && is_array($result['value'])) {
                    $content = array_merge($content, $result['value']);
                }

                $skiptoken = null;
                if (isset($result['odata.nextLink'])) {
                    $skiptoken = $this->extract_param_from_link($result['odata.nextLink'], $skipparam);
                } else if (isset($result['@odata.nextLink'])) {
                    $skiptoken = $this->extract_param_from_link($result['@odata.nextLink'], $skipparam);
                }

                if ($deltalink && $deltatokenparam && isset($result[$deltalink])) {
                    $deltatokenvalue = $this->extract_param_from_link($result[$deltalink], $deltatokenparam);
                }
            }

            $continue = (!empty($skiptoken));
        }

        if ($deltatokenvalue) {
            return [$content, $deltatokenvalue];
        }

        return $content;
    }

    /**
     * Test a tenant value by requesting an application token from the tenant.
     *
     * The token is only used to confirm that the tenant exists and accepts the configured application credentials. It is not
     * stored, and the tenant setting is not changed.
     *
     * @param string $tenant A tenant string (domain name or ID) to test.
     * @param httpclientinterface $httpclient An HTTP client.
     * @return bool True if an application token was issued by the tenant, false if not.
     */
    public static function test_tenant(string $tenant, httpclientinterface $httpclient): bool {
        apptoken::reset_last_error();
        $tenant = trim($tenant);
        if ($tenant === '') {
            return false;
        }

        try {
            $clientdata = clientdata::instance_from_oidc($tenant);
            if (empty($clientdata->get_apptokenendpoint())) {
                return false;
            }

            $token = apptoken::get_app_token(static::get_tokenresource(), $clientdata, $httpclient);
        } catch (moodle_exception $e) {
            utils::debug($e->getMessage(), __METHOD__, $e);
            return false;
        }

        return !empty($token) && !empty($token['access_token']);
    }

    /**
     * Get the name of the default domain in the tenant associated with the current account.
     *
     * @return string
     * @throws moodle_exception
     */
    public function get_default_domain_name_in_tenant(): string {
        $response = $this->apicall('get', '/domains');
        $response = $this->process_apicall_response($response, ['value' => null]);
        foreach ($response['value'] as $domain) {
            if (!empty($domain['isDefault']) && isset($domain['id'])) {
                return $domain['id'];
            }
        }

        throw new moodle_exception('erroracpapcantgettenant', 'local_o365');
    }

    /**
     * Get the names of the all domains in the tenant associated with the current account, with the default domain being the first.
     *
     * @return array
     * @throws moodle_exception
     */
    public function get_all_domain_names_in_tenant() {
        $response = $this->apicall('get', '/domains');
        $response = $this->process_apicall_response($response, ['value' => null]);
        $defaultdomainname = '';
        $domainnames = [];

        foreach ($response['value'] as $domain) {
            if (isset($domain['id'])) {
                if (!empty($domain['isVerified'])) {
                    if (!empty($domain['isDefault'])) {
                        $defaultdomainname = $domain['id'];
                    } else {
                        $domainnames[] = $domain['id'];
                    }
                }
            }
        }

        array_unshift($domainnames, $defaultdomainname);

        return $domainnames;
    }

    /**
     * Get the OneDrive URL associated with the current account.
     *
     * @return string The OneDrive URL string.
     * @throws moodle_exception
     */
    public function get_odburl(): string {
        $tenant = $this->get_default_domain_name_in_tenant();
        $suffix = '.onmicrosoft.com';
        $sufflen = strlen($suffix);
        if (substr($tenant, -$sufflen) === $suffix) {
            $prefix = substr($tenant, 0, -$sufflen);
            return $prefix . '-my.sharepoint.com';
        }

        throw new moodle_exception('erroracpcantgettenant', 'local_o365');
    }

    /**
     * Validate that a given url is a valid OneDrive for Business SharePoint URL.
     *
     * @param string $tokenresource Uncleaned, unvalidated URL to check.
     * @param clientdata $clientdata oAuth2 Credentials
     * @return bool Whether the received resource is valid or not.
     */
    public function validate_resource(string $tokenresource, clientdata $clientdata): bool {
        $cleanresource = clean_param($tokenresource, PARAM_URL);
        if ($cleanresource !== $tokenresource) {
            return false;
        }

        $fullcleanresource = 'https://' . $cleanresource;
        $token = utils::get_application_token($fullcleanresource, $clientdata, $this->httpclient);
        return !empty($token);
    }

    /**
     * Assign a user to an Azure app.
     *
     * @param int $muserid
     * @param string $userobjectid
     * @param string $appobjectid
     * @return string|null Null when the user is assigned. When the assignment failed, a JSON string of the form
     *                     {"error":{"code":"...","message":"..."}}, which is built even when Graph returned no body.
     * @throws moodle_exception When the request cannot be made, for example when an expired token cannot be refreshed.
     */
    public function assign_user(int $muserid, string $userobjectid, string $appobjectid): ?string {
        global $DB;
        $record = $DB->get_record('local_o365_appassign', ['muserid' => $muserid]);
        if (empty($record) || $record->assigned == 0) {
            $roleid = '00000000-0000-0000-0000-000000000000';
            $endpoint = '/users/' . $userobjectid . '/appRoleAssignments/';
            $params = ['appRoleId' => $roleid, 'resourceId' => $appobjectid, 'principalId' => $userobjectid];
            $response = $this->apicall('post', $endpoint, json_encode($params));

            // Only remember the assignment when Graph created it, or reports that it already exists.
            [$decoded, $grapherror, $message] = $this->parse_graph_error($response);

            $alreadyassigned = $this->check_expected_http_code(['400'])
                && stripos($message, 'permission being assigned already exists') !== false;
            if (!$this->check_expected_http_code(['201']) && !$alreadyassigned) {
                // Keep the structured Graph error, which can hold a request ID, in the debug log.
                if (!empty($grapherror)) {
                    \local_o365\utils::debug('Error response received.', __METHOD__, $grapherror);
                }

                // Describe the failure with the Graph error when there is one, and otherwise with what is known.
                $httpinfo = (array) $this->httpclient->info;
                $status = (int) ($httpinfo['http_code'] ?? 0);
                $code = (isset($grapherror['code']) && is_string($grapherror['code']) && trim($grapherror['code']) !== '')
                    ? $grapherror['code']
                    : ($status ? 'HTTP ' . $status : 'NoHttpResponse');
                if ($message === '' && $decoded !== null) {
                    // Take a nonblank string from the error, or from the top level of the body.
                    foreach ([$decoded['error'] ?? null, $decoded['message'] ?? null] as $candidate) {
                        if (is_string($candidate) && trim($candidate) !== '') {
                            $message = trim($candidate);
                            break;
                        }
                    }
                }
                if ($message === '') {
                    $message = $status ? 'No error details were returned.' : 'No HTTP response was received.';
                }

                return json_encode(['error' => ['code' => $code, 'message' => $message]]);
            }

            if (empty($record)) {
                $record = new stdClass();
                $record->muserid = $muserid;
                $record->assigned = 1;
                $DB->insert_record('local_o365_appassign', $record);
            } else {
                $record->assigned = 1;
                $DB->update_record('local_o365_appassign', $record);
            }
        }

        return null;
    }

    /**
     * Get a list of groups.
     *
     * @return array List of groups.
     * @throws moodle_exception
     */
    public function get_groups(): array {
        $endpoint = '/groups';

        return $this->paginatedapicall('get', $endpoint);
    }

    /**
     * Create a Microsoft 365 group using the details provided.
     *
     * @param string $name
     * @param string|null $mailnickname
     * @param array|null $extra
     * @return array|null
     * @throws moodle_exception
     */
    public function create_group(string $name, ?string $mailnickname = null, ?array $extra = null): ?array {
        if (empty($mailnickname)) {
            $mailnickname = $name;
        }

        if (!empty($mailnickname)) {
            $mailnickname = core_text::strtolower($mailnickname);
            $mailnickname = preg_replace('/[^a-z0-9_]+/iu', '', $mailnickname);
            $mailnickname = trim($mailnickname);
        }

        if (empty($mailnickname)) {
            // Cannot generate a good mailnickname because there's nothing but non-alphanum chars to work with. So generate one.
            $mailnickname = 'group' . uniqid();
        }

        $groupdata = [
            'groupTypes' => ['Unified'],
            'displayName' => $name,
            'mailEnabled' => false,
            'securityEnabled' => false,
            'mailNickname' => $mailnickname,
            'visibility' => 'Private',
            'resourceBehaviorOptions' => ['HideGroupInOutlook', 'WelcomeEmailDisabled'],
        ];

        if (!empty($extra)) {
            // Set extra parameters.
            foreach ($extra as $extraname => $value) {
                $groupdata[$extraname] = $value;
            }
        }

        // Description cannot be set and empty.
        if (empty($groupdata['description'])) {
            unset($groupdata['description']);
        }

        $jsondata = json_encode($groupdata);

        $response = $this->apicall('post', '/groups', $jsondata);
        $expectedparams = ['id' => null];
        try {
            $response = $this->process_apicall_response($response, $expectedparams);
        } catch (moodle_exception $e) {
            $expectedexception = 'Another object with the same value for property mailNickname already exists.';
            if ($e->a == $expectedexception) {
                $mailnickname .= '_ ' . sprintf('%04d', random_int(0, 9999));
                return $this->create_group($name, $mailnickname, $extra);
            } else {
                utils::debug($e->getMessage(), __METHOD__, $e);
                throw $e;
            }
        }

        return $response;
    }

    /**
     * Update a group.
     *
     * @param array $groupdata Array containing parameters for update.
     * @return string Null string on success, json string on failure.
     * @throws moodle_exception
     */
    public function update_group(array $groupdata): string {
        // Check for required parameters.
        if (empty($groupdata['id'])) {
            throw new moodle_exception('invalidgroupdata', 'local_o365');
        }

        if (!isset($groupdata['mailEnabled'])) {
            $groupdata['mailEnabled'] = false;
        }

        if (!isset($groupdata['securityEnabled'])) {
            $groupdata['securityEnabled'] = false;
        }

        if (!isset($groupdata['groupTypes'])) {
            $groupdata['groupTypes'] = ['Unified'];
        }

        // Description cannot be empty.
        if (empty($groupdata['description'])) {
            unset($groupdata['description']);
        }

        $response = $this->apicall('patch', '/groups/' . $groupdata['id'], json_encode($groupdata));

        return $this->process_apicall_response($response);
    }

    /**
     * Get group info.
     *
     * @param string $objectid The object ID of the group.
     * @return array Array of returned o365 group data.
     * @throws moodle_exception
     */
    public function get_group(string $objectid): array {
        $response = $this->apicall('get', '/groups/' . $objectid);
        $expectedparams = ['id' => null];
        return $this->process_apicall_response($response, $expectedparams);
    }

    /**
     * Look up multiple groups by object ID using batch requests.
     * Microsoft Graph allows up to 20 requests per batch.
     *
     * @param array $objectids Array of group object IDs to look up.
     * @return array Associative array keyed by the requested object ID. Each value is the
     *               group data array on success, or null if the group was genuinely not found
     *               (per-request status 404).
     * @throws moodle_exception If the batch request itself fails (e.g. network or auth error),
     *                          or if a per-request status other than 200/404 is returned (e.g.
     *                          403, 429, 5xx) — such statuses indicate a service-level failure,
     *                          not proof the group doesn't exist.
     */
    public function get_groups_batch(array $objectids): array {
        if (empty($objectids)) {
            return [];
        }

        $results = [];
        $chunks = array_chunk($objectids, 20); // Max 20 requests per batch.

        foreach ($chunks as $chunk) {
            $batchrequests = [];
            $idtoobjectidmap = [];

            // Pre-initialise every object ID to null so that IDs absent from the batch
            // response are treated as "not found" by the caller.
            foreach ($chunk as $objectid) {
                $results[$objectid] = null;
            }

            foreach ($chunk as $index => $objectid) {
                $requestid = (string) ($index + 1);
                $idtoobjectidmap[$requestid] = $objectid;
                $batchrequests[] = [
                    'id' => $requestid,
                    'method' => 'GET',
                    'url' => '/groups/' . $objectid,
                ];
            }

            $batchpayload = ['requests' => $batchrequests];
            $response = $this->apicall('post', '/$batch', json_encode($batchpayload));
            $batchresponse = $this->process_apicall_response($response, ['responses' => null]);

            if (!empty($batchresponse['responses']) && is_array($batchresponse['responses'])) {
                foreach ($batchresponse['responses'] as $individualresponse) {
                    $requestid = $individualresponse['id'] ?? null;
                    if ($requestid === null || !isset($idtoobjectidmap[$requestid])) {
                        continue;
                    }

                    $objectid = $idtoobjectidmap[$requestid];
                    $status = $individualresponse['status'] ?? null;

                    if ($status === 200 && !empty($individualresponse['body']['id'])) {
                        $results[$objectid] = $individualresponse['body'];
                    } else if ($status === 404) {
                        // Genuinely not found; already pre-initialised to null above.
                        continue;
                    } else {
                        // Any other status (403, 429, 5xx, etc.) is a service-level failure,
                        // not proof the group doesn't exist, so don't silently report it as
                        // "not found" and mislead callers validating group IDs.
                        $errmsg = 'Batch lookup for group ' . $objectid . ' failed with status ' . $status;
                        throw new moodle_exception('erroro365apibadcall_message', 'local_o365', '', htmlentities($errmsg));
                    }
                }
            }
        }

        return $results;
    }

    /**
     * Get group urls.
     *
     * @param string $objectid The object ID of the group.
     * @return array|null Array of returned o365 group urls, null on no group data found.
     * @throws \dml_exception
     * @throws moodle_exception
     */
    public function get_group_urls(string $objectid): ?array {
        $group = $this->get_group($objectid);
        if (empty($group['mailNickname'])) {
            return null;
        }

        $config = get_config('local_o365');
        $o365urls = [];
        $url = preg_replace("/-my.sharepoint.com/", ".sharepoint.com", $config->odburl);
        // First time visiting the onedrive or notebook urls will result in a "please wait while we provision onedrive" message.
        if ($url) {
            $o365urls = [
                'onedrive' => 'https://' . $url . '/_layouts/groupstatus.aspx?id=' . $objectid . '&target=documents',
                'notebook' => 'https://' . $url . '/_layouts/groupstatus.aspx?id=' . $objectid . '&target=notebook',
            ];
        }

        $o365urls += [
            'conversations' => 'https://outlook.office.com/owa/?path=/group/' . $group['mail'] . '/mail',
            'calendar' => 'https://outlook.office365.com/owa/?path=/group/' . $group['mail'] . '/calendar',
        ];
        try {
            [$rawteam, $teamurl, $lockstatus] = $this->get_team($objectid);
        } catch (moodle_exception $e) {
            $teamurl = null;
        }

        if ($teamurl) {
            $o365urls['team'] = $teamurl;
        }

        return $o365urls;
    }

    /**
     * Return an array containing the team with the given object ID, along with its URL and lcoked status.
     *
     * @param string $objectid
     * @return array
     * @throws moodle_exception
     */
    public function get_team(string $objectid) {
        $response = $this->apicall('get', '/teams/' . $objectid);
        $response = $this->process_apicall_response($response);

        if (array_key_exists('webUrl', $response) && $response['webUrl']) {
            $teamsurl = $response['webUrl'];
        } else {
            $teamsurl = 'https://teams.microsoft.com';
        }

        $lockstatus = TEAM_LOCKED_STATUS_UNKNOWN;
        if (array_key_exists('isMembershipLimitedToOwners', $response)) {
            if ($response['isMembershipLimitedToOwners']) {
                $lockstatus = TEAM_LOCKED;
            } else {
                $lockstatus = TEAM_UNLOCKED;
            }
        }

        return [$response, $teamsurl, $lockstatus];
    }

    /**
     * Get a group by its displayName
     *
     * @param string $name The group name,
     * @return array|null Array of group information, or null if group not found.
     * @throws moodle_exception
     */
    public function get_group_by_name(string $name): ?array {
        // An apostrophe in an OData string literal is escaped by doubling it.
        $name = str_replace("'", "''", $name);
        $response = $this->apicall('get', '/groups?$filter=displayName' . rawurlencode(' eq \'' . $name . '\''));
        $expectedparams = ['value' => null];
        $groups = $this->process_apicall_response($response, $expectedparams);
        return (isset($groups['value'][0])) ? $groups['value'][0] : null;
    }

    /**
     * Delete a group.
     *
     * @param string $objectid The object ID of the group.
     * @return bool|string True if group successfully deleted, otherwise returned string (may contain error info, etc).
     */
    public function delete_group(string $objectid) {
        if (empty($objectid)) {
            return null;
        }

        $response = $this->apicall('delete', '/groups/' . $objectid);
        return ($response === '') ? true : $response;
    }

    /**
     * Get a list of recently deleted groups.
     *
     * @return array Array of returned information.
     * @throws moodle_exception
     */
    public function list_deleted_groups(): array {
        $endpoint = '/directory/deletedItems/microsoft.graph.group';

        return $this->paginatedapicall('get', $endpoint, [], ['value' => null]);
    }

    /**
     * Restore a recently deleted group.
     *
     * @param string $objectid The Object ID of the group to be restored.
     * @return array Array of returned information.
     * @throws moodle_exception
     */
    public function restore_deleted_group(string $objectid): array {
        $response = $this->apicall('post', '/directory/deletedItems/' . $objectid . '/restore');
        return $this->process_apicall_response($response);
    }

    /**
     * Get a list of group members.
     *
     * @param string $groupobjectid The object ID of the group.
     * @return array Array of returned members.
     * @throws moodle_exception
     */
    public function get_group_members(string $groupobjectid): array {
        $endpoint = '/groups/' . $groupobjectid . '/members';

        return $this->paginatedapicall('get', $endpoint);
    }

    /**
     * Get a list of transitive group members (users only).
     *
     * Uses the typed endpoint to return only user objects and limit fields to reduce payload size.
     *
     * @param string $groupobjectid The object ID of the group.
     * @return array Array of returned user members with id field only.
     * @throws moodle_exception
     */
    public function get_transitive_group_members(string $groupobjectid): array {
        $endpoint = '/groups/' . $groupobjectid . '/transitiveMembers/microsoft.graph.user';
        $odataqueries = ['$select' => 'id', '$count' => 'true'];
        $options = ['headers' => self::GROUP_MEMBER_QUERY_HEADERS];

        return $this->paginatedapicall('get', $endpoint, $odataqueries, ['value' => null], false, '', $options);
    }

    /**
     * Get a list of group owners.
     *
     * @param string $groupobjectid The object ID of the group.
     * @return array|null Array of returned owners.
     * @throws moodle_exception
     */
    public function get_group_owners(string $groupobjectid): ?array {
        $endpoint = '/groups/' . $groupobjectid . '/owners';

        return $this->paginatedapicall('get', $endpoint);
    }

    /**
     * Check if a group has an owner.
     *
     * @param string $groupobjectid The object ID of the group.
     * @return bool True if the group has an owner, false otherwise.
     */
    public function group_has_owner(string $groupobjectid): bool {
        $endpoint = '/groups/' . $groupobjectid . '/owners/microsoft.graph.user?$top=1&$select=id';

        try {
            $response = $this->process_apicall_response($this->apicall('get', $endpoint), ['value' => null]);
            return count($response['value']) > 0;
        } catch (moodle_exception $e) {
            // If the call fails, it may be because the group does not exist or the user does not have permission to view it.
            return false;
        }
    }

    /**
     * Return the list of files in a group.
     *
     * @param string $groupid
     * @param string $parentid The parent id to use.
     * @param string $skiptoken
     * @return array|null Returned response, or null if error.
     * @throws moodle_exception
     */
    public function get_group_files(string $groupid, string $parentid = '', string $skiptoken = ''): ?array {
        if (!empty($parentid) && $parentid !== '/') {
            $endpoint = "/groups/$groupid/drive/items/$parentid/children";
        } else {
            $endpoint = "/groups/$groupid/drive/root/children";
        }

        $odataqueries = [];
        if (empty($skiptoken) || !is_string($skiptoken)) {
            $skiptoken = '';
        }

        if (!empty($skiptoken)) {
            $odataqueries[] = '$skiptoken=' . $skiptoken;
        }

        if (!empty($odataqueries)) {
            $endpoint .= '?' . implode('&', $odataqueries);
        }

        $response = $this->apicall('get', $endpoint);
        $expectedparams = ['value' => null];
        return $this->process_apicall_response($response, $expectedparams);
    }

    /**
     * Get a file's metadata by its file id.
     *
     * @param string $groupid
     * @param string $fileid The file's ID.
     * @return array|null The file's content.
     * @throws moodle_exception
     */
    public function get_group_file_metadata(string $groupid, string $fileid): ?array {
        $response = $this->apicall('get', "/groups/$groupid/drive/items/$fileid");
        $expectedparams = ['id' => null];
        return $this->process_apicall_response($response, $expectedparams);
    }

    /**
     * Get a file's content by its file id.
     *
     * @param string $groupid
     * @param string $fileid The file's ID.
     * @return string The file's content.
     */
    public function get_group_file_by_id(string $groupid, string $fileid): string {
        return $this->apicall('get', "/groups/$groupid/drive/items/$fileid/content");
    }

    /**
     * Read the error of a response from Graph, which can be in the error or the odata.error property.
     *
     * @param string|array $response The response of the request.
     * @return array The decoded body or null when it is not JSON, the error as an array (empty when there is none), and the
     *               message of the error as a trimmed string (empty when there is none).
     */
    private function parse_graph_error($response): array {
        $decoded = is_string($response) ? json_decode($response, true) : null;
        $decoded = is_array($decoded) ? $decoded : null;
        $error = $decoded !== null ? ($decoded['error'] ?? $decoded['odata.error'] ?? null) : null;
        $error = is_array($error) ? $error : [];
        $message = $error['message'] ?? null;
        if (is_array($message)) {
            $message = $message['value'] ?? null;
        }

        return [$decoded, $error, is_string($message) ? trim($message) : ''];
    }

    /**
     * Check the response of adding a member or an owner to a group, which succeeds only with 204 (no content).
     *
     * @param string|array $response The response of the request.
     * @return null Always null, because a failed add throws.
     * @throws moodle_exception
     */
    private function process_group_add_response($response) {
        if ($this->check_expected_http_code(['204'])) {
            return null;
        }

        // Use the Graph error message when it is a nonblank string.
        [, $grapherror, $message] = $this->parse_graph_error($response);
        if (!empty($grapherror)) {
            \local_o365\utils::debug('Error response received.', __METHOD__, $grapherror);
        } else if (is_string($response) && trim($response) !== '') {
            \local_o365\utils::debug('Unexpected response received.', __METHOD__, $response);
        }

        if ($message === '') {
            // Otherwise report the status, so that a gateway failure can be told from an unexpected success.
            $status = (int) (((array) $this->httpclient->info)['http_code'] ?? 0);
            $message = $status ? 'HTTP ' . $status : 'No HTTP response was received.';
        }

        throw new moodle_exception('erroro365apibadcall_message', 'local_o365', '', htmlentities($message));
    }

    /**
     * Add member to a Microsoft 365 group using group API.
     *
     * @param string $groupobjectid The object ID of the group to add to.
     * @param string $memberobjectid The object ID of the item to add (can be group object id or user object id).
     * @return null Always null, because a failed add throws.
     * @throws moodle_exception
     */
    public function add_member_to_group_using_group_api(string $groupobjectid, string $memberobjectid) {
        $endpoint = '/groups/' . $groupobjectid . '/members/$ref';
        $data = ['@odata.id' => $this->get_apiuri() . '/v1.0/directoryObjects/' . $memberobjectid];
        $response = $this->apicall('post', $endpoint, json_encode($data));
        return $this->process_group_add_response($response);
    }

    /**
     * Add owner to a Microsoft 365 group using group API.
     *
     * @param string $groupobjectid The object ID of the group to add to.
     * @param string $memberobjectid The object ID of the item to add (user object id).
     * @return null Always null, because a failed add throws.
     * @throws moodle_exception
     */
    public function add_owner_to_group_using_group_api(string $groupobjectid, string $memberobjectid) {
        $endpoint = '/groups/' . $groupobjectid . '/owners/$ref';
        $data = ['@odata.id' => $this->get_apiuri() . '/v1.0/users/' . $memberobjectid];
        $response = $this->apicall('post', $endpoint, json_encode($data));
        return $this->process_group_add_response($response);
    }

    /**
     * Remove member from a Microsoft 365 group using group API.
     *
     * @param string $groupobjectid The object ID of the group to remove from.
     * @param string $memberobjectid The object ID of the item to remove (can be group object id or user object id).
     * @return bool
     */
    public function remove_member_from_group_using_group_api(string $groupobjectid, string $memberobjectid): bool {
        $endpoint = '/groups/' . $groupobjectid . '/members/' . $memberobjectid . '/$ref';
        $this->apicall('delete', $endpoint);
        if ($this->check_expected_http_code(['204'])) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * Remove owner from a Microsoft 365 group using group API
     *
     * @param string $groupobjectid The object ID of the group to remove from.
     * @param string $ownerobjectid The object ID of the item to remove (can be group object id or user object id).
     * @return bool
     */
    public function remove_owner_from_group_using_group_api(string $groupobjectid, string $ownerobjectid): bool {
        $endpoint = '/groups/' . $groupobjectid . '/owners/' . $ownerobjectid . '/$ref';
        $this->apicall('delete', $endpoint);
        if ($this->check_expected_http_code(['204'])) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * Add member to a Microsoft 365 group using teams API.
     *
     * @param string $groupobjectid
     * @param string $userobjectid
     * @return array|null
     * @throws moodle_exception
     */
    public function add_member_to_group_using_teams_api(string $groupobjectid, string $userobjectid): ?array {
        $endpoint = '/teams/' . $groupobjectid . '/members';
        $data = [
            '@odata.type' => '#microsoft.graph.aadUserConversationMember',
            'roles' => [],
            'user@odata.bind' => "https://graph.microsoft.com/v1.0/users('$userobjectid')",
        ];
        $response = $this->apicall('post', $endpoint, json_encode($data));

        return $this->process_apicall_response($response, ['id' => null]);
    }

    /**
     * Add owner to a Microsoft 365 group using teams API.
     *
     * @param string $groupobjectid
     * @param string $userobjectid
     * @return array|null
     * @throws moodle_exception
     */
    public function add_owner_to_group_using_teams_api(string $groupobjectid, string $userobjectid): ?array {
        $endpoint = '/teams/' . $groupobjectid . '/members';
        $data = [
            '@odata.type' => '#microsoft.graph.aadUserConversationMember',
            'roles' => ['owner'],
            'user@odata.bind' => "https://graph.microsoft.com/v1.0/users('$userobjectid')",
        ];
        $response = $this->apicall('post', $endpoint, json_encode($data));

        return $this->process_apicall_response($response, ['id' => null]);
    }

    /**
     * Get the aadUserConversationMember ID for the given user in the given group.
     *
     * @param string $groupobjectid
     * @param string $userobjectid
     * @return string
     * @throws moodle_exception
     */
    public function get_aad_user_conversation_member_id(string $groupobjectid, string $userobjectid): string {
        $endpoint = '/teams/' . $groupobjectid . '/members/?$filter=microsoft.graph.aadUserConversationMember/userId%20in%20("' .
            $userobjectid . '")';

        $response = $this->apicall('get', $endpoint);
        $response = $this->process_apicall_response($response, ['value' => null]);
        $aaduserconversationmemberid = '';
        if (count($response['value']) == 1) {
            $memberrecord = reset($response['value']);
            $aaduserconversationmemberid = $memberrecord['id'];
        }

        return $aaduserconversationmemberid;
    }

    /**
     * Remove the member with the given aadUserConversationMember ID from the group with the given ID, using teams API.
     *
     * @param string $groupobjectid
     * @param string $aaduserconversationmemberid
     * @return array|null
     * @throws moodle_exception
     */
    public function remove_owner_and_member_from_group_using_teams_api(
        string $groupobjectid,
        string $aaduserconversationmemberid
    ): ?array {
        $endpoint = '/teams/' . $groupobjectid . '/members/' . $aaduserconversationmemberid;

        $response = $this->apicall('delete', $endpoint);
        return $this->process_apicall_response($response);
    }

    /**
     * Create a group file.
     *
     * @param string $groupid The group Id.
     * @param string $filename The file's name.
     * @param string $content The file's content.
     * @param string $contenttype
     * @return array|null file upload response.
     * @throws moodle_exception
     */
    public function create_group_file(
        string $groupid,
        string $filename,
        string $content,
        string $contenttype = 'text/plain'
    ): ?array {
        $filename = rawurlencode($filename);
        $endpoint = "/groups/$groupid/drive/root:/$filename:/content";
        $fileresponse = $this->apicall('put', $endpoint, ['file' => $content], ['contenttype' => $contenttype]);
        $expectedparams = ['id' => null];
        return $this->process_apicall_response($fileresponse, $expectedparams);
    }

    /**
     * Get an array of general user fields to query for.
     *
     * @param bool $guestuser if the fields are for a guest user.
     * @return array Array of user fields.
     */
    protected function get_default_user_fields(bool $guestuser = false): array {
        $defaultfields =
            ['id', 'userPrincipalName', 'displayName', 'givenName', 'surname', 'mail', 'streetAddress', 'city', 'postalCode',
                'state', 'country', 'jobTitle', 'department', 'companyName', 'preferredLanguage', 'employeeId', 'employeeType',
                'businessPhones', 'faxNumber', 'mobilePhone', 'officeLocation', 'manager', 'teams', 'roles', 'groups',
                'accountEnabled', 'onPremisesExtensionAttributes', 'onPremisesSamAccountName'];
        if (!$guestuser) {
            $defaultfields[] = 'preferredName';
        }

        return $defaultfields;
    }

    /**
     * Get required user fields based on field mappings and essential sync fields.
     * This optimizes API calls by only requesting fields that are actually used.
     *
     * @return array Array of required user fields.
     */
    protected function get_required_user_fields(): array {
        global $CFG;

        // Essential fields always needed for user sync.
        $essentialfields = [
            'id', // User object ID.
            'userPrincipalName', // Primary identifier.
            'accountEnabled', // Account status.
            'mail', // Email address.
        ];

        // Add binding username claim field if configured.
        require_once($CFG->dirroot . '/auth/oidc/lib.php');
        $bindingusernameclaim = auth_oidc_get_binding_username_claim();
        $bindingfieldmap = [
            'upn' => 'userPrincipalName',
            'oid' => 'id',
            'samaccountname' => 'onPremisesSamAccountName',
            'email' => 'mail',
            'auto' => 'userPrincipalName',
        ];
        if (isset($bindingfieldmap[$bindingusernameclaim])) {
            $essentialfields[] = $bindingfieldmap[$bindingusernameclaim];
        }

        // Get fields from auth_oidc field mappings.
        $mappedfields = [];
        if (function_exists('auth_oidc_get_field_mappings')) {
            $fieldmappings = auth_oidc_get_field_mappings();
            foreach ($fieldmappings as $fieldmapping) {
                if (isset($fieldmapping['field_map']) && !empty($fieldmapping['field_map'])) {
                    $remotefield = $fieldmapping['field_map'];

                    if (auth_oidc_is_custom_claim_prefixed_key($remotefield)) {
                        // Token claims colliding with built-in fields are not Graph properties.
                        continue;
                    }

                    // Handle extension attributes.
                    if (strpos($remotefield, 'extensionAttribute') === 0) {
                        $mappedfields[] = 'onPremisesExtensionAttributes';
                    } else if ($remotefield === 'manager' || $remotefield === 'manager_email') {
                        $mappedfields[] = 'manager';
                    } else if (
                        !in_array(
                            $remotefield,
                            ['bindingusernameclaim', 'objectId', 'teams', 'groups', 'roles',
                            'sds_school_id', 'sds_school_name', 'sds_school_role', 'sds_student_externalId',
                            'sds_student_birthDate', 'sds_student_grade', 'sds_student_graduationYear',
                            'sds_student_studentNumber', 'sds_teacher_externalId', 'sds_teacher_teacherNumber']
                        )
                    ) {
                        // Add valid Graph API fields, excluding special fields.
                        $mappedfields[] = $remotefield;
                    }
                }
            }
        }

        // Merge and deduplicate.
        $requiredfields = array_unique(array_merge($essentialfields, $mappedfields));

        return $requiredfields;
    }

    /**
     * Get the subset of a requested field list that are configured "custom claims".
     *
     * Custom claim names come from the identity provider's tokens (see the "Custom claims"
     * auth_oidc setting), not from Microsoft Graph, so they are not guaranteed to also be
     * selectable Graph user properties. They are returned separately so their presence in
     * returned user records can be tracked (see track_custom_claim_field_presence()), and any
     * that Graph does not recognise can be reported instead of the sync silently doing nothing
     * for that field.
     *
     * @param array $params The field list requested from Graph.
     * @return array The fields in $params that are configured custom claims.
     */
    protected function get_custom_claim_fields_in(array $params): array {
        global $CFG;

        require_once($CFG->dirroot . '/auth/oidc/lib.php');

        return array_values(array_intersect($params, auth_oidc_get_validated_custom_claim_names()));
    }

    /**
     * Get and clear the list of custom claim fields that were requested in the last batched user
     * query but never returned for any user — how Microsoft Graph typically responds to a $select
     * property it does not recognise, rather than returning an API error. See
     * track_custom_claim_field_presence() and record_unsupported_custom_claim_fields().
     *
     * @return array
     */
    public function get_and_clear_dropped_custom_claim_fields(): array {
        $dropped = $this->lastdroppedcustomclaimfields;
        $this->lastdroppedcustomclaimfields = [];

        return $dropped;
    }

    /**
     * Wrap a page handler so it also tracks which of the given custom claim fields Microsoft
     * Graph actually returned a key for, in at least one user record.
     *
     * Microsoft Graph does not reliably return an API error for a $select property it does not
     * recognise; it typically just omits that key from every returned record instead. A field
     * that is genuinely selectable (even if its value happens to be empty for every synced user)
     * is still returned with a null value, so checking for key presence distinguishes "not a
     * Graph property" from "no value set".
     *
     * @param callable $pagehandler The original page handler.
     * @param array $droppablefields Configured custom claim fields present in the current $select.
     * @param array $seenfields Reference used to accumulate which of $droppablefields were seen;
     *                          inspect it once pagination completes via
     *                          record_unsupported_custom_claim_fields().
     * @return callable
     */
    protected function track_custom_claim_field_presence(
        callable $pagehandler,
        array $droppablefields,
        array &$seenfields
    ): callable {
        return function (array $result) use ($pagehandler, $droppablefields, &$seenfields): int {
            if (!empty($droppablefields) && !empty($result['value']) && is_array($result['value'])) {
                foreach ($result['value'] as $user) {
                    if (!is_array($user)) {
                        continue;
                    }
                    foreach ($droppablefields as $field) {
                        if (!isset($seenfields[$field]) && array_key_exists($field, $user)) {
                            $seenfields[$field] = true;
                        }
                    }
                    if (count($seenfields) >= count($droppablefields)) {
                        break;
                    }
                }
            }

            return $pagehandler($result);
        };
    }

    /**
     * Record, as dropped, any configured custom claim fields that were requested but never seen
     * in a returned user record. See track_custom_claim_field_presence() for how $seenfields is
     * populated.
     *
     * @param array $droppablefields Configured custom claim fields that were requested.
     * @param array $seenfields Fields (as keys) actually observed in at least one user record.
     * @return void
     */
    protected function record_unsupported_custom_claim_fields(array $droppablefields, array $seenfields): void {
        $missing = array_values(array_diff($droppablefields, array_keys($seenfields)));
        if (empty($missing)) {
            return;
        }

        $this->lastdroppedcustomclaimfields = array_unique(array_merge($this->lastdroppedcustomclaimfields, $missing));
    }

    /**
     * Execute a paginated OData GET query, invoking a page-handler for each API response page.
     *
     * This is the single shared implementation of the pagination loop used by
     * process_users_batched, process_users_delta_batched, and process_users_minimal_batched.
     * Each public method supplies its own $pagehandler closure containing only the logic that
     * differs between modes (deduplication, delta-link capture, etc.).
     *
     * The helper automatically:
     *  - Appends $skiptoken to queries on subsequent pages.
     *  - Drops $deltatoken from queries when a $skiptoken is present (Graph API requirement).
     *  - Captures @odata.deltaLink on the last page of delta queries.
     *  - Extracts the next $skiptoken from @odata.nextLink / odata.nextLink.
     *
     * @param string $endpoint Base API endpoint, e.g. "/users" or "/users/delta".
     * @param array $odataqueries Initial OData query parameters (modified in place per page).
     * @param callable $pagehandler Receives the full parsed API result array for each page.
     *                              Must return int: the number of items processed from that page.
     * @param array $headers Additional request headers as "Name: value" strings, sent with every page request.
     * @return array [int $totalprocessed, string|null $deltatokenvalue]
     * @throws moodle_exception
     */
    private function execute_odata_paginated(
        string $endpoint,
        array $odataqueries,
        callable $pagehandler,
        array $headers = []
    ): array {
        $totalprocessed = 0;
        $deltatokenvalue = null;
        $continue = true;
        $skiptoken = null;

        while ($continue) {
            if (!empty($skiptoken)) {
                $odataqueries['$skiptoken'] = $skiptoken;
                // Graph API does not accept both $deltatoken and $skiptoken simultaneously.
                if (isset($odataqueries['$deltatoken'])) {
                    unset($odataqueries['$deltatoken']);
                }
            }

            // Build OData query string.
            $odataquerystring = '';
            foreach ($odataqueries as $odataqueryname => $odataqueryvalue) {
                $odataquerystring .= $odataqueryname . '=' . $odataqueryvalue . '&';
            }
            $apimethod = $endpoint;
            if ($odataquerystring) {
                $apimethod = $endpoint . '?' . rtrim($odataquerystring, '&');
            }

            // The headers are passed on every call, as each page is a separate request.
            $response = $this->apicall('get', $apimethod, '', empty($headers) ? [] : ['headers' => $headers]);
            $result = $this->process_apicall_response($response, ['value' => null]);

            if (!empty($result) && is_array($result)) {
                $totalprocessed += $pagehandler($result);

                // Extract skiptoken for the next page.
                if (isset($result['odata.nextLink'])) {
                    $skiptoken = $this->extract_param_from_link($result['odata.nextLink'], '$skiptoken');
                } else if (isset($result['@odata.nextLink'])) {
                    $skiptoken = $this->extract_param_from_link($result['@odata.nextLink'], '$skiptoken');
                } else {
                    $skiptoken = null;
                }

                // Capture deltaLink token from the last page of delta queries.
                if (isset($result['@odata.deltaLink'])) {
                    $deltatokenvalue = $this->extract_param_from_link($result['@odata.deltaLink'], '$deltatoken');
                }
            }

            $continue = !empty($skiptoken);
        }

        return [$totalprocessed, $deltatokenvalue];
    }

    /**
     * Process users in batches with a callback function.
     * This method retrieves 500 users per API call and processes them immediately with the callback,
     * reducing memory usage by not loading all users into memory at once.
     *
     * @param callable $callback Function to call for each batch of users. Receives array of users as parameter.
     * @param string|array $params User fields to select (use 'default' for default fields)
     * @return int Total number of users processed
     * @throws moodle_exception
     */
    public function process_users_batched(callable $callback, $params = 'default'): int {
        $odataqueries = [];
        $droppablefields = [];

        if ($params === 'default') {
            $params = $this->get_required_user_fields();
        }

        if (is_array($params)) {
            $excludedfields = ['preferredName', 'teams', 'groups', 'roles'];
            foreach ($excludedfields as $excludedfield) {
                if (($key = array_search($excludedfield, $params)) !== false) {
                    unset($params[$key]);
                }
            }
            $droppablefields = $this->get_custom_claim_fields_in($params);
            $odataqueries['$select'] = implode(',', $params);
        }

        $odataqueries['$top'] = (string)self::GRAPH_API_BATCH_SIZE;

        $pagehandler = function (array $result) use ($callback): int {
            if (!empty($result['value']) && is_array($result['value'])) {
                $callback($result['value']);
                return count($result['value']);
            }
            return 0;
        };

        $seenfields = [];
        $pagehandler = $this->track_custom_claim_field_presence($pagehandler, $droppablefields, $seenfields);

        [$totalprocessed] = $this->execute_odata_paginated('/users', $odataqueries, $pagehandler);
        if ($totalprocessed > 0) {
            // Only judge field support when at least one user record was actually seen; an empty
            // result proves nothing either way.
            $this->record_unsupported_custom_claim_fields($droppablefields, $seenfields);
        }

        return $totalprocessed;
    }

    /**
     * Process users delta in batches with a callback function.
     * This method retrieves 500 users per API call and processes them immediately with the callback,
     * reducing memory usage by not loading all users into memory at once.
     *
     * @param callable $callback Function to call for each batch of users. Receives array of users as parameter.
     * @param string|array $params User fields to select (use 'default' for default fields)
     * @param string|null $deltatoken Delta token from previous sync
     * @return array [total number of users processed, new delta token, bool fields mapping changed]
     * @throws moodle_exception
     */
    public function process_users_delta_batched(callable $callback, $params = 'default', ?string $deltatoken = null): array {
        $odataqueries = [];
        $fieldsmappingchanged = false;
        $droppablefields = [];

        if ($params === 'default') {
            $params = $this->get_required_user_fields();
        }

        if (is_array($params)) {
            $excludedfields = ['preferredName', 'teams', 'groups', 'roles'];
            foreach ($excludedfields as $excludedfield) {
                if (($key = array_search($excludedfield, $params)) !== false) {
                    unset($params[$key]);
                }
            }

            // Sort to ensure consistent ordering regardless of how callers supply the field list.
            sort($params);
            $droppablefields = $this->get_custom_claim_fields_in($params);
            $selectfields = implode(',', $params);
            $odataqueries['$select'] = $selectfields;

            // Check if field list has changed since last delta sync.
            // Delta tokens include the field list, so if fields change, we must invalidate the token.
            $currentfieldshash = md5($selectfields);

            if (!empty($deltatoken)) {
                $storedfieldshash = get_config('local_o365', 'task_usersync_fieldshash');

                if ($storedfieldshash && $storedfieldshash !== $currentfieldshash) {
                    // Field mappings have changed - invalidate delta token and start fresh.
                    $deltatoken = null;
                    $fieldsmappingchanged = true;
                }
            }

            // Store current fields hash for comparison on next sync.
            set_config('task_usersync_fieldshash', $currentfieldshash, 'local_o365');
        }

        if (!empty($deltatoken)) {
            $odataqueries['$deltatoken'] = $deltatoken;
        }

        $odataqueries['$top'] = (string)self::GRAPH_API_BATCH_SIZE;

        // Track seen IDs across pages to handle the known Graph API issue where
        // the same user can appear in multiple delta pages.
        $knownids = [];

        $pagehandler = function (array $result) use ($callback, &$knownids): int {
            if (empty($result['value']) || !is_array($result['value'])) {
                return 0;
            }

            $batch = $result['value'];

            // Remove duplicates (O(1) hash-map lookup) and tombstone records.
            foreach ($batch as $key => $user) {
                if (isset($knownids[$user['id']]) || isset($user['@removed'])) {
                    unset($batch[$key]);
                } else {
                    $knownids[$user['id']] = true;
                }
            }

            if (!empty($batch)) {
                $callback($batch);
            }
            return count($batch);
        };

        $seenfields = [];
        $pagehandler = $this->track_custom_claim_field_presence($pagehandler, $droppablefields, $seenfields);

        [$totalprocessed, $deltatokenvalue] = $this->execute_odata_paginated('/users/delta', $odataqueries, $pagehandler);
        if ($totalprocessed > 0) {
            // Only judge field support when at least one user record was actually seen; a delta
            // run with no changed users proves nothing either way.
            $this->record_unsupported_custom_claim_fields($droppablefields, $seenfields);
        }

        return [$totalprocessed, $deltatokenvalue, $fieldsmappingchanged];
    }

    /**
     * Process users in batches with minimal fields (id and accountEnabled, plus any extra fields requested).
     * This method is optimized for suspend/reenable operations that only need user IDs.
     *
     * @param callable $callback Function to call for each batch of users. Receives array of users as parameter.
     * @param array $extraselect Additional Graph user resource fields to include in $select (e.g. 'userPrincipalName').
     * @return int Total number of users processed
     * @throws moodle_exception
     */
    public function process_users_minimal_batched(callable $callback, array $extraselect = []): int {
        $selectfields = array_values(array_unique(array_merge(['id', 'accountEnabled'], $extraselect)));
        $odataqueries = [
            '$select' => implode(',', $selectfields),
            '$top'    => (string)self::GRAPH_API_BATCH_SIZE,
        ];

        $pagehandler = function (array $result) use ($callback): int {
            if (!empty($result['value']) && is_array($result['value'])) {
                $callback($result['value']);
                return count($result['value']);
            }
            return 0;
        };

        [$totalprocessed] = $this->execute_odata_paginated('/users', $odataqueries, $pagehandler);
        return $totalprocessed;
    }

    /**
     * Request headers for group member and owner queries that use the OData cast to users.
     *
     * Microsoft Graph requires the ConsistencyLevel header, together with the $count query parameter, when the OData cast
     * (for example /groups/{id}/transitiveMembers/microsoft.graph.user) is used on these endpoints.
     */
    private const GROUP_MEMBER_QUERY_HEADERS = ['ConsistencyLevel: eventual'];

    /**
     * Process users from one or more groups in batches with a callback function.
     *
     * Members are fetched with the /groups/{id}/transitiveMembers endpoint, so users in nested groups are included, and
     * owners of each listed group are included too. Each user is passed to the callback only once, even when the user
     * belongs to several of the groups. When only one group is given, no deduplication state is kept in memory.
     *
     * @param string|array $groupids The Microsoft 365 group object ID, or an array of group object IDs
     * @param callable $callback Function to call for each batch of users. Receives array of users as parameter.
     * @param string|array $params User fields to select (use 'default' for default fields). The id field is always added.
     * @return int Total number of unique users processed
     * @throws moodle_exception
     */
    public function process_group_members_batched($groupids, callable $callback, $params = 'default'): int {
        $groupids = array_values(array_unique((array) $groupids));

        if (empty($groupids)) {
            return 0;
        }

        if (count($groupids) === 1) {
            try {
                return $this->process_single_group_members_batched($groupids[0], $callback, $params);
            } catch (moodle_exception $e) {
                throw $this->get_group_fetch_exception($groupids[0], $e);
            }
        }

        $this->assert_groups_exist($groupids);

        // Several groups: only user IDs are remembered, so memory use grows by one small array key per user.
        $seen = [];
        $total = 0;
        $dedupecallback = function (array $users) use (&$seen, &$total, $callback): void {
            $new = [];
            foreach ($users as $user) {
                if (!empty($user['id']) && !isset($seen[$user['id']])) {
                    $seen[$user['id']] = true;
                    $new[] = $user;
                }
            }
            if (!empty($new)) {
                $callback($new);
                $total += count($new);
            }
        };

        foreach ($groupids as $groupid) {
            try {
                $this->process_single_group_members_batched($groupid, $dedupecallback, $params);
            } catch (moodle_exception $e) {
                throw $this->get_group_fetch_exception($groupid, $e);
            }
        }

        return $total;
    }

    /**
     * Check that every group exists before any of its members are retrieved, so a mistyped or deleted group ID fails the
     * run before any user is processed, instead of after the members of the earlier groups were already handled.
     *
     * A group ID that is valid when it is saved can be invalid when the task runs, for example after the group is deleted.
     * The check is all-or-nothing: when a group is confirmed missing, or when the check itself cannot be completed (for
     * example because of a missing permission or a temporary service error), the run is aborted, so that the members of
     * the earlier groups are never processed when a later group cannot be confirmed. This costs one batched request per 20
     * groups.
     *
     * @param array $groupids The Microsoft 365 group object IDs.
     * @return void
     * @throws moodle_exception If any group does not exist, or the check cannot be completed. The message names all
     *                          missing groups.
     */
    protected function assert_groups_exist(array $groupids): void {
        try {
            $found = $this->get_groups_batch($groupids);
        } catch (moodle_exception $e) {
            throw new moodle_exception(
                'generalexceptionmessage',
                'error',
                '',
                'Could not check that the user sync groups exist: ' . $e->getMessage(),
                $e->debuginfo ?? ''
            );
        }

        $missing = [];
        foreach ($groupids as $groupid) {
            if (empty($found[$groupid]['id'])) {
                $missing[] = $groupid;
            }
        }

        if (!empty($missing)) {
            throw new moodle_exception(
                'generalexceptionmessage',
                'error',
                '',
                'Could not retrieve group members: these groups do not exist in Microsoft Entra ID: ' . implode(', ', $missing)
            );
        }
    }

    /**
     * Wrap an error from retrieving the members of a group, so the message names the group that failed.
     *
     * Retrieval is all-or-nothing: when any configured group cannot be read, the caller gets an exception instead of
     * a partial member list, so callers never act on incomplete membership (for example by suspending users).
     *
     * @param string $groupid The Microsoft 365 group object ID that could not be read.
     * @param moodle_exception $e The original exception.
     * @return moodle_exception The exception to throw.
     */
    protected function get_group_fetch_exception(string $groupid, moodle_exception $e): moodle_exception {
        return new moodle_exception(
            'generalexceptionmessage',
            'error',
            '',
            'Could not retrieve the members of group ' . $groupid . ': ' . $e->getMessage(),
            $e->debuginfo ?? ''
        );
    }

    /**
     * Process users from a single group (including nested group members and owners) in batches with a callback function.
     *
     * @param string $groupid The Microsoft 365 group object ID
     * @param callable $callback Function to call for each batch of users. Receives array of users as parameter.
     * @param string|array $params User fields to select (use 'default' for default fields)
     * @return int Total number of users processed
     * @throws moodle_exception
     */
    protected function process_single_group_members_batched(string $groupid, callable $callback, $params = 'default'): int {
        $odataqueries = [];
        $droppablefields = [];

        if ($params === 'default') {
            $params = $this->get_required_user_fields();
        }

        if (is_array($params)) {
            $excludedfields = ['preferredName', 'teams', 'groups', 'roles'];
            foreach ($excludedfields as $excludedfield) {
                if (($key = array_search($excludedfield, $params)) !== false) {
                    unset($params[$key]);
                }
            }
            // The user ID is always selected: it is needed to remove owners that are also members and users that are in
            // several groups. Without it every user would be dropped, whatever other fields the caller selected.
            if (!in_array('id', $params, true)) {
                $params[] = 'id';
            }
            $droppablefields = $this->get_custom_claim_fields_in($params);
            $odataqueries['$select'] = implode(',', $params);
        }

        $odataqueries['$top'] = (string)self::GRAPH_API_BATCH_SIZE;
        $odataqueries['$count'] = 'true';

        $ownerids = [];

        // Fetch group owners first.
        $ownerqueries = $odataqueries;
        $ownerqueries['$top'] = '999'; // Owners list is typically small.
        $ownerpage = function (array $result) use (&$ownerids): int {
            if (!empty($result['value']) && is_array($result['value'])) {
                foreach ($result['value'] as $owner) {
                    if (!empty($owner['id'])) {
                        $ownerids[$owner['id']] = $owner;
                    }
                }
                return count($result['value']);
            }
            return 0;
        };

        // Track custom claim field presence across both the owner and member queries, since
        // together they cover everyone this method returns to the caller.
        $seenfields = [];
        $ownerpage = $this->track_custom_claim_field_presence($ownerpage, $droppablefields, $seenfields);

        $ownerendpoint = "/groups/{$groupid}/owners/microsoft.graph.user";
        $this->execute_odata_paginated($ownerendpoint, $ownerqueries, $ownerpage, self::GROUP_MEMBER_QUERY_HEADERS);

        // Fetch group members. As each page arrives, remove seen members from $ownerids
        // so only genuine owner-only accounts remain after pagination completes.
        $pagehandler = function (array $result) use ($callback, &$ownerids): int {
            if (!empty($result['value']) && is_array($result['value'])) {
                $users = $result['value'];
                foreach ($users as $user) {
                    if (!empty($user['id'])) {
                        unset($ownerids[$user['id']]);
                    }
                }
                $callback($users);
                return count($users);
            }
            return 0;
        };
        $pagehandler = $this->track_custom_claim_field_presence($pagehandler, $droppablefields, $seenfields);

        // Transitive members include users in nested groups, resolved by Microsoft Graph in the same paged request.
        $endpoint = "/groups/{$groupid}/transitiveMembers/microsoft.graph.user";
        [$totalprocessed] = $this->execute_odata_paginated(
            $endpoint,
            $odataqueries,
            $pagehandler,
            self::GROUP_MEMBER_QUERY_HEADERS
        );

        // Emit owners who were not present in any members page (owner-only accounts).
        // This is done once after all member pages to avoid duplicate processing.
        if (!empty($ownerids)) {
            $owneronly = array_values($ownerids);
            $callback($owneronly);
            $totalprocessed += count($owneronly);
        }

        if ($totalprocessed > 0) {
            // Only judge field support when at least one user record was actually seen; an empty
            // group proves nothing either way.
            $this->record_unsupported_custom_claim_fields($droppablefields, $seenfields);
        }

        return $totalprocessed;
    }

    /**
     * Process users from a specific group in batches using delta (incremental) sync.
     *
     * Microsoft Graph API does not support delta queries directly on /groups/{id}/members.
     * This method works around that limitation by:
     *   1. Fetching the current group member and owner IDs upfront (id-only, lightweight).
     *   2. Running the standard tenant-wide /users/delta query using the supplied token.
     *   3. Filtering each delta page client-side to only pass group members to the callback.
     *
     * This preserves the efficiency of delta sync (only changed user records are transferred)
     * while ensuring the group filter is strictly honoured. The delta token is stored and
     * reused across runs just like an unfiltered delta sync.
     *
     * Known limitation: a user who existed in the tenant for a long time but was only recently
     * added to the group may not appear in the delta (their user object may not have changed).
     * Periodic full syncs (nodelta mode) handle this edge case.
     *
     * @param string|array $groupids The Microsoft 365 group object ID, or an array of group object IDs
     * @param callable $callback Function to call for each filtered batch of group-member users
     * @param string|array $params User fields to select (use 'default' for default fields)
     * @param string|null $deltatoken Delta token from a previous sync, or null for a full initial sync
     * @return array [total group-member users processed, new delta token, bool fields mapping changed]
     * @throws moodle_exception
     */
    public function process_group_members_delta_batched(
        $groupids,
        callable $callback,
        $params = 'default',
        ?string $deltatoken = null
    ): array {
        $groupids = array_values(array_unique((array) $groupids));

        // Step 1: Fetch current group member and owner IDs (id field only — lightweight).
        $memberids = [];
        $idquery = ['$select' => 'id', '$top' => '999', '$count' => 'true'];
        $idhandler = function (array $result) use (&$memberids): int {
            if (!empty($result['value']) && is_array($result['value'])) {
                foreach ($result['value'] as $user) {
                    if (!empty($user['id'])) {
                        $memberids[$user['id']] = true;
                    }
                }
                return count($result['value']);
            }
            return 0;
        };

        if (count($groupids) > 1) {
            $this->assert_groups_exist($groupids);
        }

        // Members are resolved transitively by Microsoft Graph, so users in nested groups are included without any
        // extra requests. The IDs of all groups are collected into one map, which also removes duplicates.
        foreach ($groupids as $groupid) {
            try {
                $this->execute_odata_paginated(
                    "/groups/{$groupid}/transitiveMembers/microsoft.graph.user",
                    $idquery,
                    $idhandler,
                    self::GROUP_MEMBER_QUERY_HEADERS
                );
                $this->execute_odata_paginated(
                    "/groups/{$groupid}/owners/microsoft.graph.user",
                    $idquery,
                    $idhandler,
                    self::GROUP_MEMBER_QUERY_HEADERS
                );
            } catch (moodle_exception $e) {
                throw $this->get_group_fetch_exception($groupid, $e);
            }
        }

        if (empty($memberids)) {
            // Groups are empty or inaccessible — nothing to sync. Clear the delta token so the
            // next run re-evaluates group membership from scratch.
            utils::debug('Groups ' . implode(', ', $groupids) . ' have no members or owners; skipping delta sync.', __METHOD__);
            return [0, null, false];
        }

        utils::debug(
            'Group filter active (' . count($memberids) . ' members/owners). Running filtered tenant delta.',
            __METHOD__
        );

        // Step 2: Build the OData query for the tenant-wide delta, replicating the fields-hash
        // invalidation logic from process_users_delta_batched so token management is consistent.
        $odataqueries = [];
        $fieldsmappingchanged = false;
        $droppablefields = [];

        if ($params === 'default') {
            $params = $this->get_required_user_fields();
        }

        if (is_array($params)) {
            $excludedfields = ['preferredName', 'teams', 'groups', 'roles'];
            foreach ($excludedfields as $excludedfield) {
                if (($key = array_search($excludedfield, $params)) !== false) {
                    unset($params[$key]);
                }
            }

            sort($params);
            $droppablefields = $this->get_custom_claim_fields_in($params);
            $selectfields = implode(',', $params);
            $odataqueries['$select'] = $selectfields;

            $currentfieldshash = md5($selectfields);
            if (!empty($deltatoken)) {
                $storedfieldshash = get_config('local_o365', 'task_usersync_fieldshash');
                if ($storedfieldshash && $storedfieldshash !== $currentfieldshash) {
                    $deltatoken = null;
                    $fieldsmappingchanged = true;
                }
            }

            set_config('task_usersync_fieldshash', $currentfieldshash, 'local_o365');
        }

        if (!empty($deltatoken)) {
            $odataqueries['$deltatoken'] = $deltatoken;
        }

        $odataqueries['$top'] = (string)self::GRAPH_API_BATCH_SIZE;

        // Step 3: Stream the delta, filtering each page to group members/owners only.
        // Deduplication (same user on multiple pages) mirrors process_users_delta_batched.
        $knownids = [];
        $pagehandler = function (array $result) use ($callback, &$knownids, $memberids): int {
            if (empty($result['value']) || !is_array($result['value'])) {
                return 0;
            }

            $batch = $result['value'];

            // Remove duplicates and tombstone (deleted) records.
            foreach ($batch as $key => $user) {
                if (isset($knownids[$user['id']]) || isset($user['@removed'])) {
                    unset($batch[$key]);
                } else {
                    $knownids[$user['id']] = true;
                }
            }

            // Filter to group members and owners only.
            $batch = array_values(array_filter($batch, function (array $user) use ($memberids): bool {
                return !empty($user['id']) && isset($memberids[$user['id']]);
            }));

            if (!empty($batch)) {
                $callback($batch);
            }

            return count($batch);
        };

        // Track presence against the full (pre group-filter) delta response, which gives the
        // broadest sample of whether Microsoft Graph recognises each custom claim field.
        $seenfields = [];
        $pagehandler = $this->track_custom_claim_field_presence($pagehandler, $droppablefields, $seenfields);

        [$totalprocessed, $deltatokenvalue] = $this->execute_odata_paginated('/users/delta', $odataqueries, $pagehandler);
        if ($totalprocessed > 0) {
            // Only judge field support when at least one user record was actually seen; a delta
            // run with no changed users proves nothing either way.
            $this->record_unsupported_custom_claim_fields($droppablefields, $seenfields);
        }

        return [$totalprocessed, $deltatokenvalue, $fieldsmappingchanged];
    }

    /**
     * Get user manager by passing user AD id.
     *
     * @param string $userobjectid - user AD id
     * @return array|null
     */
    public function get_user_manager(string $userobjectid): ?array {
        $endpoint = "users/$userobjectid/manager";
        $response = $this->apicall('get', $endpoint);
        try {
            $result = $this->process_apicall_response($response);
        } catch (moodle_exception $e) {
            return null;
        }

        return $result;
    }

    /**
     * Get Microsoft 365 groups by passing user AD id.
     *
     * @param string $userobjectid - user AD id
     * @return array
     * @throws moodle_exception
     */
    public function get_user_groups(string $userobjectid): array {
        $endpoint = "users/$userobjectid/transitiveMemberOf/microsoft.graph.group";
        return $this->paginatedapicall('get', $endpoint);
    }

    /**
     * Get Microsoft 365 groups, including transitive groups, by passing user AD ID.
     *
     * @param string $userobjectid
     * @return array
     * @throws moodle_exception
     */
    public function get_user_transitive_groups(string $userobjectid): ?array {
        $endpoint = "users/$userobjectid/getMemberGroups";
        return $this->paginatedapicall(
            'post',
            $endpoint,
            [],
            ['value' => null],
            false,
            json_encode(['securityEnabledOnly' => false])
        );
    }

    /**
     * Get user teams by passing user AD id
     *
     * @param string $userobjectid - user AD id
     * @return array
     * @throws moodle_exception
     */
    public function get_user_teams(string $userobjectid): array {
        $endpoint = "users/$userobjectid/joinedTeams";
        return $this->paginatedapicall('get', $endpoint);
    }

    /**
     * Get user objects by passing user AD id
     *
     * @param string $userobjectid - user AD id
     * @param bool $securityenabledonly - return only secure groups
     * @return array
     * @throws moodle_exception
     */
    public function get_user_objects(string $userobjectid, bool $securityenabledonly = true): array {
        $endpoint = "users/$userobjectid/getMemberObjects";
        $data = ['securityEnabledOnly' => $securityenabledonly];
        return $this->paginatedapicall('post', $endpoint, [], ['value' => null], false, json_encode($data));
    }

    /**
     * Get directory objects by passing objects ids.
     *
     * @param array $ids - objects ids which data should be returned
     * @param string|null $types - collection of resource types that specifies the set of resource collections to search (optional).
     * @return array|null
     * @throws moodle_exception
     */
    public function get_directory_objects(array $ids, ?string $types = null): ?array {
        $endpoint = "directoryObjects/getByIds";
        $data = ['ids' => $ids];
        if (!empty($types)) {
            $data['types'] = $types;
        }

        $response = $this->apicall('post', $endpoint, json_encode($data));
        $result = $this->process_apicall_response($response, ['value' => null]);
        return $result['value'];
    }

    /**
     * Extract a parameter value from a URL.
     *
     * @param string $link A URL.
     * @param string $param Parameter name.
     * @return string|null The extracted deltalink value, or null if none found.
     */
    protected function extract_param_from_link(string $link, string $param): ?string {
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
     * Process recently deleted users with a callback, streaming to avoid memory overhead.
     *
     * Calls the callback for each batch of deleted users from the API, allowing processing
     * without loading all deleted users into memory at once.
     *
     * @param callable $callback Function called with array of deleted user objects from each API page.
     * @return void
     * @throws moodle_exception
     */
    public function process_deleted_users_batched(callable $callback): void {
        $odataqueries = ['$top' => (string)self::GRAPH_API_BATCH_SIZE];

        $pagehandler = function (array $result) use ($callback): int {
            if (!empty($result['value']) && is_array($result['value'])) {
                $callback($result['value']);
                return count($result['value']);
            }
            return 0;
        };

        $this->execute_odata_paginated('/directory/deleteditems/Microsoft.Graph.User', $odataqueries, $pagehandler);
    }

    /**
     * Get a user by the user's userPrincipalName
     *
     * @param string $upn The user's userPrincipalName
     * @return array Array of user data.
     * @throws moodle_exception
     */
    public function get_user_by_upn(string $upn): array {
        $endpoint = '/users/' . rawurlencode($upn);
        $response = $this->apicall('get', $endpoint);
        $expectedparams = ['id' => null, 'userPrincipalName' => null];
        return $this->process_apicall_response($response, $expectedparams);
    }

    /**
     * Get a list of the user's o365 calendars.
     *
     * @param string $upn The user's userPrincipalName
     * @return array|null Returned response
     * @throws moodle_exception
     */
    public function get_calendars(string $upn): ?array {
        $endpoint = '/users/' . $upn . '/calendars';

        return $this->paginatedapicall('get', $endpoint, [], ['value' => null], false, '', [], '$skip');
    }

    /**
     * Create a new calendar in the user's o365 calendars.
     *
     * @param string $name The calendar's title.
     * @param string $upn User's userPrincipalName
     * @return array|null Returned response, or null if error.
     * @throws moodle_exception
     */
    public function create_calendar(string $name, string $upn): ?array {
        $calendardata = json_encode(['name' => $name]);
        $response = $this->apicall('post', '/users/' . $upn . '/calendars', $calendardata);
        $expectedparams = ['id' => null];
        $return = $this->process_apicall_response($response, $expectedparams);
        if (!isset($return['Id']) && isset($return['id'])) {
            $return['Id'] = $return['id'];
        }

        if (!isset($return['Name']) && isset($return['name'])) {
            $return['Name'] = $return['name'];
        }

        return $return;
    }

    /**
     * Update a existing o365 calendar.
     *
     * @param string $calendearid The calendar's title.
     * @param array $updated Array of updated information. Keys are 'name'.
     * @param string $upn user's userPrincipalName
     * @return array|null Returned response, or null if error.
     * @throws moodle_exception
     */
    public function update_calendar(string $calendearid, array $updated, string $upn): ?array {
        if (empty($calendearid) || empty($updated)) {
            return [];
        }

        $updateddata = [];
        if (!empty($updated['name'])) {
            $updateddata['name'] = $updated['name'];
        }

        $updateddata = json_encode($updateddata);
        $response = $this->apicall('patch', '/users/' . $upn . '/calendars/' . $calendearid, $updateddata);
        $expectedparams = ['id' => null];
        return $this->process_apicall_response($response, $expectedparams);
    }

    /**
     * Create a new event in the user's o365 calendar.
     *
     * @param string $subject The event's title/subject.
     * @param string $body The event's body/description.
     * @param int $starttime The timestamp when the event starts.
     * @param int $endtime The timestamp when the event ends.
     * @param array $attendees Array of moodle user objects that are attending the event.
     * @param array $other Other parameters to include.
     * @param string|null $calendarid The o365 ID of the calendar to create the event in.
     * @param string $upn user's userPrincipalName
     * @return array|null Returned response, or null if error.
     * @throws moodle_exception
     */
    public function create_event(
        string $subject,
        string $body,
        int $starttime,
        int $endtime,
        array $attendees,
        array $other,
        ?string $calendarid,
        string $upn
    ): ?array {
        $eventdata = [
            'subject' => $subject,
            'body' => [
                'contentType' => 'HTML',
                'content' => $body,
            ],
            'start' => [
                'dateTime' => date('c', $starttime),
                'timeZone' => date('T', $starttime),
            ],
            'end' => [
                'dateTime' => date('c', $endtime),
                'timeZone' => date('T', $endtime),
            ],
            'attendees' => [],
            'responseRequested' => false, // Sets meeting appears as accepted.
        ];
        foreach ($attendees as $attendee) {
            $eventdata['attendees'][] = [
                'EmailAddress' => [
                    'Address' => $attendee->email,
                    'Name' => $attendee->firstname . ' ' . $attendee->lastname,
                ],
                'type' => 'Resource',
            ];
        }

        $eventdata = array_merge($eventdata, $other);
        $eventdata = json_encode($eventdata);
        $endpoint = (!empty($calendarid)) ? '/users/' . $upn . '/calendars/' . $calendarid . '/events' :
            '/users/' . $upn . '/calendar/events';
        $response = $this->apicall('post', $endpoint, $eventdata);
        $expectedparams = ['id' => null];
        $return = $this->process_apicall_response($response, $expectedparams);
        if (!isset($return['Id']) && isset($return['id'])) {
            $return['Id'] = $return['id'];
        }

        return $return;
    }

    /**
     * Create a new event in the course group's o365 calendar.
     *
     * @param string $subject The event's title/subject.
     * @param string $body The event's body/description.
     * @param int $starttime The timestamp when the event starts.
     * @param int $endtime The timestamp when the event ends.
     * @param array $attendees Array of moodle user objects that are attending the event.
     * @param array $other Other parameters to include.
     * @param string $calendarid The o365 ID of the calendar to create the event in.
     * @return array|null Returned response, or null if error.
     * @throws moodle_exception
     */
    public function create_group_event(
        string $subject,
        string $body,
        int $starttime,
        int $endtime,
        array $attendees,
        array $other = [],
        $calendarid = null
    ) {
        $eventdata = [
            'subject' => $subject,
            'body' => [
                'contentType' => 'HTML',
                'content' => $body,
            ],
            'start' => [
                'dateTime' => date('c', $starttime),
                'timeZone' => date('T', $starttime),
            ],
            'end' => [
                'dateTime' => date('c', $endtime),
                'timeZone' => date('T', $endtime),
            ],
            'attendees' => [],
        ];
        foreach ($attendees as $attendee) {
            $eventdata['attendees'][] = [
                'emailAddress' => [
                    'address' => $attendee->email,
                    'name' => $attendee->firstname . ' ' . $attendee->lastname,
                ],
                'type' => 'resource',
            ];
        }

        $eventdata = array_merge($eventdata, $other);
        $eventdata = json_encode($eventdata);
        $endpoint = "/groups/{$calendarid}/calendar/events";
        $response = $this->apicall('post', $endpoint, $eventdata);
        $expectedparams = ['id' => null];
        $return = $this->process_apicall_response($response, $expectedparams);
        if (!isset($return['Id']) && isset($return['id'])) {
            $return['Id'] = $return['id'];
        }

        return $return;
    }

    /**
     * Get a list of events.
     *
     * @param string $calendarid The calendar ID to get events from. If empty, primary calendar used.
     * @param string $since datetime date('c') to get events since.
     * @param string $upn user's userPrincipalName
     * @return array Array of events.
     * @throws moodle_exception
     */
    public function get_events(string $calendarid, string $since, string $upn): array {
        core_date::set_default_server_timezone();
        $endpoint = (!empty($calendarid)) ? '/users/' . $upn . '/calendars/' . $calendarid . '/events' :
            '/users/' . $upn . '/calendar/events';

        $odataqueries = [];
        if (!empty($since)) {
            // Pass datetime in UTC, regardless of Moodle timezone setting.
            $sincedt = new DateTime('@' . $since);
            $since = urlencode($sincedt->format('Y-m-d\TH:i:s\Z'));
            $odataqueries['$filter'] = 'CreatedDateTime%20ge%20' . $since;
        }

        return $this->paginatedapicall('get', $endpoint, $odataqueries, ['value' => null], false, '', [], '$skip');
    }

    /**
     * Update an event.
     *
     * @param string $outlookeventid The event ID in o365 outlook.
     * @param array $updated Array of updated information. Keys are 'subject', 'body', 'starttime', 'endtime', and 'attendees'.
     * @param string $owner user's userPrincipalName or group object id
     * @param string $scope 'user' or 'group'
     * @return array|null Returned response, or null if error.
     * @throws moodle_exception
     */
    public function update_event(string $outlookeventid, array $updated, string $owner, string $scope = 'user'): ?array {
        if (empty($outlookeventid) || empty($updated)) {
            return [];
        }

        $updateddata = [];
        if (!empty($updated['subject'])) {
            $updateddata['subject'] = $updated['subject'];
        }

        if (!empty($updated['body'])) {
            $updateddata['body'] = ['contentType' => 'HTML', 'content' => $updated['body']];
        }

        if (!empty($updated['starttime'])) {
            $updateddata['start'] =
                ['dateTime' => date('c', $updated['starttime']), 'timeZone' => date('T', $updated['starttime'])];
        }

        if (!empty($updated['endtime'])) {
            $updateddata['end'] = ['dateTime' => date('c', $updated['endtime']), 'timeZone' => date('T', $updated['endtime'])];
        }

        if (!empty($updated['responseRequested'])) {
            $updateddata['responseRequested'] = $updated['responseRequested'];
        }

        if (isset($updated['attendees'])) {
            $updateddata['attendees'] = [];
            foreach ($updated['attendees'] as $attendee) {
                $updateddata['attendees'][] =
                    ['emailAddress' => ['address' => $attendee->email, 'name' => $attendee->firstname . ' ' . $attendee->lastname],
                        'type' => 'resource'];
            }
        }

        $path = $scope === 'group'
                ? '/groups/' . $owner . '/events/' . $outlookeventid
                : '/users/' . $owner . '/events/' . $outlookeventid;

        $response = $this->apicall('patch', $path, json_encode($updateddata));
        $expectedparams = ['id' => null];
        return $this->process_apicall_response($response, $expectedparams);
    }

    /**
     * Delete an event.
     *
     * @param string $outlookeventid The event ID in o365 outlook.
     * @param string $owner user's userPrincipalName or group object id
     * @param string $scope 'user' or 'group'
     * @return bool True if the event was deleted, false if it wasn't found (there's nothing left to delete).
     * @throws moodle_exception If Microsoft refuses the request, for example when a group calendar event is
     *                          deleted with a token that isn't a user's own.
     */
    public function delete_event(string $outlookeventid, string $owner, string $scope = 'user'): bool {
        if (!empty($outlookeventid)) {
            $path = $scope === 'group'
                ? '/groups/' . $owner . '/events/' . $outlookeventid
                : '/users/' . $owner . '/events/' . $outlookeventid;

            $response = $this->apicall('delete', $path);

            $httpcode = $this->httpclient->info['http_code'] ?? 0;
            if ($httpcode == 404) {
                return false;
            }

            if ($httpcode >= 400) {
                // Throws with Microsoft's error message if the response has one.
                $this->process_apicall_response($response, ['id' => null]);
                throw new moodle_exception('erroro365apibadcall', 'local_o365');
            }
        }

        return true;
    }

    /**
     * Get the iCalUId and attendees of an event.
     *
     * @param string $outlookeventid The event ID in o365 outlook.
     * @param string $owner user's userPrincipalName or group object id
     * @param string $scope 'user' or 'group'
     * @return array|null The event's 'iCalUId' and 'attendees', or null if error.
     * @throws moodle_exception
     */
    public function get_event_attendee_info(string $outlookeventid, string $owner, string $scope = 'user'): ?array {
        $path = $scope === 'group'
            ? '/groups/' . $owner . '/events/' . $outlookeventid
            : '/users/' . $owner . '/events/' . $outlookeventid;

        $response = $this->apicall('get', $path . '?$select=iCalUId,attendees');
        return $this->process_apicall_response($response, ['iCalUId' => null]);
    }

    /**
     * Delete a user's own copy of a meeting, identified by the meeting's iCalUId, from their calendar.
     *
     * Used after a user is removed as an attendee of a shared event: Outlook leaves them a "Canceled" copy of
     * the meeting, which this removes.
     *
     * @param string $upn user's userPrincipalName
     * @param string $icaluid The meeting's iCalUId.
     * @return int The number of copies deleted.
     * @throws moodle_exception
     */
    public function delete_event_copies_by_icaluid(string $upn, string $icaluid): int {
        $filter = rawurlencode('iCalUId eq \'' . str_replace('\'', '\'\'', $icaluid) . '\'');
        $response = $this->apicall('get', '/users/' . $upn . '/events?$select=id&$filter=' . $filter);
        $result = $this->process_apicall_response($response, ['value' => null]);

        $deleted = 0;
        foreach ($result['value'] as $copy) {
            if (!empty($copy['id'])) {
                $this->delete_event($copy['id'], $upn);
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Create a file.
     *
     * @param string $parentid
     * @param string $filename
     * @param string $content
     * @param string $contenttype
     * @param string $o365userid
     * @return array|null
     * @throws moodle_exception
     */
    public function create_file(
        string $parentid,
        string $filename,
        string $content,
        string $contenttype,
        string $o365userid
    ): ?array {
        $filename = rawurlencode($filename);
        if (!empty($parentid)) {
            $endpoint = "/users/$o365userid/drive/items/$parentid:/$filename:/content";
        } else {
            $endpoint = "/users/$o365userid/drive/items/root:/$filename:/content";
        }

        $fileresponse = $this->apicall('put', $endpoint, ['file' => $content], ['contenttype' => $contenttype]);
        $expectedparams = ['id' => null];
        return $this->process_apicall_response($fileresponse, $expectedparams);
    }

    /**
     * List a user's files.
     *
     * @param string $parentid The parent id to use.
     * @param string $o365userid user's Office 365 account object ID
     * @param string $skiptoken
     * @return array|null Returned response, or null if error.
     * @throws moodle_exception
     */
    public function get_user_files(string $parentid, string $o365userid, string $skiptoken = ''): ?array {
        if (!empty($parentid) && $parentid !== '/') {
            $endpoint = "/users/$o365userid/drive/items/$parentid/children";
        } else {
            $endpoint = "/users/$o365userid/drive/root/children";
        }

        $odataqueries = [];
        if (empty($skiptoken) || !is_string($skiptoken)) {
            $skiptoken = '';
        }

        if (!empty($skiptoken)) {
            $odataqueries[] = '$skiptoken=' . $skiptoken;
        }

        if (!empty($odataqueries)) {
            $endpoint .= '?' . implode('&', $odataqueries);
        }

        $response = $this->apicall('get', $endpoint);

        $expectedparams = ['value' => null];
        return $this->process_apicall_response($response, $expectedparams);
    }

    /**
     * Get the files trending around the signed in user, using the insights api.
     *
     * Needs the user's own token (delegated permission), the api does not support application permissions. Each item
     * has a resourceVisualization (title, type, ...) and a resourceReference (webUrl, id, type), where the id is the
     * path of the drive item, usable with get_file_data().
     *
     * @param string $skiptoken Token of the next page, from the previous response's @odata.nextLink.
     * @param int $skip Number of items to skip, for a next page that is given as $skip instead of a token.
     * @return array|null Returned response, or null if error.
     * @throws moodle_exception
     */
    public function get_trending_files(string $skiptoken = '', int $skip = 0): ?array {
        $endpoint = '/me/insights/trending';

        if ($skiptoken !== '') {
            $endpoint .= '?$skiptoken=' . rawurlencode($skiptoken);
        } else if ($skip > 0) {
            $endpoint .= '?$skip=' . $skip;
        }

        $response = $this->apicall('get', $endpoint);
        $expectedparams = ['value' => null];

        return $this->process_apicall_response($response, $expectedparams);
    }

    /**
     * Get a file's data by its file information.
     *
     * @param string $fileinfo The file's drive id and file id.
     * @return array|null The file's content.
     * @throws moodle_exception
     */
    public function get_file_data(string $fileinfo): ?array {
        $response = $this->apicall('get', "/$fileinfo");
        $expectedparams = ['id' => null];
        return $this->process_apicall_response($response, $expectedparams);
    }

    /**
     * Get the data of multiple files by their file information, using batch requests.
     * Microsoft Graph allows up to 20 requests per batch.
     *
     * @param array $fileinfos Array of file information strings, as accepted by get_file_data() (for example
     *                         "drives/{drive id}/items/{item id}").
     * @return array Associative array keyed by the requested file information. Each value is the file's data array,
     *               or null if it could not be read (not found, no access, or the batch request failed).
     */
    public function get_files_data_batch(array $fileinfos): array {
        $results = [];
        $chunks = array_chunk(array_values(array_unique($fileinfos)), 20); // Max 20 requests per batch.

        foreach ($chunks as $chunk) {
            $batchrequests = [];
            $idtofileinfomap = [];

            // Pre-initialise every file to null, so a file missing from the batch response counts as not readable.
            foreach ($chunk as $index => $fileinfo) {
                $results[$fileinfo] = null;
                $requestid = (string) ($index + 1);
                $idtofileinfomap[$requestid] = $fileinfo;
                $batchrequests[] = [
                    'id' => $requestid,
                    'method' => 'GET',
                    'url' => '/' . $fileinfo,
                ];
            }

            try {
                $response = $this->apicall('post', '/$batch', json_encode(['requests' => $batchrequests]));
                $batchresponse = $this->process_apicall_response($response, ['responses' => null]);
            } catch (moodle_exception $e) {
                debugging('Batch file request failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
                continue;
            }

            if (empty($batchresponse['responses']) || !is_array($batchresponse['responses'])) {
                continue;
            }

            foreach ($batchresponse['responses'] as $individualresponse) {
                $requestid = $individualresponse['id'] ?? null;
                if ($requestid === null || !isset($idtofileinfomap[$requestid])) {
                    continue;
                }

                if (($individualresponse['status'] ?? null) === 200 && !empty($individualresponse['body']['id'])) {
                    $results[$idtofileinfomap[$requestid]] = $individualresponse['body'];
                }
            }
        }

        return $results;
    }

    /**
     * Get a file's content by its pre-authenticated download URL.
     *
     * This method should be used for Microsoft Graph download URLs (e.g., @microsoft.graph.downloadUrl)
     * which are pre-authenticated and should NOT include OAuth Bearer tokens.
     *
     * Security: This method validates that the URL is from a trusted Microsoft domain before downloading.
     *
     * @param string $url The pre-authenticated download URL from Microsoft Graph.
     * @return string The file's content.
     * @throws moodle_exception If the URL is not from a trusted Microsoft domain.
     */
    public function get_file_by_url_unauthenticated(string $url): string {
        // Security: Validate URL is from Microsoft Graph domain.
        $alloweddomains = [
            'graph.microsoft.com',
            'microsoftgraph.chinacloudapi.cn',
            '*.sharepoint.com',
            '*.sharepoint.cn',
        ];

        $parsedurl = parse_url($url);
        if (empty($parsedurl['host'])) {
            throw new moodle_exception('errorwhiledownload', 'repository_office365');
        }

        $isallowed = false;
        foreach ($alloweddomains as $domain) {
            if (strpos($domain, '*') === 0) {
                // Wildcard domain (e.g., *.sharepoint.com).
                $suffix = substr($domain, 1); // Remove the *.
                if (substr($parsedurl['host'], -strlen($suffix)) === $suffix) {
                    $isallowed = true;
                    break;
                }
            } else {
                // Exact domain match.
                if ($parsedurl['host'] === $domain) {
                    $isallowed = true;
                    break;
                }
            }
        }

        if (!$isallowed) {
            utils::debug('Attempted to download file from untrusted domain.', __METHOD__, ['url' => $url]);
            throw new moodle_exception('errorwhiledownload', 'repository_office365');
        }

        // Download without OAuth Bearer token (download URLs are pre-authenticated).
        $curl = new \curl();
        $options = ['timeout' => 60, 'followlocation' => true, 'maxredirs' => 5];
        $result = $curl->get($url, [], $options);

        if ($result === false) {
            throw new moodle_exception('errorwhiledownload', 'repository_office365');
        }

        return $result;
    }

    /**
     * Get a file's metadata by its file ID.
     *
     * @param string $fileid The file's ID.
     * @param string $o365userid user's Microsoft 365 account object ID
     * @return array|null The file's metadata.
     * @throws moodle_exception
     */
    public function get_file_metadata(string $fileid, string $o365userid): ?array {
        $response = $this->apicall('get', "/users/$o365userid/drive/items/$fileid");
        $expectedparams = ['id' => null];
        return $this->process_apicall_response($response, $expectedparams);
    }

    /**
     * Get a file's content by its file id.
     *
     * @param string $fileid The file's ID.
     * @param string $o365userid user's Microsoft 365 account object ID
     * @return string The file's content.
     */
    public function get_file_by_id(string $fileid, string $o365userid): string {
        return $this->apicall('get', "/users/$o365userid/drive/items/$fileid/content");
    }

    /**
     * Get information on the current application.
     *
     * @return array|null Array of application information, or null if failure.
     * @throws moodle_exception
     */
    public function get_application_info(): ?array {
        $oidcconfig = get_config('auth_oidc');
        $endpoint = '/applications/?$filter=appId%20eq%20\'' . $oidcconfig->clientid . '\'';
        $response = $this->apicall('get', $endpoint);
        $expectedparams = ['value' => null];
        return $this->process_apicall_response($response, $expectedparams);
    }

    /**
     * Get information on the current application.
     *
     * @return array|null Array of application information, or null if failure.
     * @throws moodle_exception
     */
    public function get_application_serviceprincipal_info(): ?array {
        $oidcconfig = get_config('auth_oidc');
        $endpoint = '/servicePrincipals/?$filter=appId%20eq%20\'' . $oidcconfig->clientid . '\'';
        $response = $this->apicall('get', $endpoint);
        $expectedparams = ['value' => null];
        return $this->process_apicall_response($response, $expectedparams);
    }

    /**
     * Get the service principal object for the Microsoft Graph API.
     *
     * @return array|null Array representing service principal object.
     * @throws moodle_exception
     */
    public function get_unified_api_serviceprincipal_info(): ?array {
        static $response = null;
        if (empty($response)) {
            $graphperms = $this->get_required_permissions('graph');
            $endpoint = '/servicePrincipals?$filter=appId%20eq%20\'' . $graphperms['appId'] . '\'';
            $response = $this->apicall('get', $endpoint);
            $expectedparams = ['value' => null];
            $response = $this->process_apicall_response($response, $expectedparams);
        }

        return $response;
    }

    /**
     * Get all available permissions for the Microsoft Graph API.
     *
     * @return array|null Array of available permissions, include descriptions and keys.
     */
    public function get_available_permissions(): ?array {
        $svc = $this->get_unified_api_serviceprincipal_info();
        if (empty($svc) || !is_array($svc)) {
            return null;
        }

        if (!isset($svc['value']) || !isset($svc['value'][0])) {
            return null;
        }

        if (isset($svc['value'][0]['oauth2PermissionScopes'])) {
            return $svc['value'][0]['oauth2PermissionScopes'];
        } else if (isset($svc['value'][0]['oauth2Permissions'])) {
            return $svc['value'][0]['oauth2Permissions'];
        } else if (isset($svc['value'][0]['publishedPermissionScopes'])) {
            return $svc['value'][0]['publishedPermissionScopes'];
        } else {
            return null;
        }
    }

    /**
     * Get all available app-only permissions for the graph api.
     *
     * @return array Array of available app-only permissions, indexed by permission name.
     */
    public function get_graph_available_apponly_permissions(): array {
        // Get list of permissions and associated IDs.
        $graphsp = $this->get_unified_api_serviceprincipal_info();
        $graphsp = $graphsp['value'][0];
        $graphperms = [];
        foreach ($graphsp['appRoles'] as $perm) {
            $graphperms[$perm['value']] = $perm;
        }

        return $graphperms;
    }

    /**
     * Get currently configured app-only permissions for the graph api.
     *
     * @return array Array of current app-only permissions, indexed by permission name.
     * @throws moodle_exception
     */
    public function get_graph_current_apponly_permissions(): array {
        // Get available permissions.
        $graphsp = $this->get_unified_api_serviceprincipal_info();
        $graphsp = $graphsp['value'][0];
        $graphappid = $graphsp['appId'];
        $graphperms = [];
        foreach ($graphsp['appRoles'] as $perm) {
            $graphperms[$perm['id']] = $perm;
        }

        // Get a list of configured permissions for the graph api within the client application.
        $appinfo = $this->get_application_info();
        $appinfo = $appinfo['value'][0];
        $graphresource = null;
        foreach ($appinfo['requiredResourceAccess'] as $requiredresource) {
            if ($requiredresource['resourceAppId'] === $graphappid) {
                $graphresource = $requiredresource;
                break;
            }
        }

        if (empty($graphresource)) {
            throw new moodle_exception('errorunabletofindgraphapi', 'local_o365');
        }

        // Translate to permission information.
        $currentperms = [];
        foreach ($graphresource['resourceAccess'] as $requiredresource) {
            if ($requiredresource['type'] === 'Role') {
                if (isset($graphperms[$requiredresource['id']])) {
                    $perminfo = $graphperms[$requiredresource['id']];
                    $currentperms[$perminfo['value']] = $perminfo;
                }
            }
        }

        return $currentperms;
    }

    /**
     * Get information on the current application.
     *
     * @param string $resourceid
     * @return array|null Array of application information, or null if failure.
     * @throws moodle_exception
     */
    public function get_permission_grants(string $resourceid = ''): ?array {
        $appinfo = $this->get_application_serviceprincipal_info();
        if (empty($appinfo) || !is_array($appinfo)) {
            return null;
        }

        if (!isset($appinfo['value']) || !isset($appinfo['value'][0]) || !isset($appinfo['value'][0]['id'])) {
            return null;
        }

        $appobjectid = $appinfo['value'][0]['id'];
        $endpoint = '/oauth2PermissionGrants?$filter=clientId%20eq%20\'' . $appobjectid . '\'';
        if (!empty($resourceid)) {
            $endpoint .= '%20and%20resourceId%20eq%20\'' . $resourceid . '\'';
        }

        $response = $this->apicall('get', $endpoint);
        return $this->process_apicall_response($response);
    }

    /**
     * Get currently assigned permissions for the Microsoft Graph API.
     *
     * @return array|null Array of permission keys.
     */
    public function get_unified_api_permissions(): ?array {
        $apiinfo = $this->get_unified_api_serviceprincipal_info();
        if (empty($apiinfo) || !is_array($apiinfo)) {
            return null;
        }

        if (!isset($apiinfo['value']) || !isset($apiinfo['value'][0]) || !isset($apiinfo['value'][0]['id'])) {
            return null;
        }

        $apiobjectid = $apiinfo['value'][0]['id'];
        $permgrants = $this->get_permission_grants($apiobjectid);
        if (empty($permgrants) || !is_array($permgrants)) {
            return null;
        }

        if (!isset($permgrants['value']) || !isset($permgrants['value'][0]) || !isset($permgrants['value'][0]['scope'])) {
            return null;
        }

        return explode(' ', $permgrants['value'][0]['scope']);
    }

    /**
     * Get an array of the required delegated permissions for the graph api.
     *
     * @return array Array of required delegated permissions.
     */
    public function get_graph_required_permissions(): array {
        $allperms = $this->get_required_permissions();
        if (isset($allperms['graph'])) {
            return $allperms['graph']['requiredDelegatedPermissionsUsingAppPermissions'];
        } else {
            return [];
        }
    }

    /**
     * Get required app-only permissions for the graph api.
     *
     * @return array Array of required application permissions.
     */
    public function get_graph_required_apponly_permissions(): array {
        $allperms = $this->get_required_permissions();
        if (isset($allperms['graph'])) {
            return $allperms['graph']['requiredAppPermissions'];
        } else {
            return [];
        }
    }

    /**
     * Get the app-only permissions for the graph api that an admin has granted consent to for the application.
     *
     * The permissions on the application registration are only what the application asks for. Microsoft only puts a
     * permission in the application's tokens once an admin has granted consent to it.
     *
     * @return array|null The names of the granted permissions as keys, or null if they could not be read.
     */
    public function get_graph_granted_apponly_permissions(): ?array {
        try {
            $appserviceprincipal = $this->get_application_serviceprincipal_info();
            $graphserviceprincipal = $this->get_unified_api_serviceprincipal_info();
            if (empty($appserviceprincipal['value'][0]['id']) || empty($graphserviceprincipal['value'][0]['id'])) {
                return null;
            }

            $graphserviceprincipalid = $graphserviceprincipal['value'][0]['id'];
            $roles = [];
            foreach ($graphserviceprincipal['value'][0]['appRoles'] as $role) {
                $roles[$role['id']] = $role['value'];
            }

            $assignments = $this->paginatedapicall(
                'get',
                '/servicePrincipals/' . $appserviceprincipal['value'][0]['id'] . '/appRoleAssignments'
            );
        } catch (moodle_exception $e) {
            \local_o365\utils::debug($e->getMessage(), __METHOD__, $e);
            return null;
        }

        $granted = [];
        foreach ($assignments as $assignment) {
            if (($assignment['resourceId'] ?? '') === $graphserviceprincipalid && isset($roles[$assignment['appRoleId'] ?? ''])) {
                $granted[$roles[$assignment['appRoleId']]] = true;
            }
        }

        return $granted;
    }

    /**
     * Check application Graph API permissions.
     *
     * @return array
     */
    public function check_graph_apponly_permissions(): array {
        $this->token->refresh();

        return $this->find_missing_apponly_permissions(
            $this->get_graph_required_apponly_permissions(),
            $this->get_graph_current_apponly_permissions(),
            $this->get_graph_available_apponly_permissions(),
            $this->get_graph_granted_apponly_permissions()
        );
    }

    /**
     * Work out which required app-only permissions are missing from the application, or haven't had consent granted.
     *
     * @param array $requiredperms The required permissions, each with a list of permissions that are as good.
     * @param array $currentperms The permissions on the application registration, by name.
     * @param array $availableperms The permissions Microsoft Graph offers, by name.
     * @param array|null $grantedperms The permissions that have been granted consent, by name, or null if not known. Consent
     *                                 isn't checked if it isn't known.
     * @return array The permissions that are missing, with a description of what's wrong with each as the value.
     */
    public function find_missing_apponly_permissions(
        array $requiredperms,
        array $currentperms,
        array $availableperms,
        ?array $grantedperms = null
    ): array {
        $missingperms = [];
        $notgrantedperms = [];

        foreach ($requiredperms as $requiredperm => $alternativeperms) {
            $acceptableperms = array_merge([$requiredperm], $alternativeperms);
            $configuredperms = array_filter($acceptableperms, function ($perm) use ($currentperms) {
                return array_key_exists($perm, $currentperms);
            });

            if (!$configuredperms) {
                $missingperms[] = $requiredperm;
            } else if ($grantedperms !== null && !array_intersect($configuredperms, array_keys($grantedperms))) {
                $notgrantedperms[] = $requiredperm;
            }
        }

        if (empty($missingperms) && empty($notgrantedperms)) {
            return [];
        }

        // Assemble friendly names for permissions. App roles have a "displayName", whereas delegated permissions have an
        // "adminConsentDisplayName".
        $permnames = [];
        foreach ($availableperms as $perminfo) {
            $displayname = $perminfo['displayName'] ?? $perminfo['adminConsentDisplayName'] ?? null;
            if (!isset($perminfo['value']) || $displayname === null) {
                continue;
            }

            $permnames[$perminfo['value']] = $displayname;
        }

        $missingpermsreturn = [];
        foreach ($missingperms as $missingperm) {
            $missingpermsreturn[$missingperm] = (isset($permnames[$missingperm])) ? $permnames[$missingperm] : $missingperm;
        }

        foreach ($notgrantedperms as $notgrantedperm) {
            $name = (isset($permnames[$notgrantedperm])) ? $permnames[$notgrantedperm] : $notgrantedperm;
            $missingpermsreturn[$notgrantedperm] = $name . ' (' . get_string('settings_verifysetup_notgranted', 'local_o365') . ')';
        }

        return $missingpermsreturn;
    }

    /**
     * Check whether all required permissions are present.
     *
     * @return array|null Array of missing permissions, permission key as array key, human-readable name as values.
     */
    public function check_graph_delegated_permissions(): ?array {
        $this->token->refresh();
        $currentperms = $this->get_unified_api_permissions();
        $requiredperms = $this->get_graph_required_permissions();
        $availableperms = $this->get_available_permissions();

        if ($currentperms === null || $availableperms === null) {
            return null;
        }

        $missingperms = [];

        foreach ($requiredperms as $requiredperm => $alternativeperms) {
            $haspermission = false;
            if (in_array($requiredperm, $currentperms)) {
                $haspermission = true;
            } else {
                foreach ($alternativeperms as $alternativeperm) {
                    if (in_array($alternativeperm, $currentperms)) {
                        $haspermission = true;
                        break;
                    }
                }
            }

            if (!$haspermission) {
                $missingperms[] = $requiredperm;
            }
        }

        if (empty($missingperms)) {
            return [];
        }

        // Assemble friendly names for permissions.
        $permnames = [];
        foreach ($availableperms as $perminfo) {
            if (!isset($perminfo['value']) || !isset($perminfo['adminConsentDisplayName'])) {
                continue;
            }

            $permnames[$perminfo['value']] = $perminfo['adminConsentDisplayName'];
        }

        $missingpermsreturn = [];
        foreach ($missingperms as $missingperm) {
            $missingpermsreturn[$missingperm] = (isset($permnames[$missingperm])) ? $permnames[$missingperm] : $missingperm;
        }

        return $missingpermsreturn;
    }

    /**
     * Check whether binary data begins with a known image file-format magic signature.
     *
     * Checking the first few magic bytes is orders of magnitude faster than running a
     * regex over potentially megabytes of photo data, and also provides stronger semantic
     * validation that the payload is actually an image rather than an error response body.
     *
     * Recognised formats: JPEG, PNG, GIF87a/GIF89a, WebP.
     *
     * @param string $data Raw binary data to inspect.
     * @return bool True when $data starts with a recognised image magic signature.
     */
    private function is_valid_photo_binary(string $data): bool {
        if (strlen($data) < 3) {
            return false;
        }
        $header = substr($data, 0, 12);
        // JPEG: FF D8 FF.
        if (str_starts_with($header, "\xFF\xD8\xFF")) {
            return true;
        }
        // PNG: 89 50 4E 47 0D 0A 1A 0A.
        if (str_starts_with($header, "\x89PNG\r\n\x1a\n")) {
            return true;
        }
        // GIF87a / GIF89a.
        if (str_starts_with($header, 'GIF87a') || str_starts_with($header, 'GIF89a')) {
            return true;
        }
        // WebP: RIFF????WEBP (bytes 0-3 are RIFF, bytes 8-11 are WEBP).
        if (str_starts_with($header, 'RIFF') && substr($header, 8, 4) === 'WEBP') {
            return true;
        }
        return false;
    }

    /**
     * Get a users photo.
     *
     * @param string $user User to retrieve photo.
     * @return string Returned binary photo data.
     * @throws moodle_exception
     */
    public function get_photo(string $user) {
        $photo = $this->apicall('get', "/users/$user/photo/\$value");

        // Process responses.
        if ($this->check_expected_http_code(['200'])) {
            // Successful response.
            // Return value needs to be binary.
            if ($this->is_valid_photo_binary($photo)) {
                // Return value is a valid photo.
                return $photo;
            } else {
                // Return value isn't a valid photo.
                utils::debug('Invalid photo received', __METHOD__, $photo);
                throw new moodle_exception('erroro365badphoto', 'local_o365');
            }
        } else if ($this->check_expected_http_code(['404'])) {
            // No photo found.
            utils::debug('No photo found', __METHOD__, $photo);
            throw new moodle_exception('erroro365nophoto', 'local_o365');
        } else {
            // Unexpected response.
            utils::debug('Unexpected response', __METHOD__, $photo);
            throw new moodle_exception('erroro365apibadcall', 'local_o365');
        }
    }

    /**
     * Create readonly link for onedrive file.
     *
     * @param string $fileid onedrive file id.
     * @param string $o365userid
     * @return string Readonly file url.
     * @throws moodle_exception
     */
    public function get_sharing_link(string $fileid, string $o365userid): string {
        $params = ['type' => 'view', 'scope' => 'organization'];
        $apiresponse = $this->apicall('post', "/users/$o365userid/drive/items/$fileid/createLink", json_encode($params));
        $response = $this->process_apicall_response($apiresponse);
        return $response['link']['webUrl'];
    }

    /**
     * Upload a file to OneDrive using createUploadSession API.
     *
     * @param string $o365userid The user's O365 user ID.
     * @param string $filepath The local path to the file to upload.
     * @param string $filename The name of the new file.
     * @param string $parentid The parent folder ID (optional, defaults to root).
     * @return string The uploaded file's ID.
     * @throws moodle_exception
     */
    public function upload_file_with_session(
        string $o365userid,
        string $filepath,
        string $filename,
        string $parentid = ''
    ): string {
        // Create upload session.
        $endpoint = "/users/$o365userid/drive/";
        if (!empty($parentid)) {
            $endpoint .= "items/$parentid:/" . urlencode($filename) . ":/createUploadSession";
        } else {
            $endpoint .= "root:/" . urlencode($filename) . ":/createUploadSession";
        }

        $behaviour = ['item' => ['@microsoft.graph.conflictBehavior' => 'rename']];
        $sessionresponse = $this->apicall('post', $endpoint, json_encode($behaviour));
        $session = $this->process_apicall_response($sessionresponse, ['uploadUrl' => null]);

        if (empty($session['uploadUrl'])) {
            throw new moodle_exception('errorwhilesharing', 'repository_office365');
        }

        // Upload the file content.
        $filesize = filesize($filepath);
        if ($filesize === false) {
            throw new moodle_exception('errorwhiledownload', 'repository_office365');
        }

        // Prepare curl clients - one without auth, one with auth.
        $curl = new \curl();
        $authcurl = new \curl();
        $authcurl->setHeader(['Authorization: Bearer ' . $this->token->get_token()]);

        $options = ['file' => $filepath];

        // Try each curl class in turn until we succeed.
        // First attempt an upload with no auth headers (will work for personal onedrive accounts).
        // If that fails, try an upload with the auth headers (will work for work onedrive accounts).
        $curls = [$curl, $authcurl];
        $response = null;
        foreach ($curls as $curlinstance) {
            $curlinstance->setHeader('Content-Length: ' . $filesize);
            $curlinstance->setHeader('Content-Range: bytes 0-' . ($filesize - 1) . '/' . $filesize);
            $response = $curlinstance->put($session['uploadUrl'], $options);
            if ($curlinstance->errno == 0) {
                $response = json_decode($response, true);
            }

            if (is_array($response) && !empty($response['id'])) {
                // We can stop now - there is a valid file returned.
                return $response['id'];
            }
        }

        // If we get here, neither curl attempt succeeded.
        throw new moodle_exception('errorwhilesharing', 'repository_office365');
    }

    /**
     * Copy a OneDrive file by downloading and re-uploading it.
     *
     * @param string $fileid The source file id.
     * @param string $o365userid The user's O365 user ID (for destination).
     * @param string $newname The new file name (optional, defaults to original name with " - Shared" suffix).
     * @param string $parentid The parent folder ID (optional, defaults to root).
     * @return string The new file's ID.
     * @throws moodle_exception
     */
    public function copy_file(string $fileid, string $o365userid, string $newname = '', string $parentid = ''): string {
        // Get file metadata including download URL.
        $fileinfo = $this->get_file_metadata($fileid, $o365userid);

        if (empty($fileinfo['@microsoft.graph.downloadUrl'])) {
            throw new moodle_exception('errorwhiledownload', 'repository_office365');
        }

        // Use original filename if no new name specified.
        if (empty($newname)) {
            $newname = $fileinfo['name'];
        }

        // Download the file to a temporary location.
        $tmpfilename = clean_param($fileid, PARAM_PATH);
        $temppath = make_request_directory() . $tmpfilename;

        // Download without auth headers (as per Graph API requirements).
        $curl = new \curl();
        $options = ['filepath' => $temppath, 'timeout' => 60, 'followlocation' => true, 'maxredirs' => 5];
        $result = $curl->download_one($fileinfo['@microsoft.graph.downloadUrl'], null, $options);

        if (!$result) {
            throw new moodle_exception('errorwhiledownload', 'repository_office365');
        }

        // Upload to the destination.
        $newfileid = $this->upload_file_with_session($o365userid, $temppath, $newname, $parentid);

        // Clean up temp file.
        @unlink($temppath);

        return $newfileid;
    }

    /**
     * Copy a group OneDrive file to a user's OneDrive by downloading and re-uploading it.
     *
     * @param string $groupid The group's O365 group ID.
     * @param string $fileid The source file id in the group.
     * @param string $o365userid The user's O365 user ID (for destination).
     * @param string $newname The new file name (optional, defaults to original name).
     * @return string The new file's ID in the user's OneDrive.
     * @throws moodle_exception
     */
    public function copy_group_file_to_user(string $groupid, string $fileid, string $o365userid, string $newname = ''): string {
        // Get file metadata including download URL.
        $fileinfo = $this->get_group_file_metadata($groupid, $fileid);

        if (empty($fileinfo['@microsoft.graph.downloadUrl'])) {
            throw new moodle_exception('errorwhiledownload', 'repository_office365');
        }

        // Use original filename if no new name specified.
        if (empty($newname)) {
            $newname = $fileinfo['name'];
        }

        // Download the file to a temporary location.
        $tmpfilename = clean_param($fileid, PARAM_PATH);
        $temppath = make_request_directory() . $tmpfilename;

        // Download without auth headers (as per Graph API requirements).
        $curl = new \curl();
        $options = ['filepath' => $temppath, 'timeout' => 60, 'followlocation' => true, 'maxredirs' => 5];
        $result = $curl->download_one($fileinfo['@microsoft.graph.downloadUrl'], null, $options);

        if (!$result) {
            throw new moodle_exception('errorwhiledownload', 'repository_office365');
        }

        // Upload to the user's OneDrive root.
        $newfileid = $this->upload_file_with_session($o365userid, $temppath, $newname, '');

        // Clean up temp file.
        @unlink($temppath);

        return $newfileid;
    }

    /**
     * Get a specific user's information.
     *
     * @param string $oid The user's object id.
     * @param bool $guestuser if the user is a guest user.
     * @return array|null Array of user information, or null if failure.
     * @throws moodle_exception
     */
    public function get_user(string $oid, bool $guestuser = false): ?array {
        $endpoint = "/users/$oid";
        $odataqueries = [];

        $params = $this->get_default_user_fields($guestuser);
        $context = 'https://graph.microsoft.com/v1.0/$metadata#users(';
        $context = $context . join(',', $params) . ')/$entity';
        $odataqueries[] = '$select=' . implode(',', $params);

        if (!empty($odataqueries)) {
            $endpoint .= '?' . implode('&', $odataqueries);
        }

        try {
            $response = $this->apicall('get', $endpoint);
            $expectedparams = ['@odata.context' => $context, 'id' => null, 'userPrincipalName' => null];

            $result = $this->process_apicall_response($response, $expectedparams);
            if (!empty($result['id'])) {
                $result['objectId'] = $result['id'];
            }

            return $result;
        } catch (moodle_exception $e) {
            return null;
        }
    }

    /**
     * Provision an app in a team.
     *
     * @param string $groupobjectid
     * @param string $appid
     * @return bool
     * @throws moodle_exception
     */
    public function provision_app(string $groupobjectid, string $appid): bool {
        $endpoint = '/teams/' . $groupobjectid . '/installedApps';
        $data = ['teamsApp@odata.bind' => $this->get_apiuri() . '/v1.0/appCatalogs/teamsApps/' . $appid];
        $this->apicall('post', $endpoint, json_encode($data));

        // If the request was successful, it would return 200 or 201; otherwise, if the request failed with "duplicate",
        // it would return 409, and it means the app has already been provisioned.
        if ($this->check_expected_http_code(['200', '201', '409'])) {
            return true;
        } else {
            throw new moodle_exception('errorprovisioningapp', 'local_o365');
        }
    }

    /**
     * Return the ID of the app with the given internalId in the catalog.
     *
     * @param string $externalappid
     * @return string|null
     * @throws moodle_exception
     */
    public function get_catalog_app_id(string $externalappid): ?string {
        $moodleappid = null;

        $endpoint = '/appCatalogs/teamsApps?$filter=externalId' . rawurlencode(' eq \'' . $externalappid . '\'');
        $response = $this->apicall('get', $endpoint);
        $expectedparams = ['value' => null];
        $response = $this->process_apicall_response($response, $expectedparams);
        if (count($response['value']) > 0) {
            $moodleapp = array_shift($response['value']);
            $moodleappid = $moodleapp['id'];
        }

        return $moodleappid;
    }

    /**
     * Return the ID of the general channel of the team.
     *
     * @param string $groupobjectid
     * @return string|null
     * @throws moodle_exception
     */
    public function get_general_channel_id(string $groupobjectid): ?string {
        $generalchannelid = null;

        $endpoint = '/teams/' . $groupobjectid . '/channels?$filter=displayName' . rawurlencode(' eq \'General\'');
        $response = $this->apicall('get', $endpoint);
        $expectedparams = ['value' => null];
        $response = $this->process_apicall_response($response, $expectedparams);
        if (count($response['value']) > 0) {
            $generalchannel = array_shift($response['value']);
            $generalchannelid = $generalchannel['id'];
        }

        return $generalchannelid;
    }

    /**
     * Add a tab of app to a channel.
     *
     * @param string $groupobjectid
     * @param string $channelid
     * @param string $appid
     * @param array $tabconfiguration
     * @return string
     */
    public function add_tab_to_channel(string $groupobjectid, string $channelid, string $appid, array $tabconfiguration): string {
        $endpoint = '/teams/' . $groupobjectid . '/channels/' . $channelid . '/tabs';
        $tabname = get_config('local_o365', 'teams_moodle_tab_name');
        if (!$tabname) {
            $tabname = 'Moodle';
        }

        $requestparams = ['displayName' => $tabname,
            'teamsApp@odata.bind' => $this->get_apiuri() . '/v1.0/appCatalogs/teamsApps/' . $appid,
            'configuration' => $tabconfiguration,
        ];

        return $this->apicall('post', $endpoint, json_encode($requestparams));
    }

    /**
     * Create a private channel in a Team, with the given user as its owner.
     *
     * @param string $teamobjectid The object ID of the Team.
     * @param string $displayname The display name of the channel.
     * @param string $description The description of the channel.
     * @param string $ownerobjectid The object ID of the user to make the owner of the channel. A private channel cannot be
     *                              created without an owner, and the user must already be a member of the Team.
     * @return array|null The created channel, including its ID.
     * @throws moodle_exception
     */
    public function create_private_channel(
        string $teamobjectid,
        string $displayname,
        string $description,
        string $ownerobjectid
    ): ?array {
        $endpoint = '/teams/' . $teamobjectid . '/channels';
        $data = [
            '@odata.type' => '#Microsoft.Graph.channel',
            'membershipType' => 'private',
            'displayName' => $displayname,
            'description' => $description,
            'members' => [
                [
                    '@odata.type' => '#microsoft.graph.aadUserConversationMember',
                    'roles' => ['owner'],
                    'user@odata.bind' => $this->get_apiuri() . "/v1.0/users('" . $ownerobjectid . "')",
                ],
            ],
        ];
        $response = $this->apicall('post', $endpoint, json_encode($data));

        return $this->process_apicall_response($response, ['id' => null]);
    }

    /**
     * Get the members of a channel.
     *
     * @param string $teamobjectid The object ID of the Team.
     * @param string $channelid The ID of the channel.
     * @return array The members. Each has the ID of the membership (id), the object ID of the user (userId) and roles.
     * @throws moodle_exception
     */
    public function get_channel_members(string $teamobjectid, string $channelid): array {
        $endpoint = '/teams/' . $teamobjectid . '/channels/' . rawurlencode($channelid) . '/members';

        return $this->paginatedapicall('get', $endpoint);
    }

    /**
     * Add a user to a private channel.
     *
     * @param string $teamobjectid The object ID of the Team.
     * @param string $channelid The ID of the channel.
     * @param string $userobjectid The object ID of the user. The user must already be a member of the Team.
     * @param bool $owner Whether to make the user an owner of the channel.
     * @return array|null The new membership.
     * @throws moodle_exception
     */
    public function add_member_to_channel(
        string $teamobjectid,
        string $channelid,
        string $userobjectid,
        bool $owner = false
    ): ?array {
        $endpoint = '/teams/' . $teamobjectid . '/channels/' . rawurlencode($channelid) . '/members';
        $data = [
            '@odata.type' => '#microsoft.graph.aadUserConversationMember',
            'roles' => $owner ? ['owner'] : [],
            'user@odata.bind' => $this->get_apiuri() . "/v1.0/users('" . $userobjectid . "')",
        ];
        $response = $this->apicall('post', $endpoint, json_encode($data));

        return $this->process_apicall_response($response, ['id' => null]);
    }

    /**
     * Change whether a member of a private channel is an owner of it.
     *
     * @param string $teamobjectid The object ID of the Team.
     * @param string $channelid The ID of the channel.
     * @param string $membershipid The ID of the membership, as returned by get_channel_members().
     * @param bool $owner Whether the member should be an owner of the channel.
     * @return array|null The updated membership.
     * @throws moodle_exception
     */
    public function update_channel_member_role(
        string $teamobjectid,
        string $channelid,
        string $membershipid,
        bool $owner
    ): ?array {
        $endpoint = '/teams/' . $teamobjectid . '/channels/' . rawurlencode($channelid) . '/members/' .
            rawurlencode($membershipid);
        $data = [
            '@odata.type' => '#microsoft.graph.aadUserConversationMember',
            'roles' => $owner ? ['owner'] : [],
        ];
        $response = $this->apicall('patch', $endpoint, json_encode($data));

        return $this->process_apicall_response($response, ['id' => null]);
    }

    /**
     * Remove a member from a private channel.
     *
     * @param string $teamobjectid The object ID of the Team.
     * @param string $channelid The ID of the channel.
     * @param string $membershipid The ID of the membership, as returned by get_channel_members().
     * @return bool Whether the member was removed.
     * @throws moodle_exception
     */
    public function remove_member_from_channel(string $teamobjectid, string $channelid, string $membershipid): bool {
        $endpoint = '/teams/' . $teamobjectid . '/channels/' . rawurlencode($channelid) . '/members/' .
            rawurlencode($membershipid);
        $this->apicall('delete', $endpoint);

        return $this->check_expected_http_code(['204']);
    }

    /**
     * Update the name of a Team.
     *
     * @param string $objectid
     * @param string $displayname
     * @return string
     */
    public function update_team_name(string $objectid, string $displayname): string {
        $endpoint = '/teams/' . $objectid;

        $teamdata = ['displayName' => $displayname];

        return $this->apicall('patch', $endpoint, json_encode($teamdata));
    }

    /**
     * Archive a Team.
     *
     * @param string $objectid
     * @return array|bool|null
     * @throws moodle_exception
     */
    public function archive_team(string $objectid) {
        $endpoint = '/teams/' . $objectid . '/archive';

        $result = $this->apicall('post', $endpoint);
        if ($this->check_expected_http_code(['202'])) {
            return true;
        } else {
            return $this->process_apicall_response($result);
        }
    }

    /**
     * Get user timezone in Outlook settings.
     *
     * @param string $upn
     * @return array|null|false
     */
    public function get_timezone(string $upn) {
        $endpoint = '/users/' . $upn . '/mailboxSettings/timeZone';
        try {
            $response = $this->apicall('get', $endpoint);
            $expectedparams = ['value' => null];
            return $this->process_apicall_response($response, $expectedparams, true);
        } catch (moodle_exception $e) {
            return false;
        }
    }

    /**
     * Get timezones for multiple users using batch requests.
     * Microsoft Graph allows up to 20 requests per batch.
     *
     * @param array $objectids Array of Azure AD object IDs (GUIDs)
     * @return array Associative array with objectid as key and timezone data as value
     */
    public function get_timezones_batch(array $objectids): array {
        if (empty($objectids)) {
            return [];
        }

        $results = [];
        $chunks = array_chunk($objectids, 20); // Max 20 requests per batch.

        foreach ($chunks as $chunk) {
            $batchrequests = [];
            $idtoobjectidmap = [];

            // Pre-initialise every objectid to false so that objectids absent from
            // the batch response (partial API failure) are treated as "no timezone"
            // rather than silently skipped by the caller's isset() / empty() branch.
            foreach ($chunk as $objectid) {
                $results[$objectid] = false;
            }

            // Build batch request.
            foreach ($chunk as $index => $objectid) {
                $requestid = (string)($index + 1);
                $idtoobjectidmap[$requestid] = $objectid;
                $batchrequests[] = [
                    'id' => $requestid,
                    'method' => 'GET',
                    'url' => '/users/' . urlencode($objectid) . '/mailboxSettings/timeZone',
                ];
            }

            // Make batch request.
            try {
                $batchpayload = ['requests' => $batchrequests];
                $response = $this->apicall('post', '/$batch', json_encode($batchpayload));
                $batchresponse = $this->process_apicall_response($response, ['responses' => null]);

                if (!empty($batchresponse['responses']) && is_array($batchresponse['responses'])) {
                    foreach ($batchresponse['responses'] as $individualresponse) {
                        $requestid = $individualresponse['id'];
                        $objectid = $idtoobjectidmap[$requestid];

                        if ($individualresponse['status'] === 200 && !empty($individualresponse['body'])) {
                            $results[$objectid] = $individualresponse['body'];
                        } else {
                            // Request failed or returned non-200 status.
                            $results[$objectid] = false;
                        }
                    }
                }
            } catch (moodle_exception $e) {
                // Batch call itself failed; pre-initialisation above already set all
                // objectids in this chunk to false, so no additional work needed here.
                debugging('Batch timezone request failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }

        return $results;
    }

    /**
     * Get profile photos for multiple users using batch requests.
     * Microsoft Graph allows up to 20 requests per batch.
     *
     * @param array $upns Array of user principal names
     * @return array Associative array with UPN as key and status array as value.
     *         Each status array contains:
     *         - 'status' (string): One of:
     *           - 'success': Photo fetched successfully (data contains binary photo)
     *           - 'not_found': No photo in Office 365 (HTTP 404)
     *           - 'error': API error (permissions, rate limit, server error, etc.)
     *           - 'invalid_data': Photo data failed validation (not a valid image)
     *           - 'batch_error': Batch request failed or UPN not in response
     *         - 'data' (string|false): Binary photo data on success, false otherwise
     *         - 'http_status' (int|null): HTTP status code from API response, null if batch error
     */
    public function get_photos_batch(array $upns): array {
        if (empty($upns)) {
            return [];
        }

        $results = [];
        $chunks = array_chunk($upns, 20); // Max 20 requests per batch.

        foreach ($chunks as $chunk) {
            $batchrequests = [];
            $idtoupnmap = [];

            // Pre-initialise every UPN with status info. UPNs absent from the batch
            // response (partial API failure) are marked as 'batch_error'.
            foreach ($chunk as $upn) {
                $results[$upn] = [
                    'status' => 'batch_error',
                    'data' => false,
                    'http_status' => null,
                ];
            }

            // Build batch request.
            foreach ($chunk as $index => $upn) {
                $requestid = (string)($index + 1);
                $idtoupnmap[$requestid] = $upn;
                $batchrequests[] = [
                    'id' => $requestid,
                    'method' => 'GET',
                    'url' => '/users/' . urlencode($upn) . '/photo/$value',
                ];
            }

            // Make batch request.
            try {
                $batchpayload = ['requests' => $batchrequests];
                $response = $this->apicall('post', '/$batch', json_encode($batchpayload));
                $batchresponse = $this->process_apicall_response($response, ['responses' => null]);

                if (!empty($batchresponse['responses']) && is_array($batchresponse['responses'])) {
                    foreach ($batchresponse['responses'] as $individualresponse) {
                        $requestid = $individualresponse['id'];
                        $upn = $idtoupnmap[$requestid];
                        $httpstatus = $individualresponse['status'] ?? null;

                        if ($httpstatus === 200 && !empty($individualresponse['body'])) {
                            // Graph batch responses encode binary content as base64 in the JSON envelope.
                            $binarydata = base64_decode($individualresponse['body'], true);
                            if ($binarydata !== false && $this->is_valid_photo_binary($binarydata)) {
                                $results[$upn] = [
                                    'status' => 'success',
                                    'data' => $binarydata,
                                    'hash' => hash('sha256', $binarydata),
                                    'http_status' => $httpstatus,
                                ];
                            } else {
                                // Decoded data is not valid binary image data.
                                $results[$upn] = [
                                    'status' => 'invalid_data',
                                    'data' => false,
                                    'http_status' => $httpstatus,
                                ];
                            }
                        } else if ($httpstatus === 404) {
                            // No photo found for this user (legitimate case).
                            $results[$upn] = [
                                'status' => 'not_found',
                                'data' => false,
                                'http_status' => $httpstatus,
                            ];
                        } else {
                            // Other error (permission denied, rate limited, server error, etc).
                            $results[$upn] = [
                                'status' => 'error',
                                'data' => false,
                                'http_status' => $httpstatus,
                            ];
                        }
                    }
                }
            } catch (moodle_exception $e) {
                // Batch call itself failed; pre-initialisation above already set all
                // UPNs in this chunk to batch_error status.
                debugging('Batch photo request failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }

        return $results;
    }

    /**
     * Get transitive members and owners for multiple groups using batch requests.
     *
     * Groups whose member or owner list doesn't fit in a single page fall back to the
     * paginated single-group calls.
     *
     * @param array $groupoids Array of Microsoft group object IDs.
     * @return array Associative array keyed by group object ID, each value:
     *         - 'members' (array|null): transitive user members (id only), or null if not fetched.
     *         - 'owners' (array|null): group owners, or null if not fetched.
     *         - 'error' (string|null): error message if the group's data could not be fetched.
     */
    public function get_groups_owners_and_members_batch(array $groupoids): array {
        if (empty($groupoids)) {
            return [];
        }

        $results = [];
        foreach ($groupoids as $groupoid) {
            $results[$groupoid] = ['members' => null, 'owners' => null, 'error' => null];
        }

        $chunks = array_chunk($groupoids, self::GROUPS_PER_BATCH_REQUEST);

        foreach ($chunks as $chunk) {
            $batchrequests = [];
            $requestmap = [];

            // Build batch request.
            foreach ($chunk as $index => $groupoid) {
                $membersrequestid = 'members_' . $index;
                $ownersrequestid = 'owners_' . $index;
                $requestmap[$membersrequestid] = ['groupoid' => $groupoid, 'type' => 'members'];
                $requestmap[$ownersrequestid] = ['groupoid' => $groupoid, 'type' => 'owners'];

                $batchrequests[] = [
                    'id' => $membersrequestid,
                    'method' => 'GET',
                    'url' => '/groups/' . $groupoid . '/transitiveMembers/microsoft.graph.user?$select=id&$top=999&$count=true',
                    'headers' => ['ConsistencyLevel' => 'eventual'],
                ];
                $batchrequests[] = [
                    'id' => $ownersrequestid,
                    'method' => 'GET',
                    'url' => '/groups/' . $groupoid . '/owners?$top=999',
                ];
            }

            // Make batch request.
            try {
                $batchpayload = ['requests' => $batchrequests];
                $response = $this->apicall('post', '/$batch', json_encode($batchpayload));
                $batchresponse = $this->process_apicall_response($response, ['responses' => null]);

                if (!empty($batchresponse['responses']) && is_array($batchresponse['responses'])) {
                    foreach ($batchresponse['responses'] as $individualresponse) {
                        $requestid = $individualresponse['id'] ?? null;
                        if (!isset($requestmap[$requestid])) {
                            continue;
                        }

                        $groupoid = $requestmap[$requestid]['groupoid'];
                        $type = $requestmap[$requestid]['type'];
                        $httpstatus = $individualresponse['status'] ?? null;
                        $body = $individualresponse['body'] ?? [];

                        if ($httpstatus === 200) {
                            $values = (!empty($body['value']) && is_array($body['value'])) ? $body['value'] : [];

                            // The page is incomplete, so discard it and refetch with paging. The refetch
                            // gets its own try so that one group's failure doesn't abort the rest of the batch.
                            if (!empty($body['@odata.nextLink'])) {
                                try {
                                    $values = ($type === 'members')
                                        ? $this->get_transitive_group_members($groupoid)
                                        : $this->get_group_owners($groupoid);
                                } catch (moodle_exception $e) {
                                    $results[$groupoid]['error'] = $e->getMessage();
                                    continue;
                                }
                            }

                            $results[$groupoid][$type] = $values;
                        } else {
                            $errormessage = $body['error']['message'] ?? "HTTP $httpstatus";
                            $results[$groupoid]['error'] = $errormessage;
                        }
                    }
                }
            } catch (moodle_exception $e) {
                // Batch call itself failed; mark every group in this chunk as errored so callers
                // don't mistake a transient failure for an empty group.
                foreach ($chunk as $groupoid) {
                    $results[$groupoid]['error'] = $e->getMessage();
                }
                utils::debug('Batch group owners/members request failed: ' . $e->getMessage(), __METHOD__, $e);
            }
        }

        return $results;
    }

    /**
     * Get a list of teams.
     *
     * @return array|null
     * @throws moodle_exception
     */
    public function get_teams(): ?array {
        $endpoint = '/groups';
        $odataqueries = [
            '$filter' => 'resourceProvisioningOptions/Any(x:x%20eq%20\'Team\')',
        ];

        return $this->paginatedapicall('get', $endpoint, $odataqueries, ['value' => null]);
    }

    /**
     * Return the list of SDS schools.
     *
     * @return array
     * @throws moodle_exception
     */
    public function get_schools(): ?array {
        $endpoint = '/education/schools';

        return $this->paginatedapicall('get', $endpoint);
    }

    /**
     * Return the list of classes in the SDS school with the given object ID.
     *
     * @param string $schoolobjectid
     * @return array
     * @throws moodle_exception
     */
    public function get_school_classes(string $schoolobjectid): ?array {
        $endpoint = '/education/schools/' . $schoolobjectid . '/classes';

        return $this->paginatedapicall('get', $endpoint);
    }

    /**
     * Return the list of teachers in the class with the given object ID.
     *
     * @param string $classobjectid
     * @return array
     * @throws moodle_exception
     */
    public function get_school_class_teachers(string $classobjectid): ?array {
        $endpoint = '/education/classes/' . $classobjectid . '/teachers';

        return $this->paginatedapicall('get', $endpoint);
    }

    /**
     * Return the list of members in the class with the given object ID.
     *
     * @param string $classobjectid
     * @return array|null
     * @throws moodle_exception
     */
    public function get_school_class_members(string $classobjectid): ?array {
        $endpoint = '/education/classes/' . $classobjectid . '/members';

        return $this->paginatedapicall('get', $endpoint);
    }

    /**
     * Return the list of users in the SDS school with the given object ID.
     *
     * @param string $schoolobjectid
     * @return array
     * @throws moodle_exception
     */
    public function get_school_users(string $schoolobjectid): ?array {
        $endpoint = '/education/schools/' . $schoolobjectid . '/users';

        return $this->paginatedapicall('get', $endpoint);
    }

    /**
     * Determine if the tenant that the Azure app is created in has Education license.
     *
     * @param bool $throwonerror Whether to rethrow the exception when the license status cannot be retrieved, instead of
     *                           returning false. This allows callers to tell a failed check from a confirmed negative result.
     * @return bool
     * @throws moodle_exception When $throwonerror is true and the license status cannot be retrieved.
     */
    public function has_education_license(bool $throwonerror = false): bool {
        $endpoint = '/organization';
        $odataqueries = [];
        $odataqueries[] = '$select=assignedPlans';
        $endpoint .= '?' . implode('&', $odataqueries);

        $response = $this->apicall('get', $endpoint);
        try {
            $response = $this->process_apicall_response($response, ['value' => null]);
            $assignedplans = reset($response['value']);
            if (isset($assignedplans['assignedPlans'])) {
                $assignedplans = $assignedplans['assignedPlans'];
                foreach ($assignedplans as $assignedplan) {
                    if (isset($assignedplan['servicePlanId']) && in_array($assignedplan['servicePlanId'], EDUCATION_LICENSE_IDS)) {
                        return true;
                    }
                }
            }
        } catch (moodle_exception $e) {
            // Failed to get assigned plans.
            utils::debug($e->getMessage(), __METHOD__, $e);
            if ($throwonerror) {
                throw $e;
            }
        }

        return false;
    }

    /**
     * Create an education class group using the information provided.
     *
     * @param string $displayname
     * @param string $mailnickname
     * @param string $description
     * @param string $externalid
     * @param string $externalname
     * @param array|null $extra
     * @return array|null
     * @throws moodle_exception
     */
    public function create_educationclass_group(
        string $displayname,
        string $mailnickname,
        string $description,
        string $externalid,
        string $externalname,
        ?array $extra = null
    ): ?array {
        if (!empty($mailnickname)) {
            $mailnickname = core_text::strtolower($mailnickname);
            $mailnickname = preg_replace('/[^a-z0-9_]+/iu', '', $mailnickname);
            $mailnickname = trim($mailnickname);
        }

        if (empty($mailnickname)) {
            // Cannot generate a good mailnickname because there's nothing but non-alphanum chars to work with. So generate one.
            $mailnickname = 'group' . uniqid();
        }

        $groupdata = [
            'description' => $description,
            'displayName' => $displayname,
            'externalId' => $externalid,
            'externalName' => $externalname,
            'externalSourceDetail' => 'Moodle',
            'mailNickname' => $mailnickname,
        ];

        if (!empty($extra)) {
            // Set extra parameters.
            foreach ($extra as $extraname => $value) {
                $groupdata[$extraname] = $value;
            }
        }

        // Description cannot be set and empty.
        if (empty($groupdata['description'])) {
            unset($groupdata['description']);
        }

        $endpoint = '/education/classes';

        $response = $this->betaapicall('post', $endpoint, json_encode($groupdata));
        $expectedparams = ['id' => null];

        try {
            $response = $this->process_apicall_response($response, $expectedparams);
        } catch (moodle_exception $e) {
            $expectedexception = 'Another object with the same value for property mailNickname already exists.';
            if ($e->a == $expectedexception) {
                $mailnickname .= '_' . sprintf('%04d', random_int(0, 9999));
                return $this->create_educationclass_group(
                    $displayname,
                    $mailnickname,
                    $description,
                    $externalid,
                    $externalname,
                    $extra
                );
            } else {
                utils::debug($e->getMessage(), __METHOD__, $e);
                throw $e;
            }
        }

        return $response;
    }

    /**
     * Update LMS attributes for Education groups.
     *
     * @param string $groupobjectid
     * @param array $lmsattributes
     * @return array|bool|null
     * @throws moodle_exception
     */
    public function update_education_group_with_lms_data(string $groupobjectid, array $lmsattributes) {
        $endpoint = '/groups/' . $groupobjectid;

        $response = $this->betaapicall('patch', $endpoint, json_encode($lmsattributes));
        if ($this->check_expected_http_code(['204'])) {
            return true;
        } else {
            return $this->process_apicall_response($response);
        }
    }

    /**
     * Add chunk of users to groups with the given role.
     *
     * @param string $groupobjectid
     * @param string $role
     * @param array $userobjectids
     * @return bool
     * @throws moodle_exception
     */
    public function add_chunk_users_to_group(string $groupobjectid, string $role, array $userobjectids): bool {
        $endpoint = '/groups/' . $groupobjectid;

        if ($role == 'owner') {
            $rolename = 'owners@odata.bind';
        } else if ($role == 'member') {
            $rolename = 'members@odata.bind';
        } else {
            return false;
        }

        $userlist = [];
        foreach ($userobjectids as $userobjectid) {
            $userlist[] = 'https://graph.microsoft.com/v1.0/directoryObjects/' . $userobjectid;
        }

        $userparam = [$rolename => $userlist];

        $response = $this->apicall('patch', $endpoint, json_encode($userparam));

        if ($this->check_expected_http_code(['204'])) {
            return true;
        } else {
            $this->process_apicall_response($response);
            return false;
        }
    }

    /**
     * Create a team from the group with the given object ID and template name.
     *
     * @param string $groupobjectid
     * @param string $template
     * @return array|bool|null
     * @throws moodle_exception
     */
    public function create_team_from_group(string $groupobjectid, string $template = 'standard') {
        $endpoint = '/teams';

        $teamparams = [
            'template@odata.bind' => "https://graph.microsoft.com/v1.0/teamsTemplates('" . $template . "')",
            'group@odata.bind' => "https://graph.microsoft.com/v1.0/groups('" . $groupobjectid . "')",
        ];

        // For education templates, set proper teamDefinition to match template specialization.
        // Specialization must use PascalCase: 'EducationClass', 'EducationStaff', etc.
        $specializationmap = [
            'educationClass' => 'EducationClass',
            'educationStaff' => 'EducationStaff',
            'educationProfessionalLearningCommunity' => 'EducationProfessionalLearningCommunity',
        ];
        if (isset($specializationmap[$template])) {
            $teamparams['teamDefinition'] = [
                'specialization' => $specializationmap[$template],
            ];
        }

        $response = $this->apicall('post', $endpoint, json_encode($teamparams));

        if ($this->check_expected_http_code(['202'])) {
            return true;
        } else {
            return $this->process_apicall_response($response);
        }
    }

    /**
     * Create a team directly from a template without requiring a pre-existing group.
     *
     * @param string $displayname Team display name
     * @param string $description Team description
     * @param string $template Template ID (e.g., 'educationProfessionalLearningCommunity')
     * @param array|null $owneruserids Array of owner user object IDs (required for application context)
     * @return array|bool Response from the API
     * @throws moodle_exception
     */
    public function create_team_from_template(
        string $displayname,
        string $description,
        string $template = 'standard',
        ?array $owneruserids = null
    ) {
        $endpoint = '/teams';

        $teamparams = [
            'template@odata.bind' => "https://graph.microsoft.com/v1.0/teamsTemplates('" . $template . "')",
            'displayName' => $displayname,
        ];

        if (!empty($description)) {
            $teamparams['description'] = $description;
        }

        // Add owners to the team. At least one owner is required for application context.
        if (!empty($owneruserids)) {
            $members = [];
            foreach ($owneruserids as $userid) {
                $members[] = [
                    '@odata.type' => '#microsoft.graph.aadUserConversationMember',
                    'roles' => ['owner'],
                    'user@odata.bind' => "https://graph.microsoft.com/v1.0/users/{$userid}",
                ];
            }
            if (!empty($members)) {
                $teamparams['members'] = $members;
            }
        }

        $response = $this->apicall('post', $endpoint, json_encode($teamparams));

        if ($this->check_expected_http_code(['202'])) {
            return true;
        } else {
            return $this->process_apicall_response($response);
        }
    }

    /**
     * Validate if a Teams template ID exists.
     *
     * @param string $template The template ID to validate.
     * @return bool True if template exists, false otherwise.
     * @throws moodle_exception If there's an API error (authentication, permission, server error, etc).
     */
    public function validate_teams_template(string $template): bool {
        $endpoint = '/teamwork/teamTemplates';
        $response = $this->betaapicall('get', $endpoint);

        $httpclientinfo = (array) $this->httpclient->info;
        $httpcode = $httpclientinfo['http_code'] ?? 0;

        if ($httpcode === 200) {
            // Parse the response to check if the template ID exists in the list.
            $templates = $this->process_apicall_response($response, ['value' => null]);
            if (isset($templates['value']) && is_array($templates['value'])) {
                foreach ($templates['value'] as $tmpl) {
                    if (isset($tmpl['id']) && $tmpl['id'] === $template) {
                        return true;
                    }
                }
            }
            return false;
        } else if ($httpcode === 403 || $httpcode === 401) {
            throw new moodle_exception(
                'erroro365apibadcall_message',
                'local_o365',
                '',
                'Permission denied: Check Office 365 API permissions.'
            );
        } else {
            // For other errors (400, 5xx, etc), process the response to extract error details.
            return $this->process_apicall_response($response);
        }
    }

    /**
     * Get the async operation location header from the last HTTP response.
     *
     * @return string|null The location URL or null if not found.
     */
    public function get_last_async_operation_location(): ?string {
        // Get raw response headers from the curl client.
        $rawheaders = $this->httpclient->get_raw_response();
        if (empty($rawheaders) || !is_array($rawheaders)) {
            return null;
        }

        // Parse the Location header from raw response headers.
        foreach ($rawheaders as $header) {
            $headerline = trim($header);
            if (stripos($headerline, 'location:') === 0) {
                // Extract the URL after "Location: ".
                $location = trim(substr($headerline, 9));
                if (!empty($location)) {
                    return $location;
                }
            }
        }

        return null;
    }

    /**
     * Wait for a team creation async operation to complete using the operation URL, with timeout.
     *
     * Polls the operation status up to 20 times with 2-second intervals (~40 seconds maximum wait).
     * The URL from the Location header is used directly for polling.
     *
     * @param string $operationurl The async operation URL from the Location header.
     * @param callable|null $pollcallback Optional callback function called for each poll: callback(int $pollcount, string $state).
     * @return string|null The target resource ID (group/team ID) on success, null on timeout.
     * @throws moodle_exception
     */
    public function wait_for_async_operation_by_url(string $operationurl, ?callable $pollcallback = null): ?string {
        $maxwait = 120; // 2 minutes.
        $maxpolls = 20;
        $pollinterval = 2; // 2 seconds between polls.
        $elapsed = 0;
        $pollcount = 0;

        while ($pollcount < $maxpolls && $elapsed < $maxwait) {
            $pollcount++;
            $statusinfo = $this->get_async_operation_status_by_url($operationurl, true);
            if (!$statusinfo || !is_array($statusinfo) || !isset($statusinfo['status'])) {
                $state = isset($statusinfo['error']) ? 'error: ' . $statusinfo['error'] : 'failed to get status';
                utils::debug("Poll #{$pollcount}/{$maxpolls}: {$state}", __METHOD__);
                if ($pollcallback) {
                    $pollcallback($pollcount, $state);
                }
                sleep($pollinterval);
                $elapsed += $pollinterval;
                continue;
            }

            $status = $statusinfo;

            $state = $status['status'] ?? null;
            utils::debug("Poll #{$pollcount}/{$maxpolls}: Operation state = {$state}", __METHOD__);
            if ($pollcallback) {
                $pollcallback($pollcount, $state);
            }

            if ($state === 'succeeded') {
                $targetid = $status['targetResourceId'] ?? null;
                utils::debug("Poll #{$pollcount}/{$maxpolls}: Operation succeeded with target ID: {$targetid}", __METHOD__);
                return $targetid;
            } else if ($state === 'failed') {
                $error = $status['error'] ?? 'Unknown error';
                throw new moodle_exception('teamsasyncfailed', 'local_o365', '', $error);
            } else if ($state === 'notStarted' || $state === 'inProgress') {
                sleep($pollinterval);
                $elapsed += $pollinterval;
                continue;
            } else {
                throw new moodle_exception('unknownasyncstate', 'local_o365', '', $state);
            }
        }

        // Timeout.
        utils::debug("Poll timeout after {$pollcount} polls ({$elapsed}s, max {$maxwait}s)", __METHOD__);
        return null;
    }

    /**
     * Get the status of a team creation async operation using the operation URL.
     *
     * @param string $operationurl The operation URL from the Location header (relative path).
     * @param bool $returnerror If true, return error info in result.
     * @return array|null Operation status array with 'id', 'status', 'targetResourceId' keys, or array with 'error' key on error.
     * @throws moodle_exception
     */
    public function get_async_operation_status_by_url(string $operationurl, bool $returnerror = false): ?array {
        try {
            utils::debug("Getting operation status from URL: {$operationurl}", __METHOD__);
            // Use apicall() to leverage token refresh, throttling, and region-specific Graph endpoints.
            $response = $this->apicall('get', $operationurl);
            utils::debug("Operation status response: " . substr($response, 0, 200), __METHOD__);
            return $this->process_apicall_response($response);
        } catch (moodle_exception $e) {
            $errormsg = $e->getMessage();
            utils::debug("Failed to get async operation status. Error: {$errormsg}", __METHOD__);
            if ($returnerror) {
                return ['error' => $errormsg];
            }
            return null;
        }
    }

    /**
     * Check if the HTTP status code of the last Graph API call is among the expected HTTP code.
     *
     * @param array $expectedhttpcodes
     * @return bool
     */
    private function check_expected_http_code(array $expectedhttpcodes): bool {
        $httpclientinfo = (array) $this->httpclient->info;

        return isset($httpclientinfo['http_code']) && in_array($httpclientinfo['http_code'], $expectedhttpcodes);
    }

    /**
     * Get the app credential details of the app with the given appID.
     *
     * @param string $appid
     * @return array|null
     * @throws moodle_exception
     */
    public function get_app_credentials(string $appid) {
        $endpoint = '/applications';

        $odataqueries = [
            '$filter=appID%20eq%20\'' . $appid . '\'',
            '$select=passwordCredentials',
        ];
        $endpoint .= '?' . implode('&', $odataqueries);

        $response = $this->apicall('get', $endpoint);
        $expectedparams = ['value' => null];

        return $this->process_apicall_response($response, $expectedparams);
    }
}
