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
 * Plugin upgrade script.
 *
 * @package local_o365
 * @author James McQuillan <james.mcquillan@remote-learner.net>
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2014 onwards Microsoft, Inc. (http://microsoft.com/)
 */

use local_o365\utils;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/local/o365/lib.php');
require_once($CFG->dirroot . '/auth/oidc/lib.php');

/**
 * Update plugin.
 *
 * @param int $oldversion the version we are upgrading from
 * @return bool result
 */
function xmldb_local_o365_upgrade($oldversion) {
    global $DB, $USER, $SITE;

    $dbman = $DB->get_manager();

    if ($oldversion < 2014111700) {
        if (!$dbman->table_exists('local_o365_token')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_o365_token');
        }

        upgrade_plugin_savepoint(true, 2014111700, 'local', 'o365');
    }

    if ($oldversion < 2014111702) {
        if (!$dbman->table_exists('local_o365_calsub')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_o365_calsub');
        }

        if (!$dbman->table_exists('local_o365_calidmap')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_o365_calidmap');
        }

        upgrade_plugin_savepoint(true, 2014111702, 'local', 'o365');
    }

    if ($oldversion < 2014111703) {
        $table = new xmldb_table('local_o365_calidmap');
        $field = new xmldb_field('outlookeventid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'eventid');
        $dbman->change_field_type($table, $field);
        upgrade_plugin_savepoint(true, 2014111703, 'local', 'o365');
    }

    if ($oldversion < 2014111707) {
        if (!$dbman->table_exists('local_o365_cronqueue')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_o365_cronqueue');
        }

        upgrade_plugin_savepoint(true, 2014111707, 'local', 'o365');
    }

    if ($oldversion < 2014111710) {
        if (!$dbman->table_exists('local_o365_coursespsite')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_o365_coursespsite');
        }

        if (!$dbman->table_exists('local_o365_spgroupdata')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_o365_spgroupdata');
        }

        if (!$dbman->table_exists('local_o365_aaduserdata')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_o365_aaduserdata');
        }

        upgrade_plugin_savepoint(true, 2014111710, 'local', 'o365');
    }

    if ($oldversion < 2014111711) {
        $table = new xmldb_table('local_o365_spgroupdata');
        $field = new xmldb_field('permtype', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'grouptitle');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2014111711, 'local', 'o365');
    }

    if ($oldversion < 2014111715) {
        if (!$dbman->table_exists('local_o365_spgroupassign')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_o365_spgroupassign');
        }

        upgrade_plugin_savepoint(true, 2014111715, 'local', 'o365');
    }

    if ($oldversion < 2014111716) {
        // Drop old index.
        $table = new xmldb_table('local_o365_token');
        $index = new xmldb_index('usrresscp', XMLDB_INDEX_NOTUNIQUE, ['user_id', 'resource', 'scope']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Lengthen field.
        $table = new xmldb_table('local_o365_token');
        $field = new xmldb_field('scope', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'user_id');
        $dbman->change_field_type($table, $field);

        // Create new index.
        $table = new xmldb_table('local_o365_token');
        $index = new xmldb_index('usrres', XMLDB_INDEX_NOTUNIQUE, ['user_id', 'resource']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2014111716, 'local', 'o365');
    }

    if ($oldversion < 2015012702) {
        // Migrate settings.
        $config = get_config('local_o365');
        if (empty($config->sharepointlink) && isset($config->tenant) && isset($config->parentsiteuri)) {
            $sharepointlink = 'https://' . $config->tenant . '.sharepoint.com/' . $config->parentsiteuri;
            add_to_config_log('sharepointlink', '', $sharepointlink, 'local_o365');
            set_config('sharepointlink', $sharepointlink, 'local_o365');
        }

        upgrade_plugin_savepoint(true, 2015012702, 'local', 'o365');
    }

    if ($oldversion < 2015012704) {
        $config = get_config('local_o365');
        if (!empty($config->tenant)) {
            $existingaadtenantsetting = get_config('local_o365', 'aadtenant');
            if ($existingaadtenantsetting != $config->tenant . '.onmicrosoft.com') {
                add_to_config_log('aadtenant', $existingaadtenantsetting, $config->tenant . '.onmicrosoft.com', 'local_o365');
            }

            set_config('aadtenant', $config->tenant . '.onmicrosoft.com', 'local_o365');
            $existingobdurlsetting = get_config('local_o365', 'odburl');
            if ($existingobdurlsetting != $config->tenant . '-my.sharepoint.com') {
                add_to_config_log('odburl', $existingobdurlsetting, $config->tenant . '-my.sharepoint.com', 'local_o365');
            }

            set_config('odburl', $config->tenant . '-my.sharepoint.com', 'local_o365');
        }

        upgrade_plugin_savepoint(true, 2015012704, 'local', 'o365');
    }

    if ($oldversion < 2015012707) {
        $table = new xmldb_table('local_o365_calsub');
        $field = new xmldb_field('o365calid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'caltypeid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('syncbehav', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'o365calid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2015012707, 'local', 'o365');
    }

    if ($oldversion < 2015012708) {
        $table = new xmldb_table('local_o365_calidmap');
        $field = new xmldb_field('origin', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'outlookeventid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $idmaps = $DB->get_recordset('local_o365_calidmap');
        foreach ($idmaps as $idmap) {
            $newidmap = new \stdClass();
            $newidmap->id = $idmap->id;
            if (empty($idmap->origin)) {
                $newidmap->origin = 'moodle';
                $DB->update_record('local_o365_calidmap', $newidmap);
            }
        }

        $idmaps->close();

        upgrade_plugin_savepoint(true, 2015012708, 'local', 'o365');
    }

    if ($oldversion < 2015012709) {
        $table = new xmldb_table('local_o365_calidmap');
        $field = new xmldb_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'origin');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('local_o365_calsub');
        $field = new xmldb_field('isprimary', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'o365calid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Update the calidmap with the user id of the user who created the event. Before multi-cal syncing, the o365 event was
        // always created in the calendar of the event creating user (with others as attendees).
        $sql = 'SELECT idmap.id as idmapid,
                       ev.userid as eventuserid
                  FROM {local_o365_calidmap} idmap
                  JOIN {event} ev ON idmap.eventid = ev.id';
        $idmaps = $DB->get_recordset_sql($sql);
        foreach ($idmaps as $idmap) {
            $newidmap = new \stdClass();
            if (empty($idmap->userid)) {
                $newidmap->id = $idmap->idmapid;
                $newidmap->userid = $idmap->eventuserid;
                $DB->update_record('local_o365_calidmap', $newidmap);
            }
        }

        $idmaps->close();

        upgrade_plugin_savepoint(true, 2015012709, 'local', 'o365');
    }

    if ($oldversion < 2015012710) {
        $calsubs = $DB->get_recordset('local_o365_calsub');
        foreach ($calsubs as $i => $calsub) {
            if (empty($calsub->syncbehav)) {
                $newcalsub = new \stdClass();
                $newcalsub->id = $calsub->id;
                $newcalsub->syncbehav = 'out';
                $DB->update_record('local_o365_calsub', $newcalsub);
            }
        }

        $calsubs->close();
        upgrade_plugin_savepoint(true, 2015012710, 'local', 'o365');
    }

    if ($oldversion < 2015012712) {
        // Lengthen field.
        $table = new xmldb_table('local_o365_token');
        $field = new xmldb_field('scope', XMLDB_TYPE_TEXT, null, null, null, null, null, 'user_id');
        $dbman->change_field_type($table, $field);
        upgrade_plugin_savepoint(true, 2015012712, 'local', 'o365');
    }

    if ($oldversion < 2015012713) {
        if (!$dbman->table_exists('local_o365_objects')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_o365_objects');
        }

        upgrade_plugin_savepoint(true, 2015012713, 'local', 'o365');
    }

    if ($oldversion < 2015012714) {
        $table = new xmldb_table('local_o365_objects');
        $field = new xmldb_field('subtype', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'type');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2015012714, 'local', 'o365');
    }

    if ($oldversion < 2015012715) {
        // Lengthen field.
        $table = new xmldb_table('local_o365_token');
        $field = new xmldb_field('scope', XMLDB_TYPE_TEXT, null, null, null, null, null, 'user_id');
        $dbman->change_field_type($table, $field);
        upgrade_plugin_savepoint(true, 2015012715, 'local', 'o365');
    }

    if ($oldversion < 2015060102) {
        $usersync = get_config('local_o365', 'aadsync');
        if ($usersync === '1') {
            add_to_config_log('aadsync', '1', 'create', 'local_o365');
            set_config('aadsync', 'create', 'local_o365');
        }

        upgrade_plugin_savepoint(true, 2015060102, 'local', 'o365');
    }

    if ($oldversion < 2015060103) {
        if (!$dbman->table_exists('local_o365_connections')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_o365_connections');
        }

        upgrade_plugin_savepoint(true, 2015060103, 'local', 'o365');
    }

    if ($oldversion < 2015060104) {
        $table = new xmldb_table('local_o365_connections');
        $field = new xmldb_field('uselogin', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'aadupn');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2015060104, 'local', 'o365');
    }

    if ($oldversion < 2015060109) {
        if ($dbman->table_exists('local_o365_aaduserdata')) {
            $now = time();
            $aaduserdatars = $DB->get_recordset('local_o365_aaduserdata');
            foreach ($aaduserdatars as $aaduserdatarec) {
                $objectrec = (object)[
                    'type' => 'user',
                    'subtype' => '',
                    'objectid' => $aaduserdatarec->objectid,
                    'moodleid' => $aaduserdatarec->muserid,
                    'o365name' => $aaduserdatarec->userupn,
                    'timecreated' => $now,
                    'timemodified' => $now,
                ];
                $objectrec->id = $DB->insert_record('local_o365_objects', $objectrec);
                if (!empty($objectrec->id)) {
                    $DB->delete_records('local_o365_aaduserdata', ['id' => $aaduserdatarec->id]);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2015060109, 'local', 'o365');
    }

    if ($oldversion < 2015060111) {
        // Clean up old "calendarsyncin" task record, if present. Replaced by \local_o365\feature\calsync\task\importfromoutlook.
        $conditions = ['component' => 'local_o365', 'classname' => '\local_o365\task\calendarsyncin'];
        $DB->delete_records('task_scheduled', $conditions);
        upgrade_plugin_savepoint(true, 2015060111, 'local', 'o365');
    }

    if ($oldversion < 2015111900.01) {
        $authoidcversion = get_config('auth_oidc', 'version');
        if ($authoidcversion && $authoidcversion < 2020110905) {
            $fieldmapconfig = $DB->get_record('config_plugins', ['plugin' => 'local_o365', 'name' => 'fieldmap']);
            if (empty($fieldmapconfig)) {
                $fieldmapdefault = [
                    'givenName/firstname/always',
                    'surname/lastname/always',
                    'mail/email/always',
                    'city/city/always',
                    'country/country/always',
                    'department/department/always',
                    'preferredLanguage/lang/always',
                ];
                $existingfieldmapsetting = get_config('local_o365', 'fieldmap');
                if ($existingfieldmapsetting != serialize($fieldmapdefault)) {
                    add_to_config_log('fieldmap', $existingfieldmapsetting, serialize($fieldmapdefault), 'local_o365');
                }

                set_config('fieldmap', serialize($fieldmapdefault), 'local_o365');
            }
        }

        upgrade_plugin_savepoint(true, 2015111900.01, 'local', 'o365');
    }

    if ($oldversion < 2015111900.02) {
        $table = new xmldb_table('local_o365_appassign');
        if (!$dbman->table_exists($table)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_o365_appassign');
        }

        upgrade_plugin_savepoint(true, 2015111900.02, 'local', 'o365');
    }

    if ($oldversion < 2015111901.01) {
        $table = new xmldb_table('local_o365_matchqueue');
        if (!$dbman->table_exists($table)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_o365_matchqueue');
        }

        upgrade_plugin_savepoint(true, 2015111901.01, 'local', 'o365');
    }

    if ($oldversion < 2015111901.03) {
        // Create new indexes.
        $table = new xmldb_table('auth_oidc_token');
        $index = new xmldb_index('oidcusername', XMLDB_INDEX_NOTUNIQUE, ['oidcusername']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        $table = new xmldb_table('local_o365_matchqueue');
        $index = new xmldb_index('completed', XMLDB_INDEX_NOTUNIQUE, ['completed']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        $index = new xmldb_index('o365username', XMLDB_INDEX_NOTUNIQUE, ['o365username']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2015111901.03, 'local', 'o365');
    }

    if ($oldversion < 2015111903) {
        $table = new xmldb_table('local_o365_appassign');
        $index = new xmldb_index('userobjectid', XMLDB_INDEX_UNIQUE, ['userobjectid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        $field = new xmldb_field('userobjectid', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'muserid');
        if ($dbman->field_exists($table, $field)) {
            $dbman->drop_field($table, $field);
        }

        $field = new xmldb_field('photoid', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'assigned');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('photoupdated', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'photoid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2015111903, 'local', 'o365');
    }

    if ($oldversion < 2015111905) {
        // Delete custom profile fields for data type o365 and oidc which are no longer used.
        $fields = $DB->get_records_sql("SELECT * FROM {user_info_field} WHERE datatype IN ('o365', 'oidc')");
        foreach ($fields as $field) {
            $DB->delete_records('user_info_data', ['fieldid' => $field->id]);
            $DB->delete_records('user_info_field', ['id' => $field->id]);
        }

        upgrade_plugin_savepoint(true, 2015111905, 'local', 'o365');
    }

    if ($oldversion < 2015111911.01) {
        $table = new xmldb_table('local_o365_appassign');
        $field = new xmldb_field('photoupdated', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'photoid');
        if ($dbman->field_exists($table, $field)) {
            $field->setNotNull(false);
            $dbman->change_field_notnull($table, $field);
        }

        upgrade_plugin_savepoint(true, 2015111911.01, 'local', 'o365');
    }

    if ($oldversion < 2015111913) {
        if (!$dbman->table_exists('local_o365_coursegroupdata')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_o365_coursegroupdata');
        }

        upgrade_plugin_savepoint(true, 2015111913, 'local', 'o365');
    }

    if ($oldversion < 2015111913.02) {
        $config = get_config('local_o365');
        if (!empty($config->creategroups)) {
            $existingcreategroupssetting = get_config('local_o365', 'creategroups');
            if ($existingcreategroupssetting != 'onall') {
                add_to_config_log('creategroups', $existingcreategroupssetting, 'onall', 'local_o365');
            }

            set_config('creategroups', 'onall', 'local_o365');
        }

        upgrade_plugin_savepoint(true, 2015111913.02, 'local', 'o365');
    }

    if ($oldversion < 2015111914.02) {
        // Define field openidconnect to be added to local_o365_matchqueue.
        $table = new xmldb_table('local_o365_matchqueue');
        $field = new xmldb_field('openidconnect', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'o365username');

        // Conditionally launch add field openidconnect.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2015111914.02, 'local', 'o365');
    }

    if ($oldversion < 2015111914.03) {
        // Drop index.
        $table = new xmldb_table('local_o365_token');
        $index = new xmldb_index('user', XMLDB_INDEX_NOTUNIQUE, ['user_id']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        $table = new xmldb_table('local_o365_calsub');
        $index = new xmldb_index('user', XMLDB_INDEX_NOTUNIQUE, ['user_id']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2015111914.03, 'local', 'o365');
    }

    if ($oldversion < 2015111916.01) {
        // Define table local_o365_calsettings to be created.
        $table = new xmldb_table('local_o365_calsettings');

        // Adding fields to table local_o365_calsettings.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('user_id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('o365calid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

        // Adding keys to table local_o365_calsettings.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        // Conditionally launch create table for local_o365_calsettings.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $existingsubsrs = $DB->get_recordset('local_o365_calsub', ['user_id' => $USER->id]);
        if ($existingsubsrs->valid()) {
            // Create new outlook calender with site name.
            $calsync = new \local_o365\feature\calsync\main();
            $sitecalendar = $calsync->create_outlook_calendar($SITE->fullname);

            // Determine outlook calendar setting check.
            $usersetting = $DB->get_record('local_o365_calsettings', ['user_id' => $USER->id]);
            if (empty($usersetting)) {
                $newsetting = [
                        'user_id' => $USER->id,
                        'o365calid' => $sitecalendar['Id'],
                        'timecreated' => time(),
                ];
                $newsetting['id'] = $DB->insert_record('local_o365_calsettings', (object)$newsetting);
            }
        }

        upgrade_plugin_savepoint(true, 2015111916.01, 'local', 'o365');
    }

    if ($oldversion < 2016062000.01) {
        $existingsharepointcourseselectsetting = get_config('local_o365', 'sharepointcourseselect');
        if ($existingsharepointcourseselectsetting != 'off') {
            add_to_config_log('sharepointcourseselect', $existingsharepointcourseselectsetting, 'off', 'local_o365');
        }

        set_config('sharepointcourseselect', 'off', 'local_o365');
        upgrade_plugin_savepoint(true, 2016062000.01, 'local', 'o365');
    }

    if ($oldversion < 2016062000.02) {
        // MSFTMPP-497: new capabilites split from auth_oidc:manageconnection* capabilities.
        if (get_config('local_o365', 'initconnectioncaps') === false) {
            add_to_config_log('initconnectioncaps', '', 'upgraded', 'local_o365');
            set_config('initconnectioncaps', 'upgraded', 'local_o365');
            $caps = [
                'auth/oidc:manageconnection' => ['local/o365:manageconnectionlink', 'local/o365:manageconnectionunlink'],
                'auth/oidc:manageconnectionconnect' => ['local/o365:manageconnectionlink'],
                'auth/oidc:manageconnectiondisconnect' => ['local/o365:manageconnectionunlink'],
            ];
            foreach ($caps as $cap => $addcaps) {
                $roles = get_roles_with_capability($cap, CAP_ALLOW);
                foreach ($roles as $role) {
                    $rolecaps = $DB->get_recordset('role_capabilities', ['roleid' => $role->id, 'capability' => $cap]);
                    foreach ($rolecaps as $rolecap) {
                        $newrolecap = $rolecap;
                        unset($newrolecap->id);
                        foreach ($addcaps as $addcap) {
                            if (
                                !$DB->record_exists(
                                    'role_capabilities',
                                    ['roleid' => $role->id, 'capability' => $addcap, 'contextid' => $newrolecap->contextid]
                                )
                            ) {
                                $newrolecap->capability = $addcap;
                                $DB->insert_record('role_capabilities', $newrolecap);
                            }
                        }
                    }

                    unset($rolecaps);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2016062000.02, 'local', 'o365');
    }

    if ($oldversion < 2016062000.03) {
        if ($dbman->table_exists('local_o365_coursegroupdata')) {
            $table = new xmldb_table('local_o365_coursegroupdata');
            $field = new xmldb_field('classnotebook', XMLDB_TYPE_INTEGER, '1', null, null, null, '0', null);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_plugin_savepoint(true, 2016062000.03, 'local', 'o365');
    }

    if ($oldversion < 2016062001.01) {
        $sharepointcourseselect = get_config('local_o365', 'sharepointcourseselect');
        // Setting value "Off" used to mean "sync all".
        if ($sharepointcourseselect === 'off') {
            add_to_config_log('sharepointcourseselect', 'off', 'onall', 'local_o365');
            set_config('sharepointcourseselect', 'onall', 'local_o365');
        } else if (empty($sharepointcourseselect) || $sharepointcourseselect !== 'oncustom') {
            add_to_config_log('sharepointcourseselect', $sharepointcourseselect, 'none', 'local_o365');
            set_config('sharepointcourseselect', 'none', 'local_o365');
        }

        upgrade_plugin_savepoint(true, 2016062001.01, 'local', 'o365');
    }

    if ($oldversion < 2016062004.01) {
        $enableunifiedapi = get_config('local_o365', 'enableunifiedapi');
        $disablegraphapi = get_config('local_o365', 'disablegraphapi');
        if (empty($enableunifiedapi)) {
            if ($disablegraphapi != 1) {
                add_to_config_log('disablegraphapi', $disablegraphapi, '1', 'local_o365');
            }

            set_config('disablegraphapi', 1, 'local_o365');
        } else {
            if ($disablegraphapi != 0) {
                add_to_config_log('disablegraphapi', $disablegraphapi, '0', 'local_o365');
            }

            set_config('disablegraphapi', 0, 'local_o365');
        }

        upgrade_plugin_savepoint(true, 2016062004.01, 'local', 'o365');
    }

    if ($oldversion < 2016120500.05) {
        if ($dbman->table_exists('local_o365_objects')) {
            $table = new xmldb_table('local_o365_objects');
            $field = new xmldb_field('tenant', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'o365name');
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_plugin_savepoint(true, 2016120500.05, 'local', 'o365');
    }

    if ($oldversion < 2016120500.06) {
        if ($dbman->table_exists('local_o365_objects')) {
            $table = new xmldb_table('local_o365_objects');
            $field = new xmldb_field('metadata', XMLDB_TYPE_TEXT, null, null, null, null, null, 'tenant');
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_plugin_savepoint(true, 2016120500.06, 'local', 'o365');
    }

    if ($oldversion < 2017111301) {
        mtrace('Warning! This version removes the legacy Microsoft 365 API.');
        upgrade_plugin_savepoint(true, 2017111301, 'local', 'o365');
    }

    if ($oldversion < 2018051702) {
        $coursesyncsetting = get_config('local_o365', 'creategroups');
        $existingcreateteamssetting = get_config('local_o365', 'createteams');
        if ($existingcreateteamssetting != $coursesyncsetting) {
            add_to_config_log('createteams', $existingcreateteamssetting, $coursesyncsetting, 'local_o365');
        }

        set_config('createteams', $coursesyncsetting, 'local_o365');
        upgrade_plugin_savepoint(true, 2018051702, 'local', 'o365');
    }

    if ($oldversion < 2020020302) {
        $aadsyncsetting = get_config('local_o365', 'aadsync');
        if ($aadsyncsetting !== false) {
            if (strpos($aadsyncsetting, 'delete') === 0) {
                add_to_config_log('aadsync', $aadsyncsetting, substr($aadsyncsetting, 7), 'local_o365');
                set_config('aadsync', substr($aadsyncsetting, 7), 'local_o365');
            } else if (strpos($aadsyncsetting, 'nodelta') === 0) {
                add_to_config_log('aadsync', $aadsyncsetting, substr($aadsyncsetting, 8), 'local_o365');
                set_config('aadsync', substr($aadsyncsetting, 8), 'local_o365');
            }
        }

        upgrade_plugin_savepoint(true, 2020020302, 'local', 'o365');
    }

    if ($oldversion < 2020071503) {
        $authoidcversion = get_config('auth_oidc', 'version');
        if ($authoidcversion && $authoidcversion < 2020110905) {
            $fieldmapsettings = get_config('local_o365', 'fieldmap');
            $originalfieldmapsettings = $fieldmapsettings;
            if ($fieldmapsettings !== false) {
                $fieldmapsettings = unserialize_array($fieldmapsettings);
                foreach ($fieldmapsettings as $key => $setting) {
                    $fieldmapsettings[$key] = str_replace('facsimileTelephoneNumber', 'faxNumber', $setting);
                }

                if ($originalfieldmapsettings != serialize($fieldmapsettings)) {
                    add_to_config_log('fieldmap', $originalfieldmapsettings, serialize($fieldmapsettings), 'local_o365');
                }

                set_config('fieldmap', serialize($fieldmapsettings), 'local_o365');
            }
        }

        upgrade_plugin_savepoint(true, 2020071503, 'local', 'o365');
    }

    if ($oldversion < 2020071504) {
        // Delete delta token, purge cache.
        unset_config('task_usersync_lastdeltatoken', 'local_o365');
        purge_all_caches();

        upgrade_plugin_savepoint(true, 2020071504, 'local', 'o365');
    }

    if ($oldversion < 2020110901) {
        // Part 1: create local_o365_teams_cache table.
        if (!$dbman->table_exists('local_o365_teams_cache')) {
            // Define table local_o365_teams_cache to be created.
            $table = new xmldb_table('local_o365_teams_cache');

            // Adding fields to table local_o365_teams_cache.
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('objectid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('url', XMLDB_TYPE_TEXT, null, null, null, null, null);

            // Adding keys to table local_o365_teams_cache.
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

            // Conditionally launch create table for local_o365_teams_cache.
            if (!$dbman->table_exists($table)) {
                $dbman->create_table($table);
            }
        }

        // Part 2: rename resource field.
        if ($dbman->field_exists('local_o365_token', 'resource')) {
            $table = new xmldb_table('local_o365_token');

            // Define index usrresscp (not unique) to be dropped form local_o365_token.
            $index = new xmldb_index('usrresscp', XMLDB_INDEX_NOTUNIQUE, ['user_id', 'resource']);

            // Conditionally launch drop index usrresscp.
            if ($dbman->index_exists($table, $index)) {
                $dbman->drop_index($table, $index);
            }

            // Rename field resource on table local_o365_token to tokenresource.
            $field = new xmldb_field('resource', XMLDB_TYPE_CHAR, '127', null, XMLDB_NOTNULL, null, null, 'scope');

            // Launch rename field resource.
            $dbman->rename_field($table, $field, 'tokenresource');

            // Define index usrresscp (not unique) to be added to local_o365_token.
            $index = new xmldb_index('usrresscp', XMLDB_INDEX_NOTUNIQUE, ['user_id', 'tokenresource']);

            // Conditionally launch add index usrresscp.
            if (!$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }

        // Update apptokens config.
        $apptokensconfig = get_config('local_o365', 'apptokens');
        $originalapptokensconfig = $apptokensconfig;
        if ($apptokensconfig !== false) {
            $apptokensconfig = unserialize_array($apptokensconfig);
            foreach ($apptokensconfig as $resource => $tokenconfig) {
                if (array_key_exists('resource', $tokenconfig)) {
                    $apptokensconfig[$resource]['tokenresource'] = $tokenconfig['resource'];
                    unset($apptokensconfig[$resource]['resource']);
                }
            }

            $apptokensconfig = serialize($apptokensconfig);
            if ($originalfieldmapsettings != $apptokensconfig) {
                add_to_config_log('apptokens', $originalapptokensconfig, $apptokensconfig, 'local_o365');
            }

            set_config('apptokens', $apptokensconfig, 'local_o365');
        }

        // Update systemtokens config.
        $systemtokensconfig = get_config('local_o365', 'systemtokens');
        $originalfieldmapsettings = $systemtokensconfig;
        if ($systemtokensconfig !== false) {
            $systemtokensconfig = unserialize_array($systemtokensconfig);
            foreach ($systemtokensconfig as $resource => $tokenconfig) {
                // Make sure this is an array.
                if (!is_array($tokenconfig)) {
                    continue;
                }

                if (array_key_exists('resource', $tokenconfig)) {
                    $systemtokensconfig[$resource]['tokenresource'] = $tokenconfig['resource'];
                    unset($systemtokensconfig[$resource]['resource']);
                }
            }

            $systemtokensconfig = serialize($systemtokensconfig);
            if ($originalfieldmapsettings != $systemtokensconfig) {
                add_to_config_log('systemtokens', $originalfieldmapsettings, $systemtokensconfig, 'local_o365');
            }

            set_config('systemtokens', $systemtokensconfig, 'local_o365');
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2020110901, 'local', 'o365');
    }

    if ($oldversion < 2020110902) {
        // Update aadsync settings to replace 'delete' with 'suspend'.
        $aadsyncsetting = get_config('local_o365', 'aadsync');
        $newaadsyncsetting = str_replace('delete', 'suspend', $aadsyncsetting);
        if ($aadsyncsetting != $newaadsyncsetting) {
            add_to_config_log('aadsync', $aadsyncsetting, $newaadsyncsetting, 'local_o365');
        }

        set_config('aadsync', $newaadsyncsetting, 'local_o365');

        // Force clear user sync delta token.
        unset_config('task_usersync_lastdeltatoken', 'local_o365');
        purge_all_caches();

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2020110902, 'local', 'o365');
    }

    if ($oldversion < 2021051712) {
        // Update multi tenants setting.
        utils::updatemultitenantssettings();

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2021051712, 'local', 'o365');
    }

    if ($oldversion < 2021051713) {
        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2021051713, 'local', 'o365');
    }

    if ($oldversion < 2021051714) {
        // Clean up SDS sync records.
        local_o365\feature\sds\task\sync::clean_up_sds_sync_records();

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2021051714, 'local', 'o365');
    }

    if ($oldversion < 2021051715) {
        // Remove duplicate entries for users in local_o365_objects.
        $sql = "SELECT DISTINCT(a.id)
                  FROM {local_o365_objects} a
                  JOIN {local_o365_objects} b ON b.moodleid = a.moodleid AND a.o365name = b.o365name AND a.objectid = b.objectid
                 WHERE a.type = :user1
                   AND b.type = :user2
                   AND a.id > b.id";
        $duplicateentries = $DB->get_fieldset_sql($sql, ['user1' => 'user', 'user2' => 'user']);

        if ($duplicateentries) {
            $DB->delete_records_list('local_o365_objects', 'id', $duplicateentries);
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2021051715, 'local', 'o365');
    }

    if ($oldversion < 2021051717) {
        // Reset last calendar sync run task.
        $existingcalsyncinlastrunsetting = get_config('local_o365', 'calsyncinlastrun');
        if ($existingcalsyncinlastrunsetting != 0) {
            add_to_config_log('calsyncinlastrun', $existingcalsyncinlastrunsetting, 0, 'local_o365');
        }

        set_config('calsyncinlastrun', 0, 'local_o365');

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2021051717, 'local', 'o365');
    }

    if ($oldversion < 2021051718) {
        $pluginsettings = get_config('local_o365');

        // Delete local_o365_coursegroupdata / local_o365_groupdata table.
        $table = new xmldb_table('local_o365_coursegroupdata');
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }

        $table = new xmldb_table('local_o365_groupdata');
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }

        // Rename "createteams" to "coursesync".
        if (isset($pluginsettings->createteams)) {
            if (!isset($pluginsettings->coursesync)) {
                add_to_config_log('coursesync', '', $pluginsettings->createteams, 'local_o365');
                set_config('coursesync', $pluginsettings->createteams, 'local_o365');
            }

            unset_config('createteams', 'local_o365');
        }

        // Rename "usergroupcustom" to "coursesynccustom".
        if (isset($pluginsettings->usergroupcustom)) {
            if (!isset($pluginsettings->coursesynccustom)) {
                add_to_config_log('coursesynccustom', '', $pluginsettings->usergroupcustom, 'local_o365');
                set_config('coursesynccustom', $pluginsettings->usergroupcustom, 'local_o365');
            }

            unset_config('usergroupcustom', 'local_o365');
        }

        // Temporarily rename "usergroupcustomfeatures" to "coursesynccustomfeatures" - to be deleted.
        if (isset($pluginsettings->usergroupcustomfeatures)) {
            if (!isset($pluginsettings->coursesynccustomfeatures)) {
                add_to_config_log('coursesynccustomfeatures', '', $pluginsettings->usergroupcustomfeatures, 'local_o365');
                set_config('coursesynccustomfeatures', $pluginsettings->usergroupcustomfeatures, 'local_o365');
            }

            unset_config('usergroupcustomfeatures', 'local_o365');
        }

        // Rename "createteams_per_course" to "course_sync_per_course".
        if (isset($pluginsettings->createteams_per_course)) {
            if (!isset($pluginsettings->course_sync_per_course)) {
                add_to_config_log('course_sync_per_course', '', $pluginsettings->createteams_per_course, 'local_o365');
                set_config('course_sync_per_course', $pluginsettings->createteams_per_course, 'local_o365');
            }

            unset_config('createteams_per_course', 'local_o365');
        }

        // Delete setting "coursesynccustomfeatures".
        if (isset($pluginsettings->coursesynccustomfeatures)) {
            unset_config('coursesynccustomfeatures', 'local_o365');
        }

        // Delete setting "group_creation_fallback".
        if (isset($pluginsettings->group_creation_fallback)) {
            unset_config('group_creation_fallback', 'local_o365');
        }

        // Delete setting "prefer_class_team".
        if (isset($pluginsettings->prefer_class_team)) {
            unset_config('prefer_class_team', 'local_o365');
        }

        // If the tenant has education license, stamp with class details.
        if (!isset($pluginsettings->education_group_params_set)) {
            $existingeducationgroupparamssetsetting = get_config('local_o365', 'education_group_params_set');
            $now = time();
            if ($existingeducationgroupparamssetsetting != $now) {
                add_to_config_log('education_group_params_set', $existingeducationgroupparamssetsetting, $now, 'local_o365');
            }

            set_config('education_group_params_set', $now, 'local_o365');
            local_o365\feature\coursesync\utils::migrate_existing_groups();
        }

        // Define field locked to be added to local_o365_teams_cache.
        $table = new xmldb_table('local_o365_teams_cache');
        if ($dbman->table_exists($table)) {
            $field = new xmldb_field('locked', XMLDB_TYPE_INTEGER, '1', null, null, null, null, 'url');

            // Conditionally launch add field locked.
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2021051718, 'local', 'o365');
    }

    if ($oldversion < 2022041901) {
        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2022041901, 'local', 'o365');
    }

    if ($oldversion < 2022041906) {
        // Remove SharePoint feature and settings.
        unset_config('sharepointlink', 'local_o365');
        unset_config('sharepointcourseselect', 'local_o365');

        // Define table local_o365_spgroupdata to be dropped.
        $table = new xmldb_table('local_o365_spgroupdata');

        // Conditionally launch drop table for local_o365_spgroupdata.
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }

        // Define table local_o365_spgroupassign to be dropped.
        $table = new xmldb_table('local_o365_spgroupassign');

        // Conditionally launch drop table for local_o365_spgroupassign.
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }

        // Define table local_o365_coursespsite to be dropped.
        $table = new xmldb_table('local_o365_coursespsite');

        // Conditionally launch drop table for local_o365_coursespsite.
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2022041906, 'local', 'o365');
    }

    if ($oldversion < 2023042402) {
        // This upgrade contains changes in the fields when calling the "GET /users" Graph API endpoint to get users.
        // For delta sync, the list of fields are stored in the delta token, which is generated on the first call to the endpoint,
        // therefore we need to delete the delta token to ensure the new fields are included in the delta token.
        unset_config('task_usersync_lastdeltatoken', 'local_o365');
        purge_all_caches();

        upgrade_plugin_savepoint(true, 2023042402, 'local', 'o365');
    }

    if ($oldversion < 2023042407) {
        // Delete records in local_o365_calidmap for deleted users.
        $deleteduserids = $DB->get_fieldset_select('user', 'id', 'deleted = 1');

        if ($deleteduserids) {
            $chunk = array_chunk($deleteduserids, 10000);
            foreach ($chunk as $chunkdeleteduserids) {
                [$useridsql, $params] = $DB->get_in_or_equal($chunkdeleteduserids);
                $sql = "DELETE FROM {local_o365_calidmap}
                          WHERE userid {$useridsql}";
                $DB->execute($sql, $params);

                // Delete records in local_o365_calsettings.
                $sql = "DELETE FROM {local_o365_calsettings}
                          WHERE user_id {$useridsql}";
                $DB->execute($sql, $params);

                // Delete records in local_o365_calsub.
                $sql = "DELETE FROM {local_o365_calsub}
                          WHERE user_id {$useridsql}";
                $DB->execute($sql, $params);
            }
        }

        upgrade_plugin_savepoint(true, 2023042407, 'local', 'o365');
    }

    if ($oldversion < 2023100901) {
        // Define table local_o365_groups_cache to be created.
        $table = new xmldb_table('local_o365_groups_cache');

        // Adding fields to table local_o365_groups_cache.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('objectid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);

        // Adding keys to table local_o365_groups_cache.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        // Conditionally launch create table for local_o365_groups_cache.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // The groups cache is populated automatically by the coursesync and cohortsync scheduled tasks,
        // so it is not warmed up here. Doing so could trigger a slow, tenant-wide Microsoft Graph API
        // sync during upgrade even when neither feature is enabled.

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2023100901, 'local', 'o365');
    }

    if ($oldversion < 2023100902) {
        // Define table local_o365_course_request to be created.
        $table = new xmldb_table('local_o365_course_request');

        // Adding fields to table local_o365_course_request.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('requestid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('teamoid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('teamname', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseshortname', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('requeststatus', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);

        // Adding keys to table local_o365_course_request.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        // Conditionally launch create table for local_o365_course_request.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2023100902, 'local', 'o365');
    }

    if ($oldversion < 2023100903) {
        // Set default course user sync direction.
        $courseusersyncdirection = get_config('local_o365', 'courseusersyncdirection');
        if (!$courseusersyncdirection) {
            add_to_config_log('courseusersyncdirection', '', COURSE_USER_SYNC_DIRECTION_MOODLE_TO_TEAMS, 'local_o365');
            set_config('courseusersyncdirection', COURSE_USER_SYNC_DIRECTION_MOODLE_TO_TEAMS, 'local_o365');
        }

        // Set default Team owner role.
        $coursesyncownerrole = get_config('local_o365', 'coursesyncownerrole');
        if (!$coursesyncownerrole) {
            $teacherroleid = 0;
            if ($editingteacherrole = $DB->get_record('role', ['shortname' => 'editingteacher'])) {
                $teacherroleid = $editingteacherrole->id;
            } else {
                $editingteacherroles = $DB->get_records('role', ['archetype' => 'editingteacher'], 'sortorder ASC');
                if ($editingteacherroles) {
                    $teacherroleid = reset($editingteacherroles)->id;
                }
            }

            if ($teacherroleid) {
                $existingcoursesyncownerrolesetting = get_config('local_o365', 'coursesyncownerrole');
                if ($existingcoursesyncownerrolesetting != $teacherroleid) {
                    add_to_config_log('coursesyncownerrole', $existingcoursesyncownerrolesetting, $teacherroleid, 'local_o365');
                }

                set_config('coursesyncownerrole', $teacherroleid, 'local_o365');
            }
        }

        // Set default Team member role.
        $coursesyncmemberrole = get_config('local_o365', 'coursesyncmemberrole');
        if (!$coursesyncmemberrole) {
            $studentroleid = 0;
            if ($studentrole = $DB->get_record('role', ['shortname' => 'student'])) {
                $studentroleid = $studentrole->id;
            } else {
                $studentroles = $DB->get_records('role', ['archetype' => 'student'], 'sortorder ASC');
                if ($studentroles) {
                    $studentroleid = reset($studentroles)->id;
                }
            }

            if ($studentroleid) {
                $existingcoursesyncmemberrolesetting = get_config('local_o365', 'coursesyncmemberrole');
                if ($existingcoursesyncmemberrolesetting != $studentroleid) {
                    add_to_config_log('coursesyncmemberrole', $existingcoursesyncmemberrolesetting, $studentroleid, 'local_o365');
                }

                set_config('coursesyncmemberrole', $studentroleid, 'local_o365');
            }
        }

        upgrade_plugin_savepoint(true, 2023100903, 'local', 'o365');
    }

    if ($oldversion < 2023100904) {
        // Remove bot integration feature.
        unset_config('bot_app_id', 'local_o365');
        unset_config('bot_app_password', 'local_o365');
        unset_config('bot_sharedsecret', 'local_o365');
        unset_config('bot_feature_enabled', 'local_o365');
        unset_config('bot_webhook_endpoint', 'local_o365');

        // Define table local_o365_notif to be dropped.
        $table = new xmldb_table('local_o365_notif');

        // Conditionally launch drop table for local_o365_notif.
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }

        upgrade_plugin_savepoint(true, 2023100904, 'local', 'o365');
    }

    if ($oldversion < 2023100905) {
        // Step 1: Update configuration settings.
        $renamedconfigs = [
            'aadsync' => 'usersync',
            'aadtenant' => 'entratenant',
            'aadtenantid' => 'entratenantid',
        ];
        foreach ($renamedconfigs as $originalconfigname => $newconfigname) {
            if ($config = get_config('local_o365', $originalconfigname)) {
                $newconfigsetting = get_config('local_o365', $newconfigname);
                if ($newconfigsetting != $config) {
                    add_to_config_log($newconfigname, $newconfigsetting, $config, 'local_o365');
                }

                set_config($newconfigname, $config, 'local_o365');
                unset_config($originalconfigname, 'local_o365');
            }
        }

        // Step 2: Rename "aadupn" column to "entraidupn" in local_o365_connections table.
        $table = new xmldb_table('local_o365_connections');

        // Drop "aadupn" index.
        $index = new xmldb_index('aadupn', XMLDB_INDEX_UNIQUE, ['aadupn']);
        // Conditionally launch drop index aadupn.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Rename "aadupn" column to "entraidupn".
        $field = new xmldb_field('aadupn', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'muserid');
        // Conditionally launch rename field "aadupn" to "entraidupn".
        if ($dbman->field_exists($table, $field)) {
            $dbman->rename_field($table, $field, 'entraidupn');
        }

        // Recreate "entraidupn" index.
        $index = new xmldb_index('entraidupn', XMLDB_INDEX_UNIQUE, ['entraidupn']);
        // Conditionally launch add index entraidupn.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2023100905, 'local', 'o365');
    }

    if ($oldversion < 2023100907) {
        // Unset "systemtokens" config.
        unset_config('systemtokens', 'local_o365');

        // Unset "enableapponlyaccess" config.
        unset_config('enableapponlyaccess', 'local_o365');

        upgrade_plugin_savepoint(true, 2023100907, 'local', 'o365');
    }

    if ($oldversion < 2023100911) {
        $sql = 'UPDATE {local_o365_course_request} SET courseid = 0 WHERE courseid IS NULL';
        $DB->execute($sql);

        // Changing the default of field courseid on table local_o365_course_request to 0.
        $table = new xmldb_table('local_o365_course_request');
        $field = new xmldb_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'requeststatus');

        // Launch change of default for field courseid.
        $dbman->change_field_default($table, $field);

        // Launch change of nullability for field courseid.
        $dbman->change_field_notnull($table, $field);

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2023100911, 'local', 'o365');
    }

    if ($oldversion < 2023100916) {
        // Changing nullability of field courseid on table local_o365_course_request to null.
        $table = new xmldb_table('local_o365_course_request');
        $field = new xmldb_field('courseid', XMLDB_TYPE_INTEGER, '10', null, null, null, '0', 'requeststatus');

        // Launch change of nullability for field courseid.
        $dbman->change_field_notnull($table, $field);

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2023100916, 'local', 'o365');
    }

    if ($oldversion < 2023100917) {
        // Fix data type issue in calsyncinlastrun config.
        $calsyncinlastrun = get_config('local_o365', 'calsyncinlastrun');
        $originalcalsyncinlastrun = $calsyncinlastrun;
        if ($calsyncinlastrun && !is_numeric($calsyncinlastrun)) {
            $calsyncinlastrun = strtotime($calsyncinlastrun);
            if ($calsyncinlastrun) {
                if ($originalcalsyncinlastrun != $calsyncinlastrun) {
                    add_to_config_log('calsyncinlastrun', $originalcalsyncinlastrun, $calsyncinlastrun, 'local_o365');
                }

                set_config('calsyncinlastrun', $calsyncinlastrun, 'local_o365');
            } else {
                if ($originalcalsyncinlastrun != 0) {
                    add_to_config_log('calsyncinlastrun', $originalcalsyncinlastrun, 0, 'local_o365');
                }

                set_config('calsyncinlastrun', 0, 'local_o365');
            }
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2023100917, 'local', 'o365');
    }

    if ($oldversion < 2024042201) {
        /* Rename "support_upn_change" to "support_user_identifier_change" */
        $supportupnchangeconfig = get_config('local_o365', 'support_upn_change');
        if ($supportupnchangeconfig === false) {
            set_config('support_user_identifier_change', $supportupnchangeconfig, 'local_o365');
            unset_config('support_upn_change', 'local_o365');
        }

        upgrade_plugin_savepoint(true, 2024042201, 'local', 'o365');
    }

    if ($oldversion < 2024042202) {
        // Changing precision of field objectid on table local_o365_groups_cache to (36).
        $table = new xmldb_table('local_o365_groups_cache');
        $groupscachecolumns = $DB->get_columns('local_o365_groups_cache');
        if (isset($groupscachecolumns['objectid']) && $groupscachecolumns['objectid']->max_length != 36) {
            // Drop the objectid index first if it exists, as precision change cannot be made to indexed fields.
            $index = new xmldb_index('objectid', XMLDB_INDEX_NOTUNIQUE, ['objectid']);
            if ($dbman->index_exists($table, $index)) {
                $dbman->drop_index($table, $index);
            }
            $field = new xmldb_field('objectid', XMLDB_TYPE_CHAR, '36', null, XMLDB_NOTNULL, null, null, 'id');
            // Launch change of precision for field objectid.
            $dbman->change_field_precision($table, $field);
            // Recreate the objectid index after precision change.
            if (!$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }

        // Changing precision of field name on table local_o365_groups_cache to (256).
        if (isset($groupscachecolumns['name']) && $groupscachecolumns['name']->max_length != 256) {
            $field = new xmldb_field('name', XMLDB_TYPE_CHAR, '256', null, null, null, null, 'objectid');
            // Launch change of precision for field name.
            $dbman->change_field_precision($table, $field);
        }

        // Changing precision of field objectid on table local_o365_teams_cache to (36).
        $table = new xmldb_table('local_o365_teams_cache');
        if ($dbman->table_exists($table)) {
            $teamscachecolumns = $DB->get_columns('local_o365_teams_cache');
            if (isset($teamscachecolumns['objectid']) && $teamscachecolumns['objectid']->max_length != 36) {
                // Drop the objectid index first if it exists, as precision change cannot be made to indexed fields.
                $index = new xmldb_index('objectid', XMLDB_INDEX_NOTUNIQUE, ['objectid']);
                if ($dbman->index_exists($table, $index)) {
                    $dbman->drop_index($table, $index);
                }
                $field = new xmldb_field('objectid', XMLDB_TYPE_CHAR, '36', null, XMLDB_NOTNULL, null, null, 'id');
                // Launch change of precision for field objectid.
                $dbman->change_field_precision($table, $field);
                // Recreate the objectid index after precision change.
                if (!$dbman->index_exists($table, $index)) {
                    $dbman->add_index($table, $index);
                }
            }

            // Changing precision of field name on table local_o365_teams_cache to (264).
            if (isset($teamscachecolumns['name']) && $teamscachecolumns['name']->max_length != 264) {
                $field = new xmldb_field('name', XMLDB_TYPE_CHAR, '264', null, null, null, null, 'objectid');
                // Launch change of precision for field name.
                $dbman->change_field_precision($table, $field);
            }
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024042202, 'local', 'o365');
    }

    if ($oldversion < 2024042203) {
        // Define field not_found_since to be added to local_o365_groups_cache.
        $table = new xmldb_table('local_o365_groups_cache');
        $field = new xmldb_field('not_found_since', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'description');

        // Conditionally launch add field not_found_since.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024042203, 'local', 'o365');
    }

    if ($oldversion < 2024100711) {
        // Queue adhoc task to delete config log entries created by mistake.
        // This is done via adhoc task to avoid timeout issues when there are many records to delete.
        $task = new \local_o365\task\deleteinvalidconfiglog();
        // Set next run time to ensure it runs in the next cron cycle, not during upgrade.
        $task->set_next_run_time(time() + 60);
        \core\task\manager::queue_adhoc_task($task);

        mtrace('Queued adhoc task to delete invalid config log records.');

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024100711, 'local', 'o365');
    }

    if ($oldversion < 2024100712) {
        // Add index to local_o365_teams_cache.objectid for better query performance.
        $table = new xmldb_table('local_o365_teams_cache');
        if ($dbman->table_exists($table)) {
            $index = new xmldb_index('objectid', XMLDB_INDEX_NOTUNIQUE, ['objectid']);

            // Conditionally launch add index objectid.
            if (!$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }

        // Add indexes to local_o365_groups_cache for better query performance.
        $table = new xmldb_table('local_o365_groups_cache');
        $index = new xmldb_index('objectid', XMLDB_INDEX_NOTUNIQUE, ['objectid']);

        // Conditionally launch add index objectid.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Ensure not_found_since field exists.
        $field = new xmldb_field('not_found_since', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'description');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $index = new xmldb_index('not_found_since', XMLDB_INDEX_NOTUNIQUE, ['not_found_since']);

        // Conditionally launch add index not_found_since.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Add index to local_o365_course_request.requeststatus for better query performance.
        $table = new xmldb_table('local_o365_course_request');
        $index = new xmldb_index('requeststatus', XMLDB_INDEX_NOTUNIQUE, ['requeststatus']);

        // Conditionally launch add index requeststatus.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024100712, 'local', 'o365');
    }

    if ($oldversion < 2024100725.01) {
        // Merge local_o365_teams_cache into local_o365_groups_cache.
        // This upgrade consolidates the two cache tables to eliminate duplication,
        // since every Team is built on top of a Microsoft 365 Group with the same objectid.

        // Step 1: Extend name field length in local_o365_groups_cache from 256 to 264.
        $table = new xmldb_table('local_o365_groups_cache');
        $field = new xmldb_field('name', XMLDB_TYPE_CHAR, '264', null, null, null, null, 'objectid');

        // Change field precision for name.
        $dbman->change_field_precision($table, $field);

        // Step 2: Add new fields to local_o365_groups_cache.
        // Add has_team field (indicates if this group has an associated team).
        $field = new xmldb_field('has_team', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'description');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add url field (team URL, null for groups without teams).
        $field = new xmldb_field('url', XMLDB_TYPE_TEXT, null, null, null, null, null, 'has_team');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add locked field (team lock status, null for groups without teams).
        $field = new xmldb_field('locked', XMLDB_TYPE_INTEGER, '1', null, null, null, null, 'url');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Step 3: Merge data from local_o365_teams_cache into local_o365_groups_cache.
        if ($dbman->table_exists('local_o365_teams_cache')) {
            // Process in chunks of 5000 to keep memory bounded while eliminating the N+1
            // get_record() lookup per row. Each chunk bulk-preloads existing groups_cache
            // rows in one query and batch-inserts new rows via insert_records().
            $chunksize = 5000;
            $teamrecordset = $DB->get_recordset('local_o365_teams_cache');
            $chunk = [];

            $mergeschunk = function (array $rows) use ($DB): void {
                if (empty($rows)) {
                    return;
                }

                // Bulk-preload all matching groups_cache rows for this chunk.
                $objectids = array_map(fn($r) => $r->objectid, $rows);
                $existinggroups = $DB->get_records_list('local_o365_groups_cache', 'objectid', $objectids);

                // Re-key by objectid for O(1) lookup.
                $existingbyoid = [];
                foreach ($existinggroups as $eg) {
                    $existingbyoid[$eg->objectid] = $eg;
                }

                $toinsert = [];
                foreach ($rows as $team) {
                    if (isset($existingbyoid[$team->objectid])) {
                        // Update existing group record with team data.
                        $eg = $existingbyoid[$team->objectid];
                        $eg->has_team = 1;
                        $eg->url = $team->url;
                        $eg->locked = $team->locked;
                        // Prefer teams_cache name/description if present.
                        if (!empty($team->name)) {
                            $eg->name = $team->name;
                        }
                        if (!empty($team->description)) {
                            $eg->description = $team->description;
                        }
                        $DB->update_record('local_o365_groups_cache', $eg);
                    } else {
                        // No corresponding group record - queue for batch insert.
                        $newgroup = new stdClass();
                        $newgroup->objectid = $team->objectid;
                        $newgroup->name = $team->name;
                        $newgroup->description = $team->description;
                        $newgroup->has_team = 1;
                        $newgroup->url = $team->url;
                        $newgroup->locked = $team->locked;
                        $newgroup->not_found_since = 0;
                        $toinsert[] = $newgroup;
                    }
                }

                if (!empty($toinsert)) {
                    $DB->insert_records('local_o365_groups_cache', $toinsert);
                }
            };

            foreach ($teamrecordset as $team) {
                $chunk[] = $team;
                if (count($chunk) >= $chunksize) {
                    $mergeschunk($chunk);
                    $chunk = [];
                }
            }
            $mergeschunk($chunk); // Process any remaining rows.

            $teamrecordset->close();

            // Step 4: Drop the local_o365_teams_cache table.
            $table = new xmldb_table('local_o365_teams_cache');
            $dbman->drop_table($table);
        }

        // Step 5: Add index on has_team field for better query performance.
        $table = new xmldb_table('local_o365_groups_cache');
        $index = new xmldb_index('has_team', XMLDB_INDEX_NOTUNIQUE, ['has_team']);

        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Step 6: Initialize config setting for last cache update time.
        set_config('groups_cache_last_update', 0, 'local_o365');

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024100725.01, 'local', 'o365');
    }

    if ($oldversion < 2024100725.02) {
        // Add team_details_last_attempted field to track failed team detail fetch attempts.
        // This prevents repeated API calls for teams that don't have valid details,
        // while still allowing retries after 24 hours.

        $table = new xmldb_table('local_o365_groups_cache');
        $field = new xmldb_field('team_details_last_attempted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'locked');

        // Conditionally add field team_details_last_attempted.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024100725.02, 'local', 'o365');
    }

    if ($oldversion < 2024100725.03) {
        // Add composite indexes for better query performance.
        $table = new xmldb_table('local_o365_groups_cache');

        // Composite index for cleanup queries (not_found_since, objectid).
        $index = new xmldb_index('idx_cleanup', XMLDB_INDEX_NOTUNIQUE, ['not_found_since', 'objectid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Composite index for team detail fetch queries (has_team, team_details_last_attempted).
        $index = new xmldb_index('idx_team_details', XMLDB_INDEX_NOTUNIQUE, ['has_team', 'team_details_last_attempted']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Add lock_status_last_checked field to track when lock status was last refreshed.
        // This allows separate refresh intervals for URL (fetch once) vs lock status (refresh periodically).
        $field = new xmldb_field(
            'lock_status_last_checked',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'team_details_last_attempted'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024100725.03, 'local', 'o365');
    }

    if ($oldversion < 2024100735.01) {
        // Add dedicated photohash field to local_o365_appassign.
        // Previously the photoid column (originally the MS 365 photo etag ID) was repurposed
        // to store a SHA-256 hash of the photo bytes, causing confusion with the field's stated
        // purpose. This step introduces a separate, correctly-named column for the hash so that
        // photoid retains its original meaning.
        $table = new xmldb_table('local_o365_appassign');
        $field = new xmldb_field(
            'photohash',
            XMLDB_TYPE_CHAR,
            '64',
            null,
            null,
            null,
            null,
            'photoid'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Migrate any SHA-256 hashes already stored in photoid into the new photohash column.
        // A SHA-256 hex string is exactly 64 characters; a genuine MS 365 photo etag ID is
        // typically much shorter, so length == 64 is a reliable discriminator.
        $DB->execute(
            "UPDATE {local_o365_appassign}
                SET photohash = photoid, photoid = ''
              WHERE " . $DB->sql_length('photoid') . " = 64"
        );

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024100735.01, 'local', 'o365');
    }

    if ($oldversion < 2024100735.03) {
        // Split the 'disabledsync' user sync option into 'disabledsyncsuspend' and 'disabledsyncreenable', so sites can
        // suspend Moodle accounts when disabled in Microsoft Entra ID without also automatically re-enabling them when
        // re-enabled in Microsoft Entra ID.
        // Preserve existing behaviour: sites with 'disabledsync' enabled get both new options enabled.
        $usersync = get_config('local_o365', 'usersync');
        if (!empty($usersync)) {
            $options = explode(',', $usersync);
            if (in_array('disabledsync', $options)) {
                $options = array_diff($options, ['disabledsync']);
                $options[] = 'disabledsyncsuspend';
                $options[] = 'disabledsyncreenable';
                set_config('usersync', implode(',', array_unique($options)), 'local_o365');
            }
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024100735.03, 'local', 'o365');
    }

    if ($oldversion < 2024100735.04) {
        // Queue adhoc task to force a one-off full user sync, repairing accounts whose linked
        // Microsoft Entra ID object ID went stale (e.g. the Entra ID account was deleted and
        // recreated) before the object ID repair logic in the user sync task was fixed. Delta
        // sync only reports users that changed since the last sync, so already-stale accounts
        // would not otherwise be picked up again on their own.
        $task = new \local_o365\task\forcefullusersync();
        // Set next run time to ensure it runs in the next cron cycle, not during upgrade.
        $task->set_next_run_time(time() + 60);
        \core\task\manager::queue_adhoc_task($task);

        mtrace('Queued adhoc task to force a full user sync and repair stale Entra ID object IDs.');

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024100735.04, 'local', 'o365');
    }

    if ($oldversion < 2024100740.02) {
        // The "Microsoft 365 for China" setting has moved to auth_oidc as the "Microsoft cloud" setting.
        $chineseapi = get_config('local_o365', 'chineseapi');
        if ($chineseapi !== false) {
            if (get_config('auth_oidc', 'microsoftcloud') === false) {
                set_config(
                    'microsoftcloud',
                    !empty($chineseapi) ? AUTH_OIDC_MICROSOFT_CLOUD_CHINA : AUTH_OIDC_MICROSOFT_CLOUD_GLOBAL,
                    'auth_oidc'
                );
            }

            unset_config('chineseapi', 'local_o365');
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024100740.02, 'local', 'o365');
    }

    if ($oldversion < 2024100740.06) {
        // The minute of the user suspension/deletion running time was previously saved by the settings page under
        // the wrong config name (with a "local_o365/" prefix), so the user sync task never read it.
        // Move the value to the correct config name.
        $wrongname = 'local_o365/usersync_suspension_m';
        $wrongvalue = get_config('local_o365', $wrongname);
        if ($wrongvalue !== false) {
            set_config('usersync_suspension_m', (int) $wrongvalue, 'local_o365');
            unset_config($wrongname, 'local_o365');
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024100740.06, 'local', 'o365');
    }

    if ($oldversion < 2024100740.07) {
        // Remove manual user matches saved with a blank Microsoft 365 username. They can never match a Microsoft 365 user
        // and only block the Moodle user from being matched properly. The manual match form now rejects blank usernames.
        $select = $DB->sql_isempty('local_o365_connections', 'entraidupn', false, false);
        $deleted = $DB->count_records_select('local_o365_connections', $select);
        if ($deleted) {
            $DB->delete_records_select('local_o365_connections', $select);
            mtrace('Removed ' . $deleted . ' user match record(s) with a blank Microsoft 365 username.');
        }

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024100740.07, 'local', 'o365');
    }

    if ($oldversion < 2024100745.02) {
        // The user suspension/re-enable/delete task no longer limits itself to once a day or to an earliest time of day, so
        // the settings that supported this are no longer used. Delete them.
        unset_config('usersync_suspension_h', 'local_o365');
        unset_config('usersync_suspension_m', 'local_o365');
        unset_config('task_usersync_lastdelete', 'local_o365');

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024100745.02, 'local', 'o365');
    }

    if ($oldversion < 2024100755.01) {
        // Verify setup now only checks the permissions that the features the site uses need. The stored result was checked
        // against the permissions of all features, so it is cleared, and the Setup page asks for the setup to be verified again.
        unset_config('verifysetupresult', 'local_o365');

        // Course sync reads the members of the education class teams it created, which have hidden membership, whatever team
        // template is chosen later. Record that they are used on sites whose course sync creates them.
        // Without a template chosen, or with a custom template whose ID is empty, they are created when the tenant has an
        // education licence.
        $teamtype = (string) get_config('local_o365', 'team_type');
        $default = $teamtype === '' ||
            ($teamtype === 'custom' && trim((string) get_config('local_o365', 'team_type_custom_id')) === '');
        if (
            in_array(get_config('local_o365', 'coursesync'), ['onall', 'oncustom'], true) &&
            ($teamtype === 'educationClass' || ($default && !empty(get_config('local_o365', 'education_license_cached'))))
        ) {
            set_config('educationclassused', 1, 'local_o365');
        }

        // School Data Sync links the education class groups of its classes to course sync when two-way sync is on.
        if (!empty(get_config('local_o365', 'sdsenablecoursesync')) && !empty(get_config('local_o365', 'sdsschools'))) {
            set_config('educationclassused', 1, 'local_o365');
        }

        // Groups with hidden membership need their own permission. Whether the user sync group settings use such a group is
        // found when they are saved, so find it for the groups that are already set, from Microsoft Graph, outside the upgrade.
        \local_o365\task\detecthiddengroups::queue();
        mtrace('Queued adhoc task to find whether the user sync groups have hidden membership.');

        // O365 savepoint reached.
        upgrade_plugin_savepoint(true, 2024100755.01, 'local', 'o365');
    }

    return true;
}
