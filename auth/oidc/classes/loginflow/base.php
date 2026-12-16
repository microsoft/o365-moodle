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
 * Definition of base login flow class.
 *
 * @package auth_oidc
 * @author James McQuillan <james.mcquillan@remote-learner.net>
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2014 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace auth_oidc\loginflow;

use auth_oidc\idtokenverifier;
use auth_oidc\jwt;
use auth_oidc\oidcclient;
use auth_oidc\utils;
use core\context\system;
use core\url;
use core_user;
use moodle_exception;
use stdClass;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/auth/oidc/lib.php');

/**
 * A base loginflow class.
 */
class base {
    /** @var object Plugin config. */
    public $config;

    /** @var \auth_oidc\httpclientinterface An HTTP client to use. */
    protected $httpclient;

    /**
     * Constructor.
     */
    public function __construct() {
        $default = [
                'opname' => get_string('pluginname', 'auth_oidc'),
        ];
        $storedconfig = (array)get_config('auth_oidc');

        foreach ($storedconfig as $configname => $configvalue) {
            if (strpos($configname, 'field_updatelocal_') === 0 && $configvalue == 'always') {
                $storedconfig[$configname] = 'onlogin';
            }
        }

        $this->config = (object)array_merge($default, $storedconfig);
    }

    /**
     * Returns a list of potential IdPs that this authentication plugin supports. Used to provide links on the login page.
     *
     * @param string $wantsurl The relative url fragment the user wants to get to.
     * @return array Array of idps.
     */
    public function loginpage_idp_list($wantsurl) {
        return [];
    }

    /**
     * This is the primary method that is used by the authenticate_user_login() function in moodlelib.php.
     *
     * @param string $username The username (with system magic quotes)
     * @param string $password The password (with system magic quotes)
     * @return bool Authentication success or failure.
     */
    public function user_login($username, $password = null) {
        return false;
    }

    /**
     * Provides a hook into the login page.
     *
     * @param object $frm The form object containing login page data.
     * @param object $user The user object related to the login attempt.
     * @return bool True if the hook was processed successfully.
     */
    public function loginpage_hook(&$frm, &$user) {
        return true;
    }

    /**
     * Determine whether the user belongs to an additional tenant, whose fields can only be synced from the token.
     *
     * A user is treated as coming from the hosting tenant unless the token's tenant ID is missing or differs from the
     * hosting tenant ID. The hosting tenant ID is only stored in local_o365 after the admin consent flow completes, so until
     * then the tenant ID in the configured authorization endpoint is used instead. If neither is known, the user cannot be
     * identified as coming from an additional tenant.
     *
     * @param jwt $token The user's access token.
     * @return bool True if the user should only sync fields from the token.
     */
    protected function is_user_from_additional_tenant(jwt $token): bool {
        $tokentenantid = $token->claim('tid');
        if (empty($tokentenantid)) {
            return true;
        }

        $hostingtenantid = get_config('local_o365', 'entratenantid');
        if (empty($hostingtenantid)) {
            $authendpoint = (string) get_config('auth_oidc', 'authendpoint');
            $guidpattern = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
            if (preg_match('#^https://login\.microsoftonline\.com/(' . $guidpattern . ')/#i', $authendpoint, $matches)) {
                $hostingtenantid = $matches[1];
            }
        }

        return !empty($hostingtenantid) && strtolower($tokentenantid) !== strtolower($hostingtenantid);
    }

