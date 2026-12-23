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
 * The Microsoft Graph permissions each feature of the plugins needs.
 *
 * @package local_o365
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2026 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace local_o365\permissions;

use core_plugin_manager;
use local_o365\feature\calsync\autosubscribe;
use local_o365\feature\courserequest\main as courserequest;
use local_o365\feature\coursesync\groupchannels;
use local_o365\feature\usersync\main as usersync;
use local_o365\utils;

/**
 * The Microsoft Graph permissions each feature of the plugins needs.
 *
 * This is the single source of truth for the permissions the app registration needs: the permissions that Verify setup
 * checks, the ones listed on the App permissions page, and the ones in the generated app registration script all come from
 * the features here.
 */
class feature_map {
    /** @var string Sign-in with OpenID Connect (SSO), which every site needs. */
    public const FEATURE_SSO = 'sso';

    /** @var string The connection of local_o365 to Microsoft Graph, which all the other features need. */
    public const FEATURE_INTEGRATION = 'integration';

    /** @var string User sync. */
    public const FEATURE_USERSYNC = 'usersync';

    /** @var string Assigning synced users to the app. */
    public const FEATURE_APPASSIGN = 'appassign';

    /** @var string User sync limited by Microsoft 365 groups whose membership is hidden. */
    public const FEATURE_HIDDENGROUPS = 'hiddengroups';

    /** @var string Timezone sync. */
    public const FEATURE_TIMEZONESYNC = 'timezonesync';

    /** @var string The teams of the user in a profile field, from the field mapping of the OpenID Connect plugin. */
    public const FEATURE_TEAMSFIELD = 'teamsfield';

    /** @var string Course requests from Teams, from the Microsoft block. */
    public const FEATURE_COURSEREQUEST = 'courserequest';

    /** @var string Course sync to Microsoft 365 groups and Teams. */
    public const FEATURE_COURSESYNC = 'coursesync';

    /** @var string The Moodle app installed in course Teams. */
    public const FEATURE_TEAMSAPP = 'teamsapp';

    /** @var string A channel in the course Team for each Moodle group. */
    public const FEATURE_GROUPCHANNELS = 'groupchannels';

    /** @var string Course Teams created from a custom team template. */
    public const FEATURE_TEAMTEMPLATE = 'teamtemplate';

    /** @var string Course Teams created as education class teams. */
    public const FEATURE_EDUCATIONCLASS = 'educationclass';

    /** @var string School Data Sync. */
    public const FEATURE_SDS = 'sds';

    /** @var string Cohort sync and system role sync from Microsoft 365 groups. */
    public const FEATURE_COHORTSYNC = 'cohortsync';

    /** @var string Calendar sync with Outlook. */
    public const FEATURE_CALENDARSYNC = 'calendarsync';

    /** @var string The Microsoft 365 repository. */
    public const FEATURE_REPOSITORY = 'repository';

    /** @var string OneNote assignment submissions and feedback. */
    public const FEATURE_ONENOTE = 'onenote';

    /**
     * @var array The local_o365 settings that turn features on or off, so a change to them changes the permissions that
     *            Verify setup checks.
     */
    public const FEATURE_SETTINGS = [
        'calendarsyncused',
        'calsyncsubscribemode',
        'courserequestused',
        'coursesync',
        'coursesyncgroupchannels',
        'courseusersyncdirection',
        'educationclassused',
        'manifest_downloaded',
        'moodle_app_id',
        'permissionsfeatures',
        'rolesync_groupmap',
        'sdsprofilesync',
        'sdsschools',
        'team_type',
        'team_type_custom_id',
        'usersync',
        'usersynccreationrestrictionhidden',
        'usersyncgroupfilterhidden',
    ];

    /**
     * @var array The local_o365 settings that record whether a group used by user sync has hidden membership. They are set
     *            from the groups in Microsoft 365 when the user sync group filter or the user creation restriction is saved.
     */
    public const HIDDEN_GROUPS_SETTINGS = ['usersyncgroupfilterhidden', 'usersynccreationrestrictionhidden'];

    /** @var string The app ID of Microsoft Graph. */
    public const GRAPH_APP_ID = '00000003-0000-0000-c000-000000000000';

