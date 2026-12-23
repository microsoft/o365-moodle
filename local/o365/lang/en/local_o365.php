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
 * @package local_o365
 * @author James McQuillan <james.mcquillan@remote-learner.net>
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2014 onwards Microsoft, Inc. (http://microsoft.com/)
 */

defined('MOODLE_INTERNAL') || die();

// phpcs:disable moodle.Files.LangFilesOrdering.IncorrectOrder -- The strings are organised by features.
// phpcs:disable moodle.Files.LangFilesOrdering.UnexpectedComment -- The strings are organised by features.

$string['pluginname'] = 'Microsoft 365 Integration';

// Settings - tabs.
$string['settings_pageheading'] = '{$a} configuration';
$string['settings_header_setup'] = 'Setup';
$string['settings_header_usersync'] = 'User Sync';
$string['settings_header_coursesync'] = 'Course Sync';
$string['settings_header_advanced'] = 'Advanced';
$string['settings_header_sds'] = 'SDS sync';
$string['settings_header_teams'] = 'Teams Settings';
$string['settings_header_moodle_app'] = 'Teams Moodle app';
$string['settings_header_permissions'] = 'App permissions';

// Setting sections in the "Setup" tab.
$string['settings_setup_step1'] = 'Step 1/2: Register Moodle with Microsoft Entra ID';
$string['settings_setup_step1_desc'] = 'Register a new Microsoft Entra ID App for Moodle integration using PowerShell:

<a href="{$a}/local/o365/scripts/Moodle-EntraID-PowerShell.zip" class="btn btn-primary" target="_blank">Download PowerShell Script</a>

<p style="margin-top:10px"><a href="{$a}/local/o365/scripts/README.md" target="_blank">Click here</a> to read instructions on running the script.</p>
<p>When prompted, use the following link as the Moodle URL:</p><h5><b>{$a}</b></h5>';
$string['settings_setup_step1_permissions'] = '<p>To register the app with only the Microsoft Graph permissions that the features you use need, choose the features on the <a href="{$a}">App permissions page</a> and download the script from there instead.</p>';
$string['settings_setup_step1clientcreds'] = '<br />Once the script is successfully executed, copy the Application ID and Secret returned by the script into the <a href="{$a}">OpenID Connect authentication plugin configuration page</a>.';
$string['settings_setup_step1_credentials_end'] = 'If you are unable to set up Microsoft Entra ID app via PowerShell, <a href="{$a}" target="_blank">click here</a> for manual setup instructions.';
$string['settings_setup_step1_continue'] = '<b>Once you have entered your Application ID and Secret, click "Save changes" at the bottom of the page to continue.</b><br /><br /><br /><br /><br />';
$string['features_disabled_external_id'] = 'Microsoft 365 features are not available when the Identity Provider (IdP) Type of the OpenID Connect authentication plugin is set to Microsoft Entra External ID. Microsoft Entra External ID tenants are customer tenants without Microsoft 365 services (Exchange Online, Microsoft Teams, SharePoint/OneDrive or School Data Sync), so all features of this plugin are disabled.';
$string['task_skipped_external_id'] = 'The task was skipped: the Microsoft 365 features of this plugin are disabled because the IdP type of the OpenID Connect authentication plugin is Microsoft Entra External ID.';
$string['settings_setup_step1_existing_settings'] = '<h5>Existing settings</h5>';
$string['settings_setup_step2'] = 'Step 2/2: Admin consent &amp; additional information';
$string['settings_setup_step2_desc'] = 'This last step allows you to give administrator consent to use some Microsoft Entra ID permissions, and gathers some additional information about your Microsoft 365 environment.<br /><br />';
$string['settings_setup_step3'] = 'Verify setup';
$string['settings_setup_step3_desc'] = 'Setup is complete. Click the "Update" button below to verify your setup.';

// Settings in "Step 2/2" section of the "Setup" tab.
$string['settings_adminconsent'] = 'Admin Consent';
$string['settings_adminconsent_btn'] = 'Provide Admin Consent';
$string['settings_adminconsent_details'] = 'To allow access to some of the permissions needed, an administrator will need to provide admin consent. Click this button, then log in with a Microsoft Entra ID administrator account to provide consent. This will need to be done whenever you change "Admin" permissions in Entra ID.';
$string['settings_entratenant'] = 'Microsoft Entra tenant';
$string['settings_entratenant_details'] = 'Used to identify your organization within Microsoft. For example: "contoso.onmicrosoft.com".<br/>
To find this value manually:
<ul>
<li>Go to <a href="https://portal.azure.com" target="_blank">Azure Portal</a>.</li>
<li>Sign in with your admin account.</li>
<li>In the search bar, type "Microsoft Entra ID", and go to the "Microsoft Entra ID" page.</li>
<li>Use the value in <b>Primary domain</b> field in the "Basic information" section.</li>
</ul>';
$string['settings_odburl'] = 'OneDrive for Business URL';
$string['settings_odburl_details'] = 'The URL used to access OneDrive for Business. This can usually be determined by your Microsoft Entra tenant. For example, if your Microsoft Entra tenant is "contoso.onmicrosoft.com", this is most likely "contoso-my.sharepoint.com". Enter only the domain name, do not include http:// or https://';
$string['settings_odburl_error_graph'] = 'We could not determine your OneDrive for Business URL, please enter manually. This can usually be determined by using the URL you use to access OneDrive.';
$string['settings_serviceresourceabstract_detect'] = 'Detect';
$string['settings_serviceresourceabstract_detecting'] = 'Detecting...';
$string['settings_serviceresourceabstract_error'] = 'An error occurred detecting setting. Please set manually.';
$string['settings_serviceresourceabstract_valid'] = '{$a} is usable.';
$string['settings_serviceresourceabstract_invalid'] = 'This value doesn\'t seem to be usable.';
$string['settings_serviceresourceabstract_nocreds'] = 'Please set application credentials first.';
$string['settings_serviceresourceabstract_empty'] = 'Please enter a value or click "Detect" to attempt to detect correct value.';

// Settings in "Verify setup" section of the "Setup" tab.
$string['settings_verifysetup'] = 'Verify setup';
$string['settings_verifysetup_appdataheader'] = 'Microsoft Entra ID App Registration';
$string['settings_verifysetup_appdatadesc'] = 'Verifies the correct parameters are set up in Entra ID app.';
$string['settings_verifysetup_appdatareplyurlcorrect'] = 'Reply URL Correct';
$string['settings_verifysetup_appdatareplyurlincorrect'] = 'Reply URL Incorrect';
$string['settings_verifysetup_appdatareplyurlgeneralerror'] = 'Could not check reply URL.';
$string['settings_verifysetup_appdatasignonurlcorrect'] = 'Home page URL correct.';
$string['settings_verifysetup_appdatasignonurlincorrect'] = 'Home page URL incorrect';
$string['settings_verifysetup_appdatasignonurlgeneralerror'] = 'Could not check the home page URL.';
$string['settings_verifysetup_apppermscorrect'] = 'Application Permissions are correct.';
$string['settings_verifysetup_details'] = 'This tool checks with Microsoft Entra ID to make sure everything is set up correctly. <br /><b>Note:</b> Changes in Microsoft Entra ID app can take a moment to appear here. If you have made a change in the Microsoft Entra ID app and do not see it reflected here, wait a moment and try again.';
$string['settings_verifysetup_featuresnote'] = 'Verify setup only checks the Microsoft Graph permissions that the features this site uses need: the features found from its settings, and the features saved on the <a href="{$a->url}">App permissions page</a>. To check the permissions of other features, save them on the App permissions page.';
$string['settings_verifysetup_featureschecked'] = 'Features checked:';
$string['settings_verifysetup_featureschanged'] = 'The features in use have changed since the setup was last verified, so the previous result is not shown. Click Update to check the permissions they need.';
$string['settings_verifysetup_correctval'] = 'Correct Value:';
$string['settings_verifysetup_detectedval'] = 'Detected Value:';
$string['settings_verifysetup_update'] = 'Update';
$string['settings_verifysetup_checking'] = 'Checking...';
$string['settings_verifysetup_missingappperms'] = 'Missing Application Permissions:';
$string['settings_verifysetup_notgranted'] = 'added to the application, but admin consent has not been granted';
$string['settings_verifysetup_missingperms'] = 'Missing Delegated Permissions:';
$string['settings_verifysetup_permscorrect'] = 'Delegated Permissions are correct.';
$string['settings_verifysetup_errorcheck'] = 'An error occurred trying to check setup.';
$string['settings_verifysetup_noinfo'] = 'We don\'t have any information about your Microsoft Entra ID app setup yet. Please click the Update button to check.';
$string['settings_verifysetup_strunifiedpermerror'] = 'There was an error checking Microsoft Graph API permissions.';
$string['settings_verifysetup_strtenanterror'] = 'Please use the Detect button to set your Microsoft Entra tenant before updating Microsoft Entra ID app setup.';
$string['settings_verifysetup_required'] = 'Settings that affect your Microsoft Entra ID app setup were updated. Please click the Update button to verify your setup again.';
$string['settings_verifysetup_unifiedheader'] = 'Microsoft Graph API';
$string['settings_verifysetup_unifieddesc'] = 'The Microsoft Graph API allows communication between Moodle and Microsoft 365.';
$string['settings_verifysetup_unifiederror'] = 'There was an error checking for Microsoft Graph API support.';
$string['settings_verifysetup_unifiedactive'] = 'Microsoft Graph API active.';
$string['settings_verifysetup_unifiedmissing'] = 'The Microsoft Graph API was not found in this application.';

// Additional settings in the "Verify setup" section of the "Setup" tab.
$string['settings_detectoidc_credsvalid'] = 'Credentials have been set.';
$string['settings_detectoidc_credsvalid_link'] = 'Change';
$string['settings_detectoidc_credsinvalid'] = 'Credentials have not been set or are incomplete.';
$string['settings_detectoidc_credsinvalid_link'] = 'Set Credentials';
$string['settings_detectperms_nocreds'] = 'Application credentials need to be set first. See above setting.';
$string['settings_detectperms_errorfix'] = 'An error occurred trying to fix permissions. Please fix manually in Microsoft Entra ID.';
$string['settings_detectperms_fixperms'] = 'Fix permissions';
$string['settings_detectperms_update'] = 'Update';
$string['settings_detectperms_valid'] = 'Permissions have been set up.';
$string['settings_detectperms_invalid'] = 'Check permissions in Microsoft Entra ID';

// Settings in "User sync" section of the "Sync settings" tab.
$string['settings_usersync_general'] = 'General user synchronization';
$string['settings_usersync_suspension'] = 'Moodle account suspension';
$string['settings_usersync_matching'] = 'User matching';
$string['settings_usersync_photos'] = 'Sync Microsoft 365 profile photos to Moodle';
$string['settings_usersync_timezone'] = 'Sync Outlook timezone to Moodle';
$string['settings_usersync'] = 'Sync users from Microsoft Entra ID';
$string['settings_usersync_details'] = 'When enabled, Moodle synchronises users from Microsoft Entra ID according to the above options.<br /><br /><b>Note: </b>The sync job runs in the Moodle cron, and syncs 1000 users at a time. By default, this runs once per day at 1:00 AM in the time zone local to your server. To sync large sets of users more quickly, you can increase the frequency of the <b>Sync users from Microsoft Entra ID</b> task using the <a href="{$a}">Scheduled tasks management page.</a><br /><br />';
$string['settings_usersync_create'] = 'Create accounts in Moodle for users in Microsoft Entra ID';
$string['settings_usersync_update'] = 'Update accounts in Moodle for users in Microsoft Entra ID';
$string['settings_usersync_suspend'] = 'Suspend previously synced accounts in Moodle when they are deleted from Microsoft Entra ID';
$string['settings_usersync_delete'] = 'Delete previously synced accounts in Moodle when they are deleted from Microsoft Entra ID';
$string['settings_usersync_reenable'] = 'Re-enable suspended accounts for users in Microsoft Entra ID';
$string['settings_usersync_disabledsyncsuspend'] = 'Suspend accounts in Moodle when disabled in Microsoft Entra ID';
$string['settings_usersync_disabledsyncreenable'] = 'Re-enable accounts in Moodle when re-enabled in Microsoft Entra ID';
$string['settings_usersync_suspendnolink'] = 'Suspend connected accounts that have no stored Microsoft link when they are deleted from or disabled in Microsoft Entra ID';
$string['settings_usersync_groupsyncsuspend'] = 'Suspend accounts in Moodle when not in the configured user sync group';
$string['settings_usersync_match'] = 'Match preexisting Moodle users with same-named accounts in Microsoft Entra ID';
$string['settings_usersync_matchswitchauth'] = 'Switch matched users to Microsoft 365 (OpenID Connect) authentication';
$string['settings_usersync_appassign'] = 'Assign users to application during sync';
$string['settings_usersync_photosync'] = 'Sync Microsoft 365 profile photos to Moodle in cron job';
$string['settings_usersync_photosynconlogin'] = 'Sync Microsoft 365 profile photos to Moodle on login';
$string['settings_usersync_nodelta'] = 'Perform a full sync each run';
$string['settings_usersync_emailsync'] = 'Match Microsoft Entra ID usernames to Moodle emails instead of Moodle usernames during the sync';
$string['settings_addsync_tzsync'] = 'Sync Outlook timezone to Moodle in cronjob';
$string['settings_addsync_tzsynconlogin'] = 'Sync Outlook timezone to Moodle on login';
$string['settings_usersync_guestsync'] = 'Sync guest users';
$string['settings_usersync_delete_delay'] = 'Delay before deleting suspended users';
$string['settings_usersync_delete_delay_desc'] = 'The minimum time a user must stay suspended in Moodle before the user sync deletes the account. This applies on top of Microsoft Entra ID\'s soft-delete retention period, so deletion never happens earlier than that. Set to 0 to delete as soon as the Microsoft Entra ID retention period has ended. Users who were already suspended before this setting was introduced are counted from the first user sync run that finds them.';
$string['settings_support_user_identifier_change'] = 'Support Microsoft account binding username claim value change';
$string['settings_support_user_identifier_change_desc'] = 'If enabled, Moodle will try to react when the binding username claim value, which is normally UPN, of a Microsoft account that is connected to a Moodle account is changed.<br/>
<table class="flexible table table-striped table-hover generaltable generalbox table-sm">
    <tr>
        <th>Case ID</th>
        <th>The user with the old username has logged in already? (token created)<br/>
        <span class="support_user_identifier_change_case_detail">Whether a token is saved in the auth_oidc_token table</span>
        </th>
        <th>First action after UPN rename<br/>
        <span class="support_user_identifier_change_case_detail">Either Login or User sync task run</span>
        </th>
        <th>Has potential duplicate username<br/>
        <span class="support_user_identifier_change_case_detail">Whether renaming would cause a username conflict in Moodle</span>
        </th>
        <th>Expected behaviours</th>
    </tr>
    <tr>
        <td>1</td>
        <td>Yes</td>
        <td>Login</td>
        <td>No</td>
        <td>
            <ol>
                <li>Rename the Moodle user.</li>
                <li>auth_oidc_token updated with new values for both "username" and "oidcusername" fields.</li>
                <li>local_o365_objects user connection record "o365name" field updated to new value.</li>
            </ol>
        </td>
    </tr>
    <tr>
        <td>2</td>
        <td>Yes</td>
        <td>User sync</td>
        <td>No</td>
        <td>
            <ol>
                <li>Rename the Moodle user.</li>
                <li>local_o365_objects user connection record is updated.</li>
                <li>auth_oidc_token updated.</li>
            </ol>
        </td>
    </tr>
    <tr>
        <td>3</td>
        <td>No</td>
        <td>Login</td>
        <td>No</td>
        <td>
            <ol>
                <li>Rename the Moodle user.</li>
                <li>local_o365_objects user connection record is updated.</li>
                <li>auth_oidc_token updated.</li>
            </ol>
        </td>
    </tr>
    <tr>
        <td>4</td>
        <td>No</td>
        <td>User sync</td>
        <td>No</td>
        <td>
            <ol>
                <li>Rename the Moodle user.</li>
                <li>local_o365_objects user connection record is updated.</li>
            </ol>
        </td>
    </tr>
    <tr>
        <td>5</td>
        <td>Yes</td>
        <td>Login</td>
        <td>Yes</td>
        <td>
            <ol>
                <li>Throw exception and do not rename Moodle user.</li>
            </ol>
        </td>
    </tr>
    <tr>
        <td>6</td>
        <td>Yes</td>
        <td>User sync</td>
        <td>Yes</td>
        <td>
            <ol>
                <li>Display error message saying rename attempt failed in user sync task run.</li>
            </ol>
        </td>
    </tr>
    <tr>
        <td>7</td>
        <td>No</td>
        <td>Login</td>
        <td>Yes</td>
        <td>
            <ol>
                <li>Throw exception and do not rename Moodle user.</li>
            </ol>
        </td>
    </tr>
    <tr>
        <td>8</td>
        <td>No</td>
        <td>User sync</td>
        <td>Yes</td>
        <td>
            <ol>
                <li>Display error message saying rename attempt failed in user sync task run.</li>
            </ol>
        </td>
    </tr>
</table>
Note there is a known issue that if
<ol>
<li>Moodle and Microsoft 365 are connected using "Microsoft identity platform (v2.0)" connection method, and</li>
<li>Microsoft Entra is configured to allow use of "Email as an alternate login ID", and</li>
<li>this option is enabled, and</li>
<li>the username and email address of the Microsoft account are different, and</li>
<li>the Microsoft user logs in using email address rather than username</li>
</ol>
then the auth_oidc plugin will treat the email address as the username of the Microsoft account and update Moodle username.';

// User field mapping.
$string['settings_fieldmap'] = 'User field mapping';
$string['settings_fieldmap_details'] = 'Available in <a href="{$a}">OpenID Connect authentication plugin</a>.';

// Settings in the "Course sync" section of the "Sync settings" tab.
$string['settings_secthead_coursesync'] = 'Course Sync';
$string['settings_secthead_coursesync_desc'] = 'The following settings control course synchronization between Moodle and Microsoft Teams.';
$string['settings_coursesync'] = 'Course sync';
$string['settings_coursesync_details'] = 'If enabled, this will create and maintain Teams for courses on the Moodle site (Default: Disabled). This will create any needed Teams each cron run, and add all currently enrolled users as Team owners or members, depending on capability check. After that, Team membership will be maintained as users are enrolled or unenrolled from Moodle courses.';
$string['acp_coursesynccustom_off'] = 'Disabled<br />Disable Teams creation for all courses.';
$string['acp_coursesynccustom_oncustom'] = 'Customize<br />Allows authorized users to select which courses to create Teams for.<br> <span id="adminsetting_coursesync" style="font-weight: bold"><a href="{$a}">Customize course sync</a></span>';
$string['acp_coursesynccustom_onall'] = 'All Features Enabled<br />Enables Teams creation for all courses.';
$string['settings_coursesync_sync_hidden_courses'] = 'Sync hidden courses';
$string['settings_coursesync_sync_hidden_courses_desc'] = 'By default, the plugin ignores hidden courses to prevent syncing courses that are being copied or restored. Enable this setting to force the creation of Teams for hidden courses.';
$string['acp_coursesync_hidden_course_note'] = 'Note: Hidden courses will not be processed for Teams group creation. To allow this, you must enable the "Sync hidden courses" setting in the plugin configuration.';
$string['settings_coursesync_delete_group_on_course_deletion'] = 'Delete Microsoft 365 groups when connected Moodle course is deleted';
$string['settings_coursesync_delete_group_on_course_deletion_details'] = 'If enabled, Moodle will try to delete the Microsoft 365 Group (and associated Team) when the connected course is deleted from Moodle. Note this does not apply to courses created from SDS sync.';
$string['settings_coursesync_delete_group_on_course_sync_disabled'] = 'Delete Microsoft 365 groups when course sync is disabled';
$string['settings_coursesync_delete_group_on_course_sync_disabled_details'] = 'If enabled, Moodle will try to delete the connected Microsoft 365 Group (and associated Team) when course sync is turned off for a Moodle course.';
$string['settings_coursesync_courses_per_task'] = 'Courses to sync per task run';
$string['settings_coursesync_courses_per_task_details'] = 'The number of courses whose Team/group sync status is to be processed at each task run.';
$string['settings_coursesync_team_type'] = 'Team template';
$string['settings_coursesync_team_type_desc'] = 'The Microsoft Teams template to use when creating Teams from Moodle courses. Education templates require an education license. <br><br><strong>Important:</strong> The configured template determines how groups and teams are created:<br>
&bull; Standard template creates standard groups and teams (compatible with all tenants).<br>
&bull; Education templates create education groups/teams (education tenants only; enables education-specific features).<br>
&bull; Custom templates use standard groups (for compatibility with custom template design).<br><br>
<strong>⚠️ WARNING: Once a team is created with a specific template, the template cannot be changed.</strong> Teams remain associated with their original template. Changing this setting only affects newly created teams, not existing ones. Plan your template selection carefully before enabling course sync.';
$string['settings_coursesync_team_type_standard'] = 'Standard';
$string['settings_coursesync_team_type_educationclass'] = 'Education - Class Team';
$string['settings_coursesync_team_type_educationstaff'] = 'Education - Staff Team';
$string['settings_coursesync_team_type_educationplc'] = 'Education - Professional Learning Community (PLC)';
$string['settings_coursesync_team_type_custom'] = 'Custom template';
$string['settings_coursesync_team_type_custom_id'] = 'Custom template ID';
$string['settings_coursesync_team_type_custom_id_desc'] = 'The full ID of a custom template defined in the Teams admin centre. Only used when "Custom template" is selected above. <br><br><strong>Template ID must be in GUID format</strong> (e.g., e41de7bb-859a-4a0f-aa39-5725a0529c1c). You can find the template ID in the Teams admin centre when viewing your custom template details. <br><br>
<strong>⚠️ ADDITIONAL MICROSOFT ENTRA ID PERMISSION REQUIRED:</strong> Validating and using custom team templates requires an additional Microsoft Graph API application permission (<strong>TeamTemplates.Read.All</strong>) that may not be present in your Microsoft Entra ID app registration. Without this permission, the validation step will fail and the custom template ID cannot be set. If validation fails with a permission error, contact your Microsoft Entra ID administrator to add this permission to your app registration. <br><br>
<strong>⚠️ IMPORTANT LIMITATION:</strong> The Microsoft Teams framework currently only supports creating teams from custom templates when the template includes an <strong>en-US locale definition</strong>. Custom templates without en-US locale support will fail to create teams. Please ensure your custom template has an en-US locale defined in the Teams admin centre. <br><br>
<strong>⚠️ WARNING: Once a team is created using this custom template, the template cannot be changed.</strong> If you need to use a different custom template for new teams, you must leave this setting empty or change it before the next team creation. Existing teams will continue to use their original template. <br><br>
Teams will not be created correctly if an incorrect template ID is configured. Use the "Validate Custom Template ID" button to validate the template ID before running course sync.';
$string['error_custom_template_id_required'] = 'Custom template ID is required when using the "Custom template" option. Please enter a valid template ID.';
$string['error_custom_template_id_not_found'] = 'Custom template ID "{$a}" not found. Please verify the template ID exists in the Teams admin centre.';
$string['error_custom_template_id_validation_failed'] = 'Custom template ID validation failed. The template may not support direct team creation or there may be a configuration issue. Please verify the template ID in the Teams admin centre.';
$string['settings_team_type_custom_id_test_button'] = 'Validate Custom Template ID';
$string['settings_team_type_custom_id_validating'] = '🔄 Validating...';
$string['settings_team_type_custom_id_error_empty'] = '⚠️ Please enter a template ID first.';
$string['settings_team_type_custom_id_error_not_found'] = '✗ Template not found. The template ID "{$a}" does not exist. Please verify it in the Teams admin centre.';
$string['settings_team_type_custom_id_error_validation'] = '✗ Validation error. {$a}';
$string['settings_team_type_custom_id_error_default'] = 'Failed to validate the template. Please try again or contact your administrator.';
$string['settings_team_type_custom_id_error_timeout'] = '✗ Validation timed out. The request took longer than 10 seconds. Please try again.';
$string['settings_team_type_custom_id_error_network'] = '✗ Network error. Cannot reach the validation service. Please check your internet connection and try again.';
$string['settings_team_type_custom_id_error_parsererror'] = '✗ Server response error. The validation service returned invalid data. Please check your Microsoft 365 integration.';
$string['settings_team_type_custom_id_error_http'] = '✗ Validation error (HTTP {$a}). Please try again or contact your administrator.';
$string['settings_coursesync_group_channels'] = 'Create a channel for each Moodle group';
$string['settings_coursesync_group_channels_details'] = 'Create a private channel in the connected Microsoft Team for each group in the Moodle course, and keep the members of each channel in line with the members of the Moodle group. Group members who are also connected to Microsoft 365 are added to, or removed from, the channel when they are added to, or removed from, the group. Anyone added to a channel in Microsoft Teams who is not a member of the Moodle group is removed again. In an education class Team that has not been activated yet, students cannot be put in channels: only the owners are, and the students are added automatically by the scheduled task "Create Teams channels for Moodle groups and sync their members" after an owner activates the Team in Microsoft Teams. Channels are not renamed or deleted when a Moodle group is renamed or deleted. Channel membership is only ever synchronized from Moodle to Teams, and this does nothing if "Course user sync behavior" is set to "From Teams to Moodle". Microsoft Teams allows up to 1,000 channels in a Team, counting private channels and channels deleted within the last 30 days.<br /><br /><b>This setting needs two additional Microsoft Graph application permissions:</b><ul><li><b>Channel.Create</b> - to create the channels.</li><li><b>ChannelMember.ReadWrite.All</b> - to add members to and remove members from the channels.</li></ul>Both must be added to the Microsoft Entra ID application used by Moodle and granted admin consent. The PowerShell script on the "Setup" tab already includes them when it registers a new application. For an application that already exists, add them manually under App registrations &gt; your application &gt; API permissions &gt; Add a permission &gt; Microsoft Graph &gt; Application permissions, then grant admin consent. While this setting is enabled, "Verify setup" on the "Setup" tab reports these permissions as missing until they are granted.';
$string['settings_coursesync_sync_direction'] = 'Course user sync behavior';
$string['settings_coursesync_sync_direction_details'] = 'Select the direction in which you want the users to be synchronized between Moodle and Microsoft Teams.';
$string['settings_coursesync_sync_moodle_to_teams'] = 'From Moodle to Teams';
$string['settings_coursesync_sync_teams_to_moodle'] = 'From Teams to Moodle';
$string['settings_coursesync_sync_both'] = 'Update both Teams and Moodle';
$string['settings_coursesync_enrolment_owner_role'] = 'Team owner role';
$string['settings_coursesync_enrolment_owner_role_desc'] = 'The role that will be assigned to the Team owner during sync.';
$string['settings_coursesync_enrolment_member_role'] = 'Team member role';
$string['settings_coursesync_enrolment_member_role_desc'] = 'The role that will be assigned to the Team members during sync.';

// Settings in the "Course sync customization" page in the "Course sync" section of the "Sync settings" tab.
$string['acp_coursesynccustom'] = 'Course sync customization';
$string['acp_coursesynccustom_enabled'] = 'Enabled';
$string['acp_coursesynccustom_enable_all'] = 'Enable course sync on all courses';
$string['acp_coursesynccustom_disable_all'] = 'Disable course sync on all courses';
$string['acp_coursesynccustom_bulk'] = 'Bulk operations';
$string['acp_coursesynccustom_bulk_enable'] = 'Enable course sync on courses on this page';
$string['acp_coursesynccustom_bulk_disable'] = 'Disable course sync on courses on this page';
$string['acp_coursesynccustom_settings_header'] = 'Sync options';
$string['acp_coursesynccustom_new_course'] = 'Enabled by default for new courses';
$string['acp_coursesynccustom_new_course_desc'] = 'If enabled, all newly created courses will have sync enabled by default.';
$string['acp_coursesynccustom_controlled_per_course'] = 'Allow configuring course sync in courses';
$string['acp_coursesynccustom_controlled_per_course_desc'] = 'If enabled, enrolled users in Moodle courses who are eligible to act as Team owners (having "Team owner" [local/o365:teamowner] capability) will be able to control course sync from the Microsoft block in the course.';
$string['acp_coursesynccustom_savemessage'] = 'Your changes have been saved.';
$string['acp_coursesynccustom_regex_search'] = 'Regex search';
$string['acp_coursesynccustom_regex_search_title'] = 'When checked, the search box above is matched as a PCRE regular expression (without delimiters) against the full name, short name and ID number, instead of a plain text search.';
$string['acp_coursesynccustom_confirm_all_action'] = 'Are you sure you want to change sync status of all courses? The action cannot be undone.';
$string['acp_coursesynccustom_sds_course'] = 'Locked for SDS course';
$string['acp_coursesynccustom_all_enabled_notice'] = 'Course sync is currently enabled for all courses. Individual course customization is disabled because "All Features Enabled" mode is active.';
$string['acp_coursesynccustom_disabled_notice'] = 'Course sync is currently disabled globally. Individual course customization is disabled because "Disabled" mode is active.';
$string['acp_coursesynccustom_categories_header'] = 'Sync by course category';
$string['acp_coursesynccustom_categories_desc'] = 'Select one or more course categories to automatically enable course sync for all courses in those categories, including their subcategories. This also applies to courses added to the selected categories later. Hold Ctrl (Cmd on Mac) to select multiple categories, or click again while holding it to deselect.';
$string['acp_coursesynccustom_category_course'] = 'Locked: enabled by course category';

// Settings in the "Cohort sync" section of the "Sync settings" tab.
$string['settings_secthead_cohortsync'] = 'Cohort sync';
$string['settings_secthead_cohortsync_desc'] = 'This feature enables synchronization between Microsoft 365 groups and Moodle cohorts.';
$string['settings_cohortsync'] = 'Cohort synchronization';
$string['settings_cohortsync_linktext'] = 'Manage Cohort sync';
$string['settings_cohortsync_details'] = 'Review and manage synchronization between Moodle cohorts and Microsoft 365 groups.';
$string['settings_cohortsync_title'] = 'Cohort sync';
$string['settings_cohortsync_excludeowners'] = 'Exclude group owners from cohort sync';
$string['settings_cohortsync_excludeowners_desc'] = 'If enabled, group owners are not synchronised to Moodle cohorts, even if they are also group members. Owners already in a cohort will be removed on the next sync run.';

// Settings in the "Team / group names" section of the "Sync settings" tab.
$string['settings_secthead_team_group_name'] = 'Team / group names';
$string['settings_secthead_team_group_name_desc'] = 'If a course is configured to be synced, the name of the Team and group will be constructed as follows.<br/>
<ul>
<li>Group mail alias and team display names can be defined.</li>
<li>Microsoft 365 group will be created first using the group mailNickname and team display name configured first, and a Team will be created from the group.</li>
<li>If Microsoft Entra ID naming policy for Microsoft 365 groups is used, groups will not be created if the display name created according to the configuration does not match the policies.</li>
<li>Changes made here will only affect future Team creation, and not existing ones.</li>
<li>All spaces will be removed from the group mail alias.</li>
<li>Only upper and lower case letters, numbers, - and _ are allowed in the group mail alias.</li>
<li>Group mail alias, including prefix and suffix cannot exceed 64 characters.</li>
<li>Mail alias of the group needs to be unique, otherwise a random 4-digit number will be appended to ensure uniqueness.</li>
</ul>';
$string['settings_team_name_prefix'] = 'Team name prefix';
$string['settings_team_name_prefix_desc'] = '';
$string['settings_team_name_course'] = 'Course part of the Team name';
$string['settings_team_name_course_desc'] = '';
$string['settings_team_name_suffix'] = 'Team name suffix';
$string['settings_team_name_suffix_desc'] = '';
$string['settings_group_mail_alias_prefix'] = 'Group mail alias prefix';
$string['settings_group_mail_alias_prefix_desc'] = '';
$string['settings_group_mail_alias_course'] = 'Course part of the group mail alias';
$string['settings_group_mail_alias_course_desc'] = '';
$string['settings_group_mail_alias_suffix'] = 'Group mail alias suffix';
$string['settings_group_mail_alias_suffix_desc'] = '';
$string['settings_team_name_sample'] = 'Assume a course has:
<ul>
<li>Full name: <b>Sample course</b></li>
<li>Short name: <b>sample 15</b></li>
<li>Moodle created ID: <b>2</b></li>
<li>ID number: <b>Sample ID 15</b></li>
</ul>
Your current setting will create a group using mail alias "<b>{$a->mailalias}</b>" and a Team using name "<b>{$a->teamname}</b>".<br/>
Click "Save changes" button below to see how your settings will change this.';
$string['settings_main_name_option_full_name'] = 'Full name';
$string['settings_main_name_option_short_name'] = 'Short name';
$string['settings_main_name_option_id'] = 'Moodle created ID';
$string['settings_main_name_option_id_number'] = 'ID number';
$string['settings_team_name_sync'] = 'Update Team name on course update';
$string['settings_team_name_sync_desc'] = 'If enabled, when Moodle course is updated, the name of the Team will be updated according to the latest Teams name settings.';

// Settings in the "Course request" section of the "Sync settings" tab.
$string['settings_secthead_course_request'] = 'Course request';
$string['settings_secthead_course_request_desc'] = 'Settings for role mappings in the course request from Teams feature.';
$string['settings_course_request_enrolment_owner_role'] = 'Team owner role';
$string['settings_course_request_enrolment_owner_role_desc'] = 'The role that will be assigned to the Team owner when the course request is approved.';
$string['settings_course_request_enrolment_member_role'] = 'Team member role';
$string['settings_course_request_enrolment_member_role_desc'] = 'The role that will be assigned to the Team members when the course request is approved.';

// Settings section headings of the "Advanced" tab.
$string['settings_header_tools'] = 'Tools';
$string['settings_secthead_calsync'] = 'Calendar sync';
$string['settings_calsyncsubscribemode'] = 'Calendar sync subscription';
$string['settings_calsyncsubscribemode_details'] = 'Controls whether users have to turn on Outlook calendar sync themselves.<ul><li><b>Opt-in</b>: users enable calendar sync and tick the calendars to sync on their calendar sync settings page.</li><li><b>Opt-out</b>: users connected to Microsoft 365 automatically get calendar sync enabled and are subscribed to the calendars chosen below (for courses, all courses they are enrolled in, now and in future), syncing from Moodle to their primary Outlook calendar. Users can still change or turn this off on their calendar sync settings page, and users who turn calendar sync off are not subscribed again.</li></ul>Switching back to "Opt-in" does not remove existing subscriptions.';
$string['settings_calsyncsubscribetypes'] = 'Calendars to subscribe users to automatically';
$string['settings_calsyncsubscribetypes_details'] = 'Only applies to "Opt-out". Choose which Moodle calendars connected users are subscribed to automatically. Subscribing everyone to the site calendar adds every user as an attendee of each site event, so it is not selected by default.';
$string['settings_calsyncsubscribetypes_site'] = 'Site calendar';
$string['settings_calsyncsubscribetypes_user'] = 'Personal calendar';
$string['settings_calsyncsubscribetypes_course'] = 'Course calendars (all courses the user is enrolled in)';
$string['settings_calsyncsubscribemode_optin'] = 'Opt-in (users enable calendar sync themselves)';
$string['settings_calsyncsubscribemode_optout'] = 'Opt-out (enable calendar sync for all connected users automatically)';
$string['settings_secthead_advanced'] = 'Advanced Settings';
$string['settings_secthead_advanced_desc'] = 'These settings control other features of the plugin suite. Be careful! These may cause unintended effects.';

// Settings in the "Tools" section of the "Advanced" tab.
$string['settings_tools_tenants'] = 'Tenants';
$string['settings_tools_tenants_linktext'] = 'Configure additional tenants';
$string['settings_tools_tenants_details'] = 'Manage access to additional Microsoft Entra tenants.';
$string['settings_healthcheck'] = 'Health Check';
$string['settings_healthcheck_details'] = 'If something isn\'t working correctly, performing a health check can usually identify the problem and propose solutions.';
$string['settings_healthcheck_linktext'] = 'Perform health check';
$string['settings_userconnections'] = 'User connections';
$string['settings_userconnections_linktext'] = 'Manage User Connections';
$string['settings_userconnections_details'] = 'Review and manage connections between Moodle and Microsoft 365 users.';
$string['settings_teamconnections'] = 'Team connections';
$string['settings_teamconnections_linktext'] = 'Manage Team connections';
$string['settings_teamconnections_details'] = 'Review and manage connections between Moodle course and Microsoft Teams.';
$string['settings_usermatch'] = 'User Matching';
$string['settings_usermatch_details'] = 'This tool allows you to match Moodle users with Microsoft 365 users based on a custom uploaded data file.';
$string['settings_usersyncgroupfilter'] = 'User sync group filter';
$string['settings_usersyncgroupfilter_details'] = 'When one or more group object IDs (GUIDs) are entered here, full user syncs will be restricted to members and owners of those Microsoft 365 groups, including members of nested groups. Leave blank to sync all licensed users in your tenant.<br><br>
<strong>CAUTION: This is an advanced setting. Misconfiguration can cause significant data synchronisation issues.</strong><br><br>
<strong>When configured, the following apply:</strong><br>
(1) Profile updates, timezone updates, and photo updates will only be applied to users who are members or owners of the group<br>
(2) New Moodle accounts will only be created for users who are members or owners of the group<br>
(3) Moodle accounts for non-member users will no longer receive updates and may become out-of-sync with Microsoft 365<br>
(4) Users disabled in Microsoft 365 will still be suspended in Moodle by the enabled-status sync, which runs independently of group filtering<br>
(5) Removing a user from the group stops future syncs for that account. Their Moodle account is not deleted, and is only suspended if the "Suspend accounts in Moodle when not in the configured user sync group" option is enabled, which suspends every synced user who is not in the group, whether or not they were ever in it. This option only applies to accounts that have been synced at least once and so have a stored Microsoft link; other accounts are not suspended<br><br>
<strong>Incremental (delta) sync limitation:</strong> Microsoft Graph does not support delta queries on group membership endpoints. When this setting is configured, delta syncs will perform a full group-member sync instead of an incremental update. This is correct behaviour but may be slower than a normal delta sync.<br><br>
Validate the group object IDs before saving. Enter one group object ID (GUID) per line, or separate several IDs with commas.';
$string['settings_usersyncgroupfilter_notfound'] = 'Not found in Microsoft Entra ID: {$a}. Check the group object IDs.';
$string['settings_usersyncgroupfilter_notverified'] = 'The group object IDs could not be checked against Microsoft Entra ID and were saved unverified. Make sure the IDs are correct.';
$string['settings_usersyncgroupfilter_validation_error'] = 'Invalid group ID format: {$a}. Each group ID must be a valid GUID (e.g., 550e8400-e29b-41d4-a716-446655440000).';
$string['settings_usersynccreationrestriction'] = 'User creation restriction';
$string['settings_usersynccreationrestriction_details'] = 'If enabled, only Microsoft Entra ID users matching the condition will be created during user sync. For Microsoft 365 Group Membership (group object ID), enter one group object ID or multiple group object IDs separated by commas.';
$string['settings_usersynccreationrestriction_fieldval'] = 'Field value';
$string['settings_usersynccreationrestriction_o365group'] = 'Microsoft 365 Group Membership (group name)';
$string['settings_usersynccreationrestriction_o365groupid'] = 'Microsoft 365 Group Membership (group object ID)';
$string['settings_usersynccreationrestriction_invalidgroupid'] = 'Microsoft 365 group object ID "{$a}" could not be found. Check the ID and try again.';
$string['settings_usersynccreationrestriction_groupvalidationerror'] = 'The Microsoft 365 group object IDs could not be validated. Check the IDs and Microsoft Graph configuration, then try again.';
$string['settings_usersynccreationrestriction_regex'] = 'Value is a regular expression';
$string['settings_maintenance'] = 'Maintenance';
$string['settings_maintenance_details'] = 'Various maintenance tasks are available to resolve some common issues.';
$string['settings_maintenance_linktext'] = 'View maintenance tools';

// Settings in "Configure additional tenants" feature of the "Advanced" tab.
$string['acp_tenants_title'] = 'Multitenancy';
$string['acp_tenants_title_desc'] = 'This page helps you set up multitenant access to Moodle from Microsoft 365.';
$string['acp_tenants_add'] = 'Add New Tenant';
$string['acp_tenants_errornotsetup'] = 'Please complete the plugin setup process before adding additional tenants.';
$string['acp_tenants_hosttenant'] = 'Host Tenant: {$a}';
$string['acp_tenants_intro'] = '<b>How Multitenancy Works:</b><br />Multitenancy allows multiple Microsoft Entra tenants to access your Moodle site. <br /><br />
    Here\'s how to get set up:
    <ol>
        <li>Log in to Moodle as a site administrator user that is not using the OpenID Connect authentication plugin.</li>
        <li>Ensure the <b>Authorization Endpoint</b> and <b>Token Endpoint</b> settings of the OpenID Connect authentication plugin are using the default non-tenant specific settings.</li>
        <li>Disable the OpenID Connect authentication plugin in Moodle. (Use <a href="{$a}/admin/settings.php?section=manageauths">the authentication plugins administration page</a>.)</li>
        <li>Navigate to Microsoft Entra ID and find the application you configured for Moodle.</li>
        <li>Enable multitenancy in the Microsoft Entra ID app and save changes.</li>
        <li>Give at least one of the following Graph Delegated permissions to the app: <b>Directory.Read.All</b>, <b>Domain.Read.All</b>, or <b>Domain.ReadWrite.All</b>. Admin consent for your organisation is not required.</li>
        <li>If you are already signed in using your Microsoft account from the additional tenant, log out completely and log back in.</li>
        <li>For each tenant you want to enable, click "Add New Tenant" and log in with an administrator account from the tenant you want to enable.</li>
        <li>Once you have added all the tenants you want, re-enable the OpenID Connect authentication plugin in Moodle.</li>
        <li>You\'re done! To add additional tenants in the future, just click the "Add New Tenant" button and log in with an administrator account from that tenant.</li>
    </ol>
    <b>Important Note:</b> Enabling multitenancy in Microsoft Entra ID app allows all Microsoft Entra tenants to access your application when enabled. Adding the tenants here allows us to restrict Moodle access to tenants you configure. <b>If you remove all the tenants from this list before disabling multitenancy in Microsoft Entra ID app, or enable OpenID Connect authentication in Moodle with an empty list, your Moodle site will be open to all Microsoft Entra tenants.</b>';
$string['acp_tenants_none'] = 'You have not configured any tenants. If you have enabled multitenancy in Microsoft Entra ID app, your Moodle site may be open to all Microsoft 365 users.';
$string['acp_tenants_revokeaccess'] = 'Revoke Access';
$string['acp_tenants_tenant'] = 'Tenant';
$string['acp_tenants_actions'] = 'Actions';
$string['acp_tenants_delete'] = 'Delete';
$string['acp_tenantsadd_desc'] = 'To grant access to an additional tenant, click the button below and log in to Microsoft 365 using an administrator account of the new tenant. You will be returned to the list of additional tenants where the new tenant will be listed. You will then be able to use Moodle with the new tenant.';
$string['acp_tenantsadd_linktext'] = 'Proceed to Microsoft 365 login page';
$string['acp_tenants_legacy_tenants'] = 'Legacy tenants (Action required)';
$string['acp_tenants_legacy_tenants_help'] = 'Additional tenants below added previously may not work in the updated multitenancy workflow, and need to be fixed.<br/>
Please use the "Add New Tenant" button above to add again.';

// Settings in the "Health check" feature of the "Advanced" tab.
$string['acp_healthcheck'] = 'Health Check';
$string['healthcheck_fixlink'] = 'Click here to fix it.';
$string['healthcheck_ratelimit_title'] = 'API Throttling';
$string['healthcheck_ratelimit_result_notice'] = 'Slight throttling has been enabled to handle increased Moodle site load. <br /><br />All Microsoft 365 features are functional, this just spaces out requests slightly to prevent interruption of Microsoft 365 services. Once Moodle activity decreases, everything will return to normal. <br />(Level {$a->level} / started {$a->timestart})';
$string['healthcheck_ratelimit_result_warning'] = 'Increased throttling has been enabled to handle significant Moodle site load. <br /><br />All Microsoft 365 features are still functional, but Microsoft 365 requests may take longer to complete. Once Moodle site activity has decreased, everything will return to normal. <br />(Level {$a->level} / started {$a->timestart})';
$string['healthcheck_ratelimit_result_disabled'] = 'Rate limiting features have been disabled.';
$string['healthcheck_ratelimit_result_passed'] = 'Microsoft 365 API calls are executing at full speed.';

// Settings in the "Manage User Connections" feature of the "Advanced" tab.
$string['acp_userconnections'] = 'Manage User Connections';
$string['acp_userconnections_column_muser'] = 'Moodle User';
$string['acp_userconnections_column_o365user'] = 'Microsoft 365 User';
$string['acp_userconnections_column_status'] = 'Connection Status';
$string['acp_userconnections_column_actions'] = 'Actions';
$string['acp_userconnections_column_usinglogin'] = 'Using Login';
$string['acp_userconnections_column_status_help'] = 'The connection status shows how a Moodle account is linked to a Microsoft 365 (Microsoft Entra ID) account.

* **Connected** – The user has completed the connection by logging in to Moodle with their Microsoft 365 account, or an administrator has actively connected the account. Features such as calendar sync and OneDrive work for this user.
* **Matched** – An administrator (or the bulk user matching tool) has recorded which Microsoft 365 account this Moodle user belongs to, but the connection is not active yet. It completes the first time the user logs in with Microsoft 365. Nothing syncs while a user is only matched.
* **Synced** – The Moodle account was created from Microsoft Entra ID by the user sync task, but the user has not logged in yet. The account activates on first login.
* **No connection** – The Moodle account is not linked to any Microsoft 365 account.';
$string['acp_userconnections_column_actions_help'] = 'The actions available for a row depend on its connection status.

* **Disconnect** – Removes the link between the Moodle account and the Microsoft 365 account. The person keeps their Moodle account but can no longer use Microsoft 365 features or log in with Microsoft 365 until they connect again. Shown for connected users.
* **Resync** – Runs the Microsoft 365 data sync for this user straight away (profile fields, photo, calendar and so on) instead of waiting for the scheduled task, and shows the result. Shown for connected and synced users.
* **Match** – Records which Microsoft 365 account this Moodle user belongs to. The connection is not active until the person logs in with Microsoft 365. Shown for users with no connection.
* **Unmatch** – Removes a match that has not been completed yet. Shown for matched users.';
$string['acp_userconnections_accountstatus_active'] = 'Active';
$string['acp_userconnections_accountstatus_suspended'] = 'Suspended';
$string['acp_userconnections_connectionstatus_connected'] = 'Connected';
$string['acp_userconnections_connectionstatus_matched'] = 'Matched';
$string['acp_userconnections_connectionstatus_noconnection'] = 'No connection';
$string['acp_userconnections_connectionstatus_synced'] = 'Synced';
$string['acp_userconnections_filtering_accountstatus'] = 'Account status';
$string['acp_userconnections_filtering_connectionstatus'] = 'Connection status';
$string['acp_userconnections_filtering_muserfullname'] = 'Moodle user full name';
$string['acp_userconnections_filtering_musername'] = 'Moodle username';
$string['acp_userconnections_filtering_o365username'] = 'Microsoft 365 username';
$string['acp_userconnections_manualmatch_title'] = 'Manual user match';
$string['acp_userconnections_manualmatch_details'] = 'This page allows you to match a single Moodle user with a single Microsoft 365 user.';
$string['acp_userconnections_manualmatch_musername'] = 'Moodle user';
$string['acp_userconnections_manualmatch_uselogin'] = 'Log in with Microsoft 365';
$string['acp_userconnections_manualmatch_o365username'] = 'Microsoft 365 username';
$string['acp_userconnections_manualmatch_error_muserconnected'] = 'The Moodle user is already connected to a Microsoft 365 user';
$string['acp_userconnections_manualmatch_error_muserconnected2'] = 'The Moodle user is already connected to a Microsoft 365 user (2)';
$string['acp_userconnections_manualmatch_error_musermatched'] = 'The Moodle user is already matched to a Microsoft 365 user';
$string['acp_userconnections_manualmatch_error_o365usermatched'] = 'The Microsoft 365 user is already matched to another Moodle user';
$string['acp_userconnections_manualmatch_error_o365userconnected'] = 'The Microsoft 365 user is already connected to another Moodle user';
$string['acp_userconnections_resync_nodata'] = 'Could not find stored Microsoft 365 information for this user.';
$string['acp_userconnections_resync_notfound'] = 'No data was synced. The account "{$a->username}" is linked to Microsoft Entra ID object {$a->objectid}, but that object could not be found. The user has most likely been deleted or disabled in Microsoft 365, or the stored object ID is stale.';
$string['acp_userconnections_resync_nooutput'] = 'The resync finished without reporting any changes.';
$string['acp_userconnections_table_disconnect'] = 'Disconnect';
$string['acp_userconnections_table_disconnect_confirmmsg'] = 'This will disconnect the Moodle user "{$a}" from Microsoft 365. Click the link below to proceed.';
$string['acp_userconnections_table_match'] = 'Match';
$string['acp_userconnections_table_resync'] = 'Resync';
$string['acp_userconnections_table_unmatch'] = 'Unmatch';
$string['acp_userconnections_table_unmatch_confirmmsg'] = 'This will unmatch the Moodle user "{$a}" from Microsoft 365. Click the link below to proceed.';

// Settings in the "Manage Team Connections" feature of the "Advanced" tab.
$string['acp_teamconnections'] = 'Manage Team connections';
$string['acp_teamconnection'] = 'Manage Team connection';
$string['acp_teamconnections_actions'] = 'Actions';
$string['acp_teamconnections_cache_last_updated'] = 'Teams cache was last updated at {$a->lastupdated}. Click <a href="{$a->updateurl}">here</a> to update cache.';
$string['acp_teamconnections_cache_never_updated'] = 'Teams cache was never updated. Click <a href="{$a->updateurl}">here</a> to update.';
$string['acp_teamconnections_connected_team'] = 'Connected Team';
$string['acp_teamconnections_course_connected'] = 'The course has been successfully connected with the Team.';
$string['acp_teamconnections_course_disconnected'] = 'The course has been disconnected from the Team.';
$string['acp_teamconnections_team_linked'] = 'The course has been linked to the Team.';
$string['acp_teamconnections_current_connection'] = 'CURRENT CONNECTION';
$string['acp_teamconnections_exception_course_not_exist'] = 'The course to be connected does not exist.';
$string['acp_teamconnections_exception_invalid_team_id'] = 'Invalid Team ID';
$string['acp_teamconnections_exception_not_configured'] = 'Microsoft 365 is not fully configured.';
$string['acp_teamconnections_exception_team_already_connected'] = 'The Team is already connected to another course';
$string['acp_teamconnections_form_connect_course'] = 'Manage Team connection for course {$a}';
$string['acp_teamconnections_form_sds_warning'] = 'NOTE: Teams created by Student Data Sync (SDS) cannot be manually connected here, as this would conflict with SDS sync. They are excluded from the search results below.';
$string['acp_teamconnections_form_team'] = 'Select Team';
$string['acp_teamconnections_form_team_noselection'] = 'Search for a Team...';
$string['acp_teamconnections_no_teams_found'] = 'No Teams found for "{$a}"';
$string['acp_teamconnections_group_only'] = ' (Group only)';
$string['acp_teamconnections_team_missing'] = '(Team missing)';
$string['acp_teamconnections_not_connected'] = 'Not connected';
$string['acp_teamconnections_sync_disabled'] = 'Course sync needs to be enabled first before managing Teams connections.';
$string['acp_teamconnections_table_connect'] = 'Connect';
$string['acp_teamconnections_table_connect_to_different_team'] = 'Connect to a different Team';
$string['acp_teamconnections_table_cannot_create_team_from_group'] = 'Cannot create Team from group - no owner';
$string['acp_teamconnections_table_link_team'] = 'Link to Team "{$a}"';
$string['acp_teamconnections_table_missing_team'] = 'The course is connected to a non-existing team. This will be cleaned up on the next course sync scheduled task run.';
$string['acp_teamconnections_table_resync'] = 'Resync';
$string['acp_teamconnections_table_update'] = 'Update';
$string['acp_teamconnections_teams_cache_updated'] = 'Teams cache updated successfully.';
$string['acp_teamconnections_no_owner'] = 'Add owner to connect to Teams.';
$string['acp_teamconnections_resync'] = 'Resync Team owners / members';
$string['acp_teamconnections_resync_title'] = 'Resync Team owners / members for course {$a}';
$string['acp_teamconnections_resync_desc'] = 'This compares the course\'s enrolled users against the connected Microsoft 365 group/Team\'s owners and members, and adds anyone who is missing. Choose whether users who are in the Team but not enrolled in the Moodle course should also be removed.';
$string['acp_teamconnections_resync_keep'] = 'Resync (keep additional Team members)';
$string['acp_teamconnections_resync_keep_desc'] = 'Users enrolled in the Moodle course who are missing from the Team will be added. Existing Team owners / members who are not enrolled in the Moodle course will not be changed.';
$string['acp_teamconnections_resync_remove'] = 'Resync and remove additional Team members';
$string['acp_teamconnections_resync_remove_desc'] = 'Warning: any Team owner or member who is not enrolled in the Moodle course will be removed from the Team, even if they were added directly in Microsoft Teams.';
$string['acp_teamconnections_resync_completed'] = 'Team owners / members have been resynced.';
$string['acp_teamconnections_resync_failed'] = 'Could not resync Team owners / members. See the output above for details.';
$string['acp_teamconnections_last_resync'] = 'Last resynced: {$a}';
$string['acp_teamconnections_never_resynced'] = 'Never resynced';

// Settings in the "User matching" feature of the "Advanced" tab.
$string['acp_usermatch'] = 'User Matching';
$string['acp_usermatch_desc'] = 'This tool allows you to match Moodle users to Microsoft 365 users. You will upload a file containing Moodle users and associated Microsoft 365 users, and a cron task will verify the data and set up the match.';
$string['acp_usermatch_upload'] = 'Step 1: Upload New Matches';
$string['acp_usermatch_upload_desc'] = 'Upload a data file containing Moodle and Microsoft 365 usernames to match Moodle users to Microsoft 365 users.<br />
<br />
This file should be a simple plain-text CSV file containing three items per line:
<ul>
<li>the Moodle username,</li>
<li>the Microsoft 365 username,</li>
<li>1 or 0, where 1 means changing the user\'s authentication method to OpenID Connect, and 0 means keeping the existing authentication method and using it as a linked account.</li>
</ul>
Do not include any headers or additional data.<br />
For example: <pre>moodleuser1,bob.smith@example.onmicrosoft.com,1<br />moodleuser2,john.doe@example.onmicrosoft.com,0</pre>';
$string['acp_usermatch_upload_err_badmime'] = 'Type {$a} is not supported. Please upload a plain-text CSV.';
$string['acp_usermatch_upload_err_data'] = 'Line #{$a} contained invalid data. Each line in the CSV file should have at least two items: the Moodle username and the Microsoft 365 username.';
$string['acp_usermatch_upload_err_fileopen'] = 'Could not open file for processing. Are the permissions correct in your Moodledata directory?';
$string['acp_usermatch_upload_err_nofile'] = 'No file was received to add to the queue.';
$string['acp_usermatch_upload_submit'] = 'Add Data File To Match Queue';
$string['acp_usermatch_matchqueue'] = 'Step 2: Match Queue';
$string['acp_usermatch_matchqueue_clearall'] = 'Clear All';
$string['acp_usermatch_matchqueue_clearerrors'] = 'Clear Errors';
$string['acp_usermatch_matchqueue_clearqueued'] = 'Clear Queued';
$string['acp_usermatch_matchqueue_clearsuccess'] = 'Clear Successful';
$string['acp_usermatch_matchqueue_column_muser'] = 'Moodle Username';
$string['acp_usermatch_matchqueue_column_o365user'] = 'Microsoft 365 Username';
$string['acp_usermatch_matchqueue_column_openidconnect'] = 'OpenID Connect';
$string['acp_usermatch_matchqueue_column_status'] = 'Status';
$string['acp_usermatch_matchqueue_desc'] = 'This table shows the current status of the match operation. Every time the <b>Process Match Queue</b> scheduled task runs, a batch of the following users will be processed.<br /><b>Note:</b> This page will not update dynamically, refresh this page to view the current status.';
$string['acp_usermatch_matchqueue_empty'] = 'The match queue is currently empty. Upload a data file using the file picker above to add users to the queue.';
$string['acp_usermatch_matchqueue_status_error'] = 'Error: {$a}';
$string['acp_usermatch_matchqueue_status_queued'] = 'Queued';
$string['acp_usermatch_matchqueue_status_success'] = 'Successful';

// Settings in the "Maintenance Tools" feature of the "Advanced" tab.
$string['acp_maintenance'] = 'Maintenance Tools';
$string['acp_maintenance_desc'] = 'These tools can help you resolve some common issues.';
$string['acp_maintenance_warning'] = 'Warning: These are advanced tools. Please use them only if you understand what you are doing.';
$string['acp_maintenance_resyncgroupusers'] = 'Resync users in Microsoft 365 groups for courses';
$string['acp_maintenance_resyncgroupusers_desc'] = 'This will resync the user membership for all Microsoft 365 groups created for all Moodle courses. This will ensure all, and only, users enrolled in the Moodle course are in the Microsoft 365 group. <br /><b>Note:</b> If you have added any additional users to a Microsoft 365 Group that are not enrolled in the associated Moodle course, they will be removed.';
$string['acp_maintenance_recreatedeletedgroups'] = 'Recreate deleted Microsoft 365 groups';
$string['acp_maintenance_recreatedeletedgroups_desc'] = 'This will check for any Microsoft 365 groups connected to Moodle courses that may have been manually deleted and recreate them.';
$string['acp_maintenance_debugdata'] = 'Generate debug data package';
$string['acp_maintenance_debugdata_desc'] = 'This will generate a package containing various pieces of information about your Moodle and Microsoft 365 environment to assist developers in solving any issues you may have. If requested by a developer, run this tool and send the resulting file download. Note: Although this package does not contain sensitive token data, we ask that you do not post this file publicly or send it to an untrusted party.';
$string['acp_maintenance_cleandeltatoken'] = 'Cleanup User Sync Delta Tokens';
$string['acp_maintenance_cleandeltatoken_desc'] = 'If user synchronisation is not fully working after updating its user sync settings, it may be caused by an old delta sync token. Cleaning up the token will force a complete re-sync the next time when the user sync is run.';
$string['acp_maintenance_cleanapptokens'] = 'Cleanup Application Tokens';
$string['acp_maintenance_cleanapptokens_desc'] = 'Removes the stored application tokens, which the plugin uses for calls to Microsoft APIs that do not run as a user. New application tokens are requested automatically when they are next needed, and the results of the last "Verify setup" check on the Setup tab are cleared. If calls made with application permissions fail with authentication errors, for example after the permissions of the Microsoft Entra ID application or its credentials have changed, cleaning up the tokens can help. Tokens of users are not affected.';

// Settings in the "Resync users in Microsoft 365 groups for courses" feature in the "Maintenance Tools" feature of the
// "Advanced" tab.
$string['acp_maintenance_resyncgroupusers_course_output'] = 'Resync output';
$string['acp_maintenance_resyncgroupusers_no_course'] = 'No course connected to Microsoft 365';
$string['acp_maintenance_coursesync_disabled'] = 'This tool is only available when course sync is enabled. <a href="{$a}">Manage course sync</a>.';

// Settings in the "Recreate deleted Microsoft 365 groups" feature in the "Maintenance Tools" feature of the "Advanced" tab.
$string['acp_maintenance_recreatedeletedgroups_group_type'] = 'Moodle object type';
$string['acp_maintenance_recreatedeletedgroups_group_type_course'] = 'Course';
$string['acp_maintenance_recreatedeletedgroups_group_type_course_group'] = 'Course group';
$string['acp_maintenance_recreatedeletedgroups_course'] = 'Course';
$string['acp_maintenance_recreatedeletedgroups_course_group'] = 'Course group';
$string['acp_maintenance_recreatedeletedgroups_status'] = 'Status';
$string['acp_maintenance_recreatedeletedgroups_status_sync_disabled'] = 'Course sync is disabled';
$string['acp_maintenance_recreatedeletedgroups_status_created_success'] = 'Group was recreated';
$string['acp_maintenance_recreatedeletedgroups_status_created_fail'] = 'Group recreation failed';
$string['acp_maintenance_recreatedeletedgroups_all_groups_exist'] = 'All groups connected to Moodle course and course groups exist.';

// Settings in the "Cleanup User Sync Delta Tokens" feature in the "Maintenance Tools" feature of the "Advanced" tab.
$string['acp_maintenance_cleandeltatoken_completed'] = 'User sync delta token and skip delta token were cleaned up.';
$string['acp_maintenance_cleanapptokens_confirm'] = 'Are you sure you want to clean up the application tokens? {$a} application token(s) are currently stored.';
$string['acp_maintenance_cleanapptokens_completed'] = 'Application tokens and the last "Verify setup" results were cleaned up.';

// Settings "Advanced settings" section of the "Advanced" tab.
$string['settings_course_reset_teams'] = 'Course reset Team/group actions';
$string['settings_course_reset_teams_details'] = 'Actions to be performed on a Team or group connected to a course when the course is reset.';
$string['settings_course_reset_teams_option_do_nothing'] = 'Do nothing<br/>The Team or group is still connected to the course. User unenrolments will result in user Team or group membership removal.';
$string['settings_course_reset_teams_option_per_course'] = 'Allow settings per course<br/>This requires the Microsoft block to be added to the course. Users with capability to reset the course can choose what to do during course reset in the block.';
$string['settings_course_reset_teams_option_force_archive'] = 'Disconnect the course from the Team or group and create a new one<br/>The existing Team or group connected to the course will be renamed as configured. If a Team is connected, it will be archived. A new Team or group will be created and connected to the course.';
$string['settings_course_reset_teams_option_archive_only'] = 'Disconnect the course from the Team or group only<br />The existing Team or group connected to the course will be renamed as configured. If a Team is connected, it will be archived. No new Team or group will be created.';
$string['settings_reset_team_name_prefix'] = 'Reset Team name prefix';
$string['settings_reset_team_name_prefix_details'] = 'When resetting a course that is connected to a Team, the name of the existing connected Team will be prefixed with this.';
$string['settings_reset_group_name_prefix'] = 'Reset group name prefix';
$string['settings_reset_group_name_prefix_details'] = 'When resetting a course that is connected to a group, the name of the existing group will be prefixed with this.';
$string['settings_calsync_courseeventmode'] = 'Outlook events for course calendar events';
$string['settings_calsync_courseeventmode_details'] = 'Controls how a Moodle course calendar event is created in Outlook for users who have subscribed to the course calendar.
<ul>
<li><strong>One shared event with course users as attendees:</strong> a single event is created in the Outlook calendar of the user who created the Moodle event (or in the course\'s Microsoft 365 group calendar, if the course is linked to a group), and the course users are added to it as attendees.</li>
<li><strong>One individual event per user:</strong> a separate event is created directly in each subscribed user\'s own Outlook calendar. There is no shared event, no attendee list, and nothing is added to the Microsoft 365 group calendar.</li>
</ul>
Changing this setting only affects events synced afterwards; events already in Outlook are not converted.';
$string['settings_calsync_courseeventmode_shared'] = 'One shared event with course users as attendees';
$string['settings_calsync_courseeventmode_individual'] = 'One individual event per user';
$string['settings_debugmode'] = 'Record debug messages';
$string['settings_debugmode_details'] = 'If enabled, information will be logged to the Moodle log that can help in identifying problems. <a href="{$a}">View recorded log messages.</a>';
$string['settings_switchauthminupnsplit0'] = 'Minimum inexact username length to switch to Microsoft 365';
$string['settings_switchauthminupnsplit0_details'] = 'If you enable the "Switch matched users to Microsoft 365 (OpenID Connect) authentication" setting, this sets the minimum length for usernames without a tenant (the @example.onmicrosoft.com part) which will be switched. This helps to avoid switching accounts with generic names, like "admin", which aren\'t necessarily the same in Moodle and Microsoft Entra ID. Set to 0 to switch matched users regardless of username length. Users whose auth method was not switched because of this setting are logged as "Matched user, but the username is not an exact match to the Microsoft Entra ID UPN and does not meet the exact-match requirements for switching to OIDC..." in the sync task output, and show as "Matched with existing user - Awaiting completion" on the Manage User Connections page.';
$string['settings_customtheme'] = 'Custom theme (Advanced)';
$string['settings_customtheme_desc'] = 'Recommended theme is "boost_o365teams". However, you can select a different theme if you have a custom theme which is adapted to be used in the Teams tab.<br/>
Please note that a custom theme set at either course or category level would take precedence over settings here, i.e. a course would use course or category theme in Moodle app in Teams by default. This can be fixed by updating $CFG->themeorder in config.php to be "array(\'session\', \'course\', \'category\', \'user\', \'cohort\', \'site\');".';

// Settings in the "SDS sync" tab.
$string['settings_sds_intro_previewwarning'] = '<div class="alert"><b>This is a preview feature</b><br />Preview features may not work as intended or may break without warning. Please proceed with caution.</div>';
$string['settings_sds_intro_desc'] = 'The Microsoft School Data Sync ("SDS") simplifies class management in Microsoft 365, by reading rosters from an external SIS and creating classes and groups in Microsoft 365. <a href="https://sds.microsoft.com/" target="_blank">Learn More</a><br/>
<br/>
The SDS sync feature is capable of synchronising roster data from SDS to Moodle, including classes, teachers and students.<br/>
<br/>
In order to use the SDS sync feature, please ensure the Microsoft Entra ID app used for the integration has <b>EduRoster.Read.All</b> and <b>Member.Read.Hidden</b> Microsoft Graph application permissions, which are not automatically added by the default set up. Admin consent needs to be granted for them too.<br/>
<br/>
By default, the SDS sync process happens daily in the Moodle cron, at 3am server time. To change this schedule, please visit the <a href="{$a}">scheduled tasks management page.</a><br/><br/>';
$string['settings_sds_coursecreation'] = 'Class to Course Sync';
$string['settings_sds_coursecreation_desc'] = 'These options control creating Moodle courses based on SDS school classes.';
$string['settings_sds_coursecreation_enabled'] = 'Synced schools';
$string['settings_sds_coursecreation_enabled_desc'] = 'Create courses for classes in these schools.';
$string['settings_sds_teams_enabled'] = 'SDS classes already have Teams?';
$string['settings_sds_teams_enabled_desc'] = 'Check this if the SDS classes already have Teams created by the SDS configuration. If checked, Moodle will not try to create Teams from the Moodle courses created from SDS classes to avoid conflicts.';
$string['settings_sds_courseenrolsync'] = 'Course Enrolment Sync';
$string['settings_sds_courseenrolsync_desc'] = 'These options control synchronising course enrolments from SDS school classes.';
$string['settings_sds_enrolment_enabled'] = 'Sync enrolments from SDS to Moodle';
$string['settings_sds_enrolment_enabled_desc'] = 'When enabled, the SDS sync scheduled task will enrol teachers and students from SDS classes into their corresponding Moodle courses, and remove users who are no longer in the SDS class. Requires <b>SDS class teacher role in Moodle</b> and <b>SDS class student role in Moodle</b> to be configured.';
$string['settings_sds_sync_enrolment_to_sds'] = 'Sync enrolments from Moodle to SDS';
$string['settings_sds_sync_enrolment_to_sds_desc'] = 'When enabled, enrolment changes made in Moodle courses connected to SDS classes will be synchronised back to SDS classes. The ownership / membership status of the user in SDS will depend on the "local/o365:teamowner" and "local/o365:teammember" capabilities in the course context.';
$string['settings_sds_suspend_enrolment'] = 'Suspend user enrolments instead of unenrolling';
$string['settings_sds_suspend_enrolment_desc'] = 'When this option is enabled, users who are removed from an SDS class will have their enrolment suspended in the connected Moodle course instead of being completely unenrolled. This preserves user data such as grades, submissions, and activity completion. When users are added back to the SDS class, their enrolment will be automatically reactivated.<br />
<b>Note:</b> Teachers are never suspended or unenrolled by SDS sync. This setting only affects students.';
$string['settings_sds_enable_course_sync'] = 'Enable two-way course sync';
$string['settings_sds_enable_course_sync_desc'] = 'When enabled, each Moodle course created from an SDS class will be linked to its Microsoft 365 group in the database, activating the full Microsoft 365 course sync integration (Teams, files, calendar, etc.) for that course. If the SDS class already has a Team, a Teams association record is also created.';
$string['settings_sds_course_field_mailnickname'] = 'Mail nickname (mailNickname)';
$string['settings_sds_course_field_displayname'] = 'Display name (displayName)';
$string['settings_sds_course_field_classcode'] = 'Class code (classCode)';
$string['settings_sds_course_field_externalname'] = 'External name (externalName)';
$string['settings_sds_course_shortname_field'] = 'Course short name source';
$string['settings_sds_course_shortname_field_desc'] = 'The SDS class property used as the short name of newly created Moodle courses. Moodle requires course short names to be unique. If the chosen property is empty, or its value is already used by a course linked to another SDS class, the mail nickname is used instead. Changing this setting does not rename courses that have already been created.';
$string['settings_sds_course_fullname_field'] = 'Course full name source';
$string['settings_sds_course_fullname_field_desc'] = 'The SDS class property used as the full name of newly created Moodle courses. If the chosen property is empty, the display name is used instead. Changing this setting does not rename courses that have already been created.';
$string['settings_sds_categorize_by_subject'] = 'Categorize courses by subject';
$string['settings_sds_categorize_by_subject_desc'] = 'When enabled, courses will be organized into subject-based categories within each school category. The subject name is extracted from the class information in SDS. When disabled, all courses are placed directly in the school category.';
$string['settings_sds_ignore_past_courses'] = 'Ignore expired/past classes';
$string['settings_sds_ignore_past_courses_desc'] = 'When enabled, classes that have expired or ended will be skipped during sync. This includes:<br />
<ul>
<li>Classes with the configured expired prefix in their name (default: "Exp")</li>
<li>Classes with an end date in the past</li>
</ul>
This helps keep your course catalog clean by not creating courses for old or archived classes.';
$string['settings_sds_expired_course_prefix'] = 'Expired class name prefix';
$string['settings_sds_expired_course_prefix_desc'] = 'Class names starting with this prefix will be considered expired and skipped during sync (if "Ignore expired/past classes" is enabled). Default: "Exp"';
$string['settings_sds_cohortsync'] = 'Cohort Sync';
$string['settings_sds_cohortsync_desc'] = 'These options control creating and synchronizing cohorts from SDS classes. Cohorts provide an alternative way to group users that can be used for site-wide enrolment or other Moodle features.';
$string['settings_sds_create_cohorts'] = 'Create cohorts from SDS classes';
$string['settings_sds_create_cohorts_desc'] = 'When enabled, a cohort will be created for each SDS class and membership will be kept synchronized with the SDS class. Cohorts are created in the context of the course category (school or subject category depending on your categorization settings).<br />
<b>Note:</b> Cohorts are created in addition to courses, not instead of them. This allows you to use cohorts for site-wide enrolment or grouping while still maintaining SDS-synced courses.';
$string['settings_sds_cohort_include_teachers'] = 'Include teachers in cohorts';
$string['settings_sds_cohort_include_teachers_desc'] = 'When enabled, teachers from the SDS class will be added to the cohort along with students. When disabled, only students will be added to cohorts.';
$string['settings_sds_enrolment_teacher_role'] = 'SDS class teacher role in Moodle';
$string['settings_sds_enrolment_teacher_role_desc'] = 'If "Sync enrolments from SDS to Moodle" is enabled, teachers in the SDS class will be enrolled in the connected Moodle course with this role.';
$string['settings_sds_enrolment_student_role'] = 'SDS class student role in Moodle';
$string['settings_sds_enrolment_student_role_desc'] = 'If "Sync enrolments from SDS to Moodle" is enabled, students in the SDS class will be enrolled in the connected Moodle course with this role.';
$string['settings_sds_profilesync_header'] = 'User Profile Sync';
$string['settings_sds_profilesync_header_desc'] = 'Each SDS school may store user profile for teachers and members of the school. The field is school-specific, i.e. different schools may have different values in the same field for the same user.<br/>
If a school is selected in this section, the SDS user profile fields can be configured in user field mapping.
<ul>
<li>Note synchronisation of SDS fields will only happen when running the "Sync with SDS" scheduled task, and will not happen when running the "Sync users from Microsoft Entra ID" scheduled task, nor when a user logs in.</li>
<li>Note there is a known issue in Microsoft Graph API used by this feature that certain student and teacher school profile fields are not returned, and are therefore unavailable to sync even when configured.</li>
</ul>
';
$string['settings_sds_profilesync_disabled'] = 'Disabled';
$string['settings_sds_profilesync'] = 'Sync profile data from school';
$string['settings_sds_profilesync_desc'] = 'Select the SDS school from which Moodle synchronises SDS specific profile data.';
$string['settings_sds_noschools'] = '<div class="alert alert-info">You do not have any schools available in SDS.</div>';
$string['settings_sds_get_schools_error'] = '<div class="alert alert-info error">Failed to get SDS schools. Check the Microsoft Entra ID app has required permission.</div>';
$string['settings_sds_school_disabled_action'] = 'School sync disabled action';
$string['settings_sds_school_disabled_action_desc'] = 'Action to take on already connected Moodle courses when sync is disabled on an SDS school.';
$string['settings_sds_school_disabled_action_keep_connected'] = 'Keep the Moodle course connected to the Team';
$string['settings_sds_school_disabled_action_disconnect'] = 'Disconnect the Moodle course from the Team';
$string['settings_sds_school_unavailable'] = '{$a} (SDS school list currently unavailable)';

// Settings in the "Teams Settings" tab.
$string['settings_teams_banner'] = 'The Moodle app for <a href="https://aka.ms/MoodleLearnTeams" target="_blank">Microsoft Teams</a> allows you to easily access and collaborate around your Moodle courses in Teams.';
$string['settings_teams_moodle_setup_heading'] = '<h4 class="local_o365_settings_teams_h4_spacer">Set up your Moodle app for Microsoft Teams</h4>';
$string['settings_moodlesettingssetup'] = 'Configure Moodle';
$string['settings_check_moodle_settings'] = 'Check Moodle settings';
$string['settings_moodlesetup_checking'] = 'Checking...';
$string['settings_notice_cookiesecureenabled'] = 'Secure cookies only enabled successfully';
$string['settings_notice_cookiesecurealreadyenabled'] = 'Secure cookies only was already enabled';
$string['settings_notice_oidcenabled'] = 'OpenID Connect enabled successfully';
$string['settings_notice_oidcnotenabled'] = 'OpenID Connect could not be enabled';
$string['settings_notice_oidcalreadyenabled'] = 'OpenID Connect was already enabled';
$string['settings_notice_webservicesframealreadyenabled'] = 'Web services were already enabled and frame embedding is also allowed';
$string['settings_notice_webservicesframeenabled'] = 'Web services enabled successfully and frame embedding is also allowed now';
$string['settings_notice_restenabled'] = 'REST Protocol enabled successfully';
$string['settings_notice_restnotenabled'] = 'REST Protocol could not be enabled';
$string['settings_notice_restalreadyenabled'] = 'REST Protocol was already enabled';
$string['settings_notice_o365serviceenabled'] = 'Microsoft 365 web services enabled successfully';
$string['settings_notice_o365servicealreadyenabled'] = 'Microsoft 365 web services were already enabled';
$string['settings_notice_createtokenallowed'] = 'Permission to create a web service token granted';
$string['settings_notice_createtokenalreadyallowed'] = 'Permission to create a web service token was already granted';
$string['settings_notice_createtokennotallowed'] = 'There was an issue giving permission to create a web service token';
$string['settings_notice_restusageallowed'] = 'Permission to use REST Protocol granted';
$string['settings_notice_restusagealreadyallowed'] = 'Permission to use REST Protocol was already granted';
$string['settings_notice_restusagenotallowed'] = 'There was an issue giving permission to use REST Protocol';
$string['settings_moodlesettingssetup_details'] = 'This will make sure that:
<ul class="local_o365_settings_teams_horizontal_spacer">
<li>Secure cookies only is enabled.</li>
<li>OpenID Connect is enabled.</li>
<li>Frame Embedding is enabled.</li>
<li>Web services are enabled.</li>
<li>REST protocol is enabled.</li>
<li>Microsoft 365 web services are enabled.</li>
<li>Authenticated user has permission to create a web service token.</li>
<li>Authenticated user has permission to use REST protocol.</li>
</ul>';
$string['settings_teams_moodle_app_external_id'] = 'Microsoft app ID for the Moodle Teams app';
$string['settings_teams_moodle_app_external_id_desc'] = 'This should be set to the default value, unless multiple Moodle Teams apps are required in your tenant to connect to different Moodle sites.';
$string['settings_teams_moodle_app_short_name'] = 'Teams app name';
$string['settings_teams_moodle_app_short_name_desc'] = 'This can be set as default, unless multiple Moodle Teams apps are required in your tenant to connect to different Moodle sites.';
$string['settings_download_teams_tab_app_manifest'] = 'Download manifest file';
$string['settings_download_teams_tab_app_manifest_reminder'] = 'Please save all your changes before downloading the manifest.';
$string['settings_publish_manifest_instruction'] = '<a href="https://learn.microsoft.com/en-us/microsoftteams/platform/concepts/apps/apps-upload" target="_blank">Click here</a> to learn how to publish your downloaded Moodle app manifest file to all users in Teams.';
$string['settings_teams_moodle_tab_name'] = 'Moodle tab name in Teams';
$string['settings_teams_moodle_tab_name_desc'] = 'This is the name of the Moodle tab in Teams.';

// Settings in the "Teams Moodle app" tab.
$string['settings_moodle_app_id'] = 'Moodle app ID';
$string['settings_moodle_app_id_desc'] = 'ID of the uploaded Moodle app in Teams app catalogs.<br/>
If configured, Moodle will try to create a Moodle tab linking to the Moodle course in the "General" channel of the created/connected Team.';
$string['settings_moodle_app_id_desc_auto_id'] = '<br/>
Automatically detected value is "<span class="local_o365_settings_moodle_app_id">{$a}</span>".';
$string['settings_set_moodle_app_id_instruction'] = 'To find the Moodle app ID manually, follow these steps:
<ol>
<li>Upload the downloaded manifest file to Teams app catalog of your tenant.</li>
<li>In Teams app catalog, find the app.</li>
<li>Click the option icon of the app, which is located at the top right corner of the app image.</li>
<li>Click "Copy link".</li>
<li>In a text editor, paste the copied content. It should contain a URL such as https://teams.microsoft.com/l/app/00112233-4455-6677-8899-aabbccddeeff.</li>
</ol>
The last part of the URL, i.e. <span class="local_o365_settings_moodle_app_id">00112233-4455-6677-8899-aabbccddeeff</span>, is the app ID.';

// Settings for calendar subscriptions.
$string['calendar_setting'] = 'Enable Outlook Calendar Sync';
$string['calendar_user'] = 'Personal (User) Calendar';
$string['calendar_site'] = 'Sitewide Calendar';
$string['personal_calendar'] = 'Personal';
$string['calendar_event'] = 'View details';
$string['eventcalendarsubscribed'] = 'User subscribed to a calendar';
$string['eventcalendarunsubscribed'] = 'User unsubscribed from a calendar';

// Errors.
$string['erroracpauthoidcnotconfig'] = 'Please set application credentials in auth_oidc first.';
$string['errorhttpclientbadtempfileloc'] = 'Could not open temporary location to store file.';
$string['errorhttpclientnofileinput'] = 'No file parameter in httpclient::put';
$string['errorcouldnotrefreshtoken'] = 'Could not refresh token';
$string['errormfarequired'] = 'Microsoft requires multi-factor authentication before Moodle can access your Microsoft 365 account. Please select Continue to sign in to Microsoft 365 again and complete the multi-factor authentication prompt.';
$string['errorgetapplicationtoken'] = 'Could not get application token. Please verify your integration configuration.';
$string['erroracpapcantgettenant'] = 'Could not get Microsoft Entra tenant, please enter manually.';
$string['erroracpcantgettenant'] = 'Could not get OneDrive URL, please enter manually.';
$string['errorprovisioningapp'] = 'Could not provision the Moodle app in the Team.';
$string['erroro365apibadcall'] = 'Error in API call.';
$string['erroro365apibadcall_message'] = 'Error in API call: {$a}';
$string['erroro365apiinvalidtoken'] = 'Invalid or expired token.';
$string['erroro365apiinvalidmethod'] = 'Invalid httpmethod passed to apicall';
$string['erroro365apinotimplemented'] = 'This should be overridden.';
$string['erroro365apinotoken'] = 'Did not have a token for the given resource and user, and could not get one. Is the user\'s refresh token expired?';
$string['errorusermatched'] = 'The Microsoft 365 account "{$a->entraidupn}" is already matched with Moodle user "{$a->username}". To complete the connection, please log in as that Moodle user first and follow the instructions in the Microsoft block.';
$string['errornodirectaccess'] = 'Direct access to the page is prohibited';
$string['eventapifail'] = 'API failure';
$string['errorunabletofindgraphapi'] = 'Unable to find Microsoft Graph API in application.';
$string['erroremptyjwt'] = 'Empty JWT token provided';
$string['errornocachedjwks'] = 'No cached JWKS found';
$string['errorfetchjwks'] = 'Failed to fetch JWKS from Microsoft';
$string['errorinvalidjwks'] = 'Invalid JWKS format received from Microsoft';
$string['errorjwtvalidation'] = 'JWT validation failed';
$string['errorjwtinvalidaudience'] = 'JWT audience validation failed';
$string['errorjwtinvalidissuer'] = 'JWT issuer validation failed';
$string['errorcannotgettoken'] = 'Could not get app or system token.';
$string['errornotokenforsysmemuser'] = 'No token available for system user. Please run local_o365 health check.';
$string['errornotoken'] = 'No token available for user #{$a}';
$string['errornotokenforusersync'] = 'No token available for usersync.';
$string['errornoapifound'] = 'No API with identifier {$a} found.';
$string['errornoresponsesavailable'] = 'No responses available.';
$string['erroro365badphoto'] = 'Invalid profile photo received from Microsoft 365.';
$string['erroro365nophoto'] = 'This user does not have a photo in Microsoft 365.';
$string['errorcannotgetapiclient'] = 'Cannot get Graph API client.';
$string['errorfailedtogetsecrets'] = 'Failed to get secrets.';
$string['errorfailedtosendnotification'] = 'Failed to send notification email to one or more recipients.';
$string['errorsecretexpiryrecipientundeliverable'] = 'One or more configured secret expiry notification recipients cannot receive email (invalid address, or a domain with no MX/A record): {$a}. Update the notification recipients in the OpenID Connect settings.';

// Privacy API.
$string['privacy:metadata:local_o365'] = 'Microsoft 365 Local Plugin';
$string['privacy:metadata:local_o365_calidmap'] = 'Information about links between Microsoft 365 calendar events and Moodle calendar events.';
$string['privacy:metadata:local_o365_calidmap:userid'] = 'The ID of the user who owns the event.';
$string['privacy:metadata:local_o365_calidmap:origin'] = 'Where the event originated. Either Moodle or Microsoft 365.';
$string['privacy:metadata:local_o365_calidmap:outlookeventid'] = 'The ID of the event in Outlook.';
$string['privacy:metadata:local_o365_calidmap:eventid'] = 'The ID of the event in Moodle.';
$string['privacy:metadata:local_o365_calsub'] = 'Information about sync subscriptions between Moodle and Outlook calendars';
$string['privacy:metadata:local_o365_calsub:user_id'] = 'The ID of the Moodle user the subscription is for';
$string['privacy:metadata:local_o365_calsub:caltype'] = 'The type of Moodle calendar (site,course,user)';
$string['privacy:metadata:local_o365_calsub:caltypeid'] = 'The associated ID of the Moodle calendar';
$string['privacy:metadata:local_o365_calsub:o365calid'] = 'The ID of the Microsoft 365 calendar';
$string['privacy:metadata:local_o365_calsub:isprimary'] = 'Whether this is the primary calendar';
$string['privacy:metadata:local_o365_calsub:syncbehav'] = 'The sync behaviour (i.e. Moodle to Outlook or Outlook to Moodle)';
$string['privacy:metadata:local_o365_calsub:timecreated'] = 'The time the subscription was created.';
$string['privacy:metadata:local_o365_connections'] = 'Information about connections between Moodle and Microsoft 365 users that have not yet been confirmed';
$string['privacy:metadata:local_o365_connections:muserid'] = 'The ID of the Moodle user';
$string['privacy:metadata:local_o365_connections:entraidupn'] = 'The UPN of the Microsoft Entra ID user.';
$string['privacy:metadata:local_o365_connections:uselogin'] = 'Whether to switch the user\'s authentication method when completed.';
$string['privacy:metadata:local_o365_token'] = 'Information about Microsoft 365 API tokens for users';
$string['privacy:metadata:local_o365_token:user_id'] = 'The ID of the Moodle user';
$string['privacy:metadata:local_o365_token:scope'] = 'The token scope.';
$string['privacy:metadata:local_o365_token:tokenresource'] = 'The token resource.';
$string['privacy:metadata:local_o365_token:token'] = 'The token.';
$string['privacy:metadata:local_o365_token:expiry'] = 'The token\'s expiry time.';
$string['privacy:metadata:local_o365_token:refreshtoken'] = 'The refresh token.';
$string['privacy:metadata:local_o365_objects'] = 'Information about the relationship between Moodle and Microsoft 365 objects';
$string['privacy:metadata:local_o365_objects:type'] = 'The type of object (group, user, course, etc)';
$string['privacy:metadata:local_o365_objects:subtype'] = 'The subtype of object.';
$string['privacy:metadata:local_o365_objects:objectid'] = 'The Microsoft 365 object id';
$string['privacy:metadata:local_o365_objects:moodleid'] = 'The ID of the object in Moodle';
$string['privacy:metadata:local_o365_objects:o365name'] = 'The human-readable name of the object in Microsoft 365';
$string['privacy:metadata:local_o365_objects:tenant'] = 'The tenant the object belongs to (in multi-tenancy environments)';
$string['privacy:metadata:local_o365_objects:metadata'] = 'Any associated metadata';
$string['privacy:metadata:local_o365_objects:timecreated'] = 'The time the record was created.';
$string['privacy:metadata:local_o365_objects:timemodified'] = 'The time the record was modified.';
$string['privacy:metadata:local_o365_appassign'] = 'Information about Microsoft 365 app role assignments';
$string['privacy:metadata:local_o365_appassign:muserid'] = 'The ID of the Moodle user';
$string['privacy:metadata:local_o365_appassign:assigned'] = 'Whether the user has been assigned to the app';
$string['privacy:metadata:local_o365_appassign:photoid'] = 'The ID of the user\'s photo in Microsoft 365';
$string['privacy:metadata:local_o365_appassign:photohash'] = 'A SHA-256 hash of the user\'s profile photo bytes, stored to detect photo changes without re-fetching the full image';
$string['privacy:metadata:local_o365_appassign:photoupdated'] = 'When the user\'s photo was last updated from Microsoft 365';
$string['privacy:metadata:local_o365_matchqueue'] = 'Information about Moodle user to Microsoft 365 user matching';
$string['privacy:metadata:local_o365_matchqueue:musername'] = 'The username of the Moodle user.';
$string['privacy:metadata:local_o365_matchqueue:o365username'] = 'The username of the Microsoft 365 user.';
$string['privacy:metadata:local_o365_matchqueue:openidconnect'] = 'Whether to switch the user to OpenID Connect authentication when the match is made';
$string['privacy:metadata:local_o365_matchqueue:completed'] = 'Whether the record has been processed';
$string['privacy:metadata:local_o365_matchqueue:errormessage'] = 'The error message (if any)';
$string['privacy:metadata:preference:suspendedtime'] = 'The time the user was suspended by the user sync, either because the matching Microsoft Entra ID account was deleted or because it was disabled.';
$string['privacy:metadata:local_o365_calsettings'] = 'Information about calendar sync settings';
$string['privacy:metadata:local_o365_calsettings:user_id'] = 'The ID of the Moodle user';
$string['privacy:metadata:local_o365_calsettings:o365calid'] = 'The ID of the calendar in Microsoft 365';
$string['privacy:metadata:local_o365_calsettings:timecreated'] = 'The time the record was created.';
$string['privacy:metadata:preference:calsync_initialised'] = 'Whether the user\'s Outlook calendar sync choices have been initialised, so they are not enabled automatically again.';

// Page "Microsoft 365 / Moodle Control Panel" in the Microsoft block.
$string['ucp_title'] = 'Microsoft 365 / Moodle Control Panel';
$string['ucp_general_intro'] = 'Here you can manage your connection to Microsoft 365.';
$string['ucp_calsync_availcal'] = 'Available Moodle Calendars';
$string['ucp_calsync_title'] = 'Outlook Calendar sync settings';
$string['ucp_calsync_desc'] = 'Checked calendars will be synced from Moodle to your Outlook calendar.';
$string['ucp_connection_options'] = 'Connection Options:';
$string['ucp_connection_desc'] = 'Here you can configure how you connect to Microsoft 365. To use Microsoft 365 features, you must be connected to a Microsoft 365 account. This can be accomplished as outlined below.';
$string['ucp_connection_entraidlogin'] = 'Use your Microsoft 365 credentials to log in to Moodle<br />';
$string['ucp_connection_entraidlogin_desc_authcode'] = 'Instead of entering a username and password on the Moodle login page, you will see a section that says "Login using your account on {$a}" on the login page. You will click the link and be redirected to Microsoft 365 to log in. After you have logged in to Microsoft 365 successfully, you will be returned to Moodle and logged in to your account.';
$string['ucp_connection_entraidlogin_start'] = 'Start using Microsoft 365 to log in to Moodle.';
$string['ucp_connection_entraidlogin_stop'] = 'Stop using Microsoft 365 to log in to Moodle.';
$string['ucp_connection_entraidlogin_active'] = 'You are using the Microsoft 365 account "{$a}" to log in to Moodle.';
$string['ucp_connection_linked'] = 'Link your Moodle and Microsoft 365 accounts';
$string['ucp_connection_linked_desc'] = 'Linking your Moodle and Microsoft 365 accounts allows you to use Microsoft 365 Moodle features without changing how you log in to Moodle. <br />Clicking the link below will send you to Microsoft 365 to perform a one-time login, after which you will be returned here. You will be able to use all the Microsoft 365 features without making any other changes to your Moodle account - you will log in to Moodle as you always have.';
$string['ucp_connection_linked_active'] = 'You are linked to Microsoft 365 account "{$a}".';
$string['ucp_connection_linked_start'] = 'Link your Moodle account to a Microsoft 365 account.';
$string['ucp_connection_linked_migrate'] = 'Switch to linked account.';
$string['ucp_connection_linked_stop'] = 'Unlink your Moodle account from the Microsoft 365 account.';
$string['ucp_connection_disconnected'] = 'You are not connected to Microsoft 365.';
$string['ucp_features'] = 'Microsoft 365 Features';
$string['ucp_features_intro'] = 'Below is a list of the features you can use to enhance Moodle with Microsoft 365.';
$string['ucp_features_intro_notconnected'] = ' Some of these may not be available until you are connected to Microsoft 365.';
$string['ucp_general_intro_notconnected_nopermissions'] = 'To connect to Microsoft 365 you will need to contact your site administrator.';
$string['ucp_index_calendar_title'] = 'Outlook Calendar sync settings';
$string['ucp_index_calendar_desc'] = 'Here you can set up syncing between your Moodle and Outlook calendars. You can export Moodle calendar events to Outlook, and bring Outlook events into Moodle.';
$string['ucp_index_connection_title'] = 'Microsoft 365 connection settings';
$string['ucp_index_connection_desc'] = 'Configure how you connect to Microsoft 365.';
$string['ucp_index_connectionstatus_title'] = 'Connection Status';
$string['ucp_index_connectionstatus_login'] = 'Click here to log in.';
$string['ucp_index_connectionstatus_usinglogin'] = 'You are currently using Microsoft 365 to log in to Moodle.';
$string['ucp_index_connectionstatus_usinglinked'] = 'You are linked to a Microsoft 365 account.';
$string['ucp_index_connectionstatus_manage'] = 'Manage Connection';
$string['ucp_index_connectionstatus_reconnect'] = 'Refresh Connection';
$string['ucp_index_connectionstatus_connected'] = 'You are currently connected to Microsoft 365';
$string['ucp_index_connectionstatus_matched'] = 'You have been matched with Microsoft 365 user <small>"{$a}"</small>. To complete this connection, please click the link below and log in to Microsoft 365.';
$string['ucp_index_connectionstatus_notconnected'] = 'You are not currently connected to Microsoft 365';
$string['ucp_notconnected'] = 'Please connect to Microsoft 365 before visiting here.';
$string['ucp_status_enabled'] = 'Active';
$string['ucp_status_disabled'] = 'Not Connected';
$string['ucp_syncwith_title'] = 'Name of Outlook calendar to sync with:';
$string['ucp_syncdir_title'] = 'Sync Behavior:';
$string['ucp_syncdir_out'] = 'From Moodle to Outlook';
$string['ucp_syncdir_in'] = 'From Outlook to Moodle';
$string['ucp_syncdir_both'] = 'Update both Outlook and Moodle';
$string['ucp_o365accountconnected'] = 'This Microsoft 365 account is already connected with another Moodle account.';

// Tasks.
$string['task_calendarsyncin'] = 'Sync Microsoft 365 events into Moodle';
$string['task_coursesync'] = 'Sync Moodle courses to Microsoft Teams';
$string['task_coursemembershipsync'] = 'Sync Microsoft Teams owners and members to Moodle courses';
$string['task_groupmembershipsync'] = 'Sync Moodle course owners and members to Microsoft 365 groups';
$string['task_sds_sync'] = 'Sync with SDS';
$string['task_syncusers'] = 'Sync users from Microsoft Entra ID';
$string['task_syncusersphotostimezones'] = 'Sync user photos and timezones from Microsoft Entra ID';
$string['task_calsyncautosubscribe'] = 'Automatically enable calendar sync for connected users';
$string['task_groupchannelsync'] = 'Create Teams channels for Moodle groups and sync their members';
$string['task_groupchannelsyncgroup'] = 'Create the Teams channel of a Moodle group and sync its members';
$string['task_userenabledstatussync'] = 'Suspend/re-enable/delete users based on Microsoft Entra ID status';
$string['task_processmatchqueue'] = 'Process Match Queue';
$string['task_notifysecretexpiry'] = 'Notify site admin about Microsoft Entra ID app secret expiry';
$string['task_checkinvalidconfiglog'] = 'Check and clean up invalid config log records';
$string['task_usergroupmembershipsync'] = 'Sync user course group membership to Microsoft 365';
$string['task_processmatchqueue_err_museralreadymatched'] = 'Moodle user is already matched to a Microsoft 365 user.';
$string['task_processmatchqueue_err_museralreadyo365'] = 'Moodle user is already connected to Microsoft 365.';
$string['task_processmatchqueue_err_nomuser'] = 'No Moodle user found with this username.';
$string['task_processmatchqueue_err_noo365user'] = 'No Microsoft 365 user found with this username.';
$string['task_processmatchqueue_err_o365useralreadymatched'] = 'Microsoft 365 user is already matched to a Moodle user.';
$string['task_processmatchqueue_err_o365useralreadyconnected'] = 'Microsoft 365 user is already connected to a Moodle user.';

// Capabilities.
$string['o365:manageconnectionlink'] = 'Manage Connection Link';
$string['o365:manageconnectionunlink'] = 'Manage Connection Unlink';
$string['o365:managecoursesync'] = 'Enable or disable Teams sync for courses via web services';
$string['o365:viewgroups'] = 'View links to Microsoft 365 services in the Microsoft block in courses with sync enabled';
$string['o365:managegroups'] = 'View links to Microsoft 365 services and management options in the Microsoft block in courses with sync enabled';
$string['o365:teammember'] = 'Team member';
$string['o365:teamowner'] = 'Team owner';

// Cache Stores.
$string['cachedef_groups'] = 'Stores Microsoft 365 group data';
$string['cachedef_jwks'] = 'Stores Microsoft JWKS keys';

// Web service errors.
$string['webservices_error_assignnotfound'] = 'The received module\'s assignment record could not be found.';
$string['webservices_error_invalidassignment'] = 'The received assignment ID cannot be used with this web service function.';
$string['webservices_error_modulenotfound'] = 'The received module ID could not be found.';
$string['webservices_error_sectionnotfound'] = 'The course section could not be found.';
$string['webservices_error_couldnotsavegrade'] = 'Could not save grade.';

// User sync task help text.
$string['help_user_create'] = 'Create Accounts Help';
$string['help_user_create_help'] = 'This will create users in Moodle from each user in the linked Microsoft Entra ID. Only users which do not currently have Moodle accounts will have accounts created. New accounts will be set up using the OpenID Connect authentication method using their Microsoft Entra ID profile, and they will be able to use all Microsoft 365/Moodle integration features.';
$string['help_user_update'] = 'Update All Accounts Help';
$string['help_user_update_help'] = 'This will update all users in Moodle from each user in the linked Microsoft Entra ID.';
$string['help_user_suspend'] = 'Suspend Accounts Help';
$string['help_user_suspend_help'] = 'This will suspend users from Moodle if they are marked as deleted in Microsoft Entra ID.';
$string['help_user_delete'] = 'Delete Accounts Help';
$string['help_user_delete_help'] = 'This will delete users from Moodle if they are marked as deleted in Microsoft Entra ID. This will only work if the suspend user option is enabled. The Moodle account will be deleted and all associated user information will be removed from Moodle. Be careful! Note: By default, deletion occurs 30 days after the account was deleted in Microsoft Entra ID due to Entra ID\'s soft-delete retention period (accounts can be restored during this time). A longer delay between suspension and deletion can be configured with the "Delay before deleting suspended users" setting.';
$string['help_user_reenable'] = 'Re-enable Accounts Help';
$string['help_user_reenable_help'] = 'This will re-enable suspended Moodle accounts if they are returned from Microsoft Entra ID and are allowed to sign in. Accounts that are blocked from signing in (disabled) in Microsoft Entra ID will remain suspended.';
$string['help_user_disabledsyncsuspend'] = 'Suspend Accounts On Disable Help';
$string['help_user_disabledsyncsuspend_help'] = 'This will suspend users in Moodle if their connected accounts in Microsoft Entra ID are prevented from logging in (disabled), without changing whether they are automatically re-enabled if their Microsoft Entra ID account is enabled again. Use the "Re-enable accounts in Moodle when re-enabled in Microsoft Entra ID" option below to control that separately.';
$string['help_user_groupsyncsuspend'] = 'Suspend Accounts Not In Sync Group Help';
$string['help_user_groupsyncsuspend_help'] = 'This will suspend users in Moodle if they are still active in Microsoft Entra ID but are not members or owners of the group configured in the "User sync group filter" setting. The check is on current membership only: it also suspends existing synced users who were never in the group, not just users who left it, so review your group before enabling this option. This option is only available when a user sync group filter is configured. To avoid mass suspension, nothing is suspended if the group is found to be empty or its members cannot be retrieved. Suspended users are not re-enabled while they are not in the group.';
$string['help_user_disabledsyncreenable'] = 'Re-enable Accounts On Enable Help';
$string['help_user_disabledsyncreenable_help'] = 'This will unsuspend suspended users in Moodle if their connected accounts in Microsoft Entra ID are allowed to log in (enabled) again.';
$string['help_user_suspendnolink'] = 'Suspend Accounts With No Microsoft Link Help';
$string['help_user_suspendnolink_help'] = 'Normally the suspend/disable options above only act on accounts that have a stored Microsoft Entra ID object record (created when the account was synced or connected). Some OpenID Connect accounts have no such record - for example they connected before the Microsoft Graph API was configured, or the record was removed by a disconnect or a "clear matched users" action. This option makes the status task also check those accounts, matching the Moodle username against the configured binding username claim value in Entra ID.

Matched accounts that are missing from Entra ID, or disabled there, are <strong>suspended only</strong>: they are never deleted (without a stored object ID, the Entra ID soft-delete retention period cannot be checked) and are never automatically re-enabled. Guest accounts are skipped.

This option works when the OpenID Connect binding username claim is "auto" or a specific field that can be looked up in Entra ID - "upn", "oid", "email" or "samaccountname". With "auto", the Moodle username is matched against the Entra ID user principal name, and an account is also treated as present in Entra ID when its username or email address equals an Entra ID mail address, so that it is not suspended by mistake. With any other claim, the Moodle username cannot be reliably matched to a single account, and this option does nothing.

Review your suspended users after the first run: an account manually switched to this authentication method that was never a real Entra ID user will be suspended by this option.';
$string['help_user_match'] = 'Match Accounts Help';
$string['help_user_match_help'] = 'This will look at each user in the linked Microsoft Entra ID and try to match them with a user in Moodle. This match is based on Microsoft Entra ID UPN and Moodle username. Matches are case-insensitive and ignore the domain part of Microsoft Entra ID UPN. For example, "BoB.SmiTh" in Moodle would match "bob.smith@example.onmicrosoft.com". Users who are matched will have their Moodle and Microsoft Entra ID accounts connected and will be able to use all Microsoft 365 and Moodle integration features. The user\'s authentication method will not change unless the setting below is enabled.';
$string['help_user_matchswitchauth'] = 'Switch Matched Accounts Help';
$string['help_user_matchswitchauth_help'] = 'This requires the "Match preexisting Moodle users" setting above to be enabled. When a user is matched, enabling this setting will switch their authentication method to OpenID Connect. They will then be able to log in to Moodle with their Microsoft 365 credentials. Note: Please ensure that the OpenID Connect authentication plugin is enabled if you want to use this setting. Warning: if a Moodle username only matches the part of the Microsoft Entra ID UPN before the "@" (rather than the full UPN), the "Minimum inexact username length to switch to Microsoft 365" advanced setting can prevent the authentication method from being switched for users with short usernames.';
$string['help_user_appassign'] = 'Assign Users To Application Help';
$string['help_user_appassign_help'] = 'This will cause all the Microsoft Entra ID accounts with matching Moodle accounts to be assigned to the Microsoft Entra ID app created for this Moodle installation, if not already assigned.';
$string['help_user_photosync'] = 'Sync Microsoft 365 Profile Photos (Cron) Help';
$string['help_user_photosync_help'] = 'This will cause all users\' Moodle profile photos to get synced with their Microsoft 365 profile photos.';
$string['help_user_photosynconlogin'] = 'Sync Microsoft 365 Profile Photos (Login) Help';
$string['help_user_photosynconlogin_help'] = 'This will cause a user\'s Moodle profile photo to get synced with their Microsoft 365 profile photo when that user logs in. Note this requires the user to visit a page containing the Microsoft block in Moodle.';
$string['help_user_nodelta'] = 'Perform a full sync help';
$string['help_user_nodelta_help'] = 'By default, user sync will only sync changes from Microsoft Entra ID since the last time the sync was run. Checking this option will force a full user sync each time.';
$string['help_user_emailsync'] = 'Sync Microsoft Entra ID usernames to Moodle emails Help';
$string['help_user_emailsync_help'] = 'Enabling this option will match Microsoft Entra ID usernames to Moodle emails, instead of the default behaviour which is Microsoft Entra ID usernames to Moodle usernames.';
$string['help_user_tzsync'] = 'Sync Outlook timezone (Cron) Help';
$string['help_user_tzsync_help'] = 'This will cause all users\' Moodle timezone to get synced with their Outlook timezone preference.';
$string['help_user_tzsynconlogin'] = 'Sync Outlook timezone (Login) Help';
$string['help_user_tzsynconlogin_help'] = 'This will cause a user\'s Moodle timezone to get synced with their Outlook timezone preference. Note this requires the user to visit a page containing the Microsoft block in Moodle.';
$string['help_user_guestsync'] = 'Sync guest users Help';
$string['help_user_guestsync_help'] = 'If enabled, guest users in Microsoft Entra ID will be synced to Moodle in the user sync task.';

// Cohort sync feature.
$string['cohortsync_title'] = 'Cohort sync';
$string['cohortsync_taskname'] = 'Cohort sync';
$string['cohortsync_mappingadded'] = 'New connection successfully added';
$string['cohortsync_mappingdeleted'] = 'Connection successfully deleted';
$string['cohortsync_addmapping'] = 'Add connection';
$string['cohortsync_deletemapping'] = 'Delete connection';
$string['cohortsync_desc'] = 'This page allows one-way synchronisation from Microsoft 365 groups to Moodle cohorts at system level context. Adding a new connection will initiate the synchronization process - users from the selected Microsoft 365 Group who are connected with Microsoft will be added to the selected Moodle cohort.';
$string['cohortsync_tabledesc'] = 'Current connections between Microsoft 365 Groups and Moodle Cohorts';
$string['cohortsync_typetosearch'] = 'Type to search for a Microsoft 365 Group';
$string['cohortsync_typetosearch_cohort'] = 'Type to search for a Moodle Cohort';
$string['cohortsync_emptymatchings'] = 'No connections found';
$string['cohortsync_select_cohort'] = 'Moodle cohort';
$string['cohortsync_select_group'] = 'Microsoft 365 Group';
$string['cohortsync_tablehead_group'] = 'Microsoft 365 Group';
$string['cohortsync_tablehead_cohort'] = 'Moodle Cohort';
$string['cohortsync_tablehead_actions'] = 'Actions';
$string['cohortsync_search'] = 'Search';
$string['cohortsync_load_more'] = 'Load more...';
$string['cohortsync_no_groups_found'] = 'No Microsoft 365 Groups found for "{$a}"';
$string['cohortsync_no_cohorts_found'] = 'No Moodle Cohorts found for "{$a}"';
$string['cohortsync_error_no_group'] = 'Please select a Microsoft 365 Group.';
$string['cohortsync_error_no_cohort'] = 'Please select a Moodle Cohort.';
$string['cohortsync_mappingfailed'] = 'Error adding cohort and group connection. Possible reasons: group or cohort does not exist, group is already connected to another cohort, group is already connected to this cohort.';
$string['cohortsync_connectionnotfound'] = 'Invalid request: connection not found.';
$string['cohortsync_connectionnotcohortsync'] = 'Invalid request: mismatched connection type.';
$string['cohortsync_unifiedapierror'] = 'Error getting list of groups from Microsoft.';

// Course request.
$string['courserequest_teams'] = 'Microsoft Team';
$string['courserequest_teams_help'] = 'Select the Microsoft Team that will be connected to the course. Existing Team owners and members will be enrolled in the created course once the course request is approved.';
$string['courserequest_emptyteams'] = 'No available Microsoft Teams';
$string['courserequest_title'] = 'Request course from Teams';
$string['courserequest_updatecourserequeststatus_taskname'] = 'Update course request status';
$string['courserequest_customrequestnote'] = '
| This request is made from the Microsoft Teams course request page and will be connected to Team: "{$a->name}" with URL {$a->url} on approval.';
$string['courserequest_graphapi_disabled'] = 'Microsoft Teams connection is unavailable. Please contact your site administrator.';
$string['courserequest_invalid_team'] = 'Invalid Team used in the course request.';
$string['courserequest_duplicate'] = 'A pending or approved course request from the same Team already exists.';

// Teams page.
$string['teams_no_course'] = 'You don\'t have any course to add.';
$string['tab_name'] = 'Tab name';
$string['sso_login'] = 'Log in to Microsoft 365';
$string['other_login'] = 'Log in manually';
$string['course_selector_label'] = 'Select existing course';

// Notifications to site admin about Microsoft Entra ID app secret.
$string['notification_subject_secret_expired'] = 'Action required: Microsoft Entra ID app secret expired';
$string['notification_content_secret_expired'] = 'Dear site administrator,

The Microsoft Entra ID app secret used in your Moodle and Microsoft 365 integration has expired.
Please create a new secret in Microsoft Entra ID and update it in the integration configuration in order to restore the integration.';
$string['notification_subject_secret_almost_expired'] = 'Action required: Microsoft Entra ID app secret expiring soon';
$string['notification_content_secret_almost_expired'] = 'Dear site administrator,

The Microsoft Entra ID app secret used in your Moodle and Microsoft 365 integration will expire in {$a}.
Please create a new secret in Microsoft Entra ID and update it in the integration configuration in order to avoid integration disruption.';
$string['notification_days_less_than_one_day'] = 'less than 1 day';
$string['notification_days_one_day'] = '1 day';
$string['notification_days_days'] = '{$a} days';
$string['notification_subject_invalid_secret'] = 'Action required: invalid Microsoft Entra ID app secret found';
$string['notification_content_invalid_secret'] = 'Dear site administrator,

The Microsoft Entra ID app secret used in your Moodle and Microsoft 365 integration seems to be invalid. This can either be caused by the secret having expired or been deleted.
Please review the secret to ensure the integration works as expected.';

// Async operations.
$string['teamsasyncfailed'] = 'Team creation async operation failed: {$a}';
$string['unknownasyncstate'] = 'Unknown async operation state: {$a}';

// Template ID validation.
$string['error_template_id_empty'] = 'Template ID cannot be empty.';
$string['error_not_connected'] = 'Not connected to Microsoft 365. Please set up the Microsoft 365 integration first.';
$string['error_graph_client_not_available'] = 'Cannot connect to Microsoft Graph API. Please check your Microsoft 365 integration setup.';
$string['success_template_id_valid'] = '✓ Template ID "{$a}" is valid and accessible.';
$string['error_template_id_not_found'] = '✗ Template ID "{$a}" was not found. Please verify the template ID in the Teams admin centre.';
$string['error_template_validation_failed'] = '✗ Template validation failed: {$a}';
$string['error_template_validation_error'] = '✗ An error occurred while validating the template. Please try again or contact your administrator.';

// Role sync feature.
$string['settings_header_rolesync'] = 'Role Sync';
$string['task_rolesync'] = 'Sync system roles from Microsoft 365 groups';
$string['settings_rolesync_intro'] = 'Automatically assign Moodle system roles (for example Manager or Course creator) to users based on their Microsoft 365 group membership. Roles assigned by this feature are the only roles it will ever remove; roles assigned manually are never changed. To assign roles from a claim in the OIDC ID token instead, which works with any identity provider, use the <a href="{$a}">Role sync page of the OpenID Connect authentication plugin</a>.';
$string['settings_rolesync_groupheading'] = 'Role sync from Microsoft 365 groups';
$string['settings_rolesync_groupheading_desc'] = 'Runs as the scheduled task "Sync system roles from Microsoft 365 groups" (every 15 minutes by default), independently of user sync. It does not run at login, so a change in group membership takes effect the next time the task runs. Only users that are already connected to Microsoft 365 are processed.';
$string['settings_rolesync_groupmap'] = 'Group to role mapping';
$string['settings_rolesync_groupmap_details'] = 'One mapping per line, in the format <code>group object ID=role short name</code>. Several roles can be separated by commas, for example <code>550e8400-e29b-41d4-a716-446655440000=manager,coursecreator</code>. Members and owners of the group, including members of nested groups, receive the roles in the system context. Only users that are connected to Microsoft 365 are affected. Lines starting with # are ignored.';
$string['settings_rolesync_revoke'] = 'Remove roles that no longer match';
$string['settings_rolesync_revoke_details'] = 'When enabled, roles previously assigned by group role sync are removed from a user the next time the scheduled task runs and the user is no longer in a mapped group. Roles assigned manually or by other means are never removed.';
$string['settings_rolesync_error_format'] = 'Invalid mapping line "{$a}". Use the format source=roleshortname[,roleshortname].';
$string['settings_rolesync_error_group'] = 'Invalid group object ID "{$a}". It must be a GUID.';
$string['settings_rolesync_error_role'] = 'Unknown or unsupported role short name "{$a}". Only roles that can be assigned in the system context can be used.';

// Permissions needed by each feature.
$string['permissions_alternatives'] = 'Also accepted';
$string['permissions_alwayson'] = 'Always needed';
$string['permissions_application'] = 'Application permissions';
$string['permissions_delegated'] = 'Delegated permissions';
$string['permissions_download'] = 'Download PowerShell script';
$string['permissions_download_desc'] = 'The script registers a new Microsoft Entra ID app with the permissions above and grants admin consent for them. The README.md file in the download explains how to run it. If you already have an app, compare its API permissions with the ones above.';
$string['permissions_download_help'] = 'Downloads a script that registers an app with the permissions of the ticked features. Nothing is saved.';
$string['permissions_downloaderror'] = 'The PowerShell script could not be created.';
$string['permissions_feature_appassign'] = 'Assign users to the app';
$string['permissions_feature_appassign_desc'] = 'Assigns the users that user sync connects to the app in Microsoft Entra ID.';
$string['permissions_feature_calendarsync'] = 'Calendar sync';
$string['permissions_feature_calendarsync_desc'] = 'Syncs events between Moodle calendars and Outlook calendars, including the calendars of the Microsoft 365 groups of courses.';
$string['permissions_feature_cohortsync'] = 'Cohort sync and system role sync';
$string['permissions_feature_cohortsync_desc'] = 'Keeps the members of Moodle cohorts in line with Microsoft 365 groups, and assigns Moodle system roles to the members of Microsoft 365 groups.';
$string['permissions_feature_courserequest'] = 'Course requests from Teams';
$string['permissions_feature_courserequest_desc'] = 'Lets teachers request a Moodle course for a team they belong to, from the Microsoft block, when course requests are enabled in Moodle. The permissions of course sync cover listing the teams, but not reading the members of a requested education class team, whose membership is hidden.';
$string['permissions_feature_coursesync'] = 'Course sync (Microsoft 365 groups and Teams)';
$string['permissions_feature_coursesync_desc'] = 'Creates a Microsoft 365 group or a team for Moodle courses, and keeps its owners and members in line with the teachers and students of the course.';
$string['permissions_feature_educationclass'] = 'Education class teams';
$string['permissions_feature_educationclass_desc'] = 'Creates course teams as education class teams, with assignments and a class notebook. Used by default in tenants with an education licence.';
$string['permissions_feature_groupchannels'] = 'A channel for each Moodle group';
$string['permissions_feature_groupchannels_desc'] = 'Creates a channel in the course team for each group in the Moodle course, with the members of the group.';
$string['permissions_feature_hiddengroups'] = 'Groups with hidden membership';
$string['permissions_feature_hiddengroups_desc'] = 'Lets the Microsoft 365 integration read the members of groups whose membership is hidden: groups used as the user sync group filter, in the user creation restriction or to suspend users removed from the group, and the education class teams that course sync has created. Without it, these groups seem empty. Found from the groups in Microsoft 365 when the user sync settings are saved, and recorded when course sync creates an education class team.';
$string['permissions_feature_integration'] = 'Microsoft 365 integration';
$string['permissions_feature_integration_desc'] = 'Connects Moodle to Microsoft 365 through Microsoft Graph, on the Setup page of this plugin. All the features below need this connection.';
$string['permissions_feature_onenote'] = 'OneNote assignments';
$string['permissions_feature_onenote_desc'] = 'Lets students submit assignments in OneNote, and teachers give feedback in OneNote.';
$string['permissions_feature_repository'] = 'Microsoft 365 repository';
$string['permissions_feature_repository_desc'] = 'Lets users add files from OneDrive and SharePoint in the Moodle file picker.';
$string['permissions_feature_sds'] = 'School Data Sync';
$string['permissions_feature_sds_desc'] = 'Creates Moodle courses and enrolments from School Data Sync classes, and syncs user profile fields from School Data Sync.';
$string['permissions_feature_sso'] = 'Sign-in (SSO)';
$string['permissions_feature_sso_desc'] = 'Users sign in to Moodle with their Microsoft account, through the OpenID Connect authentication plugin. Every site needs this.';
$string['permissions_feature_teamsapp'] = 'Moodle app in course Teams';
$string['permissions_feature_teamsapp_desc'] = 'Installs the Moodle app in course teams and adds a Moodle tab to their General channel.';
$string['permissions_feature_teamsfield'] = 'Teams in a profile field';
$string['permissions_feature_teamsfield_desc'] = 'Fills a Moodle profile field with the teams the user is a member of, when the field is mapped to "Teams" in the Field mappings of the OpenID Connect plugin. Used by user sync and when users sign in. The permissions of course sync also cover it.';
$string['permissions_feature_teamtemplate'] = 'Custom team template';
$string['permissions_feature_teamtemplate_desc'] = 'Creates course teams from a custom team template of your tenant.';
$string['permissions_feature_timezonesync'] = 'Timezone sync';
$string['permissions_feature_timezonesync_desc'] = 'Sets the timezone of Moodle users from their Outlook mailbox settings.';
$string['permissions_feature_usersync'] = 'User sync';
$string['permissions_feature_usersync_desc'] = 'Creates, updates, suspends and deletes Moodle users based on the users in Microsoft Entra ID, and matches existing Moodle users to them.';
$string['permissions_features'] = 'Features';
$string['permissions_intro'] = 'Choose the features you use to see the Microsoft Graph permissions that the app in Microsoft Entra ID needs for them. Verify setup on the Setup page checks the permissions of the features this site uses, which are found from its settings, and of the features saved here. The features that are found or saved are ticked to start with.';
$string['permissions_inuse'] = 'Used by this site';
$string['permissions_neededby'] = 'Needed for';
$string['permissions_neededfor'] = '{$a->description} (needed for: {$a->features})';
$string['permissions_none'] = 'None';
$string['permissions_permission'] = 'Permission';
$string['permissions_requires'] = 'Needs: {$a}';
$string['permissions_save'] = 'Save for Verify setup';
$string['permissions_save_help'] = 'Saves the ticked features, so that Verify setup also checks their permissions, and lists the permissions below.';
$string['permissions_saved'] = 'The chosen features were saved. Verify setup now checks their permissions too. Run Verify setup again on the Setup page.';
$string['permissions_show'] = 'Preview permissions';
$string['permissions_show_help'] = 'Lists the Microsoft Graph permissions of the ticked features below. Nothing is saved, and Verify setup does not change.';

// phpcs:enable moodle.Files.LangFilesOrdering.IncorrectOrder
// phpcs:enable moodle.Files.LangFilesOrdering.UnexpectedComment