    /**
     * Read user information from external database and returns it as array().
     *
     * @param string $username username
     * @return mixed array with no magic quotes or false on error
     */
    public function get_userinfo($username) {
        global $DB;

        $tokenrec = $DB->get_record('auth_oidc_token', ['username' => $username]);
        if (empty($tokenrec)) {
            return false;
        }

        $originaluser = new stdClass();
        if ($DB->record_exists('user', ['username' => $username])) {
            $eventtype = 'login';
            $originaluser = core_user::get_user_by_username($username);
        } else {
            $eventtype = 'create';
        }

        $fieldmappingfromtoken = true;

        // Microsoft Entra External ID users have no Microsoft Graph profile, so their fields always come from the tokens.
        if (auth_oidc_is_local_365_installed() && !auth_oidc_is_entra_external_id()) {
            // User from additional tenants can only sync fields from token.
            // Read the tenant id from the access token, falling back to the ID token: in real Entra
            // flows the access token can be opaque while the ID token is still a JWT carrying 'tid'.
            $tenanttoken = null;
            foreach (['token', 'idtoken'] as $tokenname) {
                try {
                    $tenanttoken = jwt::instance_from_encoded($tokenrec->$tokenname);
                    break;
                } catch (moodle_exception $e) {
                    // Not a readable JWT (e.g. an opaque access token): try the next token.
                    $tenanttoken = null;
                }
            }
            // Only classify as an additional-tenant user when the tenant id could actually be read;
            // if neither token is decodable, fall back to treating the user as the hosting tenant.
            $userfromadditionaltenant = $tenanttoken !== null && $this->is_user_from_additional_tenant($tenanttoken);

            if (!$userfromadditionaltenant) {
                $userdatafetchedfromgraph = false;
                if (\local_o365\feature\usersync\main::fieldmap_require_graph_api_call($eventtype)) {
                    // If local_o365 is installed, and connects to Microsoft Identity Platform (v2.0),
                    // or field mapping uses fields not covered by token, then call Graph API function to get user details.
                    try {
                        $apiclient = \local_o365\utils::get_api();
                    } catch (moodle_exception $e) {
                        // No application token available (e.g. admin consent not completed), fall back to token data.
                        $apiclient = null;
                    }
                    if ($apiclient) {
                        $fieldmappingfromtoken = false;
                        $userdata = $apiclient->get_user($tokenrec->oidcuniqid);
                        if ($userdata) {
                            $userdatafetchedfromgraph = true;
                            // Add custom claims from tokens even when using Graph API.
                            $tokenames = ['idtoken', 'token'];
                            foreach ($tokenames as $tokename) {
                                try {
                                    $token = jwt::instance_from_encoded($tokenrec->$tokename);
                                    $this->add_configured_custom_claims_to_userdata($userdata, $token);
                                } catch (moodle_exception $e) {
                                    // Error occurred when decoding a token, skip.
                                    continue;
                                }
                            }
                        }
                    }
                }

                if (!$userdatafetchedfromgraph) {
                    // If local_o365 is installed, but all field mapping fields are in token, then use token.
                    $fieldmappingfromtoken = false;
                    // Process both ID token and access tokens. Initialise the collected user data so the
                    // fieldmap call below is safe even when every token is skipped because it cannot be decoded.
                    $userdata = [];
                    $tokenames = ['idtoken', 'token'];

                    foreach ($tokenames as $tokename) {
                        try {
                            $token = jwt::instance_from_encoded($tokenrec->$tokename);
                        } catch (moodle_exception $e) {
                            // Error occurred when decoding a token, skip.
                            continue;
                        }

                        if (!isset($userdata['objectId'])) {
                            $objectid = $token->claim('oid');
                            if (!empty($objectid)) {
                                $userdata['objectId'] = $objectid;
                            }
                        }

                        if (!isset($userdata['userPrincipalName'])) {
                            if (auth_oidc_uses_v2_endpoints()) {
                                $upn = $token->claim('preferred_username');
                                if (empty($upn)) {
                                    $upn = $token->claim('email');
                                }
                            } else {
                                $upn = $token->claim('upn');
                                if (empty($upn)) {
                                    $upn = $token->claim('unique_name');
                                }
                            }

                            if (!empty($upn)) {
                                $userdata['userPrincipalName'] = $upn;
                            }
                        }

                        if (!isset($userdata['givenName'])) {
                            $firstname = $token->claim('given_name');
                            if (!empty($firstname)) {
                                $userdata['givenName'] = $firstname;
                            }
                        }

                        if (!isset($userdata['surname'])) {
                            $lastname = $token->claim('family_name');
                            if (!empty($lastname)) {
                                $userdata['surname'] = $lastname;
                            }
                        }

                        if (!isset($userdata['mail'])) {
                            $email = $token->claim('email');
                            if (!empty($email)) {
                                $userdata['mail'] = $email;
                            }
                        }

                        if (!isset($userdata['bindingusernameclaim'])) {
                            $bindingusernameclaim = auth_oidc_get_binding_username_claim();
                            if (!empty($bindingusernameclaim)) {
                                $userdata['bindingusernameclaim'] = $token->claim($bindingusernameclaim);
                            }
                        }

                        $this->add_configured_custom_claims_to_userdata($userdata, $token);
                    }
                }

                // Call the function in local_o365 to map fields.
                try {
                    $updateduser = \local_o365\feature\usersync\main::apply_configured_fieldmap(
                        $userdata,
                        $originaluser,
                        $eventtype
                    );
                    $userinfo = (array)$updateduser;
                    $fieldmappingfromtoken = false;
                } catch (moodle_exception $e) {
                    // Graph dependent mappings (manager, groups, teams, roles) failed, e.g. no application token is available.
                    // Fall back to token based field mapping.
                    $fieldmappingfromtoken = true;
                }
            }
        }

        if ($fieldmappingfromtoken) {
            // If local_o365 is not installed, use information from user token.
            $userdata = [];

            // Process both ID token and access tokens.
            $tokenames = ['idtoken', 'token'];

            foreach ($tokenames as $tokename) {
                try {
                    $token = jwt::instance_from_encoded($tokenrec->$tokename);
                } catch (moodle_exception $e) {
                    // Error occurred when decoding a token, skip.
                    continue;
                }

                if (!isset($userdata['objectId'])) {
                    // Use 'oid' if available (Microsoft-specific), or fall back to standard "sub" claim.
                    $objectid = $token->claim('oid');
                    if (empty($objectid)) {
                        $objectid = $token->claim('sub');
                    }
                    if (!empty($objectid)) {
                        $userdata['objectId'] = $objectid;
                    }
                }

                if (!isset($userdata['userPrincipalName'])) {
                    if (auth_oidc_uses_v2_endpoints()) {
                        $upn = $token->claim('preferred_username');
                        if (empty($upn)) {
                            $upn = $token->claim('email');
                        }
                    } else {
                        $upn = $token->claim('upn');
                        if (empty($upn)) {
                            $upn = $token->claim('unique_name');
                        }
                    }

                    if (!empty($upn)) {
                        $userdata['userPrincipalName'] = $upn;
                    }
                }

                if (!isset($userdata['givenName'])) {
                    $firstname = $token->claim('given_name');
                    if (!empty($firstname)) {
                        $userdata['givenName'] = $firstname;
                    }
                }

                if (!isset($userdata['surname'])) {
                    $lastname = $token->claim('family_name');
                    if (!empty($lastname)) {
                        $userdata['surname'] = $lastname;
                    }
                }

                if (!isset($userdata['mail'])) {
                    $email = $token->claim('email');
                    if (!empty($email)) {
                        $userdata['mail'] = $email;
                    }
                }

                if (!isset($userdata['bindingusernameclaim'])) {
                    $bindingusernameclaim = auth_oidc_get_binding_username_claim();
                    if (!empty($bindingusernameclaim)) {
                        $userdata['bindingusernameclaim'] = $token->claim($bindingusernameclaim);
                    }
                }

                $this->add_configured_custom_claims_to_userdata($userdata, $token);
            }

            if (empty($userdata['mail'])) {
                $upn = $userdata['userPrincipalName'] ?? null;
                $fallbackemail = auth_oidc_upn_as_email($upn);
                if (!empty($fallbackemail)) {
                    $userdata['mail'] = $fallbackemail;
                } else {
                    $dummyemail = auth_oidc_generate_dummy_email($upn, $userdata['objectId'] ?? null);
                    if (!empty($dummyemail)) {
                        $userdata['mail'] = $dummyemail;
                        \auth_oidc\utils::debug(
                            'No email address was received from Microsoft for this user; using generated placeholder ' .
                                'email address "' . $dummyemail . '" instead.',
                            'auth_oidc\loginflow\base::get_userinfo',
                            ['username' => $username, 'userPrincipalName' => $upn]
                        );
                    }
                }
            }

            $updateduser = static::apply_configured_fieldmap_from_token($userdata, $eventtype);
            $userinfo = (array)$updateduser;
        }

        return $userinfo;
    }

