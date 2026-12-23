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
 * Unit tests for the feature map of Microsoft Graph permissions.
 *
 * @package local_o365
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2026 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace local_o365\permissions;

use advanced_testcase;
use local_o365\feature\calsync\autosubscribe;

/**
 * Unit tests for the feature map of Microsoft Graph permissions.
 *
 * @package local_o365
 * @group local_o365
 * @group office365
 * @coversDefaultClass \local_o365\permissions\feature_map
 */
final class feature_map_test extends advanced_testcase {
    /**
     * All the features together need the full list of permissions, without Directory.ReadWrite.All.
     *
     * @return void
     * @covers ::get_required_permissions
     */
    public function test_all_features_need_the_full_list(): void {
        $permissions = feature_map::get_required_permissions(array_keys(feature_map::get_features()));

        $this->assertEqualsCanonicalizing([
            'AppCatalog.Read.All',
            'AppRoleAssignment.ReadWrite.All',
            'Calendars.ReadWrite',
            'Channel.Create',
            'Channel.ReadBasic.All',
            'ChannelMember.ReadWrite.All',
            'Directory.Read.All',
            'EduRoster.ReadWrite.All',
            'Group.ReadWrite.All',
            'MailboxSettings.Read',
            'Member.Read.Hidden',
            'Team.Create',
            'TeamMember.ReadWrite.All',
            'TeamsAppInstallation.ReadWriteForTeam.All',
            'TeamSettings.ReadWrite.All',
            'TeamsTab.Create',
            'TeamTemplates.Read.All',
            'User.Read.All',
        ], array_keys($permissions['application']));
        $this->assertEqualsCanonicalizing([
            'Calendars.ReadWrite',
            'Domain.Read.All',
            'email',
            'Files.ReadWrite.All',
            'Group.ReadWrite.All',
            'Notes.ReadWrite.All',
            'offline_access',
            'openid',
            'profile',
            'Sites.Read.All',
            'User.Read',
        ], array_keys($permissions['delegated']));

        // Permissions that allow at least as much are accepted instead.
        $this->assertSame(['Directory.ReadWrite.All'], $permissions['application']['Directory.Read.All']);
        $this->assertSame(['User.ReadWrite.All'], $permissions['application']['User.Read.All']);
        $this->assertSame(['Domain.ReadWrite.All', 'Directory.Read.All'], $permissions['delegated']['Domain.Read.All']);
        $this->assertSame([], $permissions['application']['Group.ReadWrite.All']);
    }

    /**
     * A site with nothing configured needs only the sign-in permissions, which are all delegated.
     *
     * @return void
     * @covers ::get_features_in_use
     * @covers ::get_required_permissions
     */
    public function test_site_with_nothing_configured(): void {
        $this->resetAfterTest();
        set_config('usersync', '', 'local_o365');
        set_config('coursesync', 'off', 'local_o365');

        $features = feature_map::get_features_in_use();
        $this->assertSame([feature_map::FEATURE_SSO], $features);

        $permissions = feature_map::get_required_permissions($features);
        $this->assertSame([], $permissions['application']);
        $this->assertEqualsCanonicalizing(
            ['openid', 'profile', 'email', 'offline_access', 'User.Read'],
            array_keys($permissions['delegated'])
        );
    }

