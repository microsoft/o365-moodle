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
 * The PowerShell script that registers the app in Microsoft Entra ID, with the permissions of the chosen features.
 *
 * @package local_o365
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2026 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace local_o365\permissions;

use moodle_exception;
use ZipArchive;

/**
 * The PowerShell script that registers the app in Microsoft Entra ID, with the permissions of the chosen features.
 *
 * The script is shipped as a zip file. Its Json/permissions.json lists the permissions by name, and the script looks up
 * their IDs in the tenant when it runs. The shipped file has the permissions of all features. The download has the
 * permissions of the chosen features only.
 */
class app_registration_script {
    /** @var string The path of the shipped zip file, from the Moodle root. */
    public const ZIP_PATH = '/local/o365/scripts/Moodle-EntraID-PowerShell.zip';

    /** @var string The name of the zip file. */
    public const ZIP_NAME = 'Moodle-EntraID-PowerShell.zip';

    /** @var string The path of the permissions file in the zip file. */
    public const PERMISSIONS_PATH = 'Json/permissions.json';

    /**
     * Get the content of the permissions file of the script, for the given features.
     *
     * @param array $features Feature keys. The features they need, and the features every site needs, are added.
     * @return string The JSON content.
     */
    public static function get_permissions_json(array $features): string {
        $permissions = feature_map::get_permissions_by_feature($features);
        $resourceaccess = [];
        foreach (array_keys($permissions['delegated']) as $permission) {
            $resourceaccess[] = ['name' => $permission, 'type' => 'Scope'];
        }
        foreach (array_keys($permissions['application']) as $permission) {
            $resourceaccess[] = ['name' => $permission, 'type' => 'Role'];
        }

        $content = [
            'requiredResourceAccess' => [
                [
                    'resourceAppId' => feature_map::GRAPH_APP_ID,
                    'resourceAccess' => $resourceaccess,
                ],
            ],
        ];

        return json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /**
     * Create a copy of the shipped zip file, with the permissions of the given features.
     *
     * @param array $features Feature keys. The features they need, and the features every site needs, are added.
     * @return string The path of the new zip file, in a directory that is removed at the end of the request.
     * @throws moodle_exception If the zip file cannot be created.
     */
    public static function create_zip(array $features): string {
        global $CFG;

        $path = make_request_directory() . '/' . self::ZIP_NAME;
        if (!copy($CFG->dirroot . self::ZIP_PATH, $path)) {
            throw new moodle_exception('permissions_downloaderror', 'local_o365');
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new moodle_exception('permissions_downloaderror', 'local_o365');
        }

        $added = $zip->addFromString(self::PERMISSIONS_PATH, self::get_permissions_json($features));
        if (!$zip->close() || !$added) {
            throw new moodle_exception('permissions_downloaderror', 'local_o365');
        }

        return $path;
    }
}