    /**
     * Apply configured field mapping from token information to an empty user object.
     *
     * @param array $userdata
     * @param string $eventtype
     * @return stdClass
     */
    public static function apply_configured_fieldmap_from_token(array $userdata, string $eventtype) {
        $user = new stdClass();

        $fieldmappings = auth_oidc_get_field_mappings();

        foreach ($fieldmappings as $localfield => $fieldmapping) {
            $remotefield = $fieldmapping['field_map'];
            $behavior = $fieldmapping['update_local'];

            if (!auth_oidc_fieldmap_applies_to_event($behavior, $eventtype)) {
                // Field mapping doesn't apply to this event type.
                continue;
            }

            if (isset($userdata[$remotefield])) {
                $value = auth_oidc_convert_datetime_profile_field_value($localfield, $userdata[$remotefield]);
                $user->$localfield = auth_oidc_trim_user_field_value($localfield, $value);
            }
        }

        return $user;
    }

    /**
     * Set an HTTP client to use.
     *
     * @param \auth_oidc\httpclientinterface $httpclient
     */
    public function set_httpclient(\auth_oidc\httpclientinterface $httpclient) {
        $this->httpclient = $httpclient;
    }

    /**
     * Handle OIDC disconnection from Moodle account.
     *
     * @param bool $justremovetokens If true, just remove the stored OIDC tokens for the user; otherwise, revert login methods.
     * @param bool $donotremovetokens If true, do not remove tokens when disconnecting. This migrates from a login account
     *                                to a "linked" account.
     * @param url|null $redirect URL to redirect to if successful.
     * @param url|null $selfurl The page this is accessed from, used for some redirects.
     * @param int|null $userid ID of the user to disconnect; uses the current user if not provided.
     */
    public function disconnect(
        $justremovetokens = false,
        $donotremovetokens = false,
        ?url $redirect = null,
        ?url $selfurl = null,
        $userid = null
    ) {
        global $USER, $DB, $CFG;
        if ($redirect === null) {
            $redirect = new url('/auth/oidc/ucp.php');
        }
        if ($selfurl === null) {
            $selfurl = new url('/auth/oidc/ucp.php', ['action' => 'disconnectlogin']);
        }

        // Get the record of the user involved. Current user if no ID received.
        if (empty($userid)) {
            $userid = $USER->id;
        }
        $userrec = $DB->get_record('user', ['id' => $userid]);
        if (empty($userrec)) {
            redirect($redirect);
            die();
        }

        if ($justremovetokens === true) {
            // Delete token data.
            $DB->delete_records('auth_oidc_token', ['userid' => $userrec->id]);
            \auth_oidc\rolesync::remove_user_roles((int) $userrec->id);
            $eventdata = ['objectid' => $userrec->id, 'userid' => $userrec->id];
            $event = \auth_oidc\event\user_disconnected::create($eventdata);
            $event->trigger();
            redirect($redirect);
        } else {
            global $OUTPUT, $PAGE;
            require_once($CFG->dirroot . '/user/lib.php');
            $PAGE->set_url($selfurl->out());
            $PAGE->set_context(system::instance());
            $PAGE->set_pagelayout('standard');
            $USER->editing = false;

            $ucptitle = get_string('ucp_disconnect_title', 'auth_oidc', $this->config->opname);
            $PAGE->navbar->add($ucptitle, $PAGE->url);
            $PAGE->set_title($ucptitle);

            // Check if we have recorded the user's previous login method.
            $prevmethodrec = $DB->get_record('auth_oidc_prevlogin', ['userid' => $userrec->id]);
            $prevauthmethod = null;
            if (!empty($prevmethodrec) && is_enabled_auth($prevmethodrec->method) === true) {
                $prevauthmethod = $prevmethodrec->method;
            }
            // Manual is always available, we don't need it twice.
            if ($prevauthmethod === 'manual') {
                $prevauthmethod = null;
            }

            // We need either the user's previous method or the manual login plugin to be enabled for disconnection.
            if (empty($prevauthmethod) && is_enabled_auth('manual') !== true) {
                throw new moodle_exception('errornodisconnectionauthmethod', 'auth_oidc');
            }

            // Check to see if the user has a username created by OIDC, or a self-created username.
            // OIDC-created usernames are usually very verbose, so we'll allow them to choose a sensible one.
            // Otherwise, keep their existing username.
            $oidctoken = $DB->get_record('auth_oidc_token', ['userid' => $userrec->id]);
            $ccun = (isset($oidctoken->oidcuniqid) && strtolower($oidctoken->oidcuniqid) === $userrec->username) ? true : false;
            $customdata = [
                'canchooseusername' => $ccun,
                'prevmethod' => $prevauthmethod,
                'donotremovetokens' => $donotremovetokens,
                'redirect' => $redirect,
                'userid' => $userrec->id,
            ];

            $mform = new \auth_oidc\form\disconnect($selfurl, $customdata);

            if ($mform->is_cancelled()) {
                redirect($redirect);
            } else if ($fromform = $mform->get_data()) {
                if (
                    empty($fromform->newmethod) || ($fromform->newmethod !== $prevauthmethod &&
                    $fromform->newmethod !== 'manual')
                ) {
                    throw new moodle_exception('errorauthdisconnectinvalidmethod', 'auth_oidc');
                }

                $updateduser = new stdClass();

                if ($fromform->newmethod === 'manual') {
                    if (empty($fromform->password)) {
                        throw new moodle_exception('errorauthdisconnectemptypassword', 'auth_oidc');
                    }
                    if ($customdata['canchooseusername'] === true) {
                        if (empty($fromform->username)) {
                            throw new moodle_exception('errorauthdisconnectemptyusername', 'auth_oidc');
                        }

                        if (strtolower($fromform->username) !== $userrec->username) {
                            $newusername = strtolower($fromform->username);
                            $usercheck = ['username' => $newusername, 'mnethostid' => $CFG->mnet_localhost_id];
                            if ($DB->record_exists('user', $usercheck) === false) {
                                $updateduser->username = $newusername;
                            } else {
                                throw new moodle_exception('errorauthdisconnectusernameexists', 'auth_oidc');
                            }
                        }
                    }
                    $updateduser->auth = 'manual';
                    $updateduser->password = $fromform->password;
                } else if ($fromform->newmethod === $prevauthmethod) {
                    $updateduser->auth = $prevauthmethod;
                    // We can't use \core\user::update_user() as it will rehash the value.
                    if (!empty($prevmethodrec->password)) {
                        $manualuserupdate = new stdClass();
                        $manualuserupdate->id = $userrec->id;
                        $manualuserupdate->password = $prevmethodrec->password;
                        $DB->update_record('user', $manualuserupdate);
                    }
                }

                // Update user.
                $updateduser->id = $userrec->id;
                try {
                    \core\user::update_user($updateduser);
                } catch (moodle_exception $e) {
                    throw new moodle_exception($e->errorcode, '', $selfurl);
                }

                // The user's roles are no longer synced from the ID token, so remove the roles role sync assigned.
                \auth_oidc\rolesync::remove_user_roles((int) $userrec->id);

                // Delete token data.
                if (empty($fromform->donotremovetokens)) {
                    $DB->delete_records('auth_oidc_token', ['userid' => $userrec->id]);

                    $eventdata = ['objectid' => $userrec->id, 'userid' => $userrec->id];
                    $event = \auth_oidc\event\user_disconnected::create($eventdata);
                    $event->trigger();
                }

                // If we're dealing with the current user, refresh the object.
                if ($userrec->id == $USER->id) {
                    $USER = $DB->get_record('user', ['id' => $USER->id]);
                }

                if (!empty($fromform->redirect)) {
                    redirect($fromform->redirect);
                } else {
                    redirect($redirect);
                }
            }

            echo $OUTPUT->header();
            $mform->display();
            echo $OUTPUT->footer();
        }
    }

