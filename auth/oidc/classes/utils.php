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
 * Utility functions.
 *
 * @package auth_oidc
 * @author James McQuillan <james.mcquillan@remote-learner.net>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2014 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace auth_oidc;

use Exception;
use moodle_exception;
use auth_oidc\event\action_failed;
use core\context\system;
use core\url;

/**
 * General purpose utility class.
 */
class utils {
    /**
     * Whether the request is made over HTTPS, directly or through a reverse proxy that Moodle is configured for.
     *
     * @return bool
     */
    public static function is_secure_request(): bool {
        global $CFG;
        return is_https() || !empty($CFG->sslproxy);
    }

    /**
     * Re-emit the session cookie with "SameSite=None; Secure" so it is kept inside a cross-site iframe.
     *
     * Since MDL-83526 core sets SameSite=Lax on the session cookie, which browsers reject when the page is
     * embedded cross-site, e.g. in the Microsoft Teams tab. Must be called after the session id is final
     * (after complete_user_login()) and before any output is sent.
     */
    public static function set_session_cookie_samesite_none(): void {
        global $CFG;

        if (!is_https() && empty($CFG->sslproxy)) {
            return;
        }

        $cookieparams = session_get_cookie_params();
        setcookie(session_name(), session_id(), [
            'path' => $cookieparams['path'],
            'domain' => $cookieparams['domain'],
            'secure' => true,
            'httponly' => $cookieparams['httponly'],
            'samesite' => 'None',
        ]);
    }

    /**
     * Process an OIDC JSON response.
     *
     * @param string $response The received JSON.
     * @param array $expectedstructure
     * @return array The parsed JSON.
     * @throws moodle_exception
     */
    public static function process_json_response($response, array $expectedstructure = []) {
        $result = @json_decode($response, true);
        if (empty($result) || !is_array($result)) {
            self::debug('Bad response received', __METHOD__, $response);
            throw new moodle_exception('erroroidccall', 'auth_oidc');
        }

        if (isset($result['error'])) {
            $errmsg = 'Error response received.';
            self::debug($errmsg, __METHOD__, $result);
            if (isset($result['error_description'])) {
                $isadminconsent = optional_param('admin_consent', false, PARAM_BOOL);
                if ($isadminconsent) {
                    if (
                        get_config('auth_oidc', 'idptype') == AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM &&
                        auth_oidc_is_local_365_installed() &&
                        $result['error'] === 'invalid_grant' &&
                        isset($result['error_codes']) && count($result['error_codes']) == 1 &&
                        $result['error_codes'][0] == 53003
                    ) {
                        $localo365configurationpageurl = new url('/admin/settings.php', ['section' => 'local_o365']);
                        throw new moodle_exception(
                            'settings_adminconsent_error_53003',
                            'local_o365',
                            $localo365configurationpageurl,
                            '',
                            $result['error_description']
                        );
                    }
                }
                throw new moodle_exception('erroroidccall_message', 'auth_oidc', '', $result['error_description']);
            } else {
                throw new moodle_exception('erroroidccall', 'auth_oidc');
            }
        }

        foreach ($expectedstructure as $key => $val) {
            if (!isset($result[$key])) {
                $errmsg = 'Invalid structure received. No "' . $key . '"';
                self::debug($errmsg, __METHOD__, $result);
                throw new moodle_exception('erroroidccall', 'auth_oidc');
            }

            if ($val !== null && $result[$key] !== $val) {
                $strreceivedval = self::tostring($result[$key]);
                $strval = self::tostring($val);
                $errmsg = 'Invalid structure received. Invalid "' . $key . '". Received "' . $strreceivedval .
                    '", expected "' . $strval . '"';
                self::debug($errmsg, __METHOD__, $result);
                throw new moodle_exception('erroroidccall', 'auth_oidc');
            }
        }
        return $result;
    }

    /**
     * Convert any value into a debuggable string.
     *
     * @param mixed $val The variable to convert.
     * @return string A string representation.
     */
    public static function tostring($val) {
        if (is_scalar($val)) {
            if (is_bool($val)) {
                return '(bool)' . (string)(int)$val;
            } else {
                return '(' . gettype($val) . ')' . (string)$val;
            }
        } else if (is_null($val)) {
            return '(null)';
        } else if ($val instanceof Exception) {
            $valinfo = [
                'file' => $val->getFile(),
                'line' => $val->getLine(),
                'message' => $val->getMessage(),
            ];
            if ($val instanceof moodle_exception) {
                $valinfo['debuginfo'] = $val->debuginfo;
                $valinfo['errorcode'] = $val->errorcode;
                $valinfo['module'] = $val->module;
            }
            return json_encode($valinfo, JSON_PRETTY_PRINT);
        } else {
            return json_encode($val, JSON_PRETTY_PRINT);
        }
    }

