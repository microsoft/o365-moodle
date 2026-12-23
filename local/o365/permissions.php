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
 * App permissions page: the Microsoft Graph permissions the chosen features need, and the script to register an app with them.
 *
 * @package local_o365
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2026 onwards Microsoft, Inc. (http://microsoft.com/)
 */

use core\output\notification;
use core\url;
use local_o365\form\permissions as permissions_form;
use local_o365\permissions\app_registration_script;
use local_o365\permissions\feature_map;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->dirroot . '/local/o365/lib.php');

admin_externalpage_setup('local_o365_permissions');

$pageurl = new url('/local/o365/permissions.php');
$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('settings_header_permissions', 'local_o365'));

// The features to show, as a comma-separated list, after the admin chooses them. Before that, the features whose permissions
// Verify setup checks: the ones the site uses, according to its settings, and the ones saved on this page.
$featuresparam = optional_param('features', null, PARAM_TEXT);
if ($featuresparam === null) {
    $features = feature_map::get_features_to_check();
} else {
    $features = feature_map::expand_features(array_map('trim', explode(',', $featuresparam)));
}

$form = new permissions_form(
    $pageurl,
    ['inuse' => feature_map::get_features_in_use()],
    'post',
    '',
    ['class' => 'local_o365_permissions_form']
);
if ($data = $form->get_data()) {
    $chosen = permissions_form::get_features_from_data($data);
    if (!empty($data->downloadscript)) {
        send_temp_file(app_registration_script::create_zip($chosen), app_registration_script::ZIP_NAME);
    }

    if (!empty($data->savefeatures)) {
        feature_map::save_features($chosen);
        redirect($pageurl, get_string('permissions_saved', 'local_o365'), null, notification::NOTIFY_SUCCESS);
    }

    redirect(new url($pageurl, ['features' => implode(',', $chosen)]));
}

$form->set_features($features);

$permissions = feature_map::get_permissions_by_feature($features);
$required = feature_map::get_required_permissions($features);

echo $OUTPUT->header();
echo local_o365_get_settings_nav_html('local_o365_permissions');
echo html_writer::tag('p', get_string('permissions_intro', 'local_o365'));

$form->display();

$types = [
    'application' => get_string('permissions_application', 'local_o365'),
    'delegated' => get_string('permissions_delegated', 'local_o365'),
];
foreach ($types as $type => $heading) {
    echo $OUTPUT->heading($heading, 3);

    $table = new html_table();
    $table->head = [
        get_string('permissions_permission', 'local_o365'),
        get_string('permissions_neededby', 'local_o365'),
        get_string('permissions_alternatives', 'local_o365'),
    ];
    $table->attributes['class'] = 'generaltable local_o365_permissions';
    foreach ($permissions[$type] as $permission => $featurekeys) {
        $names = array_map([feature_map::class, 'get_feature_name'], $featurekeys);
        $table->data[] = [
            html_writer::tag('code', s($permission)),
            s(implode(', ', $names)),
            s(implode(', ', $required[$type][$permission])),
        ];
    }

    if (empty($table->data)) {
        echo html_writer::tag('p', get_string('permissions_none', 'local_o365'));
    } else {
        echo html_writer::table($table);
    }
}

echo html_writer::tag('p', get_string('permissions_download_desc', 'local_o365'));

echo $OUTPUT->footer();