    /** @var array Application permissions that are accepted instead of a required one, as they allow at least as much. */
    private const APPLICATION_ALTERNATIVES = [
        'AppCatalog.Read.All' => ['AppCatalog.ReadWrite.All'],
        'Channel.ReadBasic.All' => ['ChannelSettings.Read.All', 'ChannelSettings.ReadWrite.All'],
        'Directory.Read.All' => ['Directory.ReadWrite.All'],
        'EduRoster.Read.All' => ['EduRoster.ReadWrite.All'],
        'MailboxSettings.Read' => ['MailboxSettings.ReadWrite'],
        'Team.ReadBasic.All' => ['TeamSettings.Read.All', 'TeamSettings.ReadWrite.All'],
        'User.Read.All' => ['User.ReadWrite.All'],
    ];

    /** @var array Delegated permissions that are accepted instead of a required one, as they allow at least as much. */
    private const DELEGATED_ALTERNATIVES = [
        'Domain.Read.All' => ['Domain.ReadWrite.All', 'Directory.Read.All'],
        'Sites.Read.All' => ['Sites.ReadWrite.All'],
    ];

    /**
     * Get the features and the permissions each one needs.
     *
     * Each feature has these keys:
     * - application: the application permissions it needs.
     * - delegated: the delegated permissions it needs.
     * - requires: the features it only works with, whose permissions it needs too.
     * - alwayson: whether every site needs it.
     *
     * @return array The features, by key, in the order they are shown.
     */
    public static function get_features(): array {
        return [
            self::FEATURE_SSO => [
                'application' => [],
                'delegated' => ['openid', 'profile', 'email', 'offline_access', 'User.Read'],
                'requires' => [],
                'alwayson' => true,
            ],
            self::FEATURE_INTEGRATION => [
                'application' => ['User.Read.All', 'Directory.Read.All'],
                'delegated' => ['Domain.Read.All'],
                'requires' => [],
                'alwayson' => false,
            ],
            self::FEATURE_USERSYNC => [
                'application' => ['User.Read.All'],
                'delegated' => [],
                'requires' => [self::FEATURE_INTEGRATION],
                'alwayson' => false,
            ],
            self::FEATURE_APPASSIGN => [
                'application' => ['AppRoleAssignment.ReadWrite.All'],
                'delegated' => [],
                'requires' => [self::FEATURE_USERSYNC],
                'alwayson' => false,
            ],
            self::FEATURE_HIDDENGROUPS => [
                // Used by user sync for its group settings, and by course sync for the education class teams it created.
                'application' => ['Member.Read.Hidden'],
                'delegated' => [],
                'requires' => [self::FEATURE_INTEGRATION],
                'alwayson' => false,
            ],
            self::FEATURE_TIMEZONESYNC => [
                'application' => ['MailboxSettings.Read'],
                'delegated' => [],
                'requires' => [self::FEATURE_INTEGRATION],
                'alwayson' => false,
            ],
            self::FEATURE_TEAMSFIELD => [
                'application' => ['Team.ReadBasic.All'],
                'delegated' => [],
                'requires' => [self::FEATURE_INTEGRATION],
                'alwayson' => false,
            ],
            self::FEATURE_COURSEREQUEST => [
                // A team requested can be an education class team, which has hidden membership, and approving the request
                // enrols its members.
                'application' => ['Team.ReadBasic.All', 'Member.Read.Hidden'],
                'delegated' => [],
                'requires' => [self::FEATURE_INTEGRATION],
                'alwayson' => false,
            ],
            self::FEATURE_COURSESYNC => [
                'application' => ['Group.ReadWrite.All', 'Team.Create', 'TeamMember.ReadWrite.All', 'TeamSettings.ReadWrite.All'],
                'delegated' => [],
                'requires' => [self::FEATURE_INTEGRATION],
                'alwayson' => false,
            ],
            self::FEATURE_TEAMSAPP => [
                'application' => [
                    'AppCatalog.Read.All',
                    'Channel.ReadBasic.All',
                    'TeamsAppInstallation.ReadWriteForTeam.All',
                    'TeamsTab.Create',
                ],
                'delegated' => [],
                'requires' => [self::FEATURE_COURSESYNC],
                'alwayson' => false,
            ],
            self::FEATURE_GROUPCHANNELS => [
                'application' => ['Channel.Create', 'ChannelMember.ReadWrite.All'],
                'delegated' => [],
                'requires' => [self::FEATURE_COURSESYNC],
                'alwayson' => false,
            ],
            self::FEATURE_TEAMTEMPLATE => [
                'application' => ['TeamTemplates.Read.All'],
                'delegated' => [],
                'requires' => [self::FEATURE_COURSESYNC],
                'alwayson' => false,
            ],
            self::FEATURE_EDUCATIONCLASS => [
                // Education class groups have hidden membership, and course sync reads their members.
                'application' => ['EduRoster.ReadWrite.All', 'Member.Read.Hidden'],
                'delegated' => [],
                'requires' => [self::FEATURE_COURSESYNC],
                'alwayson' => false,
            ],
            self::FEATURE_SDS => [
                // School Data Sync only reads the school roster, including the members of its classes, through the education
                // API, which doesn't need the permission of the groups with hidden membership.
                'application' => ['EduRoster.Read.All'],
                'delegated' => [],
                'requires' => [self::FEATURE_INTEGRATION],
                'alwayson' => false,
            ],
            self::FEATURE_COHORTSYNC => [
                'application' => ['Directory.Read.All'],
                'delegated' => [],
                'requires' => [self::FEATURE_INTEGRATION],
                'alwayson' => false,
            ],
            self::FEATURE_CALENDARSYNC => [
                'application' => ['Calendars.ReadWrite'],
                'delegated' => ['Calendars.ReadWrite', 'Group.ReadWrite.All'],
                'requires' => [self::FEATURE_INTEGRATION],
                'alwayson' => false,
            ],
            self::FEATURE_REPOSITORY => [
                'application' => [],
                'delegated' => ['Files.ReadWrite.All', 'Sites.Read.All'],
                'requires' => [self::FEATURE_INTEGRATION],
                'alwayson' => false,
            ],
            self::FEATURE_ONENOTE => [
                'application' => [],
                'delegated' => ['Notes.ReadWrite.All'],
                'requires' => [self::FEATURE_INTEGRATION],
                'alwayson' => false,
            ],
        ];
    }