    /**
     * Handle requests to the redirect URL.
     *
     * @return mixed Determined by loginflow.
     */
    public function handleredirect() {
    }

    /**
     * Construct the OpenID Connect client.
     *
     * @return oidcclient The constructed client.
     */
    protected function get_oidcclient() {
        global $CFG;
        if (empty($this->httpclient) || !($this->httpclient instanceof \auth_oidc\httpclientinterface)) {
            $this->httpclient = new \auth_oidc\httpclient();
        }

        if (!auth_oidc_is_setup_complete()) {
            throw new moodle_exception('errorauthnocredsandendpoints', 'auth_oidc');
        }

        $clientid = (isset($this->config->clientid)) ? $this->config->clientid : null;
        $clientsecret = (isset($this->config->clientsecret)) ? $this->config->clientsecret : null;
        $redirecturi = (!empty($CFG->loginhttps)) ? str_replace('http://', 'https://', $CFG->wwwroot) : $CFG->wwwroot;
        $redirecturi .= '/auth/oidc/';
        $tokenresource = (isset($this->config->oidcresource)) ? $this->config->oidcresource : null;
        $scope = (isset($this->config->oidcscope)) ? $this->config->oidcscope : null;

        $client = new oidcclient($this->httpclient);
        $client->setcreds($clientid, $clientsecret, $redirecturi, $tokenresource, $scope);

        $client->setendpoints(['auth' => $this->config->authendpoint, 'token' => $this->config->tokenendpoint]);

        return $client;
    }

