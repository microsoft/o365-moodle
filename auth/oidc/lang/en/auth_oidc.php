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
 * English language strings.
 *
 * @package auth_oidc
 * @author James McQuillan <james.mcquillan@remote-learner.net>
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2014 onwards Microsoft, Inc. (http://microsoft.com/)
 */

defined('MOODLE_INTERNAL') || die();

// phpcs:disable moodle.Files.LangFilesOrdering.IncorrectOrder
// phpcs:disable moodle.Files.LangFilesOrdering.UnexpectedComment

$string['pluginname'] = 'OpenID Connect';

// Configuration pages.
$string['settings_pageheading'] = '{$a} configuration';
$string['settings_page_other_settings'] = 'Other options';
$string['settings_page_application'] = 'IdP and authentication';
$string['settings_page_application_wizard'] = 'Application Configuration Wizard';
$string['settings_page_binding_username_claim'] = 'Binding username claim';
$string['settings_page_change_binding_username_claim_tool'] = 'Change binding username claim tool';
$string['settings_page_cleanup_oidc_tokens'] = 'Clean up OpenID Connect tokens';
$string['settings_page_clear_user_tokens'] = 'Clear user tokens';
$string['settings_page_field_mapping'] = 'Field mappings';
$string['heading_additional_options'] = 'Additional options';
$string['heading_additional_options_desc'] = '';
$string['heading_stateredirect'] = 'Login state error page';
$string['heading_stateredirect_desc'] = 'By default, if a user takes too long to complete login at the identity provider (for example, while approving a multi-factor authentication prompt) and the stored login state has since been cleaned up, Moodle shows its generic error page. The settings below let you extend how long login state is kept, and let you show a friendlier, customizable message instead of the generic error page, automatically redirecting the user back to the login page.';
$string['heading_user_restrictions'] = 'User restrictions';
$string['heading_user_restrictions_desc'] = '';
$string['heading_logout'] = 'Logout integration';
$string['heading_logout_desc'] = '';
$string['heading_display'] = 'Display';
$string['heading_display_desc'] = '';
$string['heading_debugging'] = 'Debugging';
$string['heading_debugging_desc'] = '';
$string['heading_tools'] = 'Tools';
$string['microsoftcloud'] = 'Microsoft cloud';
$string['microsoftcloud_help'] = 'Select the Microsoft cloud your Microsoft Entra tenant belongs to. It applies to the Microsoft Entra ID and Microsoft identity platform IdP types.<br/>
Select "Microsoft 365 operated by 21Vianet (China)" if your organisation uses Microsoft 365 provided by 21Vianet. The sign-in service and Microsoft Graph endpoints of that cloud are then used for the requests made by the plugins, and the default values of the endpoints and resource below follow it. The values already saved for the endpoints, resource and logout endpoint are not changed, so update them if they are still set to the endpoints of the global cloud.';
$string['microsoftcloud_global'] = 'Microsoft 365 (global)';
$string['microsoftcloud_china'] = 'Microsoft 365 operated by 21Vianet (China)';
$string['idptype'] = 'Identity Provider (IdP) Type';
$string['idptype_help'] = 'Four types of IdP are currently supported:
<ul>
<li><b>Microsoft Entra ID (v1.0)</b>: Microsoft Entra ID with oauth2 v1.0 endpoints, e.g. https://login.microsoftonline.com/organizations/oauth2/authorize.</li>
<li><b>Microsoft identity platform (v2.0)</b>: Microsoft Entra ID with oauth2 v2.0 endpoints, e.g. https://login.microsoftonline.com/organizations/oauth2/v2.0/authorize.</li>
<li><b>Microsoft Entra External ID</b>: a Microsoft Entra External ID (customer) tenant, with oauth2 v2.0 endpoints on the ciamlogin.com host, e.g. https://contoso.ciamlogin.com/&lt;tenant-id&gt;/oauth2/v2.0/authorize. Microsoft 365 features of the local_o365 plugin are not available for this IdP type.</li>
<li><b>Other</b>: any non Microsoft IdP.</li>
</ul>
The differences between <b>Microsoft Entra ID (v1.0)</b> and <b>Microsoft identity platform (v2.0)</b> options can be found at <a href="https://docs.microsoft.com/en-us/azure/active-directory/azuread-dev/azure-ad-endpoint-comparison">https://docs.microsoft.com/en-us/azure/active-directory/azuread-dev/azure-ad-endpoint-comparison</a>.<br/>
Notably, the configured application can use <b>certificate</b> besides <b>secret</b> for authentication when using <b>Microsoft identity platform (v2.0)</b> IdP.<br/>
Authorization and token endpoints need to be configured according to the configured IdP type.';
$string['idp_type_not_connected'] = 'Not connected';
$string['idp_type_microsoft_entra_id'] = 'Microsoft Entra ID (v1.0)';
$string['idp_type_microsoft_identity_platform'] = 'Microsoft identity platform (v2.0)';
$string['idp_type_other'] = 'Other';
$string['idp_type_microsoft_entra_external_id'] = 'Microsoft Entra External ID';
$string['settings_application_wizard_desc'] = 'To configure these settings using a guided form with step-by-step instructions and input validation, use the <a href="{$a}">Application Configuration Wizard</a>.';
$string['authendpoint'] = 'Authorization Endpoint';
$string['authendpoint_help'] = 'The URI of the Authorization endpoint from your IdP to use.<br/>
<span data-auth-oidc-idptypes="1,2">Note if the site is to be configured to allow users from other tenants to access, tenant specific authorization endpoint cannot be used.</span><span data-auth-oidc-idptypes="4">For Microsoft Entra External ID, use the "OAuth 2.0 authorization endpoint (v2)" shown on the Endpoints page of the application registration in your External ID tenant. It must be a v2.0 endpoint specific to your tenant.</span>';
$string['clientid'] = 'Application ID';
$string['clientid_help'] = 'The registered Application / Client ID on the IdP.';
$string['clientauthmethod'] = 'Client authentication method';
$string['clientauthmethod_help'] = '<ul>
<li>IdP in all types can use "<b>Secret</b>" authentication method.</li>
<li>IdP in <b>Microsoft identity platform (v2.0)</b> type can additionally use <b>Certificate</b> authentication method.</li>
</ul>';
$string['auth_method_secret'] = 'Secret';
$string['auth_method_certificate'] = 'Certificate';
$string['clientsecret'] = 'Client Secret';
$string['clientsecret_help'] = 'When using <b>secret</b> authentication method, this is the client secret on the IdP. On some providers, it is also referred to as a key.';
$string['clientprivatekey'] = 'Client certificate private key';
$string['clientprivatekey_help'] = 'When using <b>certificate</b> authentication method and <b>Plain text</b> certificate source, this is the private key of the certificate used to authenticate with IdP.';
$string['clientcert'] = 'Client certificate public key';
$string['clientcert_help'] = 'When using <b>certificate</b> authentication method and <b>Plain text</b> certificate source, this is the public key, or certificate, used to authenticate with IdP.';
$string['clientcertsource'] = 'Certificate source';
$string['clientcertsource_help'] = 'When using <b>certificate</b> authentication method, this is used to define where to retrieve the certificate from.
<ul>
<li><b>Plain text</b> source requires the certificate/private key file contents to be configured in the subsequent text area settings.</li>
<li><b>File name</b> source requires the certificate/private key files to exist in a folder <b>microsoft_certs</b> in the Moodle data folder.</li>
</ul>';
$string['cert_source_text'] = 'Plain text';
$string['cert_source_path'] = 'File name';
$string['clientprivatekeyfile'] = 'File name of client certificate private key';
$string['clientprivatekeyfile_help'] = 'When using <b>certificate</b> authentication method and <b>File name</b> certificate source, this is the file name of private key used to authenticate with IdP. The file needs to be present in a folder <b>microsoft_certs</b> in the Moodle data folder.';
$string['clientcertfile'] = 'File name of client certificate public key';
$string['clientcertfile_help'] = 'When using <b>certificate</b> authentication method and <b>File name</b> certificate source, this is the file name of public key, or certificate, used to authenticate with IdP. The file needs to be present in a folder <b>microsoft_certs</b> in the Moodle data folder.';
$string['clientcertpassphrase'] = 'Client certificate passphrase';
$string['clientcertpassphrase_help'] = 'If the client certificate private key is encrypted, this is the passphrase to decrypt it.';
$string['change_client_secret'] = 'Change client secret';
$string['change_client_secret_desc'] = 'Check this box to update the client secret. For security, existing secrets are masked and only the first 2 characters are shown.';
$string['change_cert_passphrase'] = 'Change certificate passphrase';
$string['change_cert_passphrase_desc'] = 'Check this box to update the certificate passphrase. For security, existing passphrases are masked and only the first 2 characters are shown.';
$string['cfg_usepkce_key'] = 'Use PKCE';
$string['cfg_usepkce_desc'] = 'When using the <b>Authorization Code</b> login flow, send a PKCE (RFC 7636) "code_challenge" with the S256 method in the authorization request, and the matching "code_verifier" when exchanging the authorization code. Microsoft Entra ID supports this. For other providers, enable this only if your provider supports PKCE, as some providers reject authorization requests with parameters they do not recognise.';
$string['cfg_domainhint_key'] = 'Domain Hint';
$string['cfg_domainhint_desc'] = 'When using the <b>Authorization Code</b> login flow, pass this value as the "domain_hint" parameter. "domain_hint" is used by some OpenID Connect IdP to make the login process easier for users. Check with your provider to see whether they support this parameter.';
$string['cfg_domainhint_external_id_note'] = 'For Microsoft Entra External ID, this value sends users straight to a federated identity provider instead of showing the sign-in page. Use google, facebook or apple, or the domain of a custom OpenID Connect provider (for example contoso.onmicrosoft.com for a Microsoft Entra ID tenant). Do not use a tenant ID.';
$string['cfg_forceselectaccount_key'] = 'Always show account selection';
$string['cfg_forceselectaccount_desc'] = 'If enabled, users are always asked to choose which account to sign in with, instead of being signed in automatically with the account active in their browser. Useful when users have several accounts, for example a student and an admin account.<br/>
Silent Login Mode takes precedence: while it is enabled, the account selection is not forced when signing in silently.';
$string['cfg_forceredirect_key'] = 'Force redirect';
$string['cfg_forceredirect_desc'] = 'If enabled, will skip the login index page and redirect to the OpenID Connect page. Can be bypassed with ?noredirect=1 URL param';
$string['cfg_stateexpiry_key'] = 'Login state expiry (minutes)';
$string['cfg_stateexpiry_desc'] = 'How long a login state record is kept before the scheduled cleanup task removes it. Increase this if users regularly take longer than this to complete login at the identity provider (for example, due to multi-factor authentication prompts).';
$string['error_stateexpiry_min'] = 'The login state expiry must be at least 1 minute. A value of zero or less would cause logins that are currently in progress to fail.';
$string['cfg_stateredirect_enabled_key'] = 'Show friendly error page';
$string['cfg_stateredirect_enabled_desc'] = 'If enabled, a user who takes too long to complete login at the identity provider (so that the stored login state has since been cleaned up) is shown the customizable message below and automatically redirected back to the login page, instead of Moodle\'s generic error page.';
$string['cfg_stateredirect_message_key'] = 'Message';
$string['cfg_stateredirect_message_desc'] = 'The message to display to the user on the friendly error page.';
$string['cfg_stateredirect_message_default'] = 'There was a problem logging you in. This is most likely because the login took too long to complete (for example, while approving a multi-factor authentication prompt). You will be redirected to the login page automatically so you can try again.';
$string['cfg_stateredirect_delay_key'] = 'Redirect delay (seconds)';
$string['cfg_stateredirect_delay_desc'] = 'The number of seconds to show the message above before automatically redirecting the user back to the login page.';
$string['cfg_set_pix_key'] = 'Show icon on login page';
$string['cfg_set_pix_desc'] = 'If enabled, displays an icon next to the provider name on the login page.';
$string['cfg_icon_key'] = 'Icon';
$string['cfg_icon_desc'] = 'An icon to display next to the provider name on the login page.';
$string['cfg_iconalt_o365'] = 'Office 365 icon';
$string['cfg_iconalt_microsoft365'] = 'Microsoft 365 logo';
$string['cfg_iconalt_openid'] = 'OpenID icon';
$string['cfg_iconalt_keycloak'] = 'Keycloak icon';
$string['cfg_customicon_key'] = 'Custom Icon';
$string['cfg_customicon_desc'] = 'If you\'d like to use your own icon, upload it here. This overrides any icon chosen above. <br /><br /><b>Notes on using custom icons:</b><ul><li>The uploaded file is not resized. It will be displayed at a fixed size of 24x24 pixels on the login page, with your browser scaling it to fit, so we recommend uploading a square image to avoid distortion.</li><li>If you have uploaded a custom icon and want to go back to one of the stock icons, click the custom icon in the box above, then click "Delete", then click "OK", then click "Save Changes" at the bottom of this form. The selected stock icon will now appear on the Moodle login page.</li></ul>';
$string['cfg_debugmode_key'] = 'Record debug messages';
$string['cfg_debugmode_desc'] = 'If enabled, information will be logged to the Moodle log that can help in identifying problems.';
$string['cfg_silentloginmode_key'] = 'Silent Login Mode';
$string['cfg_silentloginmode_desc'] = 'If enabled, Moodle will try to use the active session of a user authenticated to the configured authorization endpoint to log the user in.<br/>
To use this feature, the following configurations are required:
<ul>
<li><b>Force users to log in</b> (forcelogin) in the <a href="{$a}" target="_blank">Site policies section</a> is enabled.</li>
<li><b>Force redirect</b> (auth_oidc/forceredirect) setting above is enabled.</li>
</ul>
In order to avoid Moodle trying to use personal accounts or accounts from other tenants to log in, it is also recommended to use tenant specific endpoints, rather than generic ones using "common" or "organizations" etc. paths.<br/>
<br/>
For Microsoft IdPs, the user experience is as follows:
<ul>
<li>If no active user session is found, Moodle login page will show.</li>
<li>If only one active user session is found, and the user has access to the Entra ID app (i.e. user is from the same tenant, or is a guest user of the tenant), the user will be logged in to Moodle automatically using SSO.</li>
<li>If only one active user session is found, but the user doesn\'t have access to the Entra ID app (e.g. the user is from a different tenant, or the app requires user assignment and the user isn\'t assigned), the Moodle login page will show.</li>
<li>If there are multiple active user sessions who have access to the Entra ID app, a page will show to allow the user to select the account to log in with.</li>
</ul>';
$string['oidcresource'] = 'Resource';
$string['oidcresource_help'] = 'The OpenID Connect resource for which to send the request.<br/>
<b>Note</b> this parameter is not supported in <b>Microsoft identity platform (v2.0)</b> IdP type.';
$string['oidcscope'] = 'Scope';
$string['oidcscope_help'] = 'The OIDC Scope to use.';
$string['customclaims'] = 'Custom claims';
$string['customclaims_help'] = 'Space-separated list of custom claim names from your identity provider\'s tokens.<br/>
<b>Important:</b>
<ul>
<li>Claims must exist in your IdP\'s token configuration (e.g., Keycloak protocol mappers, Microsoft Entra ID optional/custom claims)</li>
<li>If a claim doesn\'t exist in the token, field mapping will silently skip it - no error will be shown</li>
<li>Claim names are case-sensitive and can only contain alphanumeric characters, hyphens, and underscores</li>
<li>A claim name cannot be a reserved name, such as a standard JWT/OpenID Connect claim (e.g., <code>sub</code>, <code>email</code>), one specific to Microsoft Entra ID (e.g., <code>oid</code>, <code>upn</code>) or Keycloak (e.g., <code>realm_access</code>, <code>resource_access</code>), or an existing field mapping option</li>
<li>The <code>roles</code> claim (App roles in Microsoft Entra ID tokens) and the <code>groups</code> claim (group IDs) are allowed. They are listed as "roles (token claim)" and "groups (token claim)" in field mapping, separate from the built-in "Roles" and "Groups" options, which map Microsoft Entra directory roles and group names from Microsoft Graph. Claims containing a list of values are stored as a comma-separated list</li>
<li>Examples: <code>employee_type badge_number costCenter custom_role</code></li>
<li data-auth-oidc-idptypes="1,2">At login, custom claims are always read from the token, whether or not Microsoft Graph is also used. During the scheduled user sync task, there is no user token to read from, so a custom claim is only synced when its name also happens to be a selectable Microsoft Graph user property, such as a directory extension attribute (e.g., <code>extension_d7b7d16e4a70ac2c5fa01ddc3d4ab596_jobCode</code>). A custom claim that Microsoft Graph rejects is skipped for that sync run, with a warning in the task log, rather than failing the whole sync.</li>
</ul>';
$string['secretexpiryrecipients'] = 'Secret Expiry Notification Recipients';
$string['secretexpiryrecipients_help'] = 'A comma-separated list of email addresses to send secret expiry notifications to.<br/>
If no email address is entered, the main site administrator will be notified.<br/>
By default, notifications are sent daily from four weeks before expiry until the secret has been renewed.';
$string['cfg_showbutton_key'] = 'Show login button';
$string['cfg_showbutton_desc'] = 'If disabled, the provider login button is not displayed on the login page. Users can still authenticate via this provider by navigating directly to its login URL.';
$string['cfg_opname_key'] = 'Provider Display Name';
$string['cfg_opname_desc'] = 'This is an end-user-facing label that identifies the type of credentials the user must use to log in. This label is used throughout the user-facing portions of this plugin to identify your provider.';
$string['cfg_redirecturi_key'] = 'Redirect URI';
$string['cfg_redirecturi_desc'] = 'This is the URI to register as the "Redirect URI". Your OpenID Connect IdP should ask for this when registering Moodle as a client. <br /><b>NOTE:</b> You must enter this in your OpenID Connect IdP *exactly* as it appears here. Any difference will prevent logins using OpenID Connect.';
$string['tokenendpoint'] = 'Token Endpoint';
$string['tokenendpoint_help'] = 'The URI of the token endpoint from your IdP to use.<br/>
<span data-auth-oidc-idptypes="1,2">Note if the site is to be configured to allow users from other tenants to access, tenant specific token endpoint cannot be used.</span><span data-auth-oidc-idptypes="4">For Microsoft Entra External ID, use the "OAuth 2.0 token endpoint (v2)" shown on the Endpoints page of the application registration in your External ID tenant. It must be a v2.0 endpoint specific to your tenant.</span>';
$string['cfg_userrestrictions_key'] = 'User Restrictions';
$string['cfg_userrestrictions_desc'] = 'Only allow users that meet certain restrictions to log in. <br /><b>How to use user restrictions: </b> <ul><li>Enter a <a href="https://en.wikipedia.org/wiki/Regular_expression">regular expression</a> pattern that matches the usernames of users you want to allow.</li><li>Enter one pattern per line</li><li>If you enter multiple patterns a user will be allowed if they match ANY of the patterns.</li><li>The character "/" should be escaped with "\".</li><li>If you don\'t enter any restrictions above, all users that can log in to the OpenID Connect IdP will be accepted by Moodle.</li><li>Any user that does not match any entered pattern(s) will be prevented from logging in using OpenID Connect.</li></ul>';
$string['cfg_userrestrictions_disabled_external_id'] = 'User restrictions are not available for Microsoft Entra External ID, so this setting is disabled and the restrictions are not applied when users log in. Restrictions are matched against the binding username claim, which is the object ID (oid) for External ID users by default, so the patterns would have to match GUIDs. Control who can access the site in your External ID tenant instead, for example with user flows or application assignment.';
$string['cfg_userrestrictionscasesensitive_key'] = 'User Restrictions Case Sensitive';
$string['cfg_userrestrictionscasesensitive_desc'] = 'This controls if the "/i" option in regular expression is used in the user restriction match.<br/>If enabled, all user restriction checks will be case sensitive. Note if this is disabled, any patterns on letter cases will be ignored.';
$string['heading_dummy_email'] = 'Placeholder email addresses';
$string['heading_dummy_email_desc'] = 'Moodle requires every user account to have an email address, but some identity providers, such as Microsoft Entra ID, do not require their accounts to have one. The settings below let Moodle generate a non-deliverable placeholder address for users who don\'t have a usable email address from the IdP, instead of leaving their email address blank.';
$string['cfg_generatedummyemail_key'] = 'Generate placeholder email addresses';
$string['cfg_generatedummyemail_desc'] = 'If enabled, when a user has no email address and no usable email-formatted user principal name from the IdP, Moodle will generate a placeholder email address for them using their user principal name (or object ID, if no user principal name is available) and the domain configured below, instead of leaving their email address blank. This applies both when a user logs in and when they are provisioned by the user sync task. The user principal name and object ID are read from the token claims of the IdP, so no address is generated if the IdP provides neither.';
$string['cfg_dummyemaildomain_key'] = 'Placeholder email domain';
$string['cfg_dummyemaildomain_desc'] = 'The domain to use when generating placeholder email addresses, for example "example.test". Use a domain that cannot receive mail, so that generated addresses can never be mistaken for a real, deliverable one.';
$string['cfg_singlelogout_key'] = 'Single logout (SLO) (from Moodle to IdP)';
$string['cfg_singlelogout_desc'] = 'If the option is enabled, when a Moodle user connected to the configured IdP logs out of Moodle, the integration will trigger a request at the logout endpoint below, attempting to log the user off from IdP as well.<br/>
Note for integration with Microsoft Entra ID, the URL of Moodle site ({$a}) needs to be added as a redirect URI in the Microsoft Entra ID app created for Moodle and Microsoft 365 integration.<br/>Single logout only ends the session of the login service that Moodle used. Other sessions of the same account in the browser, for example one created by signing in to the Azure portal, are not affected.';
$string['cfg_logoutendpoint_key'] = 'IdP Logout Endpoint';
$string['cfg_logoutendpoint_desc'] = 'The URI of the logout endpoint from your IdP to use.';
$string['cfg_logoutendpoint_external_id_note'] = 'For Microsoft Entra External ID, users are asked to pick an account on the logout page of Microsoft, unless the login_hint optional claim is added to the ID token in the app registration (Token configuration > Add optional claim > ID > login_hint). Users have to log in again after the claim is added.';
$string['cfg_frontchannellogouturl_key'] = 'Front-channel Logout URL';
$string['cfg_frontchannellogouturl_desc'] = 'This is the URL that your IdP needs to trigger when it tries to log users out of Moodle.<br/>
For Microsoft Entra ID / Microsoft identity platform, the setting is called "Front-channel logout URL" and is configurable in the Microsoft Entra ID app.';
$string['cfg_field_mapping_desc'] = 'User profile data can be mapped from OpenID Connect IdP to Moodle. The remote fields available to map heavily depend on the IdP type.<br/>
<ul>
<li>Some basic profile fields are available from access token and ID token claims from all IdP types.</li>
<li>If Microsoft IdP type is configured (either v1.0 or v2.0), additional profile data can be made available via Graph API calls by installing and configuring the <a href="https://moodle.org/plugins/local_o365">Microsoft 365 integration plugin (local_o365)</a>.</li>
<li>If SDS profile sync feature is enabled in the local_o365 plugin, certain profile fields can be synchronised from SDS to Moodle. This only happens when running the "Sync with SDS" scheduled task, and will not happen when running the "Sync users from Microsoft Entra ID" scheduled task, nor when a user logs in.</li>
</ul>

The claims available from the ID and access tokens vary depending on IdP type, but most IdPs allow some level of customisation of the claims. Documentation on Microsoft IdPs is linked below:
<ul>
<li><a target="_blank" href="https://learn.microsoft.com/en-us/entra/identity-platform/access-token-claims-reference">Access token claims</a></li>
<li><a target="_blank" href="https://learn.microsoft.com/en-us/entra/identity-platform/id-token-claims-reference">ID token claims</a></li>
<li><a target="_blank" href="https://learn.microsoft.com/en-us/entra/identity-platform/optional-claims-reference">Optional claim configuration</a>: Note "Email" is an optional claim in Microsoft Entra ID (v1.0) IdP type.</li>
</ul>';
$string['cfg_field_mapping_desc_generic'] = 'User profile data can be mapped from the OpenID Connect IdP to Moodle. The remote fields available to map depend on the IdP type.<br/>
<ul>
<li>Basic profile fields are available from the claims of the ID token and access token that your IdP issues. The fields you can map, such as the first name, last name and email address, therefore depend on the claims your IdP includes in these tokens.</li>
<li>Additional claims can be added to the list of fields available to map using the "{$a}" setting.</li>
</ul>
Most IdPs allow some level of customisation of the claims they issue. Check the documentation of your IdP for the claims it supports.';
$string['cfg_field_mapping_desc_external_id'] = 'User profile data can be mapped from Microsoft Entra External ID to Moodle. The remote fields available to map are the claims of the ID token and access token, because Microsoft Graph is not used for this IdP type.<br/>
<ul>
<li>Basic profile fields are available from the claims of the ID token and access token.</li>
<li>By default, the ID token of an External ID tenant only contains the name, object ID and sign-in name of the user. To map the first name, last name and email address, add the given_name, family_name and email claims as optional claims to the ID token in the application registration of your External ID tenant (Token configuration). The email claim is only issued if the user has an email address in the tenant.</li>
<li>Additional claims can be added to the list of fields available to map using the "{$a}" setting.</li>
</ul>
Documentation on the claims of Microsoft tokens is linked below:
<ul>
<li><a target="_blank" href="https://learn.microsoft.com/en-us/entra/identity-platform/access-token-claims-reference">Access token claims</a></li>
<li><a target="_blank" href="https://learn.microsoft.com/en-us/entra/identity-platform/id-token-claims-reference">ID token claims</a></li>
<li><a target="_blank" href="https://learn.microsoft.com/en-us/entra/identity-platform/optional-claims-reference">Optional claim configuration</a></li>
</ul>';

$string['cfg_cleanupoidctokens_key'] = 'Clean up OpenID Connect tokens';
$string['cfg_cleanupoidctokens_desc'] = 'If your users are experiencing problems logging in using their Microsoft 365 account, try cleaning up OpenID Connect tokens. This removes stray and incomplete tokens that can cause errors. WARNING: This may interrupt logins in progress, so it\'s best to do this during downtime.';
$string['settings_section_basic'] = 'Basic settings';
$string['settings_section_authentication'] = 'Authentication';
$string['settings_section_endpoints'] = 'Endpoints';
$string['settings_section_other_params'] = 'Other parameters';
$string['settings_section_secret_expiry_notification'] = 'Secret expiry notification';
$string['application_registerapp'] = 'To register Moodle in Microsoft Entra ID, use the <a href="{$a->permissionsurl}">App permissions page</a> of the Microsoft 365 Integration plugin: choose the features you plan to use, then download and run the PowerShell script. The script creates an app with only the Microsoft Graph permissions that those features need, and shows its Application ID and secret, which you then enter on this page. To register the app by hand instead, follow the <a href="{$a->docsurl}">manual registration steps</a>.';
$string['application_updated'] = 'OpenID Connect application settings have been updated.';
$string['application_updated_microsoft'] = 'OpenID Connect application setting was updated.<br/>
<span class="warning" style="color: red;">A Microsoft Entra ID administrator will need to <b>Provide Admin Consent</b> and <b>Verify setup</b> again on the Microsoft 365 integration configuration page if "Identity Provider (IdP) Type" or "Client authentication method" settings are updated.</span>';
$string['application_updated_microsoft_notify'] = 'OpenID Connect application setting was updated.<br/>
<span class="warning" style="color: red;">A Microsoft Entra ID administrator will need to <b>Provide Admin Consent</b> and <b>Verify setup</b> again on the <a href="{$a}">Microsoft 365 integration configuration page</a> if "Identity Provider (IdP) Type" or "Client authentication method" settings are updated.</span>';
$string['application_not_changed'] = 'OpenID Connect application setting was not changed.';

$string['event_debug'] = 'Debug message';

$string['task_cleanup_oidc_state_and_token'] = 'Clean up OIDC state and invalid token';
$string['task_cleanup_oidc_sid'] = 'Clean up OIDC SID records';

$string['errorauthdisconnectemptypassword'] = 'Password cannot be empty';
$string['errorauthdisconnectemptyusername'] = 'Username cannot be empty';
$string['errorauthdisconnectusernameexists'] = 'That username is already taken. Please choose a different one.';
$string['errorauthdisconnectnewmethod'] = 'Use Login Method';
$string['errorauthdisconnectinvalidmethod'] = 'Invalid login method received.';
$string['errorauthdisconnectifmanual'] = 'If using the manual login method, enter credentials below.';
$string['errorauthgeneral'] = 'There was a problem logging you in. Please contact your administrator for assistance.';
$string['errorauthinvalididtoken'] = 'Invalid id_token received.';
$string['errorauthloginfailednouser'] = 'Invalid login: You signed in as "{$a}", but there is no matching account on this site and new accounts cannot be created automatically. Please contact the site administrator for assistance. If you have more than one account, select Continue to sign in with a different one.';
$string['errorauthloginfaileddupemail'] = 'Invalid login: An existing account on this Moodle has the same email address as the account you are trying to create, and "Allow accounts with same email" (allowaccountssameemail) setting is disabled.';
$string['errorauthmfarequired'] = 'Microsoft requires multi-factor authentication to complete your login, but it could not be completed. Please try again, or sign in to Microsoft 365 in a new browser session and complete the multi-factor authentication prompt.';
$string['errorauthnoauthcode'] = 'No authorization code was received from the identity server. The error logs may have more information.';
$string['errorauthnocredsandendpoints'] = 'Please configure OpenID Connect client credentials and endpoints.';
$string['errorauthnoidtoken'] = 'OpenID Connect id_token not received.';
$string['errorauthnoaccesstoken'] = 'Access token not received.';
$string['errorauthunknownstate'] = 'Unknown state.';
$string['errorauthuseralreadyconnected'] = 'You\'re already connected to a different OpenID Connect user.';
$string['errorauthuserconnectedtodifferent'] = 'The OpenID Connect user that authenticated is already connected to a Moodle user.';
$string['errorbadloginflow'] = 'Invalid authentication type specified. Note: If you are receiving this after a recent installation or upgrade, please clear your Moodle cache.';
$string['errorjwtbadpayload'] = 'Could not read JWT payload.';
$string['errorjwtcouldnotreadheader'] = 'Could not read JWT header';
$string['errorjwtempty'] = 'Empty or non-string JWT received.';
$string['errorjwtinvalidheader'] = 'Invalid JWT header';
$string['errorjwtmalformed'] = 'Malformed JWT received.';
$string['errorjwtunsupportedalg'] = 'JWS Alg or JWE not supported';
$string['erroroidcnotenabled'] = 'The OpenID Connect authentication plugin is not enabled.';
$string['errornodisconnectionauthmethod'] = 'Cannot disconnect because there is no enabled authentication plugin to fall back to (either the user\'s previous login method or the manual login method).';
$string['erroroidcclientinvalidendpoint'] = 'Invalid Endpoint URI received.';
$string['erroroidcclientnocreds'] = 'Please set client credentials with setcreds';
$string['erroroidcclientnoauthendpoint'] = 'No authorization endpoint set. Please set with $this->setendpoints';
$string['erroroidcclientnotokenendpoint'] = 'No token endpoint set. Please set with $this->setendpoints';
$string['errorrestricted'] = 'This site has restrictions in place on the users that can log in with OpenID Connect. These restrictions currently prevent you from completing this login attempt.';
$string['errorucpinvalidaction'] = 'Invalid action received.';
$string['erroroidccall'] = 'Error in OpenID Connect. Please check logs for more information.';
$string['erroroidccall_message'] = 'Error in OpenID Connect: {$a}';
$string['errorinvalidredirect_message'] = 'The URL you are trying to redirect to does not exist.';
$string['errorinvalidcertificatesource'] = 'Invalid certificate source';
$string['error_invalid_client_authentication_method'] = "Invalid client authentication method";
$string['error_certificate_requires_identity_platform'] = 'Certificate authentication requires the "Microsoft identity platform (v2.0)" IdP type.';
$string['error_empty_client_secret'] = 'Client secret cannot be empty when using "secret" authentication method';
$string['error_empty_client_private_key'] = 'Client certificate private key cannot be empty when using "certificate" authentication method';
$string['error_empty_client_cert'] = 'Client certificate public key cannot be empty when using "certificate" authentication method';
$string['error_empty_client_private_key_file'] = 'Client certificate private key file cannot be empty when using "certificate" authentication method';
$string['error_empty_client_cert_file'] = 'Client certificate public key file cannot be empty when using "certificate" authentication method';
$string['error_endpoint_mismatch_auth_endpoint'] = 'The configured authorization endpoint does not match the configured IdP type. For "Microsoft Entra ID (v1.0)" use a v1.0 endpoint (e.g. https://login.microsoftonline.com/organizations/oauth2/authorize). For "Microsoft identity platform (v2.0)" use a v2.0 endpoint (e.g. https://login.microsoftonline.com/organizations/oauth2/v2.0/authorize).';
$string['error_endpoint_mismatch_token_endpoint'] = 'The configured token endpoint does not match the configured IdP type. For "Microsoft Entra ID (v1.0)" use a v1.0 endpoint (e.g. https://login.microsoftonline.com/organizations/oauth2/token). For "Microsoft identity platform (v2.0)" use a v2.0 endpoint (e.g. https://login.microsoftonline.com/organizations/oauth2/v2.0/token).';
$string['error_endpoint_external_id'] = 'The endpoint must be a Microsoft Entra External ID v2.0 endpoint on the ciamlogin.com host, e.g. https://contoso.ciamlogin.com/[tenant-id]/oauth2/v2.0/authorize.';
$string['error_logoutendpoint_external_id'] = 'The logout endpoint must be a Microsoft Entra External ID v2.0 endpoint on the ciamlogin.com host, e.g. https://contoso.ciamlogin.com/[tenant-id]/oauth2/v2.0/logout. Leave the field empty to use the endpoint derived from the authorization endpoint.';
$string['error_endpoint_external_id_placeholder'] = 'Replace the placeholders [tenant-name] and [tenant-id] with the values of your Microsoft Entra External ID tenant.';
$string['error_endpoint_external_id_tenant'] = 'Microsoft Entra External ID tenants are single-tenant. Use the tenant ID or name in the endpoint instead of common, organizations or consumers.';
$string['error_endpoint_external_id_v1'] = 'This is a v1.0 endpoint. Microsoft Entra External ID requires the v2.0 endpoint, with /oauth2/v2.0/ in its path.';
$string['error_endpoint_external_id_kind'] = 'The endpoint must end with /{$a}.';
$string['error_endpoint_external_id_mismatch'] = 'The authorization and token endpoints must belong to the same Microsoft Entra External ID tenant.';
$string['error_endpoint_is_external_id'] = 'This is a Microsoft Entra External ID endpoint. Set the IdP type to Microsoft Entra External ID, or use a login.microsoftonline.com endpoint for this IdP type.';
$string['error_tenant_specific_endpoint_required'] = 'When using "Microsoft identity platform (v2.0)" IdP type and "Certificate" authentication method, tenant specific endpoint (i.e. not common/organizations/consumers) is required.';
$string['error_empty_oidcresource'] = 'Resource cannot be empty when using Microsoft Entra ID (v1.0).';
$string['error_invalid_custom_claim'] = 'Invalid custom claim name(s): {$a}. Custom claim names can only contain alphanumeric characters, hyphens, and underscores, and cannot be a reserved claim name (e.g. a standard JWT/OpenID Connect claim, or one specific to Microsoft Entra ID or Keycloak) or an existing field mapping option.';
$string['error_masked_secret_not_changed'] = 'Please enter a new value or uncheck the "Change" checkbox to keep the current value.';
$string['auth_settings_validation_error'] = 'Invalid authentication settings detected. The following configuration issues must be resolved to ensure successful authentication:';
$string['error_secretexpiryrecipients_invalid'] = 'The following secret expiry notification recipients are not valid email addresses: {$a}';
$string['errorupnchangeisnotsupported'] = 'Your Microsoft account UPN has changed. Please contact your administrator to update your Moodle account.';
$string['erroruserwithusernamealreadyexists'] = 'Error occurred when trying to rename your Moodle account. A Moodle user with the new username already exists. Ask your site administrator to resolve this first.';
$string['error_no_response_available'] = 'No responses available.';

$string['eventuserauthed'] = 'User authorized with OpenID Connect';
$string['eventusercreated'] = 'User created with OpenID Connect';
$string['eventuserconnected'] = 'User connected to OpenID Connect';
$string['eventuserloggedin'] = 'User logged in with OpenID Connect';
$string['eventuserdisconnected'] = 'User disconnected from OpenID Connect';
$string['eventuserrenameattempt'] = 'The auth_oidc plugin attempted to rename a user';

$string['oidc:manageconnection'] = 'Allow OpenID Connect connection and disconnection';
$string['oidc:manageconnectionconnect'] = 'Allow OpenID Connect connection';
$string['oidc:manageconnectiondisconnect'] = 'Allow OpenID Connect disconnection';

$string['privacy:metadata:auth_oidc'] = 'OpenID Connect Authentication';
$string['privacy:metadata:auth_oidc_prevlogin'] = 'Previous login methods to undo Microsoft 365 connections';
$string['privacy:metadata:auth_oidc_prevlogin:userid'] = 'The ID of the Moodle user';
$string['privacy:metadata:auth_oidc_prevlogin:method'] = 'The previous login method';
$string['privacy:metadata:auth_oidc_prevlogin:password'] = 'The previous (encrypted) user password field.';
$string['privacy:metadata:auth_oidc_token'] = 'OpenID Connect tokens';
$string['privacy:metadata:auth_oidc_token:oidcuniqid'] = 'The OIDC unique user identifier.';
$string['privacy:metadata:auth_oidc_token:username'] = 'The username of the Moodle user';
$string['privacy:metadata:auth_oidc_token:userid'] = 'The user ID of the Moodle user';
$string['privacy:metadata:auth_oidc_token:oidcusername'] = 'The username of the OIDC user';
$string['privacy:metadata:auth_oidc_token:useridentifier'] = 'The user identifier of the OIDC user';
$string['privacy:metadata:auth_oidc_token:scope'] = 'The scope of the token';
$string['privacy:metadata:auth_oidc_token:tokenresource'] = 'The resource of the token';
$string['privacy:metadata:auth_oidc_token:authcode'] = 'The auth code for the token';
$string['privacy:metadata:auth_oidc_token:token'] = 'The token';
$string['privacy:metadata:auth_oidc_token:expiry'] = 'The token expiry';
$string['privacy:metadata:auth_oidc_token:refreshtoken'] = 'The refresh token';
$string['privacy:metadata:auth_oidc_token:idtoken'] = 'The ID token';
$string['privacy:metadata:auth_oidc_sid'] = 'IdP session identifiers (sid) used to find connected Moodle users when SLO is triggered from IdP';
$string['privacy:metadata:auth_oidc_sid:userid'] = 'The ID of the Moodle user';
$string['privacy:metadata:auth_oidc_sid:sid'] = 'The IdP session identifier (sid)';
$string['privacy:metadata:auth_oidc_sid:timecreated'] = 'The time when the mapping was created';
$string['privacy:metadata:auth_oidc_sid:sessionid'] = 'The Moodle session id active at the time the mapping was created';
$string['privacy:metadata:auth_oidc_sid:iss'] = 'The issuer (iss claim) of the id_token the mapping was created from';

// In the following strings, $a refers to a customizable name for the identity manager. For example, this could be
// "Microsoft 365", "OpenID Connect", etc.
$string['ucp_general_intro'] = 'Here you can manage your connection to {$a}. If enabled, you will be able to use your {$a} account to log in to Moodle instead of a separate username and password. Once connected, you\'ll no longer have to remember a username and password for Moodle; all logins will be handled by {$a}.';
$string['ucp_login_start'] = 'Start using {$a} to log in to Moodle';
$string['ucp_login_start_desc'] = 'This will switch your account to use {$a} to log in to Moodle. Once enabled, you will log in using your {$a} credentials - your current Moodle username and password will not work. You can disconnect your account at any time and return to logging in normally.';
$string['ucp_login_stop'] = 'Stop using {$a} to log in to Moodle';
$string['ucp_login_stop_desc'] = 'You are currently using {$a} to log in to Moodle. Clicking "Stop using {$a} to log in to Moodle" will disconnect your Moodle account from {$a}. You will no longer be able to log in to Moodle with your {$a} account. You\'ll be asked to create a username and password, and from then on you will be able to log in to Moodle directly.';
$string['ucp_login_status'] = '{$a} login is:';
$string['ucp_status_enabled'] = 'Enabled';
$string['ucp_status_disabled'] = 'Disabled';
$string['ucp_disconnect_title'] = '{$a} Disconnection';
$string['ucp_disconnect_details'] = 'This will disconnect your Moodle account from {$a}. You\'ll need to create a username and password to log in to Moodle.';
$string['ucp_title'] = '{$a} Management';
$string['ucp_o365accountconnected'] = 'This Microsoft 365 account is already connected with another Moodle account.';

// Clean up OIDC tokens.
$string['cleanup_oidc_tokens'] = 'Clean up OpenID Connect tokens';
$string['unmatched'] = 'Unmatched';
$string['delete_token'] = 'Delete token';
$string['mismatched'] = 'Mismatched';
$string['na'] = 'n/a';
$string['mismatched_details'] = 'Token record contains username "{$a->tokenusername}"; matched Moodle user has username "{$a->moodleusername}".';
$string['delete_token_and_reference'] = 'Delete token and reference';
$string['table_token_id'] = 'Token record ID';
$string['table_oidc_username'] = 'OIDC username';
$string['table_oidc_unique_identifier'] = 'OIDC unique identifier';
$string['table_token_unique_id'] = 'OIDC unique ID';
$string['table_matching_status'] = 'Matching status';
$string['table_matching_details'] = 'Details';
$string['table_action'] = 'Action';
$string['token_deleted'] = 'Token was deleted successfully';
$string['no_token_to_cleanup'] = 'There are no OIDC tokens to clean up.';

$string['errorusermatched'] = 'The Microsoft 365 account "{$a->entraidupn}" is already matched with Moodle user "{$a->username}". To complete the connection, please log in as that Moodle user first and follow the instructions in the Microsoft block.';

// User mapping options.
$string['update_oncreate_and_onlogin'] = 'On creation and every login';
$string['update_oncreate_and_onlogin_and_usersync'] = 'On creation, every login, and every user sync task run';
$string['update_oncreate_and_usersync'] = 'On creation and every user sync task run';
$string['update_onlogin_and_usersync'] = 'On every login and every user sync task run';
$string['upgradeoidcuniqidtoolong'] = 'The upgrade cannot continue: some auth_oidc_token records have an oidcuniqid longer than 200 characters, which the new column length would truncate. Please delete those token records and run the upgrade again.';

// Remote fields.
$string['settings_fieldmap_feild_not_mapped'] = '(not mapped)';
$string['settings_fieldmap_field_bindingusernameclaim'] = 'Binding Username Claim (can only be mapped during login)';
$string['settings_fieldmap_field_city'] = 'City';
$string['settings_fieldmap_field_companyName'] = 'Company Name';
$string['settings_fieldmap_field_objectId'] = 'Object ID';
$string['settings_fieldmap_field_country'] = 'Country';
$string['settings_fieldmap_field_department'] = 'Department';
$string['settings_fieldmap_field_displayName'] = 'Display Name';
$string['settings_fieldmap_field_surname'] = 'Surname';
$string['settings_fieldmap_field_faxNumber'] = 'Fax Number';
$string['settings_fieldmap_field_telephoneNumber'] = 'Telephone Number';
$string['settings_fieldmap_field_givenName'] = 'Given Name';
$string['settings_fieldmap_field_jobTitle'] = 'Job Title';
$string['settings_fieldmap_field_mail'] = 'Email';
$string['settings_fieldmap_field_mobile'] = 'Mobile';
$string['settings_fieldmap_field_postalCode'] = 'Postal Code';
$string['settings_fieldmap_field_preferredLanguage'] = 'Language';
$string['settings_fieldmap_field_state'] = 'State';
$string['settings_fieldmap_field_streetAddress'] = 'Street Address';
$string['settings_fieldmap_field_userPrincipalName'] = 'User Principal Name';
$string['settings_fieldmap_field_employeeId'] = 'Employee ID';
$string['settings_fieldmap_field_employeeType'] = 'Employee type';
$string['settings_fieldmap_field_accountEnabled'] = 'Account enabled';
$string['settings_fieldmap_field_businessPhones'] = 'Office phone';
$string['settings_fieldmap_field_mobilePhone'] = 'Mobile phone';
$string['settings_fieldmap_field_officeLocation'] = 'Office';
$string['settings_fieldmap_field_preferredName'] = 'Preferred Name';
$string['settings_fieldmap_field_manager'] = 'Manager name';
$string['settings_fieldmap_field_manager_email'] = 'Manager email';
$string['settings_fieldmap_field_teams'] = 'Teams';
$string['settings_fieldmap_field_groups'] = 'Groups';
$string['settings_fieldmap_field_roles'] = 'Roles';
$string['settings_fieldmap_field_tokenclaim'] = '{$a} (token claim)';
$string['settings_fieldmap_field_onPremisesSamAccountName'] = 'On-premises SAM account name';
$string['settings_fieldmap_field_extensionattribute'] = 'Extension attribute {$a}';
$string['settings_fieldmap_field_sds_school_id'] = 'SDS school ID ({$a})';
$string['settings_fieldmap_field_sds_school_name'] = 'SDS school name ({$a})';
$string['settings_fieldmap_field_sds_school_role'] = 'SDS school role ("Student" or "Teacher")';
$string['settings_fieldmap_field_sds_student_externalId'] = 'SDS student external ID';
$string['settings_fieldmap_field_sds_student_birthDate'] = 'SDS student birth date';
$string['settings_fieldmap_field_sds_student_grade'] = 'SDS student grade';
$string['settings_fieldmap_field_sds_student_graduationYear'] = 'SDS student graduation year';
$string['settings_fieldmap_field_sds_student_studentNumber'] = 'SDS student number';
$string['settings_fieldmap_field_sds_teacher_externalId'] = 'SDS teacher external ID';
$string['settings_fieldmap_field_sds_teacher_teacherNumber'] = 'SDS teacher number';

// Binding username claim options.
$string['binding_username_claim_warning'] = 'This is an advanced feature. In most cases, it should remain set to "Choose automatically"; an incorrect configuration may affect user records and disrupt single sign-on (SSO).';
$string['binding_username_auto'] = 'Choose automatically';
$string['binding_username_custom'] = 'Custom';
$string['bindingusernameclaim'] = 'Binding username claim';
$string['customclaimname'] = 'Custom claim name';
$string['customclaimname_description'] = 'This field is used only when the <b>binding username claim</b> setting is set to <b>Custom</b>.';
$string['binding_username_claim_tool_link_desc'] = 'To update the binding username claim for existing users, use the <a href="{$a}">Change binding username claim tool</a>.';
$string['cleanup_oidc_tokens_link_desc'] = 'To clean up obsolete OpenID Connect tokens, use the <a href="{$a}">Cleanup OpenID Connect tokens</a> tool.';
$string['clear_user_tokens_link_desc'] = 'To remove the stored tokens of all users, or of selected users, use the <a href="{$a}">Clear user tokens</a> tool.';
$string['clear_user_tokens'] = 'Clear user tokens';
$string['clear_user_tokens_desc'] = 'Removes the OpenID Connect and Microsoft 365 tokens stored for users. Affected users will get new tokens the next time they log in using OpenID Connect, or connect to Microsoft 365. Their links to Microsoft 365 accounts are kept. WARNING: This may interrupt logins in progress, so it\'s best to do this during downtime.';
$string['clear_user_tokens_desc_generic'] = 'Removes the OpenID Connect tokens stored for users. Affected users will get new tokens the next time they log in using OpenID Connect. WARNING: This may interrupt logins in progress, so it\'s best to do this during downtime.';
$string['clear_user_tokens_scope_selected'] = 'Selected users';
$string['clear_user_tokens_scope_all'] = 'All users';
$string['clear_user_tokens_users'] = 'Users';
$string['clear_user_tokens_submit'] = 'Clear tokens';
$string['clear_user_tokens_no_name'] = '(no name)';
$string['clear_user_tokens_no_user_selected'] = 'Select at least one user.';
$string['clear_user_tokens_confirm_all'] = 'Are you sure you want to clear the tokens of all users? {$a} user(s) currently have tokens.';
$string['clear_user_tokens_confirm_selected'] = 'Are you sure you want to clear the tokens of the selected users? {$a} of the selected user(s) currently have tokens.';
$string['clear_user_tokens_success'] = 'Cleared {$a} token record(s).';
$string['binding_username_claim_help_ms_no_user_sync'] = 'The options for Microsoft IdP without user sync feature enabled include:
<ul>
<li><b>Choose automatically</b>: Uses current logic, determining the token by IdP type and falling back to <b>sub</b> if no claim is found.</li>
<li><b>preferred_username</b>: Default for Microsoft identity platform (v2.0) IdP type. <span class="not_support_user_sync">Does not support user sync.</span></li>
<li><b>email</b>: Fallback for Microsoft identity platform (v2.0).</li>
<li><b>upn</b>: Default for Microsoft Entra ID (v1.0) and other IdP types.</li>
<li><b>unique_name</b>: Fallback for Microsoft Entra ID (v1.0) and other IdP types. <span class="not_support_user_sync">Does not support user sync.</span></li>
<li><b>oid</b>: Fallback if no other claims are present. Only present in Microsoft IdP.</li>
<li><b>sub</b>: Fallback if no other claims are present. <span class="not_support_user_sync">Does not support user sync.</span></li>
<li><b>samaccountname</b>: Custom claim.</li>
<li><b>Custom</b>: Allows the site admin to enter a custom value. <span class="not_support_user_sync">Does not support user sync.</span></li>
</ul>
Note some options do not support user sync.';
$string['binding_username_claim_help_ms_with_user_sync'] = 'The options for Microsoft IdP with user sync feature enabled include:
<ul>
<li><b>Choose automatically</b>: Uses current logic, determining the token by IdP type and falling back to <b>sub</b> if no claim is found.</li>
<li><b>email</b>: Fallback for Microsoft identity platform (v2.0).</li>
<li><b>upn</b>: Default for Microsoft Entra ID (v1.0) and other IdP types.</li>
<li><b>oid</b>: Fallback if no other claims are present. Only present in Microsoft IdP.</li>
<li><b>samaccountname</b>: Custom claim.</li>
</ul>';
$string['binding_username_claim_help_non_ms'] = 'The options for non-Microsoft IdPs include:
<ul>
<li><b>Choose automatically</b>: Uses current logic, determining the token by IdP type and falling back to <b>sub</b> if no claim is found.</li>
<li><b>preferred_username</b></li>
<li><b>email</b></li>
<li><b>unique_name</b></li>
<li><b>sub</b></li>
<li><b>samaccountname</b></li>
<li><b>custom</b>: Custom claim.</li>
</ul>';
$string['binding_username_claim_help_external_id'] = 'The options for Microsoft Entra External ID include:
<ul>
<li><b>Choose automatically</b>: Uses <b>oid</b>, then <b>sub</b>.</li>
<li><b>oid</b>: Unique and stable object ID of the user in the tenant (recommended).</li>
<li><b>sub</b></li>
<li><b>preferred_username</b>: Normally the email address the user logs in with. It can change, which affects SSO. To fix, update the Moodle username and remove the old token record of the user.</li>
<li><b>custom</b>: Custom claim. For example, <b>email</b> can be entered here, but only if it has been added as an optional claim to the ID token.</li>
</ul>
External ID tokens do not carry workforce claims such as upn or samaccountname. Make sure the chosen claim is unique and stable.';
$string['warning_binding_username_claim_custom_unsupported'] = 'The "Binding username claim" setting is currently set to "Custom", which is not supported for the configured IdP type with user sync enabled. Review the <a href="{$a}">Binding username claim</a> settings.';
$string['examplecsv'] = 'Example upload file';
$string['usernamefile'] = 'File';
$string['csvdelimiter'] = 'CSV separator';
$string['encoding'] = 'Encoding';
$string['rowpreviewnum'] = 'Preview rows';
$string['upload_usernames'] = 'Update binding usernames';
$string['update_stats_users_updated'] = '{$a} users were updated';
$string['update_stats_users_errors'] = '{$a} users had errors';
$string['update_error_incomplete_line'] = 'The line does not contain required fields.';
$string['update_error_user_not_found'] = 'No user found matching the username. Will try to update the manually matched user.';
$string['update_error_user_not_oidc'] = 'The user is not using OpenID Connect authentication method. Will try to update the manually matched user.';
$string['update_error_invalid_new_username'] = 'New username is invalid.';
$string['update_error_user_update_failed'] = 'Failed to update user.';
$string['update_warning_email_match'] = 'Email matches existing user.';
$string['update_success_username'] = 'Username updated successfully.';
$string['update_success_token'] = 'Token updated successfully.';
$string['update_success_o365'] = 'Microsoft 365 connection record updated successfully.';
$string['update_error_nothing_updated'] = 'Nothing was updated.';
$string['error_invalid_upload_file'] = 'Invalid upload file.';
$string['csvline'] = 'CSV line';
$string['change_binding_username_claim_tool_description'] = '<p class="warning_header">This is an advanced feature. Incorrect use may affect user records and disrupt single sign-on (SSO).</p>
<p>This tool allows site administrators to bulk update the following records:</p>
<ul>
<li>Moodle account usernames,</li>
<li>Binding usernames in stored OpenID Connect ID tokens,</li>
<!--o365-start--><li>Moodle and Microsoft account connection records.</li><!--o365-end-->
</ul>
<p>This should only be used when changing the <b>Binding username claim</b> settings.</p>
<p>The tool accepts a simple CSV file with two columns:</p>
<ul>
<li><b><span class="auth_oidc_code">username</span></b>: The current username of the Moodle account to be updated, or if the current user is manually matched, this needs to be the current binding claim value.</li>
<li><b><span class="auth_oidc_code">new_username</span></b>: The case-sensitive value of the new token claim to be used as the binding username claim. If the user is automatically matched and uses the OpenID Connect authentication type, the lowercase of this value will be used as Moodle username.</li>
</ul>
<p>When the file is uploaded, the tool will perform the following actions:</p>
<ol>
<li>Find an existing Moodle user with the given <span class="auth_oidc_code">username</span> as either username or email address, and using the OpenID Connect authentication method, and if one is found, update the username of the user to be the lowercase of <span class="auth_oidc_code">new_username</span>.</li>
<li>Update OpenID Connect token record.
<ul>
<li>If a user is found in step 1 above, then find the token record in the <span class="auth_oidc_code">auth_oidc_token</span> table for the user, and update <span class="auth_oidc_code">username</span> column to be the lowercase of <span class="auth_oidc_code">new_username</span>, and <span class="auth_oidc_code">oidcusername</span> column to be the same as <span class="auth_oidc_code">new_username</span>.</li>
<li>If no record is found above, it will try to find a record in the <span class="auth_oidc_code">auth_oidc_token</span> table with <span class="auth_oidc_code">oidcusername</span> column matching the old <span class="auth_oidc_code">username</span>, and update it to be <span class="auth_oidc_code">new_username</span>.</li>
</ul>
</li>
<!--o365-start--><li>Provided the <span class="auth_oidc_code">local_o365</span> plugin is installed, update user connection record.
<ul>
<li>If a user is found in step 1 above, then find the connection record of the user in the <span class="auth_oidc_code">local_o365_objects</span> table, and update the <span class="auth_oidc_code">o365name</span> column to be the same as <span class="auth_oidc_code">new_username</span>.</li>
<li>If no user is found in step 1, then it will try to find a record for a user in <span class="auth_oidc_code">local_o365_objects</span> table with <span class="auth_oidc_code">o365name</span> matching the <span class="auth_oidc_code">username</span> value, and update it to be <span class="auth_oidc_code">new_username</span> value.</li>
</ul>
</li><!--o365-end-->
</ol>
<p>The example file below would change the binding username claim from <span class="auth_oidc_code">upn</span> or <span class="auth_oidc_code">email</span> to <span class="auth_oidc_code">oid</span>.</p>';
$string['change_binding_username_claim_tool_result'] = 'Update results';
$string['update_username_results'] = 'Update username results';
$string['new_username'] = 'New username';

// Role sync.
$string['settings_page_role_sync'] = 'Role sync';
$string['settings_role_sync_intro'] = 'Automatically assign Moodle system roles (for example Manager or Course creator) to users based on a claim in their OIDC ID token. The claim is evaluated each time a user logs in with OIDC, and works with any OIDC identity provider. Roles assigned by this feature are the only roles it will ever remove; roles assigned manually are never changed.';
$string['settings_role_sync_claimmap'] = 'Claim value to role mapping';
$string['settings_role_sync_claimmap_details'] = 'One mapping per line, in the format <code>claim|value=role short name</code>, for example <code>roles|moodle-managers=manager</code>, or <code>groups|group object ID=coursecreator</code> when using the Entra ID groups claim. Several roles can be separated by commas. Different lines can use different claims, and the user gets the roles of every matching line. Values are matched case-insensitively, and lines starting with # are ignored. The claims must be present in the ID token issued by your identity provider; for Microsoft Entra ID, configure the optional groups claim or app roles in the app registration. If Entra ID omits the groups claim because the user belongs to too many groups, the roles of that user are left unchanged. Roles are applied in the system context when the user logs in. When you save the mapping, roles that no longer appear in any mapping line are removed from the users who received them through this feature, even if the removal option below is disabled.';
$string['settings_role_sync_revoke'] = 'Remove roles that no longer match';
$string['settings_role_sync_revoke_details'] = 'When enabled, roles previously assigned by this feature are removed from a user at their next login when the claim no longer contains a mapped value. Roles assigned manually or by other means are never removed.';
$string['settings_role_sync_error_format'] = 'Invalid mapping line "{$a}". Use the format claim|value=roleshortname[,roleshortname].';
$string['settings_role_sync_error_role'] = 'Unknown or unsupported role short name "{$a}". Only roles that can be assigned in the system context can be used.';

// phpcs:enable moodle.Files.LangFilesOrdering.IncorrectOrder
// phpcs:enable moodle.Files.LangFilesOrdering.UnexpectedComment