    /**
     * Add the features that the given features need to work, and the features every site needs.
     *
     * @param array $features Feature keys.
     * @return array The feature keys, with the features they need, in the order of get_features().
     */
    public static function expand_features(array $features): array {
        $allfeatures = self::get_features();
        $selected = [];
        $pending = array_values($features);
        foreach ($allfeatures as $key => $feature) {
            if ($feature['alwayson']) {
                $pending[] = $key;
            }
        }

        while ($pending) {
            $key = array_shift($pending);
            if (!isset($allfeatures[$key]) || isset($selected[$key])) {
                continue;
            }

            $selected[$key] = true;
            foreach ($allfeatures[$key]['requires'] as $requiredkey) {
                $pending[] = $requiredkey;
            }
        }

        return array_values(array_filter(array_keys($allfeatures), function ($key) use ($selected) {
            return isset($selected[$key]);
        }));
    }

    /**
     * Get all the features a feature needs to work, including the ones that those features need.
     *
     * @param string $feature The feature key.
     * @return array The keys of the features it needs, in the order of get_features().
     */
    public static function get_all_requirements(string $feature): array {
        $allfeatures = self::get_features();
        $required = [];
        $pending = $allfeatures[$feature]['requires'] ?? [];
        while ($pending) {
            $key = array_shift($pending);
            if (!isset($allfeatures[$key]) || isset($required[$key])) {
                continue;
            }

            $required[$key] = true;
            foreach ($allfeatures[$key]['requires'] as $requiredkey) {
                $pending[] = $requiredkey;
            }
        }

        return array_values(array_filter(array_keys($allfeatures), function ($key) use ($required) {
            return isset($required[$key]);
        }));
    }