    /**
     * Get the verifier used to check id_token signatures.
     *
     * @return idtokenverifier
     */
    protected function get_idtoken_verifier(): idtokenverifier {
        return new idtokenverifier($this->config);
    }

    /**
     * Validate the time and audience claims of an id_token, as required by OpenID Connect Core section 3.1.3.7.
     *
     * @param jwt $idtoken The id_token to validate.
     * @throws moodle_exception If the token is expired, not yet valid, or was not issued for this client.
     */
    protected function validate_idtoken_claims(jwt $idtoken): void {
        $leeway = 300;
        $now = time();

        $exp = $idtoken->claim('exp');
        if (!is_numeric($exp) || $now > (int) $exp + $leeway) {
            utils::debug('Expired or missing exp claim', __METHOD__, $idtoken);
            throw new moodle_exception('errorauthinvalididtoken', 'auth_oidc');
        }

        $nbf = $idtoken->claim('nbf');
        if (!empty($nbf) && (!is_numeric($nbf) || $now + $leeway < (int) $nbf)) {
            utils::debug('Token not yet valid', __METHOD__, $idtoken);
            throw new moodle_exception('errorauthinvalididtoken', 'auth_oidc');
        }

        $clientid = $this->config->clientid ?? '';
        if ($clientid !== '') {
            $aud = $idtoken->claim('aud');
            $audiences = is_array($aud) ? $aud : [$aud];
            if (!in_array($clientid, $audiences, true)) {
                utils::debug('Invalid aud claim', __METHOD__, $idtoken);
                throw new moodle_exception('errorauthinvalididtoken', 'auth_oidc');
            }
        }
    }

