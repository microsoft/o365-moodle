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
 * Plugin library.
 *
 * @package auth_oidc
 * @author James McQuillan <james.mcquillan@remote-learner.net>
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2014 onwards Microsoft, Inc. (http://microsoft.com/)
 */

use auth_oidc\jwt;
use auth_oidc\utils;
use core\context\system;
use core\context\user;
use core\url;

// IdP types.
/**
 * No identity provider configured yet. This is the default until the integration is set up.
 *
 * It is deliberately falsy, so that the existing empty checks of the IdP type treat it as "not set up".
 */
const AUTH_OIDC_IDP_TYPE_NOT_CONNECTED = 0;

/**
 * Microsoft Entra ID identity provider type.
 */
const AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID = 1;

/**
 * Microsoft Identity Platform identity provider type.
 */
const AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM = 2;

/**
 * Other identity provider type.
 */
const AUTH_OIDC_IDP_TYPE_OTHER = 3;

/**
 * Microsoft Entra External ID identity provider type.
 */
const AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID = 4;

// Microsoft Entra ID / Microsoft endpoint version.
/**
 * Unknown Microsoft endpoint version.
 */
const AUTH_OIDC_MICROSOFT_ENDPOINT_VERSION_UNKNOWN = 0;

/**
 * Microsoft endpoint version 1.
 */
const AUTH_OIDC_MICROSOFT_ENDPOINT_VERSION_1 = 1;

/**
 * Microsoft endpoint version 2.
 */
const AUTH_OIDC_MICROSOFT_ENDPOINT_VERSION_2 = 2;

// Microsoft cloud.
/**
 * Global Microsoft cloud.
 */
const AUTH_OIDC_MICROSOFT_CLOUD_GLOBAL = 1;

/**
 * Microsoft cloud in China operated by 21Vianet.
 */
const AUTH_OIDC_MICROSOFT_CLOUD_CHINA = 2;

// Microsoft cloud endpoints.
/**
 * Base URL of the Microsoft Entra sign-in service.
 */
const AUTH_OIDC_MICROSOFT_LOGIN_URL = 'https://login.microsoftonline.com';

/**
 * Base URL of the Microsoft Entra sign-in service in China operated by 21Vianet.
 */
const AUTH_OIDC_MICROSOFT_LOGIN_URL_CHINA = 'https://login.partner.microsoftonline.cn';

/**
 * Microsoft Graph resource URL.
 */
const AUTH_OIDC_MICROSOFT_GRAPH_RESOURCE = 'https://graph.microsoft.com';

/**
 * Microsoft Graph resource URL in China operated by 21Vianet.
 */
const AUTH_OIDC_MICROSOFT_GRAPH_RESOURCE_CHINA = 'https://microsoftgraph.chinacloudapi.cn';

// OIDC application authentication method.
/**
 * OIDC application authentication method using secret.
 */
const AUTH_OIDC_AUTH_METHOD_SECRET = 1;

/**
 * OIDC application authentication method using certificate.
 */
const AUTH_OIDC_AUTH_METHOD_CERTIFICATE = 2;

// OIDC application auth certificate source.
/**
 * OIDC application authentication certificate source from text.
 */
const AUTH_OIDC_AUTH_CERT_SOURCE_TEXT = 1;

/**
 * OIDC application authentication certificate source from file.
 */
const AUTH_OIDC_AUTH_CERT_SOURCE_FILE = 2;

/**
 * File extensions accepted for the 'auth_oidc/customicon' upload setting.
 *
 * SVG is deliberately excluded: unlike the plugin's own bundled stock icons, this file is
 * admin-uploaded and served as-is from dataroot, so allowing SVG here would let an admin
 * upload active content (script/event handlers). Shared by the setting's file picker
 * (settings.php) and the extension allow-list checked before copying the file into
 * pix_plugins (auth_oidc_initialize_customicon()) so the two can't drift apart.
 */
const AUTH_OIDC_CUSTOMICON_ALLOWED_EXTENSIONS = ['png', 'jpg', 'gif'];

/**
 * Settings of auth_oidc that make the results of the Microsoft 365 "Verify setup" check invalid when they are updated.
 *
 * The check is made with an application token, which is requested using the IdP type, Microsoft cloud, client ID, client
 * credentials and endpoints below. The OIDC scope is listed because updating it has always reset the application tokens.
 * Settings that only affect user login, e.g. custom claims, are not listed.
 *
 * When one of these settings is updated, the application tokens and the verify setup results are cleared by
 * \local_o365\observers::handle_config_log_created(), and the site admin is sent to the verify setup page.
 */
const AUTH_OIDC_VERIFYSETUP_SETTINGS = [
    'idptype',
    'microsoftcloud',
    'clientid',
    'clientauthmethod',
    'clientsecret',
    'clientcertsource',
    'clientprivatekey',
    'clientcert',
    'clientprivatekeyfile',
    'clientcertfile',
    'clientcertpassphrase',
    'authendpoint',
    'tokenendpoint',
    'oidcresource',
    'oidcscope',
];

/**
 * Check whether the site is connected to Microsoft Graph.
 *
 * The site is connected when local_o365 is installed, and either an application token is stored or the results of the
 * "Verify setup" check are cached.
 *
 * @return bool
 */
function auth_oidc_is_graph_api_connected(): bool {
    if (!auth_oidc_is_local_365_installed()) {
        return false;
    }

    $apptokens = get_config('local_o365', 'apptokens');
    $apptokens = $apptokens ? unserialize_array($apptokens) : [];
    if (!empty($apptokens) && is_array($apptokens)) {
        return true;
    }

    return !empty(get_config('local_o365', 'verifysetupresult'));
}

/**
 * Get the URL of the page where the Microsoft 365 integration setup is verified.
 *
 * @return url
 */
function auth_oidc_get_verifysetup_url(): url {
    return new url('/admin/settings.php', ['section' => 'local_o365']);
}

/**
 * Check whether the current page is an admin page where settings are saved.
 *
 * @return bool
 */
function auth_oidc_is_admin_settings_page(): bool {
    global $PAGE;

    if (!$PAGE->has_set_url()) {
        return false;
    }

    foreach (['/admin/settings.php', '/admin/search.php'] as $path) {
        if ($PAGE->url->compare(new url($path), URL_MATCH_BASE)) {
            return true;
        }
    }

    return false;
}

/**
 * Ask for the site admin to be sent to the page where the Microsoft 365 integration setup is verified.
 *
 * Called after an update of a setting made the verify setup results invalid. Only changes saved on an admin settings page
 * need this, as the other pages that update these settings redirect by themselves. Nothing is done when the identity provider
 * isn't a Microsoft one, because there is no setup to verify.
 *
 * The redirect isn't made straight away, because the other settings submitted together with the updated one wouldn't be
 * saved. It's made by auth_oidc_redirect_to_verifysetup() when the admin settings are loaded again after saving.
 *
 * @return void
 */
function auth_oidc_request_verifysetup(): void {
    global $SESSION;

    if (!auth_oidc_is_admin_settings_page() || optional_param('action', '', PARAM_ALPHANUMEXT) !== 'save-settings') {
        return;
    }

    // Microsoft Entra External ID has no Microsoft Graph application either.
    $idptype = get_config('auth_oidc', 'idptype');
    if (empty($idptype) || in_array($idptype, [AUTH_OIDC_IDP_TYPE_OTHER, AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID])) {
        return;
    }

    $SESSION->auth_oidc_verifysetuprequested = true;
}

/**
 * Send the site admin to the page where the Microsoft 365 integration setup is verified, if it was requested.
 *
 * Called when the admin settings are loaded. Does nothing unless auth_oidc_request_verifysetup() was called before, and the
 * current page is an admin settings page that isn't the verify setup page.
 *
 * @return void
 */
function auth_oidc_redirect_to_verifysetup(): void {
    global $PAGE, $SESSION;

    if (empty($SESSION->auth_oidc_verifysetuprequested) || !auth_oidc_is_admin_settings_page()) {
        return;
    }

    unset($SESSION->auth_oidc_verifysetuprequested);

    $verifysetupurl = auth_oidc_get_verifysetup_url();
    if ($PAGE->url->compare($verifysetupurl, URL_MATCH_PARAMS)) {
        // The site admin is on the page already.
        return;
    }

    redirect(
        $verifysetupurl,
        get_string('settings_verifysetup_required', 'local_o365'),
        null,
        \core\output\notification::NOTIFY_WARNING
    );
}

/**
 * Return the value of an auth_oidc setting, preferring the value submitted in the current settings form.
 *
 * Moodle runs the updated callback of a setting right after that setting is written, so settings that are saved later
 * in the same form submission still hold their old value. Reading the submitted value avoids validating stale data.
 *
 * @param string $name The setting name, without the plugin name.
 * @return mixed The submitted value when present in the request, otherwise the saved value.
 */
function auth_oidc_get_submitted_or_saved_config(string $name) {
    $submitted = optional_param('s_auth_oidc_' . $name, null, PARAM_RAW);

    return $submitted ?? get_config('auth_oidc', $name);
}

/**
 * Validate authentication settings for invalid combinations.
 *
 * Checks for invalid combinations that could break authentication:
 * - Certificate auth with Entra v1/Other IdP types (not supported)
 * - Secret auth without a configured client secret
 * - Certificate auth without required cert/key fields
 *
 * @param string $settingname The full name of the setting that was updated.
 * @return void
 */
function auth_oidc_validate_auth_settings(string $settingname) {
    auth_oidc_validate_binding_username_claim();

    $idptype = auth_oidc_get_submitted_or_saved_config('idptype');
    $clientauthmethod = auth_oidc_get_submitted_or_saved_config('clientauthmethod');

    if (empty($idptype) || empty($clientauthmethod)) {
        return;
    }

    $errors = [];

    // Validate clientauthmethod according to idptype.
    if (
        in_array($idptype, [
            AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID,
            AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID,
            AUTH_OIDC_IDP_TYPE_OTHER,
        ])
    ) {
        if ($clientauthmethod != AUTH_OIDC_AUTH_METHOD_SECRET) {
            $errors[] = get_string('error_invalid_client_authentication_method', 'auth_oidc');
        }
    } else if ($idptype == AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM) {
        if (!in_array($clientauthmethod, [AUTH_OIDC_AUTH_METHOD_SECRET, AUTH_OIDC_AUTH_METHOD_CERTIFICATE])) {
            $errors[] = get_string('error_invalid_client_authentication_method', 'auth_oidc');
        }
    }

    // Validate authentication-method-specific requirements.
    if ($clientauthmethod == AUTH_OIDC_AUTH_METHOD_SECRET) {
        $clientsecret = auth_oidc_get_submitted_or_saved_config('clientsecret');
        if (empty($clientsecret)) {
            $errors[] = get_string('error_empty_client_secret', 'auth_oidc');
        }
    } else if ($clientauthmethod == AUTH_OIDC_AUTH_METHOD_CERTIFICATE) {
        $clientcertsource = auth_oidc_get_submitted_or_saved_config('clientcertsource');

        if ($clientcertsource == AUTH_OIDC_AUTH_CERT_SOURCE_TEXT) {
            $clientprivatekey = auth_oidc_get_submitted_or_saved_config('clientprivatekey');
            $clientcert = auth_oidc_get_submitted_or_saved_config('clientcert');

            if (empty($clientprivatekey)) {
                $errors[] = get_string('error_empty_client_private_key', 'auth_oidc');
            }
            if (empty($clientcert)) {
                $errors[] = get_string('error_empty_client_cert', 'auth_oidc');
            }
        } else if ($clientcertsource == AUTH_OIDC_AUTH_CERT_SOURCE_FILE) {
            $clientprivatekeyfile = auth_oidc_get_submitted_or_saved_config('clientprivatekeyfile');
            $clientcertfile = auth_oidc_get_submitted_or_saved_config('clientcertfile');

            if (empty($clientprivatekeyfile)) {
                $errors[] = get_string('error_empty_client_private_key_file', 'auth_oidc');
            }
            if (empty($clientcertfile)) {
                $errors[] = get_string('error_empty_client_cert_file', 'auth_oidc');
            }
        }
    }

    // Notify admin if validation errors are found.
    if (!empty($errors)) {
        $message = get_string('auth_settings_validation_error', 'auth_oidc') . '<ul>';
        foreach ($errors as $error) {
            $message .= '<li>' . $error . '</li>';
        }
        $message .= '</ul>';

        // Several settings share this callback, so saving them together would queue the same message repeatedly.
        static $shownmessages = [];
        if (!in_array($message, $shownmessages)) {
            $shownmessages[] = $message;
            \core\notification::error($message);
        }
    }
}

/**
 * Warn the admin if the stored "Custom" binding username claim is no longer supported for the
 * currently configured IdP type and user sync setting.
 *
 * @return void
 */
function auth_oidc_validate_binding_username_claim() {
    $idptype = get_config('auth_oidc', 'idptype');
    if (empty($idptype) || get_config('auth_oidc', 'bindingusernameclaim') !== 'custom') {
        return;
    }

    $mstypes = [AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID, AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM];
    if (in_array($idptype, $mstypes) && auth_oidc_is_local_365_installed() && auth_oidc_is_user_sync_enabled()) {
        $bindingclaimurl = new url('/admin/settings.php', ['section' => 'auth_oidc_binding_username_claim']);
        \core\notification::warning(
            get_string('warning_binding_username_claim_custom_unsupported', 'auth_oidc', $bindingclaimurl->out())
        );
    }
}

/**
 * Initialize custom icon for OIDC authentication.
 *
 * This function sets up a custom icon for the OIDC plugin by creating necessary directories
 * and copying the file into the specified location in Moodle's data directory.
 *
 * @param string $filefullname Full name of the custom icon file.
 * @return bool False if the file is missing or is a directory; void otherwise.
 */
function auth_oidc_initialize_customicon($filefullname) {
    global $CFG;

    $file = get_config('auth_oidc', 'customicon');
    $systemcontext = system::instance();
    $fullpath = "/{$systemcontext->id}/auth_oidc/customicon/0{$file}";

    $fs = get_file_storage();
    if (!($file = $fs->get_file_by_hash(sha1($fullpath))) || $file->is_directory()) {
        return false;
    }
    $pixpluginsdir = 'pix_plugins/auth/oidc/0';
    $pixpluginsdirparts = explode('/', $pixpluginsdir);
    $curdir = $CFG->dataroot;
    foreach ($pixpluginsdirparts as $dir) {
        $curdir .= '/' . $dir;
        if (!file_exists($curdir)) {
            mkdir($curdir);
        }
    }

    if (file_exists($CFG->dataroot . '/pix_plugins/auth/oidc/0')) {
        // Remove any previously stored custom icon so a stale file with a different
        // extension can't take priority when the theme resolves the icon image.
        $oldiconfiles = glob($CFG->dataroot . '/pix_plugins/auth/oidc/0/customicon.*');
        foreach ($oldiconfiles ?: [] as $oldiconfile) {
            // A failed unlink (e.g. permissions, or the file already being gone) isn't fatal
            // here: copy_content_to() below will still overwrite/create the current extension's
            // file, so at worst a stale file of a different extension is left behind.
            @unlink($oldiconfile);
        }

        $extension = strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        if (!in_array($extension, AUTH_OIDC_CUSTOMICON_ALLOWED_EXTENSIONS, true)) {
            // Unexpected/empty extension: don't create a weird or unvalidated file under
            // pix_plugins. The stale files for previously-valid extensions were already
            // removed above, so this leaves no custom icon in place.
            debugging('auth_oidc: custom icon "' . $file->get_filename() . '" has unsupported extension "' . $extension .
                '" and will not be shown on the login page. Supported extensions: ' .
                implode(', ', AUTH_OIDC_CUSTOMICON_ALLOWED_EXTENSIONS) . '.', DEBUG_DEVELOPER);
            return false;
        }

        $file->copy_content_to($CFG->dataroot . "/pix_plugins/auth/oidc/0/customicon.{$extension}");
        theme_reset_all_caches();
    }
}

/**
 * Check for connection abilities.
 *
 * @param int $userid Moodle user id to check permissions for.
 * @param string $mode Mode to check
 *                     'connect' to check for connect specific capability
 *                     'disconnect' to check for disconnect capability.
 *                     'both' to check for disconnect and connect capability.
 * @param boolean $require Use require_capability rather than has_capability.
 *
 * @return boolean True if has capability.
 */
function auth_oidc_connectioncapability($userid, $mode = 'connect', $require = false) {
    $check = 'has_capability';
    if ($require) {
        // If requiring the capability and user has manageconnection than checking connect and disconnect is not needed.
        $check = 'require_capability';
        if (has_capability('auth/oidc:manageconnection', user::instance($userid), $userid)) {
            return true;
        }
    } else if ($check('auth/oidc:manageconnection', user::instance($userid), $userid)) {
        return true;
    }

    $result = false;
    switch ($mode) {
        case "connect":
            $result = $check('auth/oidc:manageconnectionconnect', user::instance($userid), $userid);
            break;
        case "disconnect":
            $result = $check('auth/oidc:manageconnectiondisconnect', user::instance($userid), $userid);
            break;
        case "both":
            $result = $check('auth/oidc:manageconnectionconnect', user::instance($userid), $userid);
            $result = $result && $check('auth/oidc:manageconnectiondisconnect', user::instance($userid), $userid);
    }
    if ($require) {
        return true;
    }

    return $result;
}

/**
 * Determine whether a field mapping's "update local" behaviour applies to an event.
 *
 * Event types are 'create' (user being created, on login or by user sync), 'login' (existing user logging in) and 'usersync'
 * (existing user updated by the user sync task).
 *
 * @param string $behavior The field mapping's update_local value: 'always', 'oncreate', 'onlogin' or 'oncreate_usersync'.
 * @param string $eventtype 'create', 'login' or 'usersync'.
 * @return bool
 */
function auth_oidc_fieldmap_applies_to_event(string $behavior, string $eventtype): bool {
    $behaviorevents = [
        'always' => ['create', 'login', 'usersync'],
        'oncreate' => ['create'],
        'onlogin' => ['login', 'usersync'],
        'oncreate_usersync' => ['create', 'usersync'],
    ];

    return isset($behaviorevents[$behavior]) && in_array($eventtype, $behaviorevents[$behavior], true);
}

/**
 * Determine if local_o365 plugins is installed.
 *
 * @return bool
 */
function auth_oidc_is_local_365_installed() {
    global $CFG, $DB;

    $dbmanager = $DB->get_manager();

    return file_exists($CFG->dirroot . '/local/o365/version.php') &&
        $DB->record_exists('config_plugins', ['plugin' => 'local_o365', 'name' => 'version']) &&
        $dbmanager->table_exists('local_o365_objects') &&
        $dbmanager->table_exists('local_o365_connections');
}

/**
 * Determine whether the Microsoft cloud in China operated by 21Vianet is used.
 *
 * The Microsoft cloud setting only applies to the Microsoft IdP types.
 *
 * @return bool
 */
function auth_oidc_use_chinese_api(): bool {
    $idptype = (int) get_config('auth_oidc', 'idptype');
    if (!in_array($idptype, [AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID, AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM])) {
        return false;
    }

    return (int) get_config('auth_oidc', 'microsoftcloud') === AUTH_OIDC_MICROSOFT_CLOUD_CHINA;
}

/**
 * Return the base URL of the Microsoft Entra sign-in service of the Microsoft cloud in use.
 *
 * @return string
 */
function auth_oidc_get_login_baseurl(): string {
    return auth_oidc_use_chinese_api() ? AUTH_OIDC_MICROSOFT_LOGIN_URL_CHINA : AUTH_OIDC_MICROSOFT_LOGIN_URL;
}

/**
 * Return the default OIDC scope for an IdP type.
 *
 * The Microsoft identity platform (v2.0) only issues refresh tokens when the offline_access scope is requested.
 *
 * @param int $idptype The IdP type, one of the AUTH_OIDC_IDP_TYPE_* constants.
 * @return string
 */
function auth_oidc_get_default_scope($idptype): string {
    $scope = 'openid profile email';
    if ((int)$idptype === AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM) {
        $scope .= ' offline_access';
    }

    return $scope;
}

/**
 * Return the Microsoft Graph resource URL of the Microsoft cloud in use.
 *
 * @return string
 */
function auth_oidc_get_graph_resource(): string {
    return auth_oidc_use_chinese_api() ? AUTH_OIDC_MICROSOFT_GRAPH_RESOURCE_CHINA : AUTH_OIDC_MICROSOFT_GRAPH_RESOURCE;
}

/**
 * Return details of all auth_oidc tokens having empty Moodle user IDs.
 *
 * @return array
 */
function auth_oidc_get_tokens_with_empty_ids() {
    global $DB;

    $emptyuseridtokens = [];

    $records = $DB->get_records('auth_oidc_token', ['userid' => '0']);

    foreach ($records as $record) {
        $item = new stdClass();
        $item->id = $record->id;
        $item->oidcusername = $record->oidcusername;
        $item->useridentifier = $record->useridentifier;
        $item->moodleusername = $record->username;
        $item->userid = 0;
        $item->oidcuniqueid = $record->oidcuniqid;
        $item->matchingstatus = get_string('unmatched', 'auth_oidc');
        $item->details = get_string('na', 'auth_oidc');
        $deletetokenurl = new url('/auth/oidc/cleanupoidctokens.php', ['id' => $record->id, 'sesskey' => sesskey()]);
        $item->action = html_writer::link($deletetokenurl, get_string('delete_token', 'auth_oidc'));

        $emptyuseridtokens[$record->id] = $item;
    }

    return $emptyuseridtokens;
}

/**
 * Return details of all auth_oidc tokens with matching Moodle user IDs, but mismatched usernames.
 *
 * @return array
 */
function auth_oidc_get_tokens_with_mismatched_usernames() {
    global $DB;

    $mismatchedtokens = [];

    $sql = 'SELECT tok.id AS id, tok.userid AS tokenuserid, tok.username AS tokenusername, tok.oidcusername AS oidcusername,
                   tok.useridentifier, tok.oidcuniqid as oidcuniqid, u.id AS muserid, u.username AS musername
              FROM {auth_oidc_token} tok
              JOIN {user} u ON u.id = tok.userid
             WHERE tok.userid != 0
               AND LOWER(u.username) != LOWER(tok.username)';
    $records = $DB->get_recordset_sql($sql);
    foreach ($records as $record) {
        $item = new stdClass();
        $item->id = $record->id;
        $item->oidcusername = $record->oidcusername;
        $item->useridentifier = $record->useridentifier;
        $item->userid = $record->muserid;
        $item->oidcuniqueid = $record->oidcuniqid;
        $item->matchingstatus = get_string('mismatched', 'auth_oidc');
        $item->details = get_string(
            'mismatched_details',
            'auth_oidc',
            ['tokenusername' => s($record->tokenusername), 'moodleusername' => s($record->musername)]
        );
        $deletetokenurl = new url('/auth/oidc/cleanupoidctokens.php', ['id' => $record->id, 'sesskey' => sesskey()]);
        $item->action = html_writer::link($deletetokenurl, get_string('delete_token_and_reference', 'auth_oidc'));

        $mismatchedtokens[$record->id] = $item;
    }

    return $mismatchedtokens;
}

/**
 * Delete the auth_oidc token with the ID.
 *
 * @param int $tokenid
 */
function auth_oidc_delete_token(int $tokenid): void {
    global $DB;

    if (auth_oidc_is_local_365_installed()) {
        $sql = 'SELECT obj.id, obj.objectid, tok.token, u.id AS userid, u.email
                  FROM {local_o365_objects} obj
                  JOIN {auth_oidc_token} tok ON obj.o365name = tok.username
                  JOIN {user} u ON obj.moodleid = u.id
                 WHERE obj.type = :type AND tok.id = :tokenid';
        if (
            $objectrecord = $DB->get_record_sql(
                $sql,
                ['type' => 'user', 'tokenid' => $tokenid],
                IGNORE_MULTIPLE
            )
        ) {
            // Delete record from local_o365_objects.
            $DB->delete_records('local_o365_objects', ['id' => $objectrecord->id]);

            // Delete record from local_o365_token.
            $DB->delete_records('local_o365_token', ['user_id' => $objectrecord->userid]);

            // Delete record from local_o365_connections.
            $DB->delete_records_select(
                'local_o365_connections',
                'muserid = :userid OR LOWER(entraidupn) = :email',
                ['userid' => $objectrecord->userid, 'email' => $objectrecord->email]
            );
        }
    }

    $DB->delete_records('auth_oidc_token', ['id' => $tokenid]);
}

/**
 * Get the number of users having tokens stored in the auth_oidc_token table.
 *
 * @param array|null $userids IDs of the Moodle users to count, or null to count all users with tokens.
 * @return int The number of users having tokens.
 */
function auth_oidc_count_users_with_tokens(?array $userids = null): int {
    global $DB;

    $where = 'userid <> 0';
    $params = [];
    if ($userids !== null) {
        if (empty($userids)) {
            return 0;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $where .= " AND userid $insql";
    }

    return $DB->count_records_sql("SELECT COUNT(DISTINCT userid) FROM {auth_oidc_token} WHERE $where", $params);
}

/**
 * Clear the stored tokens of users.
 *
 * Deletes the records in the auth_oidc_token table, and the matching records in the local_o365_token table if
 * local_o365 is installed. The user's link to the Microsoft 365 account (local_o365_objects and
 * local_o365_connections records) is kept, so users will get new tokens the next time they log in using
 * OpenID Connect, or connect to Microsoft 365.
 *
 * Token records not matched to a Moodle user (with a user ID of 0) are never deleted, they are left to the
 * cleanup OpenID Connect tokens tool.
 *
 * @param array|null $userids IDs of the Moodle users to clear the tokens of, or null to clear the tokens of all users.
 * @return int The number of auth_oidc_token records deleted.
 */
function auth_oidc_clear_user_tokens(?array $userids = null): int {
    global $DB;

    if ($userids === null) {
        $count = $DB->count_records_select('auth_oidc_token', 'userid <> 0');
        $DB->delete_records_select('auth_oidc_token', 'userid <> 0');
        if (auth_oidc_is_local_365_installed()) {
            $DB->delete_records('local_o365_token');
        }

        return $count;
    }

    $userids = array_filter($userids);
    if (empty($userids)) {
        return 0;
    }

    [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
    $count = $DB->count_records_select('auth_oidc_token', "userid $insql", $params);
    $DB->delete_records_select('auth_oidc_token', "userid $insql", $params);
    if (auth_oidc_is_local_365_installed()) {
        $DB->delete_records_select('local_o365_token', "user_id $insql", $params);
    }

    return $count;
}

/**
 * Get the list of reserved claim and field names that cannot be used as a custom claim name.
 *
 * A custom claim configured with one of these names would either silently do nothing (the name
 * already carries a specific meaning in the token or in this plugin, so the intended value would
 * never come through) or collide with an existing field mapping option. The list combines:
 *  - Standard JWT (RFC 7519) and OpenID Connect Core registered claims, which any compliant
 *    identity provider may issue with these specific meanings.
 *  - Claims specific to Microsoft Entra ID (Azure AD) v1.0/v2.0 access and ID tokens.
 *  - Claims specific to Keycloak access and ID tokens.
 *  - Claim names this plugin's "Binding username claim" setting reads directly from the token.
 *  - Remote field names this plugin already assigns a specific meaning to (see
 *    auth_oidc_get_remote_fields()).
 *
 * @return array Lower-cased reserved claim and field names.
 */
function auth_oidc_get_reserved_custom_claim_names(): array {
    // RFC 7519 JWT registered claims, and OpenID Connect Core standard claims.
    $standardclaims = [
        'iss', 'sub', 'aud', 'exp', 'nbf', 'iat', 'jti',
        'name', 'given_name', 'family_name', 'middle_name', 'nickname', 'preferred_username',
        'profile', 'picture', 'website', 'email', 'email_verified', 'gender', 'birthdate',
        'zoneinfo', 'locale', 'phone_number', 'phone_number_verified', 'address', 'updated_at',
        'auth_time', 'nonce', 'acr', 'amr', 'azp', 'at_hash', 'c_hash', 'sid',
    ];

    // Claims specific to Microsoft Entra ID (Azure AD) tokens. "roles" and "groups" are deliberately not listed: they
    // can be configured as custom claims to read App roles and group IDs from the token, and are then exposed under a
    // prefixed field mapping key (see auth_oidc_get_custom_claim_prefixed_key()) so they do not collide with the built-in
    // "Roles" and "Groups" options.
    $microsoftclaims = [
        'aio', 'acrs', 'altsecid', 'appid', 'appidacr', 'azpacr', 'ctry', 'fwd', 'group',
        'idp', 'idtyp', 'in_corp', 'ipaddr', 'login_hint', 'oid', 'onprem_sid', 'platf', 'puid',
        'pwd_exp', 'pwd_url', 'rh', 'scp', 'tenant_ctry', 'tid', 'unique_name', 'upn',
        'uti', 'ver', 'verified_primary_email', 'verified_secondary_email', 'vnet', 'wids',
        'xms_cc', 'xms_edov', 'xms_pdl', 'xms_pl', 'xms_tpl',
    ];

    // Claims specific to Keycloak tokens (standard claims above cover most of the rest).
    $keycloakclaims = ['typ', 'session_state', 'allowed-origins', 'realm_access', 'resource_access', 'scope'];

    // Claim names this plugin's "Binding username claim" setting reads directly from the token
    // (see loginflow\base::get_oidc_username_from_token_claim()); most of its options are already
    // covered above, except this one, which is specific to on-premises Active Directory claim
    // mapping (e.g. ADFS or an AD Connect-derived claim rule).
    $bindingusernameclaims = ['samaccountname'];

    // Remote field names this plugin already assigns a specific meaning to; see
    // auth_oidc_get_remote_fields() and auth_oidc_get_email_remote_fields().
    $pluginfields = [
        'bindingusernameclaim', 'objectid', 'userprincipalname', 'displayname', 'givenname',
        'surname', 'mail', 'onpremisessamaccountname', 'streetaddress', 'city', 'postalcode',
        'state', 'country', 'jobtitle', 'department', 'companyname', 'preferredlanguage',
        'employeeid', 'businessphones', 'faxnumber', 'mobilephone', 'officelocation',
        'preferredname', 'manager', 'manager_email', 'teams', 'sds_school_id', 'sds_school_name',
        'sds_school_role', 'sds_student_externalid', 'sds_student_birthdate', 'sds_student_grade',
        'sds_student_graduationyear', 'sds_student_studentnumber', 'sds_teacher_externalid',
        'sds_teacher_teachernumber',
    ];
    for ($i = 1; $i <= 15; $i++) {
        $pluginfields[] = 'extensionattribute' . $i;
    }

    $reserved = array_merge($standardclaims, $microsoftclaims, $keycloakclaims, $bindingusernameclaims, $pluginfields);

    return array_values(array_unique(array_map('strtolower', $reserved)));
}

/**
 * Get validated custom claim names from configuration.
 *
 * Parses the customclaims configuration, validates claim name format, and returns
 * the list of valid claim names to be used for token claim extraction and field mapping.
 *
 * @return array Array of validated custom claim names.
 */
function auth_oidc_get_validated_custom_claim_names() {
    $customclaimsconfig = get_config('auth_oidc', 'customclaims');
    if (empty($customclaimsconfig)) {
        return [];
    }

    // Split by space, trim, remove empty values, and remove duplicates.
    $customclaims = array_filter(array_map('trim', explode(' ', $customclaimsconfig)));
    $customclaims = array_unique($customclaims);

    $reserved = auth_oidc_get_reserved_custom_claim_names();

    $validated = [];
    foreach ($customclaims as $claimname) {
        // Validate claim name format (alphanumeric, underscore, hyphen only).
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $claimname)) {
            debugging("Invalid custom claim name skipped: $claimname", DEBUG_DEVELOPER);
            continue;
        }
        if (in_array(strtolower($claimname), $reserved, true)) {
            debugging("Reserved custom claim name skipped: $claimname", DEBUG_DEVELOPER);
            continue;
        }
        $validated[] = $claimname;
    }

    return $validated;
}

/**
 * Get the key used for a custom claim in the user data array and in field mapping settings when its name
 * collides with a built-in remote field (e.g. "roles" or "groups"), so it does not override the built-in field.
 *
 * @param string $claimname Custom claim name.
 * @return string Prefixed field key for the claim.
 */
function auth_oidc_get_custom_claim_prefixed_key(string $claimname): string {
    return 'claim:' . $claimname;
}

/**
 * Check whether a field mapping key is a prefixed custom claim key.
 *
 * @param string $key Field mapping remote field key.
 * @return bool True if the key was generated by {@see auth_oidc_get_custom_claim_prefixed_key()}.
 */
function auth_oidc_is_custom_claim_prefixed_key(string $key): bool {
    return strpos($key, auth_oidc_get_custom_claim_prefixed_key('')) === 0;
}

/**
 * Convert a token claim value to a string that can be stored in a user field.
 *
 * @param mixed $claimvalue Claim value from the token.
 * @return string|null String value, or null if the claim is empty or not a scalar or a list of scalars.
 */
function auth_oidc_custom_claim_value_to_string($claimvalue): ?string {
    if (is_array($claimvalue)) {
        $claimvalue = array_filter($claimvalue, fn($value) => is_scalar($value) && $value !== '');
        $claimvalue = $claimvalue ? implode(',', $claimvalue) : null;
    }

    if (!is_scalar($claimvalue) || $claimvalue === '') {
        return null;
    }

    return (string) $claimvalue;
}

/**
 * Process and add custom claims to remote fields array with validation.
 *
 * @param array $remotefields Existing remote fields array
 * @return array Updated remote fields array with validated custom claims
 */
function auth_oidc_process_custom_claims($remotefields) {
    $customclaims = auth_oidc_get_validated_custom_claim_names();

    // Get all existing field names as reserved to prevent overriding.
    $reserved = array_keys($remotefields);

    foreach ($customclaims as $claimname) {
        if (in_array($claimname, $reserved, true)) {
            // Expose claims colliding with a built-in field under a prefixed key.
            $remotefields[auth_oidc_get_custom_claim_prefixed_key($claimname)] =
                get_string('settings_fieldmap_field_tokenclaim', 'auth_oidc', $claimname);
            continue;
        }

        $remotefields[$claimname] = $claimname;
    }

    return $remotefields;
}

/**
 * Return the description of the tool that changes the binding username claim of users.
 *
 * The parts about the Microsoft 365 connection records, which are marked with comments in the language string, are only
 * included when the local_o365 plugin is installed and the IdP type is a Microsoft one that it works with.
 *
 * @return string
 */
function auth_oidc_get_change_binding_username_claim_tool_description(): string {
    $description = get_string('change_binding_username_claim_tool_description', 'auth_oidc');

    $idptype = (int) get_config('auth_oidc', 'idptype');
    $showmicrosoft365 = auth_oidc_is_local_365_installed() &&
        !in_array($idptype, [AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID, AUTH_OIDC_IDP_TYPE_OTHER]);

    if ($showmicrosoft365) {
        return str_replace(['<!--o365-start-->', '<!--o365-end-->'], '', $description);
    }

    // The list item before the removed one is the last of its list, so it has to end the sentence instead.
    $description = preg_replace_callback(
        '/([,;\x{3001}\x{FF0C}])(<\/li>\s*)<!--o365-start-->\s*<li>/u',
        function ($matches) {
            return ($matches[1] === "\u{3001}" ? "\u{3002}" : '.') . $matches[2] . '<!--o365-start--><li>';
        },
        $description
    );

    return preg_replace('/<!--o365-start-->.*?<!--o365-end-->\s*/s', '', $description);
}

/**
 * Return the help text shown at the top of the field mapping settings page, for the configured IdP type.
 *
 * Microsoft specific content is only included for the Microsoft IdP types.
 *
 * @return string
 */
function auth_oidc_get_field_mapping_description(): string {
    switch ((int) get_config('auth_oidc', 'idptype')) {
        case AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID:
        case AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM:
            return get_string('cfg_field_mapping_desc', 'auth_oidc');
        case AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID:
            return get_string('cfg_field_mapping_desc_external_id', 'auth_oidc', get_string('customclaims', 'auth_oidc'));
        default:
            return get_string('cfg_field_mapping_desc_generic', 'auth_oidc', get_string('customclaims', 'auth_oidc'));
    }
}

/**
 * Return the list of remote field options in field mapping.
 *
 * @return array
 */
function auth_oidc_get_remote_fields() {
    // Microsoft Graph fields are only available with local_o365, and not for Microsoft Entra External ID tenants, so
    // only the fields that come from the token claims are offered for them.
    if (auth_oidc_is_local_365_installed() && !auth_oidc_is_entra_external_id()) {
        $remotefields = [
            '' => get_string('settings_fieldmap_feild_not_mapped', 'auth_oidc'),
            'bindingusernameclaim' => get_string('settings_fieldmap_field_bindingusernameclaim', 'auth_oidc'),
            'objectId' => get_string('settings_fieldmap_field_objectId', 'auth_oidc'),
            'userPrincipalName' => get_string('settings_fieldmap_field_userPrincipalName', 'auth_oidc'),
            'displayName' => get_string('settings_fieldmap_field_displayName', 'auth_oidc'),
            'givenName' => get_string('settings_fieldmap_field_givenName', 'auth_oidc'),
            'surname' => get_string('settings_fieldmap_field_surname', 'auth_oidc'),
            'mail' => get_string('settings_fieldmap_field_mail', 'auth_oidc'),
            'onPremisesSamAccountName' => get_string('settings_fieldmap_field_onPremisesSamAccountName', 'auth_oidc'),
            'streetAddress' => get_string('settings_fieldmap_field_streetAddress', 'auth_oidc'),
            'city' => get_string('settings_fieldmap_field_city', 'auth_oidc'),
            'postalCode' => get_string('settings_fieldmap_field_postalCode', 'auth_oidc'),
            'state' => get_string('settings_fieldmap_field_state', 'auth_oidc'),
            'country' => get_string('settings_fieldmap_field_country', 'auth_oidc'),
            'jobTitle' => get_string('settings_fieldmap_field_jobTitle', 'auth_oidc'),
            'department' => get_string('settings_fieldmap_field_department', 'auth_oidc'),
            'companyName' => get_string('settings_fieldmap_field_companyName', 'auth_oidc'),
            'preferredLanguage' => get_string('settings_fieldmap_field_preferredLanguage', 'auth_oidc'),
            'employeeId' => get_string('settings_fieldmap_field_employeeId', 'auth_oidc'),
            'employeeType' => get_string('settings_fieldmap_field_employeeType', 'auth_oidc'),
            'accountEnabled' => get_string('settings_fieldmap_field_accountEnabled', 'auth_oidc'),
            'businessPhones' => get_string('settings_fieldmap_field_businessPhones', 'auth_oidc'),
            'faxNumber' => get_string('settings_fieldmap_field_faxNumber', 'auth_oidc'),
            'mobilePhone' => get_string('settings_fieldmap_field_mobilePhone', 'auth_oidc'),
            'officeLocation' => get_string('settings_fieldmap_field_officeLocation', 'auth_oidc'),
            'preferredName' => get_string('settings_fieldmap_field_preferredName', 'auth_oidc'),
            'manager' => get_string('settings_fieldmap_field_manager', 'auth_oidc'),
            'manager_email' => get_string('settings_fieldmap_field_manager_email', 'auth_oidc'),
            'teams' => get_string('settings_fieldmap_field_teams', 'auth_oidc'),
            'groups' => get_string('settings_fieldmap_field_groups', 'auth_oidc'),
            'roles' => get_string('settings_fieldmap_field_roles', 'auth_oidc'),
        ];

        $order = 0;
        while ($order++ < 15) {
            $remotefields['extensionAttribute' . $order] = get_string(
                'settings_fieldmap_field_extensionattribute',
                'auth_oidc',
                $order
            );
        }

        // SDS profile sync.
        [$sdsprofilesyncenabled, $schoolid, $schoolname] =
            local_o365\feature\sds\utils::get_profile_sync_status_with_id_name();

        if ($sdsprofilesyncenabled) {
            $remotefields['sds_school_id'] = get_string(
                'settings_fieldmap_field_sds_school_id',
                'auth_oidc',
                get_config('local_o365', 'sdsprofilesync', $schoolid)
            );
            $remotefields['sds_school_name'] = get_string(
                'settings_fieldmap_field_sds_school_name',
                'auth_oidc',
                $schoolname
            );
            $remotefields['sds_school_role'] = get_string('settings_fieldmap_field_sds_school_role', 'auth_oidc');
            $remotefields['sds_student_externalId'] = get_string('settings_fieldmap_field_sds_student_externalId', 'auth_oidc');
            $remotefields['sds_student_birthDate'] = get_string('settings_fieldmap_field_sds_student_birthDate', 'auth_oidc');
            $remotefields['sds_student_grade'] = get_string('settings_fieldmap_field_sds_student_grade', 'auth_oidc');
            $remotefields['sds_student_graduationYear'] = get_string(
                'settings_fieldmap_field_sds_student_graduationYear',
                'auth_oidc'
            );
            $remotefields['sds_student_studentNumber'] = get_string(
                'settings_fieldmap_field_sds_student_studentNumber',
                'auth_oidc'
            );
            $remotefields['sds_teacher_externalId'] = get_string('settings_fieldmap_field_sds_teacher_externalId', 'auth_oidc');
            $remotefields['sds_teacher_teacherNumber'] = get_string(
                'settings_fieldmap_field_sds_teacher_teacherNumber',
                'auth_oidc'
            );
        }

        // Add custom claims if configured, with validation.
        $remotefields = auth_oidc_process_custom_claims($remotefields);
    } else {
        $remotefields = [
            '' => get_string('settings_fieldmap_feild_not_mapped', 'auth_oidc'),
            'bindingusernameclaim' => get_string('settings_fieldmap_field_bindingusernameclaim', 'auth_oidc'),
            'objectId' => get_string('settings_fieldmap_field_objectId', 'auth_oidc'),
            'userPrincipalName' => get_string('settings_fieldmap_field_userPrincipalName', 'auth_oidc'),
            'givenName' => get_string('settings_fieldmap_field_givenName', 'auth_oidc'),
            'surname' => get_string('settings_fieldmap_field_surname', 'auth_oidc'),
            'mail' => get_string('settings_fieldmap_field_mail', 'auth_oidc'),
        ];

        // Add custom claims if configured, with validation.
        $remotefields = auth_oidc_process_custom_claims($remotefields);
    }

    return $remotefields;
}

/**
 * Return the list of available remote fields to map email field.
 *
 * @return array
 */
function auth_oidc_get_email_remote_fields() {
    $remotefields = [
        'mail' => get_string('settings_fieldmap_field_mail', 'auth_oidc'),
        'userPrincipalName' => get_string('settings_fieldmap_field_userPrincipalName', 'auth_oidc'),
    ];

    return $remotefields;
}

/**
 * Return the current field mapping settings in an array.
 *
 * @return array
 */
function auth_oidc_get_field_mappings() {
    $fieldmappings = [];

    $userfields = auth_oidc_get_all_user_fields();

    $authoidcconfig = get_config('auth_oidc');

    foreach ($userfields as $userfield) {
        $fieldmapsettingname = 'field_map_' . $userfield;
        if (property_exists($authoidcconfig, $fieldmapsettingname) && $authoidcconfig->$fieldmapsettingname) {
            $fieldsetting = [];
            $fieldsetting['field_map'] = $authoidcconfig->$fieldmapsettingname;

            $fieldlocksettingname = 'field_lock_' . $userfield;
            if (property_exists($authoidcconfig, $fieldlocksettingname)) {
                $fieldsetting['field_lock'] = $authoidcconfig->$fieldlocksettingname;
            } else {
                $fieldsetting['field_lock'] = 'unlocked';
            }

            $fieldupdatelocksettignname = 'field_updatelocal_' . $userfield;
            if (property_exists($authoidcconfig, $fieldupdatelocksettignname)) {
                $fieldsetting['update_local'] = $authoidcconfig->$fieldupdatelocksettignname;
            } else {
                $fieldsetting['update_local'] = 'always';
            }

            $fieldmappings[$userfield] = $fieldsetting;
        }
    }

    if (!array_key_exists('email', $fieldmappings)) {
        $fieldmappings['email'] = auth_oidc_apply_default_email_mapping();
    }

    return $fieldmappings;
}

/**
 * Trim a field mapping value so it fits within the database column of the local user field it will be assigned to.
 *
 * Data received from Microsoft Entra ID (e.g. a long phone number with extensions) can exceed the length allowed
 * by the Moodle database schema for the mapped field, which would otherwise cause the user creation or update to
 * fail with a database write error. Values for fields that are not plain character columns of the 'user' table,
 * such as custom profile fields, are returned unchanged.
 *
 * @param string $localfield The local user field the value will be assigned to.
 * @param mixed $value The value to be trimmed.
 * @return mixed The value, trimmed to the column length if necessary.
 */
function auth_oidc_trim_user_field_value($localfield, $value) {
    global $DB;

    static $usercolumns = null;

    if (!is_string($value)) {
        return $value;
    }

    if ($usercolumns === null) {
        $usercolumns = $DB->get_columns('user');
    }

    if (!array_key_exists($localfield, $usercolumns)) {
        return $value;
    }

    $column = $usercolumns[$localfield];
    if ($column->meta_type !== 'C' || empty($column->max_length) || $column->max_length <= 0) {
        return $value;
    }

    if (core_text::strlen($value) > $column->max_length) {
        return core_text::substr($value, 0, $column->max_length);
    }

    return $value;
}

/**
 * Convert a date string received from Microsoft Entra ID or a token claim to a timestamp for datetime profile fields.
 *
 * The datetime profile field only understands timestamps and "Y-m-d" style strings, so other formats (e.g. "2026/12/14")
 * would be saved as a wrong value. Values for other fields, and values that already are timestamps, are returned unchanged.
 *
 * Dates without a timezone are interpreted in the timezone the datetime profile field itself uses when saving (the forced
 * timezone, or else the timezone of the current user or the server), so the saved date is the one received.
 *
 * @param string $localfield The local field name, e.g. profile_field_startdate.
 * @param mixed $value The value received from Microsoft.
 * @return mixed The timestamp for datetime profile fields (0 if the date cannot be parsed), otherwise the unchanged value.
 */
function auth_oidc_convert_datetime_profile_field_value($localfield, $value) {
    global $DB;

    static $datetimefields = [];

    if (strpos($localfield, 'profile_field_') !== 0 || !is_string($value)) {
        return $value;
    }

    $shortname = substr($localfield, strlen('profile_field_'));
    if (!array_key_exists($shortname, $datetimefields)) {
        $datetimefields[$shortname] = $DB->record_exists(
            'user_info_field',
            ['shortname' => $shortname, 'datatype' => 'datetime']
        );
    }

    if (!$datetimefields[$shortname]) {
        return $value;
    }

    $value = trim($value);
    if ($value === '' || preg_match('/^-?\d+$/', $value)) {
        // Empty values and timestamps (including those before 1970) are left for the profile field to handle.
        return $value;
    }

    // Only accept a complete, absolute date: reject relative formats such as "tomorrow" and dates that PHP would roll over
    // to another day, such as 2026/02/30.
    $parsed = date_parse($value);
    if (
        $parsed['error_count'] > 0 ||
        $parsed['warning_count'] > 0 ||
        $parsed['year'] === false ||
        $parsed['month'] === false ||
        $parsed['day'] === false ||
        isset($parsed['relative'])
    ) {
        return 0;
    }

    try {
        $date = new DateTime($value, core_date::get_user_timezone_object(99));
    } catch (Exception $e) {
        return 0;
    }

    return $date->getTimestamp();
}

/**
 * Apply default email mapping settings.
 *
 * @return array
 */
function auth_oidc_apply_default_email_mapping() {
    $existingsetting = get_config('auth_oidc', 'field_map_email');
    if ($existingsetting != 'mail') {
        add_to_config_log('field_map_email', $existingsetting, 'mail', 'auth_oidc');
    }
    set_config('field_map_email', 'mail', 'auth_oidc');

    $authoidcconfig = get_config('auth_oidc');

    $fieldsetting = [];
    $fieldsetting['field_map'] = 'mail';

    if (property_exists($authoidcconfig, 'field_lock_email')) {
        $fieldsetting['field_lock'] = $authoidcconfig->field_lock_email;
    } else {
        $fieldsetting['field_lock'] = 'unlocked';
    }

    if (property_exists($authoidcconfig, 'field_updatelocal_email')) {
        $fieldsetting['update_local'] = $authoidcconfig->field_updatelocal_email;
    } else {
        $fieldsetting['update_local'] = 'always';
    }

    return $fieldsetting;
}

/**
 * Determine whether the given user principal name is itself a usable email address.
 *
 * Some Microsoft Entra ID accounts have no 'mail' attribute (for example, cloud-only accounts without an
 * Exchange Online mailbox, or on-premises accounts synced without a mail attribute set), but their UPN
 * happens to be in email format and can be used as a stand-in.
 *
 * @param string|null $upn The user's user principal name.
 * @return string|null The UPN, if it is a valid email address; otherwise null.
 */
function auth_oidc_upn_as_email(?string $upn): ?string {
    if (empty($upn)) {
        return null;
    }

    $email = filter_var($upn, FILTER_VALIDATE_EMAIL);

    return !empty($email) ? $email : null;
}

/**
 * Generate a placeholder email address for a Microsoft Entra ID user who has no usable email address, if the
 * site is configured to do so.
 *
 * @param string|null $upn The user's user principal name, used to build the placeholder address when available.
 * @param string|null $objectid The user's Entra ID object ID, used to build the placeholder address if no UPN
 *                               is available.
 * @return string|null The generated placeholder email address, or null if generation is disabled, not fully
 *                      configured, or no usable identifier is available to build one from.
 */
function auth_oidc_generate_dummy_email(?string $upn, ?string $objectid = null): ?string {
    if (empty(get_config('auth_oidc', 'generatedummyemail'))) {
        return null;
    }

    $domain = trim((string) get_config('auth_oidc', 'dummyemaildomain'));
    if (empty($domain)) {
        return null;
    }

    $identifier = !empty($upn) ? $upn : $objectid;
    if (empty($identifier)) {
        return null;
    }

    $localpart = strtolower(preg_replace('/[^a-zA-Z0-9._-]/', '', $identifier));
    if (empty($localpart)) {
        return null;
    }

    return $localpart . '@' . $domain;
}

/**
 * Helper function used to print mapping and locking for auth_oidc plugin on admin pages.
 *
 * @param stdclass $settings Moodle admin settings instance
 * @param string $auth authentication plugin shortname
 * @param array $userfields user profile fields
 * @param string $helptext help text to be displayed at top of form
 * @param boolean $mapremotefields Map fields or lock only.
 * @param boolean $updateremotefields Allow remote updates
 * @param array $customfields list of custom profile fields
 */
function auth_oidc_display_auth_lock_options(
    $settings,
    $auth,
    $userfields,
    $helptext,
    $mapremotefields,
    $updateremotefields,
    $customfields = []
) {
    global $DB;

    // Introductory explanation and help text (no heading text, since the "Field mappings" tab title already
    // identifies this page).
    if ($mapremotefields) {
        $settings->add(
            new admin_setting_heading($auth . '/data_mapping', '', $helptext)
        );
    } else {
        $settings->add(
            new admin_setting_heading($auth . '/auth_fieldlocks', new lang_string('auth_fieldlocks', 'auth'), $helptext)
        );
    }

    // Generate the list of options.
    $lockoptions = [
        'unlocked' => get_string('unlocked', 'auth'),
        'unlockedifempty' => get_string('unlockedifempty', 'auth'),
        'locked' => get_string('locked', 'auth'),
    ];

    // The user sync of local_o365 is not available for Microsoft Entra External ID.
    $usersyncavailable = auth_oidc_is_local_365_installed() && !auth_oidc_is_entra_external_id();
    if ($usersyncavailable) {
        $alwaystext = get_string('update_oncreate_and_onlogin_and_usersync', 'auth_oidc');
        $onlogintext = get_string('update_onlogin_and_usersync', 'auth_oidc');
    } else {
        $alwaystext = get_string('update_oncreate_and_onlogin', 'auth_oidc');
        $onlogintext = get_string('update_onlogin', 'auth');
    }
    $updatelocaloptions = [
        'always' => $alwaystext,
        'oncreate' => get_string('update_oncreate', 'auth'),
        'onlogin' => $onlogintext,
    ];
    if ($usersyncavailable) {
        $updatelocaloptions['oncreate_usersync'] = get_string('update_oncreate_and_usersync', 'auth_oidc');
    }

    $updateextoptions = [
        '0' => get_string('update_never', 'auth'),
        '1' => get_string('update_onupdate', 'auth'),
    ];

    // Generate the list of profile fields to allow updates / lock.
    if (!empty($customfields)) {
        $userfields = array_merge($userfields, $customfields);
        $customfieldname = $DB->get_records('user_info_field', null, '', 'shortname, name');
    }

    $remotefields = auth_oidc_get_remote_fields();
    $emailremotefields = auth_oidc_get_email_remote_fields();

    foreach ($userfields as $field) {
        // Define the fieldname we display to the  user.
        // this includes special handling for some profile fields.
        $fieldname = $field;
        $fieldnametoolong = false;
        if ($fieldname === 'lang') {
            $fieldname = get_string('language');
        } else if (!empty($customfields) && in_array($field, $customfields)) {
            // If custom field then pick name from database.
            $fieldshortname = str_replace('profile_field_', '', $fieldname);
            $fieldname = $customfieldname[$fieldshortname]->name;
            if (core_text::strlen($fieldshortname) > 67) {
                // If custom profile field name is longer than 67 characters we will not be able to store the setting
                // such as 'field_updateremote_profile_field_NOTSOSHORTSHORTNAME' in the database because the character
                // limit for the setting name is 100.
                $fieldnametoolong = true;
            }
        } else if ($fieldname == 'url') {
            $fieldname = get_string('webpage');
        } else {
            $fieldname = get_string($fieldname);
        }

        // Generate the list of fields / mappings.
        if ($fieldnametoolong) {
            // Display a message that the field can not be mapped because it's too long.
            $url = new url('/user/profile/index.php');
            $a = (object)['fieldname' => s($fieldname), 'shortname' => s($field), 'charlimit' => 67, 'link' => $url->out()];
            $settings->add(new admin_setting_heading(
                $auth . '/field_not_mapped_' . sha1($field),
                '',
                get_string('cannotmapfield', 'auth', $a)
            ));
        } else if ($mapremotefields) {
            // We are mapping to a remote field here.
            // Mapping.
            if ($field == 'email') {
                $settings->add(new admin_setting_configselect(
                    "auth_oidc/field_map_{$field}",
                    get_string('auth_fieldmapping', 'auth', $fieldname),
                    '',
                    null,
                    $emailremotefields
                ));
            } else {
                $settings->add(new admin_setting_configselect(
                    "auth_oidc/field_map_{$field}",
                    get_string('auth_fieldmapping', 'auth', $fieldname),
                    '',
                    null,
                    $remotefields
                ));
            }

            // Update local.
            $settings->add(new admin_setting_configselect(
                "auth_{$auth}/field_updatelocal_{$field}",
                get_string('auth_updatelocalfield', 'auth', $fieldname),
                '',
                'always',
                $updatelocaloptions
            ));

            // Update remote.
            if ($updateremotefields) {
                $settings->add(new admin_setting_configselect(
                    "auth_{$auth}/field_updateremote_{$field}",
                    get_string('auth_updateremotefield', 'auth', $fieldname),
                    '',
                    0,
                    $updateextoptions
                ));
            }

            // Lock fields.
            $settings->add(new admin_setting_configselect(
                "auth_{$auth}/field_lock_{$field}",
                get_string('auth_fieldlockfield', 'auth', $fieldname),
                '',
                'unlocked',
                $lockoptions
            ));
        } else {
            // Lock fields Only.
            $settings->add(new admin_setting_configselect(
                "auth_{$auth}/field_lock_{$field}",
                get_string('auth_fieldlockfield', 'auth', $fieldname),
                '',
                'unlocked',
                $lockoptions
            ));
        }
    }
}

/**
 * Return all user profile field names in an array.
 *
 * @return array|string[]|null
 */
function auth_oidc_get_all_user_fields() {
    $authplugin = get_auth_plugin('oidc');
    $userfields = $authplugin->userfields;
    $userfields = array_merge($userfields, $authplugin->get_custom_user_profile_fields());

    return $userfields;
}

/**
 * Determine the endpoint version of the given Microsoft Entra ID / Microsoft authorization or token endpoint.
 *
 * @param string $endpoint The URL of the endpoint to be checked.
 * @return int The version of the Microsoft endpoint (1 or 2) or unknown.
 */
function auth_oidc_determine_endpoint_version(string $endpoint) {
    $endpointversion = AUTH_OIDC_MICROSOFT_ENDPOINT_VERSION_UNKNOWN;

    // The sign-in service of the global Microsoft cloud, and of the one in China operated by 21Vianet (and its former host name).
    $loginurls = [
        AUTH_OIDC_MICROSOFT_LOGIN_URL . '/',
        AUTH_OIDC_MICROSOFT_LOGIN_URL_CHINA . '/',
        'https://login.chinacloudapi.cn/',
    ];
    foreach ($loginurls as $loginurl) {
        if (strpos($endpoint, $loginurl) === 0) {
            if (strpos($endpoint, 'oauth2/v2.0/') !== false) {
                $endpointversion = AUTH_OIDC_MICROSOFT_ENDPOINT_VERSION_2;
            } else if (strpos($endpoint, 'oauth2') !== false) {
                $endpointversion = AUTH_OIDC_MICROSOFT_ENDPOINT_VERSION_1;
            }

            break;
        }
    }

    return $endpointversion;
}

/**
 * Check whether the configured IdP type is Microsoft Entra External ID.
 *
 * @return bool
 */
function auth_oidc_is_entra_external_id(): bool {
    return (int) get_config('auth_oidc', 'idptype') === AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID;
}

/**
 * Check whether the configured IdP type issues v2.0 style tokens and uses scope based requests.
 *
 * This is the case for the Microsoft identity platform (v2.0) and Microsoft Entra External ID IdP types.
 *
 * @return bool
 */
function auth_oidc_uses_v2_endpoints(): bool {
    return in_array(
        (int) get_config('auth_oidc', 'idptype'),
        [AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM, AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID]
    );
}

/**
 * Check whether an endpoint is a Microsoft Entra External ID (v2.0) endpoint.
 *
 * External ID tenants use the ciamlogin.com authority host, in the form
 * https://[tenant-name].ciamlogin.com/[tenant-id]/oauth2/v2.0/[authorize|token].
 *
 * @param string $endpoint The endpoint URL.
 * @return bool
 */
function auth_oidc_is_external_id_endpoint(string $endpoint): bool {
    $parts = parse_url($endpoint);
    if (empty($parts['scheme']) || strtolower($parts['scheme']) !== 'https' || empty($parts['host'])) {
        return false;
    }

    if (!preg_match('/^[a-z0-9-]+\.ciamlogin\.com$/i', $parts['host'])) {
        return false;
    }

    $path = $parts['path'] ?? '';

    return strpos($path, '/oauth2/v2.0/') !== false &&
        !preg_match('#^/(common|organizations|consumers)/#i', $path);
}

/**
 * Check whether an endpoint uses the ciamlogin.com authority host of Microsoft Entra External ID.
 *
 * @param string $endpoint The endpoint URL.
 * @return bool
 */
function auth_oidc_is_external_id_host(string $endpoint): bool {
    $host = parse_url($endpoint, PHP_URL_HOST);

    return is_string($host) && preg_match('/^[a-z0-9-]+\.ciamlogin\.com$/i', $host) === 1;
}

/**
 * Find what is wrong with an endpoint for the Microsoft Entra External ID IdP type.
 *
 * @param string $endpoint The endpoint URL.
 * @param string $kind Either "authorize", "token" or "logout".
 * @return string|null The identifier of the language string that describes what is wrong with the endpoint, or null when it
 *     is valid.
 */
function auth_oidc_get_external_id_endpoint_error(string $endpoint, string $kind): ?string {
    $endpoint = trim($endpoint);

    if (strpos($endpoint, '<') !== false || strpos($endpoint, '>') !== false) {
        return 'error_endpoint_external_id_placeholder';
    }

    if (!auth_oidc_is_external_id_endpoint($endpoint)) {
        $path = (string) parse_url($endpoint, PHP_URL_PATH);
        if (!auth_oidc_is_external_id_host($endpoint) || strtolower((string) parse_url($endpoint, PHP_URL_SCHEME)) !== 'https') {
            return 'error_endpoint_external_id';
        }
        if (preg_match('#^/(common|organizations|consumers)/#i', $path)) {
            return 'error_endpoint_external_id_tenant';
        }
        if (preg_match('#/oauth2/(authorize|token|logout)$#', $path)) {
            return 'error_endpoint_external_id_v1';
        }

        return 'error_endpoint_external_id';
    }

    $path = (string) parse_url($endpoint, PHP_URL_PATH);
    if (substr($path, -strlen('/' . $kind)) !== '/' . $kind) {
        return 'error_endpoint_external_id_kind';
    }

    return null;
}

/**
 * Validate an endpoint for the Microsoft Entra External ID IdP type.
 *
 * @param string $endpoint The endpoint URL.
 * @param string $kind Either "authorize", "token" or "logout".
 * @return string|null The error message describing what is wrong with the endpoint, or null when it is valid.
 */
function auth_oidc_validate_external_id_endpoint(string $endpoint, string $kind): ?string {
    $errorid = auth_oidc_get_external_id_endpoint_error($endpoint, $kind);
    if ($errorid === null) {
        return null;
    }

    return get_string($errorid, 'auth_oidc', $errorid === 'error_endpoint_external_id_kind' ? $kind : null);
}

/**
 * Check whether two Microsoft Entra External ID endpoints belong to the same tenant.
 *
 * @param string $endpoint1 The first endpoint URL.
 * @param string $endpoint2 The second endpoint URL.
 * @return bool
 */
function auth_oidc_is_same_external_id_tenant(string $endpoint1, string $endpoint2): bool {
    $tenant = function (string $endpoint): string {
        $parts = parse_url(trim($endpoint));
        $segments = explode('/', ltrim($parts['path'] ?? '', '/'));

        return strtolower(($parts['host'] ?? '') . '/' . $segments[0]);
    };

    return $tenant($endpoint1) === $tenant($endpoint2);
}

/**
 * Return the default authorization and token endpoints of an IdP type.
 *
 * The Microsoft Entra External ID endpoints depend on the tenant, so a template with placeholders is returned for them,
 * which the administrator has to replace. The Microsoft cloud in China is not offered for Microsoft Entra External ID,
 * and the global cloud is used for the other Microsoft IdP types.
 *
 * @param int $idptype One of the AUTH_OIDC_IDP_TYPE_* constants.
 * @return string[] The default endpoints, indexed by "authorize" and "token". Empty strings when there is no default.
 */
function auth_oidc_get_default_endpoints(int $idptype): array {
    switch ($idptype) {
        case AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID:
            $base = AUTH_OIDC_MICROSOFT_LOGIN_URL . '/organizations/oauth2/';
            break;
        case AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM:
            $base = AUTH_OIDC_MICROSOFT_LOGIN_URL . '/organizations/oauth2/v2.0/';
            break;
        case AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID:
            $base = 'https://<tenant-name>.ciamlogin.com/<tenant-id>/oauth2/v2.0/';
            break;
        default:
            return ['authorize' => '', 'token' => ''];
    }

    return ['authorize' => $base . 'authorize', 'token' => $base . 'token'];
}

/**
 * Return the default logout endpoint of an IdP type.
 *
 * The Microsoft Entra External ID logout endpoint is next to the authorization endpoint of the tenant, so it is derived
 * from the saved authorization endpoint, or is a template with placeholders when that is not a valid endpoint yet.
 * There is no default for other IdPs, as their logout endpoint is provided by the IdP.
 *
 * @param int $idptype One of the AUTH_OIDC_IDP_TYPE_* constants.
 * @param string|null $authendpoint The authorization endpoint to derive the logout endpoint from, the saved one by default.
 * @param int|null $microsoftcloud The Microsoft cloud, one of the AUTH_OIDC_MICROSOFT_CLOUD_* constants, the saved one by
 *     default. It is only used for the Microsoft Entra ID and Microsoft identity platform IdP types.
 * @return string The default logout endpoint, or an empty string when there is no default.
 */
function auth_oidc_get_default_logout_endpoint(int $idptype, ?string $authendpoint = null, ?int $microsoftcloud = null): string {
    switch ($idptype) {
        case AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID:
            $authendpoint = trim($authendpoint ?? (string) get_config('auth_oidc', 'authendpoint'));
            if (auth_oidc_get_external_id_endpoint_error($authendpoint, 'authorize') === null) {
                return preg_replace('#/authorize(?=$|\?)#', '/logout', $authendpoint);
            }
            return 'https://<tenant-name>.ciamlogin.com/<tenant-id>/oauth2/v2.0/logout';
        case AUTH_OIDC_IDP_TYPE_OTHER:
            return '';
        default:
            $microsofttypes = [AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID, AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM];
            if ($microsoftcloud !== null && in_array($idptype, $microsofttypes)) {
                $loginurl = $microsoftcloud === AUTH_OIDC_MICROSOFT_CLOUD_CHINA
                    ? AUTH_OIDC_MICROSOFT_LOGIN_URL_CHINA
                    : AUTH_OIDC_MICROSOFT_LOGIN_URL;
            } else {
                $loginurl = auth_oidc_get_login_baseurl();
            }

            return $loginurl . '/organizations/oauth2/logout';
    }
}

/**
 * Update the saved logout endpoint when the IdP type is changed.
 *
 * Only a logout endpoint that still has the standard format of the previous IdP type is replaced, so a value that was
 * entered by the administrator is kept. The rules are the same as the ones used for the authorization and token endpoints.
 * When the endpoint of the new IdP type cannot be determined yet, the endpoint is emptied, which makes
 * Microsoft Entra External ID derive it from the authorization endpoint.
 *
 * @param int $previous The previous IdP type, one of the AUTH_OIDC_IDP_TYPE_* constants.
 * @param int $next The new IdP type, one of the AUTH_OIDC_IDP_TYPE_* constants.
 * @param string|null $authendpoint The authorization endpoint of the new IdP type, the saved one by default.
 * @param int|null $microsoftcloud The Microsoft cloud of the new IdP type, the saved one by default. It has to be passed
 *     when the cloud is changed in the same request as the IdP type, and is not saved yet.
 * @return void
 */
function auth_oidc_convert_logout_endpoint(
    int $previous,
    int $next,
    ?string $authendpoint = null,
    ?int $microsoftcloud = null
): void {
    $current = get_config('auth_oidc', 'logouturi');
    if ($previous === $next || $next === AUTH_OIDC_IDP_TYPE_NOT_CONNECTED || $current === false) {
        return;
    }

    $current = trim((string) $current);
    $isexternalid = preg_match('#^https://[^/]+\.ciamlogin\.com/[^/]+/oauth2/v2\.0/logout$#i', $current) === 1;
    $isworkforce = preg_match(
        '#^(' . preg_quote(AUTH_OIDC_MICROSOFT_LOGIN_URL, '#') . '|' . preg_quote(AUTH_OIDC_MICROSOFT_LOGIN_URL_CHINA, '#') .
        '|https://login\.chinacloudapi\.cn)/[^/]+/oauth2/logout$#',
        $current
    ) === 1;

    $newvalue = $current;
    if ($previous === AUTH_OIDC_IDP_TYPE_NOT_CONNECTED || $previous === AUTH_OIDC_IDP_TYPE_OTHER) {
        $newvalue = auth_oidc_get_default_logout_endpoint($next, $authendpoint, $microsoftcloud);
    } else if ($next === AUTH_OIDC_IDP_TYPE_OTHER) {
        // The Microsoft endpoints are of no use to another IdP.
        $newvalue = ($isexternalid || $isworkforce) ? '' : $current;
    } else if ($next === AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID) {
        $newvalue = $isworkforce ? auth_oidc_get_default_logout_endpoint($next, $authendpoint, $microsoftcloud) : $current;
    } else if ($previous === AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID) {
        $newvalue = $isexternalid ? auth_oidc_get_default_logout_endpoint($next, null, $microsoftcloud) : $current;
    }

    // A template with placeholders is not a value to save.
    if (strpos($newvalue, '<') !== false) {
        $newvalue = '';
    }

    if ($newvalue !== $current) {
        add_to_config_log('logouturi', $current, $newvalue, 'auth_oidc');
        set_config('logouturi', $newvalue, 'auth_oidc');
    }
}

/**
 * Add the script that updates the authorization and token endpoint fields when the IdP type is changed.
 *
 * Only values that still have the standard format of the previous IdP type are replaced, so values that were edited by
 * the administrator are never overwritten. The change only happens in the browser, nothing is saved until the form is.
 *
 * @param string $idptypeid HTML id of the IdP type field.
 * @param string $authendpointid HTML id of the authorization endpoint field.
 * @param string $tokenendpointid HTML id of the token endpoint field.
 * @param bool $updatedefaultinfo Whether to also update the "Default" text shown next to the fields on admin settings pages.
 * @return void
 */
function auth_oidc_require_endpoint_autoupdate_js(
    string $idptypeid,
    string $authendpointid,
    string $tokenendpointid,
    bool $updatedefaultinfo = false
): void {
    global $PAGE;

    // The script is added once per page, as it is requested by each of the endpoint fields.
    static $added = false;
    if ($added) {
        return;
    }
    $added = true;

    $config = [
        'ids' => ['idptype' => $idptypeid, 'authorize' => $authendpointid, 'token' => $tokenendpointid],
        'types' => [
            'notconnected' => AUTH_OIDC_IDP_TYPE_NOT_CONNECTED,
            'v1' => AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID,
            'v2' => AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM,
            'other' => AUTH_OIDC_IDP_TYPE_OTHER,
            'external' => AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID,
        ],
        'hosts' => [
            AUTH_OIDC_MICROSOFT_LOGIN_URL,
            AUTH_OIDC_MICROSOFT_LOGIN_URL_CHINA,
            'https://login.chinacloudapi.cn',
        ],
        'defaults' => [],
        'defaultinfo' => $updatedefaultinfo ? [
            'format' => get_string('defaultsettinginfo', 'admin', '__VALUE__'),
            'empty' => get_string('emptysettingvalue', 'admin'),
        ] : null,
    ];
    foreach ($config['types'] as $idptype) {
        $config['defaults'][$idptype] = auth_oidc_get_default_endpoints($idptype);
    }

    $js = <<<'JS'
require(['jquery'], function($) {
    var config = __CONFIG__;
    var types = config.types;
    var fields = {authorize: $('#' + config.ids.authorize), token: $('#' + config.ids.token)};
    var idptype = $('#' + config.ids.idptype);
    if (!idptype.length) {
        return;
    }

    // Show the parts of the help texts that are marked for the selected IdP type only.
    var toggleNotes = function() {
        var current = String(parseInt(idptype.val(), 10));
        $('[data-auth-oidc-idptypes]').each(function() {
            $(this).toggle(String($(this).attr('data-auth-oidc-idptypes')).split(',').indexOf(current) !== -1);
        });
    };
    toggleNotes();
    idptype.on('change', toggleNotes);

    if (!fields.authorize.length || !fields.token.length) {
        return;
    }

    var escape = function(text) {
        return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    };
    var hosts = config.hosts.map(escape).join('|');

    // Return the IdP type whose standard format the endpoint has, with the parts of a Microsoft endpoint, or null.
    var classify = function(value, kind) {
        value = $.trim(value);
        if (new RegExp('^https://[^/]+\\.ciamlogin\\.com/[^/]+/oauth2/v2\\.0/' + kind + '$', 'i').test(value)) {
            return {type: types.external};
        }
        var match = new RegExp('^(' + hosts + ')/([^/]+)/oauth2/(v2\\.0/)?' + kind + '$').exec(value);
        if (match) {
            return {type: match[3] ? types.v2 : types.v1, host: match[1], tenant: match[2]};
        }
        return null;
    };

    var defaultFor = function(type, kind) {
        return config.defaults[type] ? config.defaults[type][kind] : '';
    };

    var convert = function(previous, next, value, kind) {
        if (next == types.notconnected) {
            return value;
        }
        if (previous == types.notconnected || previous == types.other) {
            return defaultFor(next, kind);
        }
        var current = classify(value, kind);
        if (next == types.other) {
            // The Microsoft endpoints are of no use to another IdP, but custom values are kept.
            return current ? '' : value;
        }
        if (!current || current.type != previous) {
            return value;
        }
        if ((previous == types.v1 || previous == types.v2) && (next == types.v1 || next == types.v2)) {
            // Keep the host and the path part (common, organizations, tenant name or ID).
            return current.host + '/' + current.tenant + '/oauth2/' + (next == types.v2 ? 'v2.0/' : '') + kind;
        }
        return defaultFor(next, kind);
    };

    var previous = parseInt(idptype.val(), 10);
    idptype.on('change', function() {
        var next = parseInt(idptype.val(), 10);
        if (next == previous) {
            return;
        }
        $.each(fields, function(kind, field) {
            field.val(convert(previous, next, field.val(), kind));
            // Keep the "Default" text next to the field in line with the IdP type.
            var info = field.closest('.form-item').find('.form-defaultinfo');
            if (config.defaultinfo && info.length && next != types.notconnected) {
                var defaultvalue = defaultFor(next, kind);
                info.text(config.defaultinfo.format.replace('__VALUE__', defaultvalue || config.defaultinfo.empty));
            }
        });
        previous = next;
    });
});
JS;

    $PAGE->requires->js_amd_inline(str_replace('__CONFIG__', json_encode($config), $js));
}

/**
 * Return formatted form element name to be used by configuration variables in custom forms.
 *
 * @param string $stringid
 * @return string
 */
function auth_oidc_config_name_in_form(string $stringid) {
    $formatedformitemname = get_string($stringid, 'auth_oidc') .
        html_writer::span('auth_oidc | ' . $stringid, 'form-shortname d-block small text-muted');

    return $formatedformitemname;
}

/**
 * Check if the auth_oidc plugin has been configured with the minimum settings for the SSO integration to work.
 *
 * @return bool
 */
function auth_oidc_is_setup_complete() {
    $pluginconfig = get_config('auth_oidc');
    if (empty($pluginconfig->clientid) || empty($pluginconfig->idptype) || empty($pluginconfig->clientauthmethod)) {
        return false;
    }

    switch ($pluginconfig->clientauthmethod) {
        case AUTH_OIDC_AUTH_METHOD_SECRET:
            if (empty($pluginconfig->clientsecret)) {
                return false;
            }
            break;
        case AUTH_OIDC_AUTH_METHOD_CERTIFICATE:
            if (!isset($pluginconfig->clientcertsource)) {
                $existingclientcertsource = get_config('auth_oidc', 'clientcertsource');
                if ($existingclientcertsource != AUTH_OIDC_AUTH_CERT_SOURCE_TEXT) {
                    add_to_config_log('clientcertsource', $existingclientcertsource, AUTH_OIDC_AUTH_CERT_SOURCE_TEXT, 'auth_oidc');
                }
                set_config('clientcertsource', AUTH_OIDC_AUTH_CERT_SOURCE_TEXT, 'auth_oidc');
                $pluginconfig->clientcertsource = AUTH_OIDC_AUTH_CERT_SOURCE_TEXT;
            }
            switch ($pluginconfig->clientcertsource) {
                case AUTH_OIDC_AUTH_CERT_SOURCE_FILE:
                    if (!utils::get_certpath() || !utils::get_keypath()) {
                        return false;
                    }
                    break;
                case AUTH_OIDC_AUTH_CERT_SOURCE_TEXT:
                    if (empty($pluginconfig->clientcert) || empty($pluginconfig->clientprivatekey)) {
                        return false;
                    }
                    break;
            }
            break;
    }

    if (empty($pluginconfig->authendpoint) || empty($pluginconfig->tokenendpoint)) {
        return false;
    }

    return true;
}

/**
 * Determine whether an IdP type has been chosen.
 *
 * Until then ("Not connected") none of the other settings of the Microsoft plugins make sense, so their pages are hidden.
 *
 * @return bool
 */
function auth_oidc_is_idp_type_configured(): bool {
    return !empty(get_config('auth_oidc', 'idptype'));
}

/**
 * Return the name of the configured IdP type.
 *
 * @return lang_string|string
 */
function auth_oidc_get_idp_type_name() {
    $idptypename = '';

    switch (get_config('auth_oidc', 'idptype')) {
        case AUTH_OIDC_IDP_TYPE_NOT_CONNECTED:
            $idptypename = get_string('idp_type_not_connected', 'auth_oidc');
            break;
        case AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID:
            $idptypename = get_string('idp_type_microsoft_entra_id', 'auth_oidc');
            break;
        case AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM:
            $idptypename = get_string('idp_type_microsoft_identity_platform', 'auth_oidc');
            break;
        case AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID:
            $idptypename = get_string('idp_type_microsoft_entra_external_id', 'auth_oidc');
            break;
        case AUTH_OIDC_IDP_TYPE_OTHER:
            $idptypename = get_string('idp_type_other', 'auth_oidc');
            break;
    }

    return $idptypename;
}

/**
 * Return the name of the configured authentication method.
 *
 * @return lang_string|string
 */
function auth_oidc_get_client_auth_method_name() {
    $authmethodname = '';

    switch (get_config('auth_oidc', 'clientauthmethod')) {
        case AUTH_OIDC_AUTH_METHOD_SECRET:
            $authmethodname = get_string('auth_method_secret', 'auth_oidc');
            break;
        case AUTH_OIDC_AUTH_METHOD_CERTIFICATE:
            $authmethodname = get_string('auth_method_certificate', 'auth_oidc');
            break;
    }

    return $authmethodname;
}

/**
 * Return the name of the configured binding username claim.
 *
 * @return string
 */
function auth_oidc_get_binding_username_claim(): string {
    $bindingusernameclaim = get_config('auth_oidc', 'bindingusernameclaim');

    if (empty($bindingusernameclaim)) {
        $bindingusernameclaim = 'auto';
    } else if ($bindingusernameclaim === 'custom') {
        $bindingusernameclaim = get_config('auth_oidc', 'customclaimname');
    } else if (
        !in_array(
            $bindingusernameclaim,
            ['auto', 'preferred_username', 'email', 'upn', 'unique_name', 'sub', 'oid', 'samaccountname']
        )
    ) {
        $bindingusernameclaim = 'auto';
    }

    return $bindingusernameclaim;
}

/**
 * Return the claims that presents in the existing tokens.
 *
 * @return array
 * @throws moodle_exception
 */
function auth_oidc_get_existing_claims(): array {
    global $DB;

    $sql = 'SELECT *
              FROM {auth_oidc_token}
          ORDER BY expiry DESC';
    $tokenrecord = $DB->get_record_sql($sql, null, IGNORE_MULTIPLE);

    $tokenclaims = [];

    if ($tokenrecord) {
        $excludedclaims = ['appid', 'appidacr', 'app_displayname', 'ipaddr', 'scp', 'tenant_region_scope', 'ver', 'aud', 'iss',
            'iat', 'nbf', 'exp', 'idtyp', 'plantf', 'xms_tcdt', 'xms_tdbr', 'amr', 'nonce', 'tid', 'acct', 'acr', 'signin_state',
            'wids'];

        foreach (['idtoken', 'token'] as $tokenkey) {
            $decodedtoken = jwt::decode($tokenrecord->$tokenkey);
            if (is_array($decodedtoken) && count($decodedtoken) > 1) {
                foreach ($decodedtoken[1] as $claim => $value) {
                    if (
                        !in_array($claim, $excludedclaims) && (is_string($value) || is_numeric($value)) &&
                        !in_array($claim, $tokenclaims)
                    ) {
                        $tokenclaims[] = $claim;
                    }
                }
            }
        }

        asort($tokenclaims);
    }

    return $tokenclaims;
}

/**
 * Return if the user sync feature in local_o365 plugin is enabled.
 *
 * @return bool|void
 */
function auth_oidc_is_user_sync_enabled() {
    global $CFG;

    if (auth_oidc_is_local_365_installed()) {
        require_once($CFG->dirroot . '/local/o365/classes/feature/usersync/main.php');
        return local_o365\feature\usersync\main::is_enabled();
    }

    return false;
}

/**
 * Mask a secret value by showing only the first 2 characters followed by asterisks.
 * Similar to how Azure Portal masks secrets.
 *
 * @param string $secret The secret value to mask
 * @return string The masked value (e.g., "Ab**********")
 */
function auth_oidc_mask_secret($secret) {
    if (empty($secret) || strlen($secret) < 2) {
        return '**********';
    }
    return substr($secret, 0, 2) . '**********';
}

/**
 * Validate the "secret expiry notification recipients" setting value.
 *
 * The value is a comma-separated list of email addresses that the local_o365 notifysecretexpiry
 * task sends notifications to. Empty entries and surrounding whitespace are ignored, and an empty
 * list is valid (notifications then fall back to the site administrator). Only the syntax of each
 * address is checked; the domain is not resolved.
 *
 * @param string $value The raw setting value.
 * @return array List of entries that are not valid email addresses. Empty when every entry is valid.
 */
function auth_oidc_validate_secret_expiry_recipients(string $value): array {
    $invalidemails = [];
    foreach (explode(',', $value) as $email) {
        $email = trim($email);
        if ($email === '') {
            continue;
        }
        if (!validate_email($email)) {
            $invalidemails[] = $email;
        }
    }

    return $invalidemails;
}

/**
 * Validate the "custom claims" setting value.
 *
 * The value is a space-separated list of custom claim names to be read from the identity
 * provider's ID token and made available in the field mapping list. Empty entries and
 * surrounding whitespace are ignored, and an empty list is valid. Each remaining entry must
 * contain only alphanumeric characters, hyphens, and underscores, and must not be a reserved
 * claim or field name (see auth_oidc_get_reserved_custom_claim_names()) - for example a standard
 * JWT/OpenID Connect claim, a Microsoft Entra ID or Keycloak specific claim, or an existing field
 * mapping option. A reserved name would either never carry the intended value, or shadow an
 * existing field mapping option.
 *
 * @param string $value The raw setting value.
 * @return array List of entries that are not valid claim names. Empty when every entry is valid.
 */
function auth_oidc_validate_custom_claims(string $value): array {
    $reserved = auth_oidc_get_reserved_custom_claim_names();

    $invalidclaims = [];
    foreach (explode(' ', $value) as $claim) {
        $claim = trim($claim);
        if ($claim === '') {
            continue;
        }
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $claim)) {
            $invalidclaims[] = $claim;
            continue;
        }
        if (in_array(strtolower($claim), $reserved, true)) {
            $invalidclaims[] = $claim;
        }
    }

    return $invalidclaims;
}