    /**
     * Keep only the chosen features whose required features are chosen too, and add the features every site needs.
     *
     * This is the opposite of expand_features(): a feature can't be chosen without the features it needs, as on the
     * App permissions page, where it can't be ticked until they are.
     *
     * @param array $features Feature keys.
     * @return array The feature keys, in the order of get_features().
     */
    public static function filter_features(array $features): array {
        $kept = [];
        foreach (self::get_features() as $key => $feature) {
            if ($feature['alwayson']) {
                $kept[] = $key;
            } else if (in_array($key, $features, true) && !array_diff(self::get_all_requirements($key), $features)) {
                $kept[] = $key;
            }
        }

        return $kept;
    }

    /**
     * Get the permissions that the given features need, with the features that need each one.
     *
     * @param array $features Feature keys. The features they need, and the features every site needs, are added.
     * @return array With keys "application" and "delegated", each a list of permission => the keys of the features that
     *               need it, sorted by permission name.
     */
    public static function get_permissions_by_feature(array $features): array {
        $allfeatures = self::get_features();
        $permissions = ['application' => [], 'delegated' => []];
        foreach (self::expand_features($features) as $key) {
            foreach (array_keys($permissions) as $type) {
                foreach ($allfeatures[$key][$type] as $permission) {
                    $permissions[$type][$permission][] = $key;
                }
            }
        }

        // A permission is left out when a permission that is accepted instead of it is needed anyway, and the features that
        // need it are added to that permission, so the app is not given two permissions where one is enough.
        $alternatives = ['application' => self::APPLICATION_ALTERNATIVES, 'delegated' => self::DELEGATED_ALTERNATIVES];
        $order = array_flip(array_keys($allfeatures));
        foreach (array_keys($permissions) as $type) {
            foreach (array_keys($permissions[$type]) as $permission) {
                foreach ($alternatives[$type][$permission] ?? [] as $alternative) {
                    if (isset($permissions[$type][$alternative])) {
                        $keys = array_unique(array_merge($permissions[$type][$alternative], $permissions[$type][$permission]));
                        usort($keys, fn($a, $b) => $order[$a] <=> $order[$b]);
                        $permissions[$type][$alternative] = $keys;
                        unset($permissions[$type][$permission]);
                        break;
                    }
                }
            }
            ksort($permissions[$type], SORT_STRING | SORT_FLAG_CASE);
        }

        return $permissions;
    }

    /**
     * Get the permissions that the given features need, with the permissions that are accepted instead of each one.
     *
     * @param array $features Feature keys. The features they need, and the features every site needs, are added.
     * @return array With keys "application" and "delegated", each a list of permission => the permissions accepted instead.
     */
    public static function get_required_permissions(array $features): array {
        $alternatives = ['application' => self::APPLICATION_ALTERNATIVES, 'delegated' => self::DELEGATED_ALTERNATIVES];
        $required = [];
        foreach (self::get_permissions_by_feature($features) as $type => $permissions) {
            $required[$type] = [];
            foreach (array_keys($permissions) as $permission) {
                $required[$type][$permission] = $alternatives[$type][$permission] ?? [];
            }
        }

        return $required;
    }

    /**
     * Get the name of a feature.
     *
     * @param string $feature The feature key.
     * @return string
     */
    public static function get_feature_name(string $feature): string {
        return get_string('permissions_feature_' . $feature, 'local_o365');
    }

    /**
     * Get the description of a feature: what it does, at a high level.
     *
     * @param string $feature The feature key.
     * @return string
     */
    public static function get_feature_description(string $feature): string {
        return get_string('permissions_feature_' . $feature . '_desc', 'local_o365');
    }

    /**
     * Add the features that need each missing permission to its description, for the features the site uses.
     *
     * @param array $missing The missing permissions, with their descriptions as the values.
     * @param string $type The type of the permissions: "application" or "delegated".
     * @param array|null $features The features whose permissions were checked, or null for the features the site uses now.
     * @return array The missing permissions, with the features that need each one added to its description.
     */
    public static function describe_missing_permissions(array $missing, string $type, ?array $features = null): array {
        $permissions = self::get_permissions_by_feature($features ?? self::get_features_to_check())[$type] ?? [];
        foreach ($missing as $permission => $description) {
            if (empty($permissions[$permission])) {
                continue;
            }

            $names = array_map([self::class, 'get_feature_name'], $permissions[$permission]);
            $missing[$permission] = get_string(
                'permissions_neededfor',
                'local_o365',
                (object) ['description' => $description, 'features' => implode(', ', $names)]
            );
        }

        return $missing;
    }

