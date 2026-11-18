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
 * Plugin settings.
 *
 * @package auth_oidc
 * @author James McQuillan <james.mcquillan@remote-learner.net>
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2014 onwards Microsoft, Inc. (http://microsoft.com/)
 */

defined('MOODLE_INTERNAL') || die();

use auth_oidc\adminsetting\auth_oidc_admin_setting_customclaims;
use auth_oidc\adminsetting\auth_oidc_admin_setting_endpoint;
use auth_oidc\adminsetting\auth_oidc_admin_setting_iconselect;
use auth_oidc\adminsetting\auth_oidc_admin_setting_idptype;
use auth_oidc\adminsetting\auth_oidc_admin_setting_logoutendpoint;
use auth_oidc\adminsetting\auth_oidc_admin_setting_redirecturi;
use auth_oidc\adminsetting\auth_oidc_admin_setting_rolesyncmapping;
use auth_oidc\adminsetting\auth_oidc_admin_setting_secretexpiryrecipients;
use auth_oidc\adminsetting\auth_oidc_admin_setting_section_heading;
use auth_oidc\adminsetting\auth_oidc_admin_setting_stateexpiry;
use auth_oidc\adminsetting\auth_oidc_admin_setting_userrestrictions;
use auth_oidc\adminsetting\auth_oidc_admin_setting_userrestrictionscasesensitive;
use auth_oidc\utils;
use core\url;

require_once($CFG->dirroot . '/auth/oidc/lib.php');

if ($hassiteconfig) {
    // Redirect the category overview page to the first settings tab, so that the Bootstrap
    // nav-tabs behave correctly instead of showing all sub-pages' content at once.
    if ($PAGE->has_set_url() && $PAGE->url->get_param('category') === 'oidcfolder') {
        redirect(new \core\url('/admin/settings.php', ['section' => 'authsettingoidc']));
    }

    // Keep the scope in line with the selected IdP type on the application settings page.
    if ($PAGE->has_set_url() && $PAGE->url->get_param('section') === 'authsettingoidc') {
        $PAGE->requires->jquery();
        $PAGE->requires->js_init_call(
            'M.auth_oidc.init_scope',
            ['#id_s_auth_oidc_idptype', '#id_s_auth_oidc_oidcscope', AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM],
            true,
            ['name' => 'auth_oidc', 'fullpath' => '/auth/oidc/js/module.js']
        );
    }

    // Add folder for OIDC settings.
    $oidcfolder = new admin_category('oidcfolder', get_string('pluginname', 'auth_oidc'));
    $ADMIN->add('authsettings', $oidcfolder);

    $idptype = get_config('auth_oidc', 'idptype');
    $notconnected = empty($idptype);

    // Application configuration settings page.
    // Registered as 'authsettingoidc' (Moodle's "authsetting<authname>" convention for auth
    // plugins) rather than a custom id, because the core "Manage authentication" page
    // (admin_setting_manageauths::output_html in lib/adminlib.php) hardcodes the settings
    // link for each auth plugin to section "authsetting<authname>". Using any other id here
    // leaves that link pointing at a non-existent section and triggers a "section error".
    $applicationsettings = new admin_settingpage(
        'authsettingoidc',
        get_string('settings_page_application', 'auth_oidc')
    );

    // Add navigation tabs, with an intro pointing to the guided Application Configuration Wizard.
    $wizardurl = new url('/auth/oidc/manageapplication.php');
    $applicationsettings->add(new admin_setting_heading(
        'auth_oidc_application_nav',
        '',
        auth_oidc_get_settings_nav_html(
            'authsettingoidc',
            null,
            get_string('settings_application_wizard_desc', 'auth_oidc', $wizardurl->out())
        )
    ));

    // Basic settings heading.
    $applicationsettings->add(new admin_setting_heading(
        'auth_oidc/application_basic_heading',
        get_string('settings_section_basic', 'auth_oidc'),
        ''
    ));

    // Redirect URI.
    $applicationsettings->add(
        new auth_oidc_admin_setting_redirecturi(
            'auth_oidc/redirecturi',
            get_string('cfg_redirecturi_key', 'auth_oidc'),
            get_string('cfg_redirecturi_desc', 'auth_oidc'),
            utils::get_redirecturl()
        )
    );

    // IdP type.
    $idptypeoptions = [
        AUTH_OIDC_IDP_TYPE_NOT_CONNECTED => get_string('idp_type_not_connected', 'auth_oidc'),
        AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID => get_string('idp_type_microsoft_entra_id', 'auth_oidc'),
        AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM => get_string('idp_type_microsoft_identity_platform', 'auth_oidc'),
        AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID => get_string('idp_type_microsoft_entra_external_id', 'auth_oidc'),
        AUTH_OIDC_IDP_TYPE_OTHER => get_string('idp_type_other', 'auth_oidc'),
    ];
    $idptypesetting = new auth_oidc_admin_setting_idptype(
        'auth_oidc/idptype',
        get_string('idptype', 'auth_oidc'),
        get_string('idptype_help', 'auth_oidc'),
        AUTH_OIDC_IDP_TYPE_NOT_CONNECTED,
        $idptypeoptions
    );
    $idptypesetting->set_updatedcallback('auth_oidc_auth_settings_updated');
    $applicationsettings->add($idptypesetting);

    // Microsoft cloud.
    $microsoftcloudoptions = [
        AUTH_OIDC_MICROSOFT_CLOUD_GLOBAL => get_string('microsoftcloud_global', 'auth_oidc'),
        AUTH_OIDC_MICROSOFT_CLOUD_CHINA => get_string('microsoftcloud_china', 'auth_oidc'),
    ];
    $microsoftcloudsetting = new admin_setting_configselect(
        'auth_oidc/microsoftcloud',
        get_string('microsoftcloud', 'auth_oidc'),
        get_string('microsoftcloud_help', 'auth_oidc'),
        AUTH_OIDC_MICROSOFT_CLOUD_GLOBAL,
        $microsoftcloudoptions
    );
    $microsoftcloudsetting->set_updatedcallback('auth_oidc_reset_app_tokens');
    $applicationsettings->add($microsoftcloudsetting);

    // Settings that only apply to the Microsoft cloud based IdP types are hidden when no IdP is configured yet, for another
    // IdP, or for Microsoft Entra External ID, which has no Microsoft cloud choice and no Microsoft Graph application.
    $nonmicrosoftidptypes = AUTH_OIDC_IDP_TYPE_NOT_CONNECTED . '|' . AUTH_OIDC_IDP_TYPE_OTHER . '|' .
        AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID;
    $applicationsettings->hide_if('auth_oidc/microsoftcloud', 'auth_oidc/idptype', 'in', $nonmicrosoftidptypes);

    // Client ID.
    $clientidsetting = new admin_setting_configtext(
        'auth_oidc/clientid',
        get_string('clientid', 'auth_oidc'),
        get_string('clientid_help', 'auth_oidc'),
        '',
        PARAM_TEXT
    );
    $clientidsetting->set_updatedcallback('auth_oidc_reset_app_tokens');
    $applicationsettings->add($clientidsetting);

    // Authentication heading.
    $applicationsettings->add(new auth_oidc_admin_setting_section_heading(
        'auth_oidc/application_auth_heading',
        get_string('settings_section_authentication', 'auth_oidc'),
        ''
    ));

    // Client authentication method.
    $clientauthmethoptions = [
        AUTH_OIDC_AUTH_METHOD_SECRET => get_string('auth_method_secret', 'auth_oidc'),
        AUTH_OIDC_AUTH_METHOD_CERTIFICATE => get_string('auth_method_certificate', 'auth_oidc'),
    ];
    $clientauthmethodsetting = new \auth_oidc\adminsetting\auth_oidc_admin_setting_clientauthmethod(
        'auth_oidc/clientauthmethod',
        get_string('clientauthmethod', 'auth_oidc'),
        get_string('clientauthmethod_help', 'auth_oidc'),
        AUTH_OIDC_AUTH_METHOD_SECRET,
        $clientauthmethoptions
    );
    $clientauthmethodsetting->set_updatedcallback('auth_oidc_auth_settings_updated');
    $applicationsettings->add($clientauthmethodsetting);

    // Client secret.
    $clientsecretsetting = new admin_setting_configpasswordunmask(
        'auth_oidc/clientsecret',
        get_string('clientsecret', 'auth_oidc'),
        get_string('clientsecret_help', 'auth_oidc'),
        ''
    );
    $clientsecretsetting->set_updatedcallback('auth_oidc_auth_settings_updated');
    $applicationsettings->add($clientsecretsetting);

    // Certificate source.
    $certsourceoptions = [
        AUTH_OIDC_AUTH_CERT_SOURCE_TEXT => get_string('cert_source_text', 'auth_oidc'),
        AUTH_OIDC_AUTH_CERT_SOURCE_FILE => get_string('cert_source_path', 'auth_oidc'),
    ];
    $clientcertsourcesetting = new admin_setting_configselect(
        'auth_oidc/clientcertsource',
        get_string('clientcertsource', 'auth_oidc'),
        get_string('clientcertsource_help', 'auth_oidc'),
        AUTH_OIDC_AUTH_CERT_SOURCE_TEXT,
        $certsourceoptions
    );
    $clientcertsourcesetting->set_updatedcallback('auth_oidc_auth_settings_updated');
    $applicationsettings->add($clientcertsourcesetting);

    // Client certificate private key (plain text).
    $clientprivatekeysetting = new admin_setting_configtextarea(
        'auth_oidc/clientprivatekey',
        get_string('clientprivatekey', 'auth_oidc'),
        get_string('clientprivatekey_help', 'auth_oidc'),
        '',
        PARAM_TEXT
    );
    $clientprivatekeysetting->set_updatedcallback('auth_oidc_auth_settings_updated');
    $applicationsettings->add($clientprivatekeysetting);

    // Client certificate public key (plain text).
    $clientcertsetting = new admin_setting_configtextarea(
        'auth_oidc/clientcert',
        get_string('clientcert', 'auth_oidc'),
        get_string('clientcert_help', 'auth_oidc'),
        '',
        PARAM_TEXT
    );
    $clientcertsetting->set_updatedcallback('auth_oidc_auth_settings_updated');
    $applicationsettings->add($clientcertsetting);

    // Client certificate private key file name.
    $clientprivatekeyfilesetting = new admin_setting_configtext(
        'auth_oidc/clientprivatekeyfile',
        get_string('clientprivatekeyfile', 'auth_oidc'),
        get_string('clientprivatekeyfile_help', 'auth_oidc'),
        '',
        PARAM_FILE
    );
    $clientprivatekeyfilesetting->set_updatedcallback('auth_oidc_auth_settings_updated');
    $applicationsettings->add($clientprivatekeyfilesetting);

    // Client certificate public key file name.
    $clientcertfilesetting = new admin_setting_configtext(
        'auth_oidc/clientcertfile',
        get_string('clientcertfile', 'auth_oidc'),
        get_string('clientcertfile_help', 'auth_oidc'),
        '',
        PARAM_FILE
    );
    $clientcertfilesetting->set_updatedcallback('auth_oidc_auth_settings_updated');
    $applicationsettings->add($clientcertfilesetting);

    // Client certificate passphrase.
    $clientcertpassphrasesetting = new admin_setting_configpasswordunmask(
        'auth_oidc/clientcertpassphrase',
        get_string('clientcertpassphrase', 'auth_oidc'),
        get_string('clientcertpassphrase_help', 'auth_oidc'),
        ''
    );
    $clientcertpassphrasesetting->set_updatedcallback('auth_oidc_auth_settings_updated');
    $applicationsettings->add($clientcertpassphrasesetting);

    // Endpoints heading.
    $applicationsettings->add(new auth_oidc_admin_setting_section_heading(
        'auth_oidc/application_endpoints_heading',
        get_string('settings_section_endpoints', 'auth_oidc'),
        ''
    ));

    // Authorization endpoint.
    $authendpointsetting = new auth_oidc_admin_setting_endpoint(
        'auth_oidc/authendpoint',
        get_string('authendpoint', 'auth_oidc'),
        get_string('authendpoint_help', 'auth_oidc'),
        auth_oidc_get_login_baseurl() . '/organizations/oauth2/authorize',
        'auth'
    );
    $authendpointsetting->set_updatedcallback('auth_oidc_reset_app_tokens');
    $applicationsettings->add($authendpointsetting);

    // Token endpoint.
    $tokenendpointsetting = new auth_oidc_admin_setting_endpoint(
        'auth_oidc/tokenendpoint',
        get_string('tokenendpoint', 'auth_oidc'),
        get_string('tokenendpoint_help', 'auth_oidc'),
        auth_oidc_get_login_baseurl() . '/organizations/oauth2/token',
        'token'
    );
    $tokenendpointsetting->set_updatedcallback('auth_oidc_reset_app_tokens');
    $applicationsettings->add($tokenendpointsetting);

    // Other parameters heading.
    $applicationsettings->add(new auth_oidc_admin_setting_section_heading(
        'auth_oidc/application_otherparams_heading',
        get_string('settings_section_other_params', 'auth_oidc'),
        ''
    ));

    // OIDC resource.
    $oidcresourcesetting = new admin_setting_configtext(
        'auth_oidc/oidcresource',
        get_string('oidcresource', 'auth_oidc'),
        get_string('oidcresource_help', 'auth_oidc'),
        auth_oidc_get_graph_resource(),
        PARAM_TEXT
    );
    $oidcresourcesetting->set_updatedcallback('auth_oidc_reset_app_tokens');
    $applicationsettings->add($oidcresourcesetting);

    // Conditional display: OIDC resource is only sent for Microsoft Entra ID (v1.0).
    $applicationsettings->hide_if(
        'auth_oidc/oidcresource',
        'auth_oidc/idptype',
        'neq',
        AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID
    );

    // OIDC scope.
    $oidcscopesetting = new admin_setting_configtext(
        'auth_oidc/oidcscope',
        get_string('oidcscope', 'auth_oidc'),
        get_string('oidcscope_help', 'auth_oidc'),
        auth_oidc_get_default_scope(get_config('auth_oidc', 'idptype')),
        PARAM_TEXT
    );
    $oidcscopesetting->set_updatedcallback('auth_oidc_reset_app_tokens');
    $applicationsettings->add($oidcscopesetting);

    // Custom claims.
    $customclaimssetting = new auth_oidc_admin_setting_customclaims(
        'auth_oidc/customclaims',
        get_string('customclaims', 'auth_oidc'),
        get_string('customclaims_help', 'auth_oidc'),
        '',
        PARAM_TEXT,
        100
    );
    $applicationsettings->add($customclaimssetting);

    // Use PKCE.
    $applicationsettings->add(
        new admin_setting_configcheckbox(
            'auth_oidc/usepkce',
            get_string('cfg_usepkce_key', 'auth_oidc'),
            get_string('cfg_usepkce_desc', 'auth_oidc'),
            1
        )
    );

    // Secret expiry notification (only when local_o365 is installed).
    if (auth_oidc_is_local_365_installed()) {
        $applicationsettings->add(new auth_oidc_admin_setting_section_heading(
            'auth_oidc/application_secretexpiry_heading',
            get_string('settings_section_secret_expiry_notification', 'auth_oidc'),
            ''
        ));

        $applicationsettings->add(new auth_oidc_admin_setting_secretexpiryrecipients(
            'auth_oidc/secretexpiryrecipients',
            get_string('secretexpiryrecipients', 'auth_oidc'),
            get_string('secretexpiryrecipients_help', 'auth_oidc'),
            '',
            PARAM_TEXT
        ));
    }

    // Conditional display: show secret field only when auth method is "secret".
    $applicationsettings->hide_if(
        'auth_oidc/clientsecret',
        'auth_oidc/clientauthmethod',
        'neq',
        AUTH_OIDC_AUTH_METHOD_SECRET
    );

    // Conditional display: show certificate fields only when auth method is "certificate".
    $applicationsettings->hide_if(
        'auth_oidc/clientcertsource',
        'auth_oidc/clientauthmethod',
        'neq',
        AUTH_OIDC_AUTH_METHOD_CERTIFICATE
    );
    $applicationsettings->hide_if(
        'auth_oidc/clientcertpassphrase',
        'auth_oidc/clientauthmethod',
        'neq',
        AUTH_OIDC_AUTH_METHOD_CERTIFICATE
    );

    // Conditional display: certificate text fields only when cert source is "text".
    $applicationsettings->hide_if(
        'auth_oidc/clientprivatekey',
        'auth_oidc/clientauthmethod',
        'neq',
        AUTH_OIDC_AUTH_METHOD_CERTIFICATE
    );
    $applicationsettings->hide_if(
        'auth_oidc/clientprivatekey',
        'auth_oidc/clientcertsource',
        'neq',
        AUTH_OIDC_AUTH_CERT_SOURCE_TEXT
    );
    $applicationsettings->hide_if(
        'auth_oidc/clientcert',
        'auth_oidc/clientauthmethod',
        'neq',
        AUTH_OIDC_AUTH_METHOD_CERTIFICATE
    );
    $applicationsettings->hide_if(
        'auth_oidc/clientcert',
        'auth_oidc/clientcertsource',
        'neq',
        AUTH_OIDC_AUTH_CERT_SOURCE_TEXT
    );

    // Conditional display: certificate file fields only when cert source is "file".
    $applicationsettings->hide_if(
        'auth_oidc/clientprivatekeyfile',
        'auth_oidc/clientauthmethod',
        'neq',
        AUTH_OIDC_AUTH_METHOD_CERTIFICATE
    );
    $applicationsettings->hide_if(
        'auth_oidc/clientprivatekeyfile',
        'auth_oidc/clientcertsource',
        'neq',
        AUTH_OIDC_AUTH_CERT_SOURCE_FILE
    );
    $applicationsettings->hide_if(
        'auth_oidc/clientcertfile',
        'auth_oidc/clientauthmethod',
        'neq',
        AUTH_OIDC_AUTH_METHOD_CERTIFICATE
    );
    $applicationsettings->hide_if(
        'auth_oidc/clientcertfile',
        'auth_oidc/clientcertsource',
        'neq',
        AUTH_OIDC_AUTH_CERT_SOURCE_FILE
    );

    // Conditional display: secret expiry recipients only for non-OTHER Microsoft IdP using secret auth.
    if (auth_oidc_is_local_365_installed()) {
        $applicationsettings->hide_if(
            'auth_oidc/secretexpiryrecipients',
            'auth_oidc/clientauthmethod',
            'neq',
            AUTH_OIDC_AUTH_METHOD_SECRET
        );
        $applicationsettings->hide_if(
            'auth_oidc/secretexpiryrecipients',
            'auth_oidc/idptype',
            'in',
            $nonmicrosoftidptypes
        );

        // Hide the section heading too, so an empty section isn't shown when the only
        // setting in it is hidden.
        $applicationsettings->hide_if(
            'auth_oidc/application_secretexpiry_heading',
            'auth_oidc/clientauthmethod',
            'neq',
            AUTH_OIDC_AUTH_METHOD_SECRET
        );
        $applicationsettings->hide_if(
            'auth_oidc/application_secretexpiry_heading',
            'auth_oidc/idptype',
            'in',
            $nonmicrosoftidptypes
        );
    }

    // While no IdP type is chosen ("Not connected"), only the IdP type and the redirect URI, which is needed to register
    // the application, are shown. The other settings stay registered so their defaults are still saved on installation.
    $alwaysvisible = ['auth_oidc_application_nav', 'auth_oidc/application_basic_heading', 'auth_oidc/redirecturi',
        'auth_oidc/idptype'];
    // These settings already have an IdP type condition that also hides them for "Not connected": the Microsoft cloud and
    // secret expiry settings are hidden for the non Microsoft IdP types, and the OIDC resource for all but Entra ID (v1.0).
    $alreadyhiddenwhennotconnected = ['auth_oidc/microsoftcloud', 'auth_oidc/oidcresource', 'auth_oidc/secretexpiryrecipients',
        'auth_oidc/application_secretexpiry_heading'];
    foreach ($applicationsettings->settings as $setting) {
        $settingname = ($setting->plugin ? $setting->plugin . '/' : '') . $setting->name;
        if (!in_array($settingname, $alwaysvisible) && !in_array($settingname, $alreadyhiddenwhennotconnected)) {
            $applicationsettings->hide_if($settingname, 'auth_oidc/idptype', 'eq', (string) AUTH_OIDC_IDP_TYPE_NOT_CONNECTED);
        }
    }

    $ADMIN->add('oidcfolder', $applicationsettings);

    // The binding username claim page is registered even before the IdP type is configured, so that its settings are
    // saved together with the other default settings on the new settings page after installation, instead of appearing
    // on a second page once the IdP type is stored. Until then the options follow the default IdP type, and the page is
    // hidden from the admin tree and the tabs.
    $bindingidptype = $idptype ?: AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID;
    // Binding username claim settings page.
    $bindingusernamesettings = new \auth_oidc\adminsetting\auth_oidc_admin_settingpage(
        'auth_oidc_binding_username_claim',
        get_string('settings_page_binding_username_claim', 'auth_oidc'),
        'moodle/site:config',
        $notconnected
    );

    // Add navigation tabs, with a warning that this is an advanced setting.
    $bindingusernamesettings->add(new admin_setting_heading(
        'auth_oidc_binding_username_claim_nav',
        '',
        auth_oidc_get_settings_nav_html(
            'auth_oidc_binding_username_claim',
            null,
            auth_oidc_get_binding_username_claim_warning_html()
        )
    ));

    // Determine options and description based on IdP type and user sync state.
    switch ($bindingidptype) {
        case AUTH_OIDC_IDP_TYPE_OTHER:
            $bindingclaimdesc = 'binding_username_claim_help_non_ms';
            $bindingusernameoptions = [
                'auto' => get_string('binding_username_auto', 'auth_oidc'),
                'preferred_username' => 'preferred_username',
                'email' => 'email',
                'unique_name' => 'unique_name',
                'sub' => 'sub',
                'samaccountname' => 'samaccountname',
                'custom' => get_string('binding_username_custom', 'auth_oidc'),
            ];
            break;
        case AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID:
            // External ID tokens do not carry workforce claims such as upn or samaccountname, and the user sync of
            // local_o365 is not available for External ID tenants.
            $bindingclaimdesc = 'binding_username_claim_help_external_id';
            $bindingusernameoptions = [
                'auto' => get_string('binding_username_auto', 'auth_oidc'),
                'oid' => 'oid',
                'sub' => 'sub',
                'email' => 'email',
                'preferred_username' => 'preferred_username',
                'custom' => get_string('binding_username_custom', 'auth_oidc'),
            ];
            break;
        case AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM:
        case AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID:
            if (auth_oidc_is_local_365_installed() && auth_oidc_is_user_sync_enabled()) {
                $bindingclaimdesc = 'binding_username_claim_help_ms_with_user_sync';
                $bindingusernameoptions = [
                    'auto' => get_string('binding_username_auto', 'auth_oidc'),
                    'email' => 'email',
                    'upn' => 'upn',
                    'oid' => 'oid',
                    'samaccountname' => 'samaccountname',
                ];
            } else {
                $bindingclaimdesc = 'binding_username_claim_help_ms_no_user_sync';
                $bindingusernameoptions = [
                    'auto' => get_string('binding_username_auto', 'auth_oidc'),
                    'preferred_username' => 'preferred_username',
                    'email' => 'email',
                    'upn' => 'upn',
                    'unique_name' => 'unique_name',
                    'oid' => 'oid',
                    'sub' => 'sub',
                    'samaccountname' => 'samaccountname',
                    'custom' => get_string('binding_username_custom', 'auth_oidc'),
                ];
            }
            break;
        default:
            $bindingclaimdesc = 'binding_username_claim_help_ms_no_user_sync';
            $bindingusernameoptions = [
                'auto' => get_string('binding_username_auto', 'auth_oidc'),
                'preferred_username' => 'preferred_username',
                'email' => 'email',
                'upn' => 'upn',
                'unique_name' => 'unique_name',
                'sub' => 'sub',
                'oid' => 'oid',
                'samaccountname' => 'samaccountname',
                'custom' => get_string('binding_username_custom', 'auth_oidc'),
            ];
    }

    $bindingusernamesettings->add(new admin_setting_configselect(
        'auth_oidc/bindingusernameclaim',
        get_string('bindingusernameclaim', 'auth_oidc'),
        get_string($bindingclaimdesc, 'auth_oidc'),
        'auto',
        $bindingusernameoptions
    ));

    // Custom claim name (only when the 'custom' option is available for the current IdP type).
    if (array_key_exists('custom', $bindingusernameoptions)) {
        $bindingusernamesettings->add(
            new admin_setting_configtext(
                'auth_oidc/customclaimname',
                get_string('customclaimname', 'auth_oidc'),
                get_string('customclaimname_description', 'auth_oidc'),
                '',
                PARAM_TEXT
            )
        );
        $bindingusernamesettings->hide_if(
            'auth_oidc/customclaimname',
            'auth_oidc/bindingusernameclaim',
            'neq',
            'custom'
        );
    }

    $toolurl = new url('/auth/oidc/change_binding_username_claim_tool.php');
    $bindingusernamesettings->add(new admin_setting_heading(
        'auth_oidc_binding_username_claim_tool_link',
        '',
        get_string('binding_username_claim_tool_link_desc', 'auth_oidc', $toolurl->out())
    ));

    $ADMIN->add('oidcfolder', $bindingusernamesettings);

    if ($idptype) {
        // Change binding username claim tool page (bulk migration tool, not a settings page).
        $ADMIN->add(
            'oidcfolder',
            new admin_externalpage(
                'auth_oidc_change_binding_username_claim_tool',
                get_string('settings_page_change_binding_username_claim_tool', 'auth_oidc'),
                new url('/auth/oidc/change_binding_username_claim_tool.php')
            )
        );
    }

    // Other settings page and its settings.
    $settings = new \auth_oidc\adminsetting\auth_oidc_admin_settingpage(
        'auth_oidc_other_settings',
        get_string('settings_page_other_settings', 'auth_oidc'),
        'moodle/site:config',
        $notconnected
    );

    // Add navigation tabs.
    $settings->add(new admin_setting_heading(
        'auth_oidc_other_settings_nav',
        '',
        auth_oidc_get_settings_nav_html('auth_oidc_other_settings')
    ));

    // Additional options heading.
    $settings->add(
        new admin_setting_heading(
            'auth_oidc/additional_options_heading',
            get_string('heading_additional_options', 'auth_oidc'),
            get_string('heading_additional_options_desc', 'auth_oidc')
        )
    );

    // Force redirect.
    $settings->add(
        new admin_setting_configcheckbox(
            'auth_oidc/forceredirect',
            get_string('cfg_forceredirect_key', 'auth_oidc'),
            get_string('cfg_forceredirect_desc', 'auth_oidc'),
            0
        )
    );

    // Silent login mode.
    $forceloginconfigurl = new url('/admin/settings.php', ['section' => 'sitepolicies']);
    $settings->add(
        new admin_setting_configcheckbox(
            'auth_oidc/silentloginmode',
            get_string('cfg_silentloginmode_key', 'auth_oidc'),
            get_string('cfg_silentloginmode_desc', 'auth_oidc', $forceloginconfigurl->out(false)),
            0
        )
    );

    // Force account selection.
    $settings->add(
        new admin_setting_configcheckbox(
            'auth_oidc/forceselectaccount',
            get_string('cfg_forceselectaccount_key', 'auth_oidc'),
            get_string('cfg_forceselectaccount_desc', 'auth_oidc'),
            0
        )
    );

    // Domain hint.
    $settings->add(
        new admin_setting_configtext(
            'auth_oidc/domainhint',
            get_string('cfg_domainhint_key', 'auth_oidc'),
            get_string('cfg_domainhint_desc', 'auth_oidc') . '<br/>' .
                get_string('cfg_domainhint_external_id_note', 'auth_oidc'),
            '',
            PARAM_TEXT
        )
    );

    // Login state error page heading.
    $settings->add(
        new admin_setting_heading(
            'auth_oidc/stateredirect_heading',
            get_string('heading_stateredirect', 'auth_oidc'),
            get_string('heading_stateredirect_desc', 'auth_oidc')
        )
    );

    // Login state expiry.
    $settings->add(
        new auth_oidc_admin_setting_stateexpiry(
            'auth_oidc/stateexpiry',
            get_string('cfg_stateexpiry_key', 'auth_oidc'),
            get_string('cfg_stateexpiry_desc', 'auth_oidc'),
            5,
            PARAM_INT
        )
    );

    // Enable friendly login state error page.
    $settings->add(
        new admin_setting_configcheckbox(
            'auth_oidc/stateredirect_enabled',
            get_string('cfg_stateredirect_enabled_key', 'auth_oidc'),
            get_string('cfg_stateredirect_enabled_desc', 'auth_oidc'),
            '0'
        )
    );

    // Message to display on the friendly login state error page.
    $settings->add(
        new admin_setting_confightmleditor(
            'auth_oidc/stateredirect_message',
            get_string('cfg_stateredirect_message_key', 'auth_oidc'),
            get_string('cfg_stateredirect_message_desc', 'auth_oidc'),
            get_string('cfg_stateredirect_message_default', 'auth_oidc')
        )
    );

    // Redirect delay for the friendly login state error page.
    $settings->add(
        new admin_setting_configtext(
            'auth_oidc/stateredirect_delay',
            get_string('cfg_stateredirect_delay_key', 'auth_oidc'),
            get_string('cfg_stateredirect_delay_desc', 'auth_oidc'),
            5,
            PARAM_INT
        )
    );

    $settings->hide_if('auth_oidc/stateredirect_message', 'auth_oidc/stateredirect_enabled', 'notchecked');
    $settings->hide_if('auth_oidc/stateredirect_delay', 'auth_oidc/stateredirect_enabled', 'notchecked');

    // User restrictions heading.
    $settings->add(
        new admin_setting_heading(
            'auth_oidc/user_restrictions_heading',
            get_string('heading_user_restrictions', 'auth_oidc'),
            get_string('heading_user_restrictions_desc', 'auth_oidc')
        )
    );

    // User restrictions. They are matched against the binding username claim, which is not a meaningful value for
    // Microsoft Entra External ID, so they are disabled for it.
    $userrestrictionsnote = auth_oidc_is_entra_external_id() ?
        html_writer::div(get_string('cfg_userrestrictions_disabled_external_id', 'auth_oidc'), 'alert alert-info') : '';
    $settings->add(
        new auth_oidc_admin_setting_userrestrictions(
            'auth_oidc/userrestrictions',
            get_string('cfg_userrestrictions_key', 'auth_oidc'),
            $userrestrictionsnote . get_string('cfg_userrestrictions_desc', 'auth_oidc'),
            '',
            PARAM_TEXT
        )
    );

    // User restrictions case sensitivity.
    $settings->add(
        new auth_oidc_admin_setting_userrestrictionscasesensitive(
            'auth_oidc/userrestrictionscasesensitive',
            get_string('cfg_userrestrictionscasesensitive_key', 'auth_oidc'),
            get_string('cfg_userrestrictionscasesensitive_desc', 'auth_oidc'),
            '1'
        )
    );

    // Placeholder email heading.
    $settings->add(
        new admin_setting_heading(
            'auth_oidc/dummy_email_heading',
            get_string('heading_dummy_email', 'auth_oidc'),
            get_string('heading_dummy_email_desc', 'auth_oidc')
        )
    );

    // Generate placeholder email addresses.
    $settings->add(
        new admin_setting_configcheckbox(
            'auth_oidc/generatedummyemail',
            get_string('cfg_generatedummyemail_key', 'auth_oidc'),
            get_string('cfg_generatedummyemail_desc', 'auth_oidc'),
            '0'
        )
    );

    // Domain to use for placeholder email addresses.
    $settings->add(
        new admin_setting_configtext(
            'auth_oidc/dummyemaildomain',
            get_string('cfg_dummyemaildomain_key', 'auth_oidc'),
            get_string('cfg_dummyemaildomain_desc', 'auth_oidc'),
            '',
            PARAM_TEXT
        )
    );

    $settings->hide_if('auth_oidc/dummyemaildomain', 'auth_oidc/generatedummyemail', 'notchecked');

    // Logout integration heading.
    $settings->add(
        new admin_setting_heading(
            'auth_oidc/sign_out_heading',
            get_string('heading_logout', 'auth_oidc'),
            get_string('heading_logout_desc', 'auth_oidc')
        )
    );

    // Single logout (SLO) from Moodle to IdP.
    $settings->add(
        new admin_setting_configcheckbox(
            'auth_oidc/single_logout',
            get_string('cfg_singlelogout_key', 'auth_oidc'),
            get_string('cfg_singlelogout_desc', 'auth_oidc', $CFG->wwwroot),
            '0'
        )
    );

    // IdP logout endpoint.
    $settings->add(
        new auth_oidc_admin_setting_logoutendpoint(
            'auth_oidc/logouturi',
            get_string('cfg_logoutendpoint_key', 'auth_oidc'),
            get_string('cfg_logoutendpoint_desc', 'auth_oidc') . '<br/>' .
                get_string('cfg_logoutendpoint_external_id_note', 'auth_oidc'),
            auth_oidc_get_login_baseurl() . '/organizations/oauth2/logout'
        )
    );

    $settings->hide_if('auth_oidc/logouturi', 'auth_oidc/single_logout', 'notchecked');

    // Front channel logout URL.
    $settings->add(
        new auth_oidc_admin_setting_redirecturi(
            'auth_oidc/logoutendpoint',
            get_string('cfg_frontchannellogouturl_key', 'auth_oidc'),
            get_string('cfg_frontchannellogouturl_desc', 'auth_oidc'),
            utils::get_frontchannellogouturl()
        )
    );

    // Display heading.
    $settings->add(
        new admin_setting_heading(
            'auth_oidc/display_heading',
            get_string('heading_display', 'auth_oidc'),
            get_string('heading_display_desc', 'auth_oidc')
        )
    );

    // Show login button.
    $settings->add(new admin_setting_configcheckbox(
        'auth_oidc/showbutton',
        get_string('cfg_showbutton_key', 'auth_oidc'),
        get_string('cfg_showbutton_desc', 'auth_oidc'),
        '1'
    ));

    // Provider Name (opname).
    $settings->add(
        new admin_setting_configtext(
            'auth_oidc/opname',
            get_string('cfg_opname_key', 'auth_oidc'),
            get_string('cfg_opname_desc', 'auth_oidc'),
            get_string('pluginname', 'auth_oidc'),
            PARAM_TEXT
        )
    );

    $settings->add(new admin_setting_configcheckbox(
        'auth_oidc/set_pix',
        get_string('cfg_set_pix_key', 'auth_oidc'),
        get_string('cfg_set_pix_desc', 'auth_oidc'),
        '1'
    ));

    // Icon.
    $icons = [
        [
            'pix' => 'microsoft_365',
            'alt' => new lang_string('cfg_iconalt_microsoft365', 'auth_oidc'),
            'component' => 'auth_oidc',
        ],
        [
            'pix' => 'office_365',
            'alt' => new lang_string('cfg_iconalt_o365', 'auth_oidc'),
            'component' => 'auth_oidc',
        ],
        [
            'pix' => 'openid',
            'alt' => new lang_string('cfg_iconalt_openid', 'auth_oidc'),
            'component' => 'auth_oidc',
        ],
        [
            'pix' => 'keycloak',
            'alt' => new lang_string('cfg_iconalt_keycloak', 'auth_oidc'),
            'component' => 'auth_oidc',
        ],
    ];
    $settings->add(
        new auth_oidc_admin_setting_iconselect(
            'auth_oidc/icon',
            get_string('cfg_icon_key', 'auth_oidc'),
            get_string('cfg_icon_desc', 'auth_oidc'),
            'auth_oidc:microsoft_365',
            $icons
        )
    );

    // Custom icon.
    $configkey = new lang_string('cfg_customicon_key', 'auth_oidc');
    $configdesc = new lang_string('cfg_customicon_desc', 'auth_oidc');
    $customiconsetting = new admin_setting_configstoredfile(
        'auth_oidc/customicon',
        get_string('cfg_customicon_key', 'auth_oidc'),
        get_string('cfg_customicon_desc', 'auth_oidc'),
        'customicon',
        0,
        [
            'accepted_types' => array_map(
                fn ($extension) => ".{$extension}",
                AUTH_OIDC_CUSTOMICON_ALLOWED_EXTENSIONS
            ),
            'maxbytes' => get_max_upload_file_size(),
        ]
    );
    $customiconsetting->set_updatedcallback('auth_oidc_initialize_customicon');
    $settings->add($customiconsetting);

    $settings->hide_if('auth_oidc/icon', 'auth_oidc/set_pix', 'notchecked');
    $settings->hide_if('auth_oidc/customicon', 'auth_oidc/set_pix', 'notchecked');

    $settings->hide_if('auth_oidc/opname', 'auth_oidc/showbutton', 'notchecked');
    $settings->hide_if('auth_oidc/set_pix', 'auth_oidc/showbutton', 'notchecked');
    $settings->hide_if('auth_oidc/icon', 'auth_oidc/showbutton', 'notchecked');
    $settings->hide_if('auth_oidc/customicon', 'auth_oidc/showbutton', 'notchecked');

    // Debugging heading.
    $settings->add(
        new admin_setting_heading(
            'auth_oidc/debugging_heading',
            get_string('heading_debugging', 'auth_oidc'),
            get_string('heading_debugging_desc', 'auth_oidc')
        )
    );

    // Record debugging messages.
    $settings->add(
        new admin_setting_configcheckbox(
            'auth_oidc/debugmode',
            get_string('cfg_debugmode_key', 'auth_oidc'),
            get_string('cfg_debugmode_desc', 'auth_oidc'),
            '0'
        )
    );

    // Tools heading.
    $cleanupurl = new \core\url('/auth/oidc/cleanupoidctokens.php');
    $clearusertokensurl = new \core\url('/auth/oidc/clearusertokens.php');
    $settings->add(
        new admin_setting_heading(
            'auth_oidc/tools_heading',
            get_string('heading_tools', 'auth_oidc'),
            get_string('cleanup_oidc_tokens_link_desc', 'auth_oidc', $cleanupurl->out()) .
            html_writer::empty_tag('br') .
            get_string('clear_user_tokens_link_desc', 'auth_oidc', $clearusertokensurl->out())
        )
    );

    $ADMIN->add('oidcfolder', $settings);

    // Cleanup OIDC tokens page.
    $ADMIN->add(
        'oidcfolder',
        new admin_externalpage(
            'auth_oidc_cleanup_oidc_tokens',
            get_string('settings_page_cleanup_oidc_tokens', 'auth_oidc'),
            new url('/auth/oidc/cleanupoidctokens.php'),
            'moodle/site:config',
            $notconnected
        )
    );

    // Clear user tokens page.
    $ADMIN->add(
        'oidcfolder',
        new admin_externalpage(
            'auth_oidc_clear_user_tokens',
            get_string('settings_page_clear_user_tokens', 'auth_oidc'),
            new url('/auth/oidc/clearusertokens.php'),
            'moodle/site:config',
            $notconnected
        )
    );

    // Other settings page and its settings.
    $fieldmappingspage = new \auth_oidc\adminsetting\auth_oidc_admin_settingpage(
        'auth_oidc_field_mapping',
        get_string('settings_page_field_mapping', 'auth_oidc'),
        'moodle/site:config',
        $notconnected
    );

    // Add navigation tabs.
    $fieldmappingspage->add(new admin_setting_heading(
        'auth_oidc_field_mapping_nav',
        '',
        auth_oidc_get_settings_nav_html('auth_oidc_field_mapping')
    ));

    $ADMIN->add('oidcfolder', $fieldmappingspage);

    // Role sync settings page.
    $rolesyncpage = new \auth_oidc\adminsetting\auth_oidc_admin_settingpage(
        'auth_oidc_role_sync',
        get_string('settings_page_role_sync', 'auth_oidc'),
        'moodle/site:config',
        $notconnected
    );
    $rolesyncpage->add(new admin_setting_heading(
        'auth_oidc_role_sync_nav',
        '',
        auth_oidc_get_settings_nav_html('auth_oidc_role_sync', null, get_string('settings_role_sync_intro', 'auth_oidc'))
    ));

    // Claim value to role mapping.
    $rolesyncpage->add(new auth_oidc_admin_setting_rolesyncmapping(
        'auth_oidc/rolesync_claimmap',
        get_string('settings_role_sync_claimmap', 'auth_oidc'),
        get_string('settings_role_sync_claimmap_details', 'auth_oidc')
    ));

    // Remove roles that are no longer matched.
    $rolesyncpage->add(new admin_setting_configcheckbox(
        'auth_oidc/rolesync_revoke',
        get_string('settings_role_sync_revoke', 'auth_oidc'),
        get_string('settings_role_sync_revoke_details', 'auth_oidc'),
        '1'
    ));

    $ADMIN->add('oidcfolder', $rolesyncpage);

    // Display locking / mapping of profile fields.
    $authplugin = get_auth_plugin('oidc');
    auth_oidc_display_auth_lock_options(
        $fieldmappingspage,
        $authplugin->authtype,
        $authplugin->userfields,
        auth_oidc_get_field_mapping_description(),
        true,
        false,
        $authplugin->get_custom_user_profile_fields()
    );
}

$settings = null;
