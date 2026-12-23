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
 * OIDC application configuration page.
 *
 * @package auth_oidc
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2022 onwards Microsoft, Inc. (http://microsoft.com/)
 */

use auth_oidc\form\application;
use core\context\system;
use core\output\notification;
use core\url;

require_once(dirname(__FILE__) . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/formslib.php');
require_once($CFG->dirroot . '/auth/oidc/lib.php');

require_login();

$url = new url('/auth/oidc/manageapplication.php');
$PAGE->set_url($url);
$PAGE->set_context(system::instance());
$PAGE->set_pagelayout('admin');
$PAGE->set_heading(get_string('settings_page_application_wizard', 'auth_oidc'));
$PAGE->set_title(get_string('settings_page_application_wizard', 'auth_oidc'));

$jsparams = [AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM, AUTH_OIDC_AUTH_METHOD_SECRET, AUTH_OIDC_AUTH_METHOD_CERTIFICATE,
    get_string('auth_method_certificate', 'auth_oidc'), AUTH_OIDC_IDP_TYPE_NOT_CONNECTED];
$jsmodule = [
    'name' => 'auth_oidc',
    'fullpath' => '/auth/oidc/js/module.js',
];
$PAGE->requires->jquery();
$PAGE->requires->js_init_call('M.auth_oidc.init', $jsparams, true, $jsmodule);
auth_oidc_require_endpoint_autoupdate_js('id_idptype', 'id_authendpoint', 'id_tokenendpoint');
$PAGE->requires->js_init_call(
    'M.auth_oidc.init_scope',
    ['#id_idptype', '#id_oidcscope', AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM],
    true,
    $jsmodule
);

navigation_node::require_admin_tree();

require_admin();

$oidcconfig = get_config('auth_oidc');

$form = new application(null, ['oidcconfig' => $oidcconfig]);

$formdata = [];
$secretfields = ['clientsecret', 'clientcertpassphrase'];

// Check if form was submitted (to handle validation errors).
$formsubmitted = optional_param('submitbutton', '', PARAM_TEXT);

foreach (
    [
        'idptype', 'microsoftcloud', 'clientid', 'clientauthmethod', 'clientsecret', 'clientprivatekey', 'clientcert',
        'clientcertsource', 'clientprivatekeyfile', 'clientcertfile', 'clientcertpassphrase',
        'authendpoint', 'tokenendpoint', 'oidcresource', 'oidcscope', 'secretexpiryrecipients',
        'bindingusernameclaim', 'customclaimname', 'customclaims',
    ] as $field
) {
    if (isset($oidcconfig->$field)) {
        // Mask sensitive secret fields for display only.
        if (in_array($field, $secretfields) && !empty($oidcconfig->$field)) {
            $formdata[$field] = auth_oidc_mask_secret($oidcconfig->$field);
        } else {
            $formdata[$field] = $oidcconfig->$field;
        }
    }
}

// After form validation errors, if the change checkbox wasn't checked, restore the masked value.
if ($formsubmitted) {
    $changesecret = optional_param('changesecret', 0, PARAM_BOOL);
    $changecertpassphrase = optional_param('changecertpassphrase', 0, PARAM_BOOL);

    if (!$changesecret && !empty($oidcconfig->clientsecret)) {
        $formdata['clientsecret'] = auth_oidc_mask_secret($oidcconfig->clientsecret);
    }
    if (!$changecertpassphrase && !empty($oidcconfig->clientcertpassphrase)) {
        $formdata['clientcertpassphrase'] = auth_oidc_mask_secret($oidcconfig->clientcertpassphrase);
    }
}

$form->set_data($formdata);

if ($form->is_cancelled()) {
    redirect($url);
} else if ($fromform = $form->get_data()) {
    // Handle odd cases where clientauthmethod is not received.
    if (!isset($fromform->clientauthmethod)) {
        $fromform->clientauthmethod = optional_param('clientauthmethod', AUTH_OIDC_AUTH_METHOD_SECRET, PARAM_INT);
    }

    // Prepare config settings to save.
    $configstosave = ['idptype', 'microsoftcloud', 'clientid', 'clientauthmethod', 'authendpoint', 'tokenendpoint',
        'oidcresource', 'oidcscope', 'customclaims'];

    // Depending on the value of clientauthmethod, save clientsecret or (clientprivatekey and clientcert).
    switch ($fromform->clientauthmethod) {
        case AUTH_OIDC_AUTH_METHOD_SECRET:
            $configstosave[] = 'clientsecret';
            if (isset($fromform->secretexpiryrecipients)) {
                $configstosave[] = 'secretexpiryrecipients';
            }
            break;
        case AUTH_OIDC_AUTH_METHOD_CERTIFICATE:
            $configstosave[] = 'clientcertsource';
            $configstosave[] = 'clientcertpassphrase';
            switch ($fromform->clientcertsource) {
                case AUTH_OIDC_AUTH_CERT_SOURCE_TEXT:
                    $configstosave[] = 'clientprivatekey';
                    $configstosave[] = 'clientcert';
                    break;
                case AUTH_OIDC_AUTH_CERT_SOURCE_FILE:
                    $configstosave[] = 'clientprivatekeyfile';
                    $configstosave[] = 'clientcertfile';
                    break;
            }
            break;
    }

    // Only the IdP type is saved while no IdP type is chosen: the other fields are hidden and not configured.
    if ($fromform->idptype == AUTH_OIDC_IDP_TYPE_NOT_CONNECTED) {
        $configstosave = ['idptype'];
    }

    // Check whether the site is connected to Microsoft Graph before saving, because saving the settings clears the application
    // tokens and the verify setup results.
    $isgraphapiconnected = auth_oidc_is_graph_api_connected();

    // Save config settings.
    $previousidptype = (int) get_config('auth_oidc', 'idptype');
    $verifysetupinvalid = false;
    $settingschanged = false;
    foreach ($configstosave as $config) {
        // A setting that is hidden in the form, such as the resource for the IdP types that do not use it, is not submitted.
        if (!property_exists($fromform, $config)) {
            continue;
        }

        $existingsetting = get_config('auth_oidc', $config);
        $newvalue = $fromform->$config;

        // Handle secret fields specially.
        if (in_array($config, $secretfields)) {
            // If the value is a masked secret and hasn't changed, skip updating it.
            if (auth_oidc_is_masked_secret($newvalue)) {
                // Check if the masked value matches what we would have displayed.
                if ($existingsetting && auth_oidc_mask_secret($existingsetting) === $newvalue) {
                    // Value hasn't been changed, skip this field.
                    continue;
                }
            }

            // CRITICAL: Prevent saving empty secret when there's an existing one.
            // This handles cases where the field is disabled and submits empty.
            if (empty(trim($newvalue)) && !empty($existingsetting)) {
                // Don't delete existing secret with empty value - skip this field.
                continue;
            }
        }

        if ($newvalue != $existingsetting) {
            // Redact secret fields in the config log to prevent exposing sensitive values.
            if (in_array($config, $secretfields)) {
                $logoldvalue = !empty($existingsetting) ? '[REDACTED]' : '';
                $lognewvalue = !empty($newvalue) ? '[REDACTED]' : '';
                add_to_config_log($config, $logoldvalue, $lognewvalue, 'auth_oidc');
            } else {
                add_to_config_log($config, $existingsetting, $newvalue, 'auth_oidc');
            }
            set_config($config, $newvalue, 'auth_oidc');
            $settingschanged = true;
            if (in_array($config, AUTH_OIDC_VERIFYSETUP_SETTINGS)) {
                $verifysetupinvalid = true;
            }
        }
    }

    // The logout endpoint follows the IdP type.
    auth_oidc_convert_logout_endpoint($previousidptype, (int) $fromform->idptype);

    // The application tokens and the verify setup results are cleared when the settings are saved. Send the site admin to verify
    // the setup again only if the site was connected to Microsoft Graph, and the IdP type has a Microsoft Graph application:
    // there is none for "Not connected", Other and Microsoft Entra External ID.
    $nographidptypes = [
        AUTH_OIDC_IDP_TYPE_NOT_CONNECTED,
        AUTH_OIDC_IDP_TYPE_OTHER,
        AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID,
    ];
    if ($verifysetupinvalid && $isgraphapiconnected && !in_array($fromform->idptype, $nographidptypes)) {
        redirect(auth_oidc_get_verifysetup_url(), get_string('application_updated_microsoft', 'auth_oidc'));
    } else if ($settingschanged) {
        redirect($url, get_string('application_updated', 'auth_oidc'));
    } else {
        redirect($url, get_string('application_not_changed', 'auth_oidc'));
    }
}

echo $OUTPUT->header();
echo auth_oidc_get_settings_nav_html('authsettingoidc', get_string('settings_page_application_wizard', 'auth_oidc'));

// Point to the App permissions page of local_o365 to register the app in Microsoft Entra ID, when local_o365 is installed and
// the IdP type is, or is not yet, Microsoft Entra ID. Other IdP types have no app in Microsoft Entra ID that local_o365 uses.
$registerappidptypes = [
    AUTH_OIDC_IDP_TYPE_NOT_CONNECTED,
    AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID,
    AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM,
];
if (
    auth_oidc_is_local_365_installed() &&
    file_exists($CFG->dirroot . '/local/o365/permissions.php') &&
    in_array((int) get_config('auth_oidc', 'idptype'), $registerappidptypes, true)
) {
    $registerapp = get_string('application_registerapp', 'auth_oidc', (object) [
        'permissionsurl' => (new url('/local/o365/permissions.php'))->out(),
        'docsurl' => get_docs_url('Microsoft_365#Option_B:_Manual_registration'),
    ]);
    echo $OUTPUT->notification($registerapp, notification::NOTIFY_INFO, false);
}

$form->display();

echo $OUTPUT->footer();