    /**
     * The Microsoft 365 integration is in use once the site is connected to Microsoft Graph, and needs its own permissions.
     *
     * @return void
     * @covers ::is_feature_in_use
     * @covers ::get_required_permissions
     */
    public function test_integration_in_use(): void {
        $this->resetAfterTest();
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_INTEGRATION));

        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_INTEGRATION));

        unset_config('entratenant', 'local_o365');
        set_config('apptokens', serialize(['token']), 'local_o365');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_INTEGRATION));

        // A token cache that no longer has any token doesn't connect the site.
        set_config('apptokens', serialize([]), 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_INTEGRATION));

        // The tenant ID recorded by admin consent connects the site too, as Microsoft Graph accepts either tenant setting.
        set_config('entratenantid', '00000000-0000-0000-0000-000000000001', 'local_o365');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_INTEGRATION));

        $permissions = feature_map::get_required_permissions([feature_map::FEATURE_INTEGRATION]);
        $this->assertEqualsCanonicalizing(['User.Read.All', 'Directory.Read.All'], array_keys($permissions['application']));
        $this->assertEqualsCanonicalizing(
            ['openid', 'profile', 'email', 'offline_access', 'User.Read', 'Domain.Read.All'],
            array_keys($permissions['delegated'])
        );
    }

    /**
     * A feature brings in the features it only works with, and the features every site needs.
     *
     * @return void
     * @covers ::expand_features
     */
    public function test_expand_features(): void {
        $this->assertSame(
            [
                feature_map::FEATURE_SSO,
                feature_map::FEATURE_INTEGRATION,
                feature_map::FEATURE_COURSESYNC,
                feature_map::FEATURE_GROUPCHANNELS,
            ],
            feature_map::expand_features([feature_map::FEATURE_GROUPCHANNELS])
        );
        $this->assertSame(
            [
                feature_map::FEATURE_SSO,
                feature_map::FEATURE_INTEGRATION,
                feature_map::FEATURE_USERSYNC,
                feature_map::FEATURE_APPASSIGN,
            ],
            feature_map::expand_features([feature_map::FEATURE_APPASSIGN, 'unknown'])
        );
        $this->assertSame([feature_map::FEATURE_SSO], feature_map::expand_features([]));
    }

    /**
     * A feature needs the features it requires, and the ones they require in turn.
     *
     * @return void
     * @covers ::get_all_requirements
     */
    public function test_get_all_requirements(): void {
        $this->assertSame(
            [feature_map::FEATURE_INTEGRATION, feature_map::FEATURE_USERSYNC],
            feature_map::get_all_requirements(feature_map::FEATURE_APPASSIGN)
        );
        $this->assertSame([feature_map::FEATURE_INTEGRATION], feature_map::get_all_requirements(feature_map::FEATURE_SDS));
        $this->assertSame([], feature_map::get_all_requirements(feature_map::FEATURE_INTEGRATION));
        $this->assertSame([], feature_map::get_all_requirements('unknown'));
    }

    /**
     * A chosen feature is left out when a feature it needs is not chosen.
     *
     * @return void
     * @covers ::filter_features
     */
    public function test_filter_features(): void {
        // Without the integration, no other feature can be used.
        $this->assertSame(
            [feature_map::FEATURE_SSO],
            feature_map::filter_features([feature_map::FEATURE_USERSYNC, feature_map::FEATURE_APPASSIGN])
        );

        // User assignment to the app needs user sync, which is not chosen.
        $this->assertSame(
            [feature_map::FEATURE_SSO, feature_map::FEATURE_INTEGRATION, feature_map::FEATURE_COURSESYNC],
            feature_map::filter_features([
                feature_map::FEATURE_INTEGRATION,
                feature_map::FEATURE_APPASSIGN,
                feature_map::FEATURE_COURSESYNC,
                'unknown',
            ])
        );

        $all = array_keys(feature_map::get_features());
        $this->assertSame($all, feature_map::filter_features($all));
    }

    /**
     * Every feature has a name and a description, and only needs features that exist and come before it on the page.
     *
     * @return void
     * @covers ::get_features
     */
    public function test_features_are_complete(): void {
        $seen = [];
        foreach (feature_map::get_features() as $key => $feature) {
            $this->assertTrue(get_string_manager()->string_exists('permissions_feature_' . $key, 'local_o365'), $key);
            $this->assertTrue(get_string_manager()->string_exists('permissions_feature_' . $key . '_desc', 'local_o365'), $key);
            foreach ($feature['requires'] as $required) {
                $this->assertArrayHasKey($required, $seen, $key);
            }
            $seen[$key] = true;
        }
    }

    /**
     * Each permission is listed with the features that need it.
     *
     * @return void
     * @covers ::get_permissions_by_feature
     */
    public function test_permissions_by_feature(): void {
        $permissions = feature_map::get_permissions_by_feature([
            feature_map::FEATURE_EDUCATIONCLASS,
            feature_map::FEATURE_SDS,
            feature_map::FEATURE_CALENDARSYNC,
        ]);

        $this->assertSame(
            [feature_map::FEATURE_EDUCATIONCLASS, feature_map::FEATURE_SDS],
            $permissions['application']['EduRoster.ReadWrite.All']
        );
        $this->assertSame([feature_map::FEATURE_CALENDARSYNC], $permissions['delegated']['Group.ReadWrite.All']);
        $this->assertSame([feature_map::FEATURE_COURSESYNC], $permissions['application']['Group.ReadWrite.All']);
        $this->assertArrayNotHasKey('Files.ReadWrite.All', $permissions['delegated']);
        $this->assertArrayNotHasKey('EduRoster.Read.All', $permissions['application']);

        // School Data Sync on its own only needs to read the school roster, which includes the members of its classes.
        $permissions = feature_map::get_required_permissions([feature_map::FEATURE_SDS]);
        $this->assertSame(['EduRoster.ReadWrite.All'], $permissions['application']['EduRoster.Read.All']);
        $this->assertArrayNotHasKey('EduRoster.ReadWrite.All', $permissions['application']);
        $this->assertArrayNotHasKey('Member.Read.Hidden', $permissions['application']);
    }

    /**
     * A profile field mapped to the teams of the user needs a permission to read them, which course sync covers too.
     *
     * @return void
     * @covers ::is_feature_in_use
     * @covers ::get_permissions_by_feature
     * @covers ::get_required_permissions
     */
    public function test_teams_field(): void {
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('field_map_department', 'department', 'auth_oidc');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_TEAMSFIELD));

        set_config('field_map_department', 'teams', 'auth_oidc');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_TEAMSFIELD));

        // A mapping left over from a profile field that was deleted is not used.
        set_config('field_map_department', 'department', 'auth_oidc');
        set_config('field_map_profile_field_deletedfield', 'teams', 'auth_oidc');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_TEAMSFIELD));

        // Without course sync, the least privileged permission is needed.
        $permissions = feature_map::get_required_permissions([feature_map::FEATURE_TEAMSFIELD]);
        $this->assertSame(
            ['TeamSettings.Read.All', 'TeamSettings.ReadWrite.All'],
            $permissions['application']['Team.ReadBasic.All']
        );

        // With course sync, its permission is enough for both features.
        $permissions = feature_map::get_permissions_by_feature([feature_map::FEATURE_TEAMSFIELD, feature_map::FEATURE_COURSESYNC]);
        $this->assertArrayNotHasKey('Team.ReadBasic.All', $permissions['application']);
        $this->assertSame(
            [feature_map::FEATURE_TEAMSFIELD, feature_map::FEATURE_COURSESYNC],
            $permissions['application']['TeamSettings.ReadWrite.All']
        );
    }

    /**
     * Groups with hidden membership need their own permission, which is needed once a group setting of user sync uses such a
     * group.
     *
     * @return void
     * @covers ::is_feature_in_use
     * @covers ::set_hidden_groups
     * @covers ::has_hidden_membership
     * @covers ::get_permissions_by_feature
     */
    public function test_hidden_groups(): void {
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('usersync', 'create,update', 'local_o365');
        set_config('usersyncgroupfilter', '11111111-2222-3333-4444-555555555555', 'local_o365');

        // The feature is used by user sync and course sync, so it only needs the integration.
        $this->assertSame([feature_map::FEATURE_INTEGRATION], feature_map::get_all_requirements(feature_map::FEATURE_HIDDENGROUPS));
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_HIDDENGROUPS));

        $this->assertFalse(feature_map::has_hidden_membership([null, ['id' => 'a', 'visibility' => 'Public'], ['id' => 'b']]));
        $this->assertTrue(feature_map::has_hidden_membership([['id' => 'a'], ['id' => 'b', 'visibility' => 'Hiddenmembership']]));

        // A group setting with a hidden group turns the feature on, while user sync is on.
        feature_map::set_hidden_groups('usersynccreationrestrictionhidden', true);
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_HIDDENGROUPS));
        set_config('usersync', '', 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_HIDDENGROUPS));
        set_config('usersync', 'create,update', 'local_o365');
        feature_map::set_hidden_groups('usersynccreationrestrictionhidden', false);
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_HIDDENGROUPS));

        $permissions = feature_map::get_permissions_by_feature([
            feature_map::FEATURE_HIDDENGROUPS,
            feature_map::FEATURE_COURSEREQUEST,
            feature_map::FEATURE_SDS,
        ]);
        $this->assertSame(
            [feature_map::FEATURE_HIDDENGROUPS, feature_map::FEATURE_COURSEREQUEST],
            $permissions['application']['Member.Read.Hidden']
        );
    }

    /**
     * A change to whether a group setting uses a hidden group is logged, so that the Verify setup result is cleared, and
     * saving the same value again is not.
     *
     * @return void
     * @covers ::set_hidden_groups
     */
    public function test_set_hidden_groups_clears_verify_setup_result(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('verifysetupresult', 'result', 'local_o365');

        // Not hidden, as before: nothing to log.
        feature_map::set_hidden_groups('usersyncgroupfilterhidden', false);
        $this->assertFalse($DB->record_exists('config_log', ['plugin' => 'local_o365', 'name' => 'usersyncgroupfilterhidden']));
        $this->assertSame('result', get_config('local_o365', 'verifysetupresult'));

        feature_map::set_hidden_groups('usersyncgroupfilterhidden', true);
        $this->assertSame('1', get_config('local_o365', 'usersyncgroupfilterhidden'));
        $this->assertEmpty(get_config('local_o365', 'verifysetupresult'));
    }

    /**
     * Verify setup checks the features saved on the App permissions page as well as the ones found from the settings, and only the
     * chosen features that are not found from the settings are saved.
     *
     * @return void
     * @covers ::save_features
     * @covers ::get_saved_features
     * @covers ::get_features_to_check
     */
    public function test_saved_features(): void {
        $this->resetAfterTest();
        set_config('usersync', 'create,update', 'local_o365');
        set_config('coursesync', 'off', 'local_o365');
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('verifysetupresult', 'result', 'local_o365');
        $this->assertSame([], feature_map::get_saved_features());

        // User sync and the integration are found from the settings, so only the hidden groups and app assignment features are
        // saved. A feature whose required feature is not chosen is left out.
        feature_map::save_features([
            feature_map::FEATURE_INTEGRATION,
            feature_map::FEATURE_USERSYNC,
            feature_map::FEATURE_APPASSIGN,
            feature_map::FEATURE_HIDDENGROUPS,
            feature_map::FEATURE_TEAMSAPP,
        ]);
        $this->assertSame(
            [feature_map::FEATURE_APPASSIGN, feature_map::FEATURE_HIDDENGROUPS],
            feature_map::get_saved_features()
        );
        $this->assertEmpty(get_config('local_o365', 'verifysetupresult'));

        $features = feature_map::get_features_to_check();
        $this->assertContains(feature_map::FEATURE_HIDDENGROUPS, $features);
        $this->assertNotContains(feature_map::FEATURE_HIDDENGROUPS, feature_map::get_features_in_use());
        $this->assertArrayHasKey('Member.Read.Hidden', feature_map::get_required_permissions($features)['application']);

        // A saved feature still needs the features it requires, even if they are no longer found from the settings.
        set_config('usersync', '', 'local_o365');
        $this->assertContains(feature_map::FEATURE_USERSYNC, feature_map::get_features_to_check());

        // Saving no features removes the saved ones.
        feature_map::save_features([]);
        $this->assertSame([], feature_map::get_saved_features());
        $this->assertNotContains(feature_map::FEATURE_HIDDENGROUPS, feature_map::get_features_to_check());
    }

    /**
     * The features a site uses are worked out from its settings.
     *
     * @return void
     * @covers ::get_features_in_use
     * @covers ::is_feature_in_use
     */
    public function test_features_in_use_from_settings(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('usersync', 'create,update,appassign,tzsync', 'local_o365');
        set_config('coursesync', 'oncustom', 'local_o365');
        set_config('team_type', 'custom', 'local_o365');
        set_config('team_type_custom_id', 'template1', 'local_o365');
        set_config('moodle_app_id', 'app1', 'local_o365');
        set_config('coursesyncgroupchannels', 1, 'local_o365');
        set_config('sdsschools', 'school1', 'local_o365');
        set_config('rolesync_groupmap', 'map', 'local_o365');
        set_config('calsyncsubscribemode', autosubscribe::MODE_OPTOUT, 'local_o365');
        $DB->insert_record('repository', (object) ['type' => 'office365', 'visible' => 1, 'sortorder' => 99]);

        $features = feature_map::get_features_in_use();
        $expected = [
            feature_map::FEATURE_SSO,
            feature_map::FEATURE_INTEGRATION,
            feature_map::FEATURE_USERSYNC,
            feature_map::FEATURE_APPASSIGN,
            feature_map::FEATURE_TIMEZONESYNC,
            feature_map::FEATURE_COURSESYNC,
            feature_map::FEATURE_TEAMSAPP,
            feature_map::FEATURE_GROUPCHANNELS,
            feature_map::FEATURE_TEAMTEMPLATE,
            feature_map::FEATURE_SDS,
            feature_map::FEATURE_COHORTSYNC,
            feature_map::FEATURE_CALENDARSYNC,
            feature_map::FEATURE_REPOSITORY,
        ];
        foreach ($expected as $feature) {
            $this->assertContains($feature, $features, $feature);
        }
        $this->assertNotContains(feature_map::FEATURE_EDUCATIONCLASS, $features);

        // Course sync features are not in use without course sync.
        set_config('coursesync', 'off', 'local_o365');
        $features = feature_map::get_features_in_use();
        $unexpected = [
            feature_map::FEATURE_COURSESYNC,
            feature_map::FEATURE_TEAMSAPP,
            feature_map::FEATURE_GROUPCHANNELS,
            feature_map::FEATURE_TEAMTEMPLATE,
        ];
        foreach ($unexpected as $feature) {
            $this->assertNotContains($feature, $features, $feature);
        }
    }

    /**
     * User sync is only in use when an option of the user sync task is on, not for the options that only apply when users sign
     * in, and the hidden groups of user sync then don't need their permission.
     *
     * @return void
     * @covers ::is_feature_in_use
     */
    public function test_user_sync_options_at_sign_in_only(): void {
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('usersyncgroupfilterhidden', 1, 'local_o365');
        set_config('usersync', 'tzsynconlogin', 'local_o365');

        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_USERSYNC));
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_HIDDENGROUPS));
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_TIMEZONESYNC));

        set_config('usersync', 'tzsynconlogin,create', 'local_o365');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_USERSYNC));
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_HIDDENGROUPS));
    }

    /**
     * Calendar sync is in use once a user has turned on Outlook calendar sync, even without subscribing to a calendar.
     *
     * @return void
     * @covers ::is_feature_in_use
     */
    public function test_calendar_sync_settings_in_use(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('calsyncsubscribemode', autosubscribe::MODE_OPTIN, 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_CALENDARSYNC));

        $user = $this->getDataGenerator()->create_user();
        $calsettings = ['user_id' => $user->id, 'o365calid' => 'cal1', 'timecreated' => time()];
        $DB->insert_record('local_o365_calsettings', (object) $calsettings);
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_CALENDARSYNC));
    }

    /**
     * Calendar sync is in use once a user has opened their Outlook calendar settings page, which lists their Outlook calendars
     * before they save anything, so a missing permission that stops the page is checked.
     *
     * @return void
     * @covers ::record_calendar_sync_use
     * @covers ::is_feature_in_use
     */
    public function test_calendar_sync_page_opened(): void {
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('calsyncsubscribemode', autosubscribe::MODE_OPTIN, 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_CALENDARSYNC));

        feature_map::record_calendar_sync_use();
        $this->assertSame('1', get_config('local_o365', 'calendarsyncused'));
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_CALENDARSYNC));
    }

    /**
     * A missing permission names the features in use that need it.
     *
     * @return void
     * @covers ::describe_missing_permissions
     */
    public function test_describe_missing_permissions(): void {
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('coursesync', 'onall', 'local_o365');
        set_config('team_type', 'standard', 'local_o365');

        $missing = feature_map::describe_missing_permissions(
            ['Group.ReadWrite.All' => 'Read and write all groups', 'Unknown.Permission' => 'Unknown'],
            'application'
        );

        $this->assertSame(
            'Read and write all groups (needed for: ' . get_string('permissions_feature_coursesync', 'local_o365') . ')',
            $missing['Group.ReadWrite.All']
        );
        $this->assertSame('Unknown', $missing['Unknown.Permission']);

        // The features whose permissions were checked are used when they are given, even if the site uses others by then.
        $missing = feature_map::describe_missing_permissions(
            ['Group.ReadWrite.All' => 'Read and write all groups'],
            'application',
            [feature_map::FEATURE_SSO]
        );
        $this->assertSame('Read and write all groups', $missing['Group.ReadWrite.All']);
    }

    /**
     * Course sync uses education class teams when that team type is set, or by default in an education tenant.
     *
     * @return void
     * @covers ::is_feature_in_use
     */
    public function test_education_class_in_use(): void {
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('coursesync', 'onall', 'local_o365');

        set_config('team_type', 'educationClass', 'local_o365');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_EDUCATIONCLASS));

        set_config('team_type', 'standard', 'local_o365');
        set_config('education_license_cached', 1, 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_EDUCATIONCLASS));

        unset_config('team_type', 'local_o365');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_EDUCATIONCLASS));

        set_config('education_license_cached', 0, 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_EDUCATIONCLASS));
    }

    /**
     * Course requests from Teams need a permission to read the teams of the user, which course sync covers too, and one to read
     * the members of the education class teams requested.
     *
     * @return void
     * @covers ::is_feature_in_use
     * @covers ::get_permissions_by_feature
     */
    public function test_course_requests(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('enablecourserequests', 1);

        // The page to request a course from a team can be opened whether or not the Microsoft block links to it, so the
        // feature is in use once a user has opened it, or a course has been requested from a team.
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_COURSEREQUEST));
        feature_map::record_course_request_use();
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_COURSEREQUEST));
        unset_config('courserequestused', 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_COURSEREQUEST));
        $DB->insert_record('local_o365_course_request', (object) [
            'requestid' => 1,
            'teamoid' => 'team1',
            'teamname' => 'Team 1',
            'courseshortname' => 'C1',
            'requeststatus' => 0,
        ]);
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_COURSEREQUEST));

        set_config('settings_courserequest', 0, 'block_microsoft');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_COURSEREQUEST));

        // A request still pending is approved by reading the members of its team, even once course requests are disabled.
        set_config('enablecourserequests', 0);
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_COURSEREQUEST));
        $DB->set_field('local_o365_course_request', 'requeststatus', 1);
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_COURSEREQUEST));

        $permissions = feature_map::get_permissions_by_feature(
            [feature_map::FEATURE_TEAMSFIELD, feature_map::FEATURE_COURSEREQUEST]
        );
        $this->assertSame(
            [feature_map::FEATURE_TEAMSFIELD, feature_map::FEATURE_COURSEREQUEST],
            $permissions['application']['Team.ReadBasic.All']
        );

        $permissions = feature_map::get_permissions_by_feature(
            [feature_map::FEATURE_COURSEREQUEST, feature_map::FEATURE_COURSESYNC]
        );
        $this->assertArrayNotHasKey('Team.ReadBasic.All', $permissions['application']);
        $this->assertSame(
            [feature_map::FEATURE_COURSEREQUEST, feature_map::FEATURE_COURSESYNC],
            $permissions['application']['TeamSettings.ReadWrite.All']
        );
        $this->assertSame([feature_map::FEATURE_COURSEREQUEST], $permissions['application']['Member.Read.Hidden']);
    }

    /**
     * The OneNote assignment plugins are enabled when they are installed, so the feature is only in use once an assignment uses
     * one of them.
     *
     * @return void
     * @covers ::is_feature_in_use
     */
    public function test_onenote_in_use(): void {
        global $DB;
        $this->resetAfterTest();
        if (\core_component::get_component_directory('assignsubmission_onenote') === null) {
            $this->markTestSkipped('The OneNote submission plugin is not installed.');
        }
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('disabled', 0, 'assignsubmission_onenote');
        // The feedback plugin may be turned on for new assignments by default, so only the submission plugin is checked here.
        set_config('disabled', 1, 'assignfeedback_onenote');
        // The OneNote section of the Microsoft block is tested separately.
        set_config('settings_showonenotenotebook', 0, 'block_microsoft');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_ONENOTE));

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $config = ['assignment' => $assign->id, 'plugin' => 'onenote', 'subtype' => 'assignsubmission', 'name' => 'enabled'];
        $DB->delete_records('assign_plugin_config', $config);
        $DB->insert_record('assign_plugin_config', (object) ($config + ['value' => '0']));
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_ONENOTE));

        $DB->set_field('assign_plugin_config', 'value', '1', $config);
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_ONENOTE));

        // The setting from earlier releases that turns off the Microsoft 365 OneNote integration is honoured.
        set_config('onenote', 1, 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_ONENOTE));
        unset_config('onenote', 'local_o365');

        // Assignments that use a OneNote plugin disabled on the site don't need its permissions.
        set_config('disabled', 1, 'assignsubmission_onenote');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_ONENOTE));
    }

    /**
     * Only sign-in can be in use before the site is connected to Microsoft 365, even when settings that are on by default
     * would turn other features on.
     *
     * @return void
     * @covers ::is_feature_in_use
     * @covers ::get_features_in_use
     */
    public function test_features_not_in_use_before_connecting(): void {
        global $CFG;
        $this->resetAfterTest();
        set_config('usersync', 'create,update', 'local_o365');
        set_config('coursesync', 'onall', 'local_o365');
        set_config('field_map_department', 'teams', 'auth_oidc');
        set_config('enablecourserequests', 1);
        $this->assertSame([feature_map::FEATURE_SSO], feature_map::get_features_in_use());

        set_config('verifysetupresult', 'result', 'local_o365');
        $features = feature_map::get_features_in_use();
        $this->assertContains(feature_map::FEATURE_INTEGRATION, $features);
        $this->assertContains(feature_map::FEATURE_USERSYNC, $features);
        $this->assertContains(feature_map::FEATURE_TEAMSFIELD, $features);

        // The Microsoft 365 features are disabled for Microsoft Entra External ID, which only uses sign-in.
        require_once($CFG->dirroot . '/auth/oidc/lib.php');
        set_config('idptype', AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID, 'auth_oidc');
        $this->assertSame([feature_map::FEATURE_SSO], feature_map::get_features_in_use());
    }

    /**
     * The hidden groups of user sync need their permission when the setting that uses them is used: the group filter by the
     * user sync tasks, including the one that suspends the users who are not in the group, and the user creation restriction
     * when users are created.
     *
     * @return void
     * @covers ::is_feature_in_use
     */
    public function test_hidden_groups_by_setting(): void {
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');

        set_config('usersyncgroupfilterhidden', 1, 'local_o365');
        set_config('usersync', 'groupsyncsuspend', 'local_o365');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_USERSYNC));
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_HIDDENGROUPS));

        set_config('usersyncgroupfilterhidden', 0, 'local_o365');
        set_config('usersynccreationrestrictionhidden', 1, 'local_o365');
        set_config('usersync', 'update', 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_HIDDENGROUPS));
        set_config('usersync', 'create', 'local_o365');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_HIDDENGROUPS));
    }

    /**
     * Course sync features follow what course sync does: no channels when users are synced from Teams to Moodle, education
     * class teams when a custom template is chosen but not set in an education tenant, which also read hidden group members,
     * and the Microsoft 365 repository when it is enabled but hidden.
     *
     * @return void
     * @covers ::is_feature_in_use
     * @covers ::get_required_permissions
     */
    public function test_course_sync_features_follow_course_sync(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/o365/lib.php');
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('coursesync', 'onall', 'local_o365');

        set_config('coursesyncgroupchannels', 1, 'local_o365');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_GROUPCHANNELS));
        set_config('courseusersyncdirection', COURSE_USER_SYNC_DIRECTION_TEAMS_TO_MOODLE, 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_GROUPCHANNELS));

        set_config('team_type', 'custom', 'local_o365');
        set_config('team_type_custom_id', '', 'local_o365');
        set_config('education_license_cached', 1, 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_TEAMTEMPLATE));
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_EDUCATIONCLASS));
        set_config('team_type_custom_id', 'template1', 'local_o365');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_TEAMTEMPLATE));
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_EDUCATIONCLASS));

        // Once course sync has created education class teams, their members are still synced with another template, which
        // needs the permission of the groups with hidden membership, but not the one to create education class teams.
        set_config('verifysetupresult', 'result', 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_HIDDENGROUPS));
        feature_map::record_education_class_use();
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_EDUCATIONCLASS));
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_HIDDENGROUPS));
        $this->assertEmpty(get_config('local_o365', 'verifysetupresult'));
        set_config('coursesync', 'off', 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_HIDDENGROUPS));
        set_config('coursesync', 'onall', 'local_o365');

        $permissions = feature_map::get_required_permissions([feature_map::FEATURE_EDUCATIONCLASS]);
        $this->assertArrayHasKey('Member.Read.Hidden', $permissions['application']);

        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_REPOSITORY));
        $DB->insert_record('repository', (object) ['type' => 'office365', 'visible' => 0, 'sortorder' => 99]);
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_REPOSITORY));
    }

    /**
     * The OneNote section of the Microsoft block opens the user's notebook once the block is added to a page.
     *
     * @return void
     * @covers ::is_feature_in_use
     */
    public function test_onenote_in_microsoft_block(): void {
        global $DB;
        $this->resetAfterTest();
        if (
            \core_component::get_component_directory('local_onenote') === null ||
            \core_component::get_component_directory('block_microsoft') === null
        ) {
            $this->markTestSkipped('The OneNote API plugin or the Microsoft block is not installed.');
        }
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('settings_showonenotenotebook', 1, 'block_microsoft');
        $DB->delete_records('block_instances', ['blockname' => 'microsoft']);
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_ONENOTE));

        $this->getDataGenerator()->create_block('microsoft');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_ONENOTE));

        // A block disabled in Manage blocks keeps its instances, but is not shown.
        $DB->set_field('block', 'visible', 0, ['name' => 'microsoft']);
        \core_plugin_manager::reset_caches();
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_ONENOTE));
        $DB->set_field('block', 'visible', 1, ['name' => 'microsoft']);
        \core_plugin_manager::reset_caches();
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_ONENOTE));

        set_config('settings_showonenotenotebook', 0, 'block_microsoft');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_ONENOTE));
    }

    /**
     * The Teams app is in use with course sync once its ID is set, or once its manifest is downloaded, as the Moodle app ID
     * setting then looks the app up in the app catalog.
     *
     * @return void
     * @covers ::is_feature_in_use
     */
    public function test_teams_app_in_use(): void {
        $this->resetAfterTest();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        set_config('coursesync', 'onall', 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_TEAMSAPP));

        set_config('manifest_downloaded', 1, 'local_o365');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_TEAMSAPP));

        set_config('manifest_downloaded', 0, 'local_o365');
        set_config('moodle_app_id', 'app1', 'local_o365');
        $this->assertTrue(feature_map::is_feature_in_use(feature_map::FEATURE_TEAMSAPP));

        set_config('coursesync', 'off', 'local_o365');
        set_config('manifest_downloaded', 1, 'local_o365');
        $this->assertFalse(feature_map::is_feature_in_use(feature_map::FEATURE_TEAMSAPP));
    }
}