/**
 * Check if a value appears to be a masked secret.
 *
 * @param string $value The value to check
 * @return bool True if the value is masked, false otherwise
 */
function auth_oidc_is_masked_secret($value) {
    // Check if value matches pattern: exactly 10 asterisks, or 2 chars followed by 10 asterisks.
    // This matches both cases: secrets shorter than 2 chars (masked as **********)
    // and secrets 2+ chars (masked as XX**********).
    return preg_match('/^(.{2})?\*{10}$/', $value) === 1;
}

/**
 * Build the shared header HTML for auth_oidc configuration pages: the plugin-wide heading, the Bootstrap
 * nav-tabs bar for navigating between auth_oidc settings pages, and the page-specific subtitle, plus a style
 * tag hiding the surrounding Moodle breadcrumb and default page heading (which the plugin-wide heading and tab
 * bar replace).
 *
 * Renders a row of tab links to each settings sub-page, with the current page marked as active. The "Binding
 * username claim" tab is only included if IdP type is configured, since the corresponding settings page is
 * only registered in that case.
 *
 * @param string $currentpage Section ID of the currently active page.
 * @param string|null $subtitle Page-specific subtitle to print below the tab navigation, for a page nested
 *     under a tab (e.g. the change binding username claim tool, under "Binding username claim"). The settings
 *     pages that map 1:1 to a tab (IdP and authentication, Binding username claim, ...) already open with
 *     their own heading, so they leave this null and print no subtitle here.
 * @param string|null $intro Page-specific introductory HTML to print below the tab navigation (and above the
 *     subtitle, if any), for a page that needs a lead-in paragraph rather than a title (e.g. the "IdP and
 *     authentication" page's link to the guided Application Configuration Wizard). Printed unescaped, so the
 *     caller must only pass trusted, already-safe markup (e.g. from a lang string).
 * @return string HTML for the settings page header.
 */