    /**
     * Process an idtoken, extract uniqid and construct jwt object.
     *
     * @param string $idtoken Encoded id token.
     * @param string $orignonce Original nonce to validate received nonce against.
     * @return array List of oidcuniqid and constructed idtoken jwt.
     */
    protected function process_idtoken($idtoken, $orignonce = '') {
        // Verify the signature and issuer, then decode idtoken.
        $this->get_idtoken_verifier()->verify((string) $idtoken);
        $idtoken = jwt::instance_from_encoded($idtoken);
        $sub = $idtoken->claim('sub');
        if (empty($sub)) {
            utils::debug('Invalid idtoken', __METHOD__, $idtoken);
            throw new moodle_exception('errorauthinvalididtoken', 'auth_oidc');
        }
        $receivednonce = $idtoken->claim('nonce');
        if (!empty($orignonce) && (empty($receivednonce) || $receivednonce !== $orignonce)) {
            utils::debug('Invalid nonce', __METHOD__, $idtoken);
            throw new moodle_exception('errorauthinvalididtoken', 'auth_oidc');
        }

        $this->validate_idtoken_claims($idtoken);

        // Use 'oid' if available (Microsoft-specific), or fall back to standard "sub" claim.
        $oidcuniqid = $idtoken->claim('oid');
        if (empty($oidcuniqid)) {
            $oidcuniqid = $idtoken->claim('sub');
        }
        return [$oidcuniqid, $idtoken];
    }

    /**
     * Check user restrictions, if present.
     *
     * This check will return false if there are restrictions in place that the user did not meet, otherwise it will return
     * true. If there are no restrictions in place, this will return true.
     *
     * @param jwt $idtoken The ID token of the user who is trying to log in.
     * @return bool Whether the restriction check passed.
     */
    protected function checkrestrictions(jwt $idtoken) {
        // User restrictions are not available for Microsoft Entra External ID, so a saved restriction is not applied.
        if (auth_oidc_is_entra_external_id()) {
            return true;
        }

        $restrictions = (isset($this->config->userrestrictions)) ? trim($this->config->userrestrictions) : '';
        $hasrestrictions = false;
        $userpassed = false;
        if ($restrictions !== '') {
            $restrictions = explode("\n", $restrictions);
            // Check main user identifier claim based on IdP type, and falls back to oidc-standard "sub" if still empty.
            $oidcusername = $this->get_oidc_username_from_token_claim($idtoken);
            foreach ($restrictions as $restriction) {
                $restriction = trim($restriction);
                if ($restriction !== '') {
                    $hasrestrictions = true;
                    ob_start();
                    try {
                        $pattern = '/' . $restriction . '/';
                        if (isset($this->config->userrestrictionscasesensitive) && !$this->config->userrestrictionscasesensitive) {
                            $pattern .= 'i';
                        }
                        $count = @preg_match($pattern, $oidcusername, $matches);
                        if (!empty($count)) {
                            $userpassed = true;
                            // Close the output buffer started above before leaving the loop.
                            ob_end_clean();
                            break;
                        }
                    } catch (moodle_exception $e) {
                        $debugdata = [
                            'exception' => $e,
                            'restriction' => $restriction,
                            'tomatch' => $oidcusername,
                        ];
                        utils::debug('Error running user restrictions.', __METHOD__, $debugdata);
                    }
                    $contents = ob_get_contents();
                    ob_end_clean();
                    if (!empty($contents)) {
                        $debugdata = [
                            'contents' => $contents,
                            'restriction' => $restriction,
                            'tomatch' => $oidcusername,
                        ];
                        utils::debug('Output while running user restrictions.', __METHOD__, $debugdata);
                    }
                }
            }
        }
        return ($hasrestrictions === true && $userpassed !== true) ? false : true;
    }