    /**
     * Get the features whose permissions Verify setup checks: the ones the site uses, according to its settings, and the ones
     * the site admin saved on the App permissions page.
     *
     * @return array The feature keys, with the features they need and the features every site needs.
     */
    public static function get_features_to_check(): array {
        return self::expand_features(array_merge(self::get_features_in_use(), self::get_saved_features()));
    }

    /**
     * Get the features that the site admin saved on the App permissions page, in addition to the ones found from the settings.
     *
     * @return array Feature keys.
     */
    public static function get_saved_features(): array {
        $value = (string) get_config('local_o365', 'permissionsfeatures');
        if ($value === '') {
            return [];
        }

        return array_values(array_intersect(array_keys(self::get_features()), array_map('trim', explode(',', $value))));
    }

    /**
     * Save the features that the site admin chose on the App permissions page, so that Verify setup checks their permissions.
     *
     * Only the chosen features that are not found from the settings are saved. A feature that is found from the settings is
     * checked anyway, and is no longer checked once it is turned off, as it is not kept in the saved features.
     *
     * @param array $features Feature keys. Features whose required features are not chosen are left out.
     */
    public static function save_features(array $features): void {
        $features = array_values(array_diff(self::filter_features($features), self::get_features_in_use()));
        self::set_logged_config('permissionsfeatures', implode(',', $features));
    }