function auth_oidc_get_settings_nav_html(string $currentpage, ?string $subtitle = null, ?string $intro = null): string {
    $pages = [
        'authsettingoidc' => get_string('settings_page_application', 'auth_oidc'),
    ];

    // The other tabs are only included once the IdP type is configured.
    if (auth_oidc_is_idp_type_configured()) {
        $pages += [
            'auth_oidc_binding_username_claim' => get_string('settings_page_binding_username_claim', 'auth_oidc'),
            'auth_oidc_other_settings' => get_string('settings_page_other_settings', 'auth_oidc'),
            'auth_oidc_clear_user_tokens' => get_string('settings_page_clear_user_tokens', 'auth_oidc'),
            'auth_oidc_field_mapping' => get_string('settings_page_field_mapping', 'auth_oidc'),
            'auth_oidc_role_sync' => get_string('settings_page_role_sync', 'auth_oidc'),
        ];
    }

    // Tabs for admin_externalpage pages, which can't be opened through /admin/settings.php?section=.
    $externalpageurls = [
        'auth_oidc_clear_user_tokens' => new \core\url('/auth/oidc/clearusertokens.php'),
    ];

    // Hide the breadcrumb, Moodle's own page heading, and (on admin_settingpage forms) the settings form's own
    // "<h2>{$a->title}</h2>", a direct child of .settingsform printed by admin/templates/settings.mustache before
    // this nav html: the plugin-wide heading and tab bar below replace all of them.
    $html = html_writer::tag('style', '#page-navbar, .page-context-header, .settingsform > h2 { display: none; }');
    $pageheading = get_string('settings_pageheading', 'auth_oidc', get_string('pluginname', 'auth_oidc'));
    $html .= html_writer::tag('h1', $pageheading);

    $html .= html_writer::start_tag('ul', ['class' => 'nav nav-tabs mb-3']);
    foreach ($pages as $section => $label) {
        $url = $externalpageurls[$section] ?? new \core\url('/admin/settings.php', ['section' => $section]);
        $linkattrs = ['class' => 'nav-link' . ($section === $currentpage ? ' active' : '')];
        $html .= html_writer::tag('li', html_writer::link($url, $label, $linkattrs), ['class' => 'nav-item']);
    }
    $html .= html_writer::end_tag('ul');

    if ($intro !== null) {
        $html .= html_writer::div($intro);
    }

    if ($subtitle !== null) {
        $html .= html_writer::tag('h2', s($subtitle));
    }

    return $html;
}

/**
 * Build the HTML for the "advanced feature" warning shown on the binding username claim settings page.
 *
 * Uses the plugin's own .auth_oidc_warning style (see styles.css) rather than a core notification, since the
 * settings page is an admin_settingpage (body class "path-admin-setting", not "path-admin-auth-oidc"), so the
 * core "warning" notification style can't be scoped to it the way .warning_header is scoped to this plugin's
 * admin_externalpage-based pages.
 *
 * @return string HTML for the warning box.
 */
function auth_oidc_get_binding_username_claim_warning_html(): string {
    return html_writer::div(get_string('binding_username_claim_warning', 'auth_oidc'), 'auth_oidc_warning');
}