    /**
     * Create a token for a user, thus linking a Moodle user to an OpenID Connect user.
     *
     * @param string $oidcuniqid A unique identifier for the user.
     * @param array $username The username of the Moodle user to link to.
     * @param array $authparams Parameters received from the auth request.
     * @param array $tokenparams Parameters received from the token request.
     * @param jwt $idtoken A JWT object representing the received id_token.
     * @param int $userid
     * @param null|string $originalupn
     * @return stdClass The created token database record.
     */
    protected function createtoken(
        $oidcuniqid,
        $username,
        $authparams,
        $tokenparams,
        jwt $idtoken,
        $userid = 0,
        $originalupn = null
    ) {
        global $DB;

        if (!is_null($originalupn)) {
            $oidcusername = $originalupn;
        } else {
            // Determine remote username depending on IdP type, or fall back to standard 'sub'.
            $oidcusername = $this->get_oidc_username_from_token_claim($idtoken, 'auto');
        }

        $useridentifier = $this->get_oidc_username_from_token_claim($idtoken);

        // We should not fail here (idtoken was verified earlier to at least contain 'sub', but just in case...).
        if (empty($oidcusername) || empty($useridentifier)) {
            throw new moodle_exception('errorauthinvalididtoken', 'auth_oidc');
        }

        // Cleanup old invalid token with the same oidcusername.
        $DB->delete_records('auth_oidc_token', ['oidcusername' => $oidcusername]);

        // Cleanup old token with the same Moodle username to prevent duplicates.
        $DB->delete_records('auth_oidc_token', ['username' => $username]);

        // Handle "The existing token for this user does not contain a valid user ID" error.
        if ($userid == 0) {
            $userrec = $DB->get_record('user', ['username' => $username]);
            if ($userrec) {
                $userid = $userrec->id;
            }
        }

        $tokenrec = new stdClass();
        $tokenrec->oidcuniqid = $oidcuniqid;
        $tokenrec->username = $username;
        $tokenrec->userid = $userid;
        $tokenrec->oidcusername = $oidcusername;
        $tokenrec->useridentifier = $useridentifier;
        $tokenrec->tokenresource = !empty($tokenparams['resource']) ? $tokenparams['resource'] : $this->config->oidcresource;
        $tokenrec->scope = !empty($tokenparams['scope']) ? $tokenparams['scope'] : $this->config->oidcscope;
        $tokenrec->authcode = $authparams['code'];
        $tokenrec->token = $tokenparams['access_token'];
        if (!empty($tokenparams['expires_on'])) {
            $tokenrec->expiry = $tokenparams['expires_on'];
        } else if (isset($tokenparams['expires_in'])) {
            $tokenrec->expiry = time() + $tokenparams['expires_in'];
        } else {
            $tokenrec->expiry = time() + DAYSECS;
        }
        $tokenrec->refreshtoken = !empty($tokenparams['refresh_token']) ? $tokenparams['refresh_token'] : ''; // TBD?
        $tokenrec->idtoken = $tokenparams['id_token'];
        $tokenrec->id = $DB->insert_record('auth_oidc_token', $tokenrec);
        return $tokenrec;
    }