    /**
     * Whether any of the groups, as returned by Microsoft Graph, has hidden membership.
     *
     * @param array $groups Groups, each an array of its properties, or null for a group that was not found.
     * @return bool
     */
    public static function has_hidden_membership(array $groups): bool {
        foreach ($groups as $group) {
            if (is_array($group) && strcasecmp((string) ($group['visibility'] ?? ''), 'HiddenMembership') === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Record whether the groups of a user sync group setting have hidden membership.
     *
     * @param string $name One of {@see self::HIDDEN_GROUPS_SETTINGS}.
     * @param bool $hidden Whether any of the groups has hidden membership.
     */
    public static function set_hidden_groups(string $name, bool $hidden): void {
        if ((bool) get_config('local_o365', $name) === $hidden) {
            return;
        }

        self::set_logged_config($name, $hidden ? '1' : '0');
    }

    /**
     * Set a local_o365 setting and add the change to the config log, so that the observer of config changes clears the Verify
     * setup result when the permissions to check change.
     *
     * @param string $name The setting name.
     * @param string $value The new value.
     */
    private static function set_logged_config(string $name, string $value): void {
        $oldvalue = get_config('local_o365', $name);
        if ((string) $oldvalue === $value) {
            return;
        }

        set_config($name, $value, 'local_o365');
        add_to_config_log($name, $oldvalue === false ? null : $oldvalue, $value, 'local_o365');
    }

    /**
     * Get the features that the site uses, according to its settings.
     *
     * @return array The feature keys, with the features they need and the features every site needs.
     */
    public static function get_features_in_use(): array {
        $features = [];
        foreach (array_keys(self::get_features()) as $key) {
            if (self::is_feature_in_use($key)) {
                $features[] = $key;
            }
        }

        return self::expand_features($features);
    }

    /**
     * Whether the site uses a feature, according to its settings.
     *
     * @param string $feature The feature key.
     * @return bool
     */
    public static function is_feature_in_use(string $feature): bool {
        global $CFG, $DB;

        $config = get_config('local_o365');
        $usersync = self::get_usersync_options($config->usersync ?? '');
        $coursesync = in_array($config->coursesync ?? '', ['onall', 'oncustom'], true);
        $teamtype = (string) ($config->team_type ?? '');
        $customtemplateid = trim((string) ($config->team_type_custom_id ?? ''));

        // The features other than sign-in use Microsoft Graph, so they are only in use once the site is connected to it. A site
        // that only uses sign-in doesn't need their permissions, even if some of their settings are on. They are all disabled
        // for Microsoft Entra External ID.
        $apptokens = !empty($config->apptokens) ? unserialize_array($config->apptokens) : [];
        $connected = utils::is_configured_apponlyaccess() || !empty($apptokens) || !empty($config->verifysetupresult);
        if ((!$connected || utils::is_disabled_for_idp_type()) && $feature !== self::FEATURE_SSO) {
            return false;
        }

        switch ($feature) {
            case self::FEATURE_SSO:
                return true;
            case self::FEATURE_INTEGRATION:
                // The site has been connected to Microsoft Graph in the Setup page.
                return true;
            case self::FEATURE_USERSYNC:
                // The options that only apply when users sign in don't run the user sync tasks.
                return self::is_usersync_task_enabled($usersync);
            case self::FEATURE_APPASSIGN:
                return isset($usersync['appassign']);
            case self::FEATURE_HIDDENGROUPS:
                // Whether a group has hidden membership is found from the groups in Microsoft 365 when the user sync group
                // settings are saved. A group whose membership is hidden later is only found when the settings are saved again.
                // The group filter is used by the user sync tasks, and the user creation restriction only when users are
                // created. Course sync keeps syncing the members of the education class teams it created, whose membership is
                // hidden, whatever team template is chosen later.
                return (self::is_usersync_task_enabled($usersync) && !empty($config->usersyncgroupfilterhidden))
                    || (isset($usersync['create']) && !empty($config->usersynccreationrestrictionhidden))
                    || ($coursesync && !empty($config->educationclassused));
            case self::FEATURE_TIMEZONESYNC:
                return isset($usersync['tzsync']) || isset($usersync['tzsynconlogin']);
            case self::FEATURE_TEAMSFIELD:
                // A mapping left over from a profile field that was deleted is not used.
                require_once($CFG->dirroot . '/auth/oidc/lib.php');
                $fields = auth_oidc_get_all_user_fields();
                foreach ((array) get_config('auth_oidc') as $name => $value) {
                    if (
                        strpos($name, 'field_map_') === 0 && $value === 'teams'
                        && in_array(substr($name, strlen('field_map_')), $fields, true)
                    ) {
                        return true;
                    }
                }

                return false;
            case self::FEATURE_COURSEREQUEST:
                // The page to request a course from a team can be opened when course requests are enabled in Moodle, whether
                // or not the Microsoft block links to it. It is only in use once a user has opened it, as it lists their teams.
                // Approving a request reads the members of its team, so the requests still pending need it even once course
                // requests are disabled.
                $pending = ['requeststatus' => courserequest::COURSE_REQUEST_STATUS_PENDING];
                return (!empty($CFG->enablecourserequests)
                        && (!empty($config->courserequestused) || $DB->record_exists('local_o365_course_request', [])))
                    || $DB->record_exists('local_o365_course_request', $pending);
            case self::FEATURE_COURSESYNC:
                return $coursesync;
            case self::FEATURE_TEAMSAPP:
                // Once the Teams app manifest is downloaded, the Moodle app ID setting looks the app up in the app catalog.
                return $coursesync && (!empty($config->moodle_app_id) || !empty($config->manifest_downloaded));
            case self::FEATURE_GROUPCHANNELS:
                // Channels are not created when users are synced from Teams to Moodle.
                return groupchannels::is_enabled();
            case self::FEATURE_TEAMTEMPLATE:
                return $coursesync && $teamtype === 'custom' && $customtemplateid !== '';
            case self::FEATURE_EDUCATIONCLASS:
                // Without a team type, or with a custom template that is not set, course sync uses education class teams when
                // the tenant has an education licence. The education class teams already created only need the permission of
                // the groups with hidden membership once another template is chosen.
                $default = $teamtype === '' || ($teamtype === 'custom' && $customtemplateid === '');
                return $coursesync
                    && ($teamtype === 'educationClass' || ($default && !empty($config->education_license_cached)));
            case self::FEATURE_SDS:
                return !empty($config->sdsschools) || !empty($config->sdsprofilesync);
            case self::FEATURE_COHORTSYNC:
                return !empty($config->rolesync_groupmap)
                    || $DB->record_exists('local_o365_objects', ['type' => 'group', 'subtype' => 'cohort']);
            case self::FEATURE_CALENDARSYNC:
                // Users can turn on Outlook calendar sync without subscribing to a Moodle calendar yet, and their calendar
                // settings page lists their Outlook calendars before they save anything.
                return ($config->calsyncsubscribemode ?? '') === autosubscribe::MODE_OPTOUT
                    || !empty($config->calendarsyncused)
                    || $DB->record_exists('local_o365_calsub', [])
                    || $DB->record_exists('local_o365_calsettings', []);
            case self::FEATURE_REPOSITORY:
                // A repository that is enabled but hidden still serves the files already added from it.
                return $DB->record_exists('repository', ['type' => 'office365']);
            case self::FEATURE_ONENOTE:
                // A setting from earlier releases, no longer shown but still honoured by the OneNote plugins, turns off the
                // Microsoft 365 OneNote integration, and then nothing uses OneNote through Microsoft Graph.
                if (!empty($config->onenote)) {
                    return false;
                }

                // The OneNote section of the Microsoft block opens the user's Moodle notebook, once the block is added to a page.
                if (
                    \core_component::get_component_directory('local_onenote') !== null
                    && self::is_plugin_enabled('block_microsoft')
                    && !empty(get_config('block_microsoft', 'settings_showonenotenotebook'))
                    && $DB->record_exists('block_instances', ['blockname' => 'microsoft'])
                ) {
                    return true;
                }

                // The OneNote assignment plugins are enabled when they are installed, so the feature is only in use once an
                // assignment uses one of them.
                $select = 'plugin = :plugin AND subtype = :subtype AND name = :name AND ' . $DB->sql_compare_text('value') .
                    ' = :value';
                foreach (['assignsubmission', 'assignfeedback'] as $subtype) {
                    $params = ['plugin' => 'onenote', 'subtype' => $subtype, 'name' => 'enabled', 'value' => '1'];
                    if (
                        self::is_plugin_enabled($subtype . '_onenote')
                        && $DB->record_exists_select('assign_plugin_config', $select, $params)
                    ) {
                        return true;
                    }
                }

                return false;
            default:
                return false;
        }
    }

    /**
     * Whether a user sync task runs: the user sync task, or the task that suspends the users who are not in the user sync group.
     *
     * @param array $options The user sync options that are on, as keys.
     * @return bool
     */
    private static function is_usersync_task_enabled(array $options): bool {
        return usersync::is_enabled() || isset($options['groupsyncsuspend']);
    }

    /**
     * Record that a user has opened the page to request a course from a team, as the page needs a permission to list their
     * teams before any course can be requested.
     *
     * @return void
     */
    public static function record_course_request_use(): void {
        if (empty(get_config('local_o365', 'courserequestused'))) {
            self::set_logged_config('courserequestused', '1');
        }
    }

    /**
     * Record that course sync has created an education class team, as course sync then reads the members of a group with
     * hidden membership, whatever team template is chosen later, which needs the permission of the groups with hidden
     * membership.
     *
     * @return void
     */
    public static function record_education_class_use(): void {
        if (empty(get_config('local_o365', 'educationclassused'))) {
            self::set_logged_config('educationclassused', '1');
        }
    }

    /**
     * Record that a user has opened their Outlook calendar settings page, as the page needs a permission to list their Outlook
     * calendars before any calendar sync setting can be saved.
     *
     * @return void
     */
    public static function record_calendar_sync_use(): void {
        if (empty(get_config('local_o365', 'calendarsyncused'))) {
            self::set_logged_config('calendarsyncused', '1');
        }
    }

    /**
     * Get the user sync options that are on.
     *
     * @param string $value The value of the usersync setting, a comma-separated list of options.
     * @return array The options that are on, as keys.
     */
    private static function get_usersync_options(string $value): array {
        $options = [];
        foreach (explode(',', $value) as $option) {
            $option = trim($option);
            if ($option !== '') {
                $options[$option] = true;
            }
        }

        return $options;
    }

    /**
     * Whether a plugin is installed and enabled.
     *
     * @param string $component The frankenstyle name of the plugin.
     * @return bool
     */
    private static function is_plugin_enabled(string $component): bool {
        $plugininfo = core_plugin_manager::instance()->get_plugin_info($component);

        return $plugininfo !== null && $plugininfo->is_enabled() !== false;
    }
}