    /**
     * Record a debug message.
     *
     * @param string $message The debug message to log.
     * @param string $where
     * @param null $debugdata
     */
    public static function debug($message, $where = '', $debugdata = null) {
        $debugmode = (bool)get_config('auth_oidc', 'debugmode');
        if ($debugmode === true) {
            $debugbacktrace = debug_backtrace();
            $debugbacktracechecksum = md5(json_encode($debugbacktrace));

            $otherdata = static::make_json_safe([
                'other' => [
                    'message' => $message,
                    'where' => $where,
                    'debugdata' => $debugdata,
                    'backtrace_checksum' => $debugbacktracechecksum,
                ],
            ]);
            $event = action_failed::create($otherdata);
            $event->trigger();

            $debugbacktracedata = [
                'checksum' => $debugbacktracechecksum,
                'backtrace' => $debugbacktrace,
            ];

            debugging(json_encode($debugbacktracedata), DEBUG_DEVELOPER);
        }
    }

    /**
     * Make a JSON structure safe for logging.
     *
     * @param mixed $data The data to make safe.
     * @return mixed The safe data.
     */
    private static function make_json_safe($data) {
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = static::make_json_safe($value);
            }
        } else if (is_object($data)) {
            $data = (array)$data;
            foreach ($data as $key => $value) {
                $data[$key] = static::make_json_safe($value);
            }
        } else if (is_bool($data)) {
            $data = (int)$data;
        } else if (is_null($data)) {
            $data = null;
        } else if (!is_scalar($data)) {
            $data = (string)$data;
        }
        return $data;
    }

    /**
     * Get the redirect URL that should be set in the identity provider
     *
     * @return string The redirect URL.
     */
    public static function get_redirecturl() {
        $redirecturl = new url('/auth/oidc/');
        return $redirecturl->out(false);
    }

    /**
     * Get the front channel logout URL that should be set in the identity provider.
     *
     * @return string The redirect URL.
     */
    public static function get_frontchannellogouturl() {
        $logouturl = new url('/auth/oidc/logout.php');
        return $logouturl->out(false);
    }

    /**
     * Get and check existence of OIDC client certificate path.
     *
     * @return string|bool cert path if exists otherwise false
     */
    public static function get_certpath() {
        $clientcertfile = get_config('auth_oidc', 'clientcertfile');
        $certlocation = self::get_openssl_internal_path();
        $certfile = "$certlocation/$clientcertfile";

        if (is_file($certfile) && is_readable($certfile)) {
            return "file://$certfile";
        }

        return false;
    }

    /**
     * Get and check existence of OIDC client key path.
     *
     * @return string|bool key path if exists otherwise false
     */
    public static function get_keypath() {
        $clientprivatekeyfile = get_config('auth_oidc', 'clientprivatekeyfile');
        $keylocation = self::get_openssl_internal_path();
        $keyfile = "$keylocation/$clientprivatekeyfile";

        if (is_file($keyfile) && is_readable($keyfile)) {
            return "file://$keyfile";
        }

        return false;
    }

    /**
     * Get openssl cert base path, which is dataroot/microsoft_certs.
     *
     * @return string base path to put cert files
     */
    public static function get_openssl_internal_path() {
        global $CFG;

        return $CFG->dataroot . '/microsoft_certs';
    }

    /**
     * Add a unique constraint on (oidcuniqid, tokenresource) to the auth_oidc_token table, removing duplicate
     * tokens first.
     *
     * Removes duplicate tokens, keeping the latest one for each (oidcuniqid, tokenresource) pair.
     * Uses a temporary table to work around MySQL error 1093 and PostgreSQL parameter limits.
     *
     * The index is created with the XMLDB API, so oidcuniqid must be short enough (200 characters) for the combined
     * index with tokenresource to stay within xmldb_index::INDEX_COMPOSED_MAX_BYTES.
     */
    public static function add_token_unique_constraint(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('auth_oidc_token');
        $index = new \xmldb_index('authoidctoken_uniq_ix', XMLDB_INDEX_UNIQUE, ['oidcuniqid', 'tokenresource']);

        if ($dbman->index_exists($table, $index)) {
            // Unique constraint already present, nothing to do.
            return;
        }

        // Deliberately let any failure here propagate: swallowing it would let the calling
        // upgrade step reach its savepoint even though the uniqueness guarantee was never
        // established, silently leaving the database inconsistent with the code.
        $temptable = 'auth_oidc_token_keep_ids';

        // Step 1: Create a temporary table with the IDs to keep. The XMLDB API is used so the correct syntax is
        // generated for every supported database (for example SQL Server has no CREATE TEMPORARY TABLE).
        // The id field is deliberately not a sequence, because explicit ids are inserted into it.
        $keeptable = new \xmldb_table($temptable);
        if ($dbman->table_exists($keeptable)) {
            $dbman->drop_table($keeptable);
        }
        $keeptable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $keeptable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $dbman->create_temp_table($keeptable);

        // Step 2: Insert the IDs to keep (latest token for each oidcuniqid, tokenresource pair).
        $sql = "INSERT INTO {" . $temptable . "} (id)
                SELECT MAX(id) FROM {auth_oidc_token}
                GROUP BY oidcuniqid, tokenresource";
        $DB->execute($sql);

        // Step 3: Delete duplicates not in the temporary table.
        $sql = "DELETE FROM {auth_oidc_token} WHERE id NOT IN (SELECT id FROM {" . $temptable . "})";
        $DB->execute($sql);

        // Step 4: Drop the temporary table.
        $dbman->drop_table($keeptable);

        // Step 5: Add unique constraint on (oidcuniqid, tokenresource) to prevent duplicate tokens.
        $dbman->add_index($table, $index);
    }

    /**
     * Migrate a site's selected stock icon if it used one of the icon choices that have been
     * removed from the icon selector.
     *
     * The 'auth_oidc/icon' setting stores a "component:pix" identifier. The set of stock
     * choices has been reduced to a handful of icons relevant to this plugin. A removed choice
     * that has a direct Microsoft-branded replacement is remapped to it; any other removed
     * choice was a generic core Moodle icon with no plugin-specific meaning and is reset to the
     * plugin's default icon.
     *
     * Safe to call more than once: once a site's 'icon' setting is no longer one of the removed
     * choices every subsequent call is a no-op.
     */
    public static function migrate_removed_icon_choices(): void {
        $currenticon = get_config('auth_oidc', 'icon');
        if (empty($currenticon)) {
            return;
        }

        if (!empty(get_config('auth_oidc', 'customicon'))) {
            // A custom icon is already in use and takes priority, so the stock icon setting is
            // not currently affecting what is displayed. Nothing to migrate.
            return;
        }

        // Icons that have simply been replaced with another stock icon: the choice was removed
        // from the selector but a suitable replacement exists, so just point the setting at it.
        $remappedicons = [
            'auth_oidc:o365' => 'auth_oidc:office_365',
            // The Microsoft 365 logo is now the single icon used for both Microsoft and Microsoft 365.
            'auth_oidc:microsoft' => 'auth_oidc:microsoft_365',
            'auth_oidc:microsoft_365_copilot' => 'auth_oidc:microsoft_365',
        ];
        if (isset($remappedicons[$currenticon])) {
            set_config('icon', $remappedicons[$currenticon], 'auth_oidc');
            return;
        }

        $keepicons = [
            'auth_oidc:microsoft_365',
            'auth_oidc:office_365',
            'auth_oidc:openid',
            'auth_oidc:keycloak',
        ];
        if (in_array($currenticon, $keepicons, true)) {
            return;
        }

        // Every other removed choice was a generic core Moodle icon (a lock, an arrow, a
        // person, ...) with no Microsoft-specific meaning. Core ships these as SVG only, and
        // the custom icon file area deliberately rejects SVG (see
        // AUTH_OIDC_CUSTOMICON_ALLOWED_EXTENSIONS in lib.php), so the original image cannot be
        // preserved. Fall back to the plugin's default icon.
        set_config('icon', 'auth_oidc:microsoft_365', 'auth_oidc');
    }

    /**
     * Undo a custom login icon migration that produced an icon the login page cannot render.
     *
     * An earlier version of {@see self::migrate_removed_icon_choices()} copied the site's
     * chosen core stock icon into the 'auth_oidc/customicon' file area. Core stock icons are
     * SVG, which auth_oidc_initialize_customicon() refuses to publish to pix_plugins/ (see
     * AUTH_OIDC_CUSTOMICON_ALLOWED_EXTENSIONS), so those sites are left with a 'customicon'
     * setting that looks populated but shows an empty icon on the login page.
     *
     * This detects that state - a stored custom icon named 'migrated_*' whose extension is not
     * one auth_oidc_initialize_customicon() can publish - clears it, removes any stale published
     * file, and restores the default stock icon. It is a no-op on any other site.
     */
    public static function repair_failed_icon_migration(): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/auth/oidc/lib.php');

        $customicon = get_config('auth_oidc', 'customicon');
        if (empty($customicon) || !preg_match('#^/migrated_.+\.([^.]+)$#', $customicon, $matches)) {
            return;
        }
        if (in_array(strtolower($matches[1]), AUTH_OIDC_CUSTOMICON_ALLOWED_EXTENSIONS, true)) {
            // The migrated icon uses a publishable format, so it renders correctly. Leave it be.
            return;
        }

        $systemcontext = system::instance();
        $fs = get_file_storage();

        // Config and file writes are wrapped together so a later call still sees a consistent
        // state (both cleared, or neither) if this fails partway through.
        $transaction = $DB->start_delegated_transaction();
        $fs->delete_area_files($systemcontext->id, 'auth_oidc', 'customicon', 0);
        unset_config('customicon', 'auth_oidc');
        set_config('icon', 'auth_oidc:microsoft_365', 'auth_oidc');
        $transaction->allow_commit();

        // Drop any icon that a previously-valid extension had published, then rebuild caches so
        // the login page stops pointing at it.
        $publishedicons = glob($CFG->dataroot . '/pix_plugins/auth/oidc/0/customicon.*');
        foreach ($publishedicons ?: [] as $publishedicon) {
            @unlink($publishedicon);
        }
        theme_reset_all_caches();
    }
}