    /**
     * Update a token with a new auth code and access token data.
     *
     * @param int $tokenid The database record ID of the token to update.
     * @param array $authparams Parameters received from the auth request.
     * @param array $tokenparams Parameters received from the token request.
     */
    protected function updatetoken($tokenid, $authparams, $tokenparams) {
        global $DB;
        $tokenrec = new stdClass();
        $tokenrec->id = $tokenid;
        $tokenrec->authcode = $authparams['code'];
        $tokenrec->token = $tokenparams['access_token'];
        if (!empty($tokenparams['expires_on'])) {
            $tokenrec->expiry = $tokenparams['expires_on'];
        } else if (isset($tokenparams['expires_in'])) {
            $tokenrec->expiry = time() + $tokenparams['expires_in'];
        } else {
            $tokenrec->expiry = time() + DAYSECS;
        }
        $tokenrec->refreshtoken = !empty($tokenparams['refresh_token']) ? $tokenparams['refresh_token'] : ''; // TBD?
        $tokenrec->idtoken = $tokenparams['id_token'];
        $DB->update_record('auth_oidc_token', $tokenrec);
    }

    /**
     * Get OIDC username from token claims based on configured claim.
     *
     * @param jwt $idtoken The OIDC ID token.
     * @param string $bindingusernameclaim The configured binding username claim.
     * @return string|null The OIDC username if found, null otherwise.
     */
    protected function get_oidc_username_from_token_claim(jwt $idtoken, string $bindingusernameclaim = ''): ?string {
        if (empty($idtoken)) {
            return '';
        }

        if (empty($bindingusernameclaim)) {
            $bindingusernameclaim = get_config('auth_oidc', 'bindingusernameclaim');
            if (empty($bindingusernameclaim)) {
                $bindingusernameclaim = 'auto';
                set_config('bindingusernameclaim', $bindingusernameclaim, 'auth_oidc');
            }
        }

        switch ($bindingusernameclaim) {
            case 'custom':
                $bindingusernameclaim = get_config('auth_oidc', 'customclaimname');
                // No break.
            case 'preferred_username':
            case 'email':
            case 'upn':
            case 'unique_name':
            case 'sub':
            case 'oid':
            case 'samaccountname':
                $oidcusername = $idtoken->claim($bindingusernameclaim);
                break;
            case 'auto':
                if (auth_oidc_is_entra_external_id()) {
                    // The sign-in name and the email address of an External ID user can change, which would break the link
                    // to the Moodle account, so use the stable identifiers.
                    $oidcusername = $idtoken->claim('oid');
                    if (empty($oidcusername)) {
                        $oidcusername = $idtoken->claim('sub');
                    }

                    break;
                }

                if (auth_oidc_uses_v2_endpoints()) {
                    $oidcusername = $idtoken->claim('preferred_username');
                    if (empty($oidcusername)) {
                        $oidcusername = $idtoken->claim('email');
                    }
                } else {
                    $oidcusername = $idtoken->claim('upn');
                    if (empty($oidcusername)) {
                        $oidcusername = $idtoken->claim('unique_name');
                    }
                }

                if (empty($oidcusername)) {
                    $oidcusername = $idtoken->claim('oid'); // Azure-specific.
                }

                if (empty($oidcusername)) {
                    $oidcusername = $idtoken->claim('sub');
                }

                break;
            default:
                $oidcusername = '';
        }

        // The claim selected for Microsoft Entra External ID users may be missing from the token, for example when the
        // optional claim was not added to the app registration. Fall back to the stable identifiers, as for automatic choice.
        if (empty($oidcusername) && auth_oidc_is_entra_external_id()) {
            $oidcusername = $idtoken->claim('oid');
            if (empty($oidcusername)) {
                $oidcusername = $idtoken->claim('sub');
            }
        }

        return $oidcusername;
    }

    /**
     * Add configured custom claims from a token into the user data array.
     *
     * @param array $userdata User data array to update.
     * @param jwt $token The JWT token to extract claims from.
     */
    protected function add_configured_custom_claims_to_userdata(array &$userdata, jwt $token): void {
        $customclaims = auth_oidc_get_validated_custom_claim_names();
        if (empty($customclaims)) {
            return;
        }

        foreach ($customclaims as $claimname) {
            $claimvalue = auth_oidc_custom_claim_value_to_string($token->claim($claimname));
            if ($claimvalue === null) {
                continue;
            }

            $prefixedkey = auth_oidc_get_custom_claim_prefixed_key($claimname);
            if (!isset($userdata[$prefixedkey])) {
                $userdata[$prefixedkey] = $claimvalue;
            }

            if (!isset($userdata[$claimname])) {
                $userdata[$claimname] = $claimvalue;
            }
        }
    }
}
