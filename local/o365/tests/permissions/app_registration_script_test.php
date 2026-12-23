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
 * Unit tests for the PowerShell script that registers the app in Microsoft Entra ID.
 *
 * @package local_o365
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2026 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace local_o365\permissions;

use advanced_testcase;
use ZipArchive;

/**
 * Unit tests for the PowerShell script that registers the app in Microsoft Entra ID.
 *
 * @package local_o365
 * @group local_o365
 * @group office365
 * @coversDefaultClass \local_o365\permissions\app_registration_script
 */
final class app_registration_script_test extends advanced_testcase {
    /**
     * The permissions file lists the permissions of the features by name, delegated ones first. Sign-in alone needs only
     * delegated permissions.
     *
     * @return void
     * @covers ::get_permissions_json
     */
    public function test_get_permissions_json(): void {
        $content = json_decode(app_registration_script::get_permissions_json([]), true);

        $this->assertSame([
            'requiredResourceAccess' => [
                [
                    'resourceAppId' => feature_map::GRAPH_APP_ID,
                    'resourceAccess' => [
                        ['name' => 'email', 'type' => 'Scope'],
                        ['name' => 'offline_access', 'type' => 'Scope'],
                        ['name' => 'openid', 'type' => 'Scope'],
                        ['name' => 'profile', 'type' => 'Scope'],
                        ['name' => 'User.Read', 'type' => 'Scope'],
                    ],
                ],
            ],
        ], $content);
    }

    /**
     * The permissions file of the shipped zip file has the permissions of all features.
     *
     * @return void
     * @covers ::get_permissions_json
     */
    public function test_shipped_zip_has_permissions_of_all_features(): void {
        global $CFG;

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($CFG->dirroot . app_registration_script::ZIP_PATH));
        $shipped = $zip->getFromName(app_registration_script::PERMISSIONS_PATH);
        $zip->close();

        $this->assertNotFalse($shipped);
        $this->assertSame(
            json_decode(app_registration_script::get_permissions_json(array_keys(feature_map::get_features())), true),
            json_decode($shipped, true)
        );
    }

    /**
     * The downloaded zip file has the files of the shipped one, with the permissions of the chosen features.
     *
     * @return void
     * @covers ::create_zip
     */
    public function test_create_zip(): void {
        global $CFG;

        $features = [feature_map::FEATURE_TEAMSAPP, feature_map::FEATURE_ONENOTE];
        $path = app_registration_script::create_zip($features);

        $shipped = new ZipArchive();
        $this->assertTrue($shipped->open($CFG->dirroot . app_registration_script::ZIP_PATH));
        $created = new ZipArchive();
        $this->assertTrue($created->open($path));

        $this->assertSame($shipped->numFiles, $created->numFiles);
        for ($i = 0; $i < $shipped->numFiles; $i++) {
            $name = $shipped->getNameIndex($i);
            if ($name === app_registration_script::PERMISSIONS_PATH) {
                continue;
            }

            $this->assertSame($shipped->getFromName($name), $created->getFromName($name), $name);
        }

        $content = json_decode($created->getFromName(app_registration_script::PERMISSIONS_PATH), true);
        $names = array_column($content['requiredResourceAccess'][0]['resourceAccess'], 'name');
        $this->assertContains('Notes.ReadWrite.All', $names);
        $this->assertContains('TeamsTab.Create', $names);
        // The Moodle app in course Teams needs course sync too.
        $this->assertContains('Team.Create', $names);
        $this->assertNotContains('EduRoster.ReadWrite.All', $names);
        $this->assertNotContains('Files.ReadWrite.All', $names);

        $shipped->close();
        $created->close();
    }
}
