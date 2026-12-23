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
 * Form to choose the features whose Microsoft Graph permissions are shown and put in the app registration script.
 *
 * @package local_o365
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2026 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace local_o365\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

use html_writer;
use local_o365\permissions\feature_map;
use moodleform;

/**
 * Form to choose the features whose Microsoft Graph permissions are shown and put in the app registration script.
 */
class permissions extends moodleform {
    /**
     * Define the form.
     *
     * The custom data can have "inuse": the keys of the features that the site uses, according to its settings. The site is
     * connected to Microsoft 365 when the Microsoft 365 integration is one of them.
     */
    protected function definition() {
        $mform = $this->_form;
        $inuse = $this->_customdata['inuse'] ?? [];

        $mform->addElement('header', 'featuresheader', get_string('permissions_features', 'local_o365'));
        $mform->setExpanded('featuresheader');

        foreach (feature_map::get_features() as $key => $feature) {
            $notes = [];
            if ($feature['alwayson']) {
                $notes[] = get_string('permissions_alwayson', 'local_o365');
            } else if ($feature['requires']) {
                $requires = array_map([feature_map::class, 'get_feature_name'], $feature['requires']);
                $notes[] = get_string('permissions_requires', 'local_o365', implode(', ', $requires));
            }
            if (!$feature['alwayson'] && in_array($key, $inuse, true)) {
                // Verify setup checks the permissions of this feature even if it is not ticked here.
                $notes[] = get_string('permissions_inuse', 'local_o365');
            }

            // The feature name, with its description and the features it needs in less prominent text below it. The label
            // column of the form is hidden for these elements in styles.css, so the list uses the full width of the page.
            $text = html_writer::tag('strong', s(feature_map::get_feature_name($key)));
            $text .= html_writer::div(s(feature_map::get_feature_description($key)), 'text-muted small');
            foreach ($notes as $note) {
                $text .= html_writer::div(html_writer::tag('em', s($note)), 'text-muted small');
            }

            // A feature is indented under the features it needs, one level for each feature in the chain, so the page shows which
            // features are sub-features of others. The class is put on the element row, and is styled in styles.css.
            $level = count(feature_map::get_all_requirements($key));
            $attributes = $level ? ['class' => 'local_o365_feature_level' . $level] : [];

            $element = 'feature_' . $key;
            $mform->addElement('advcheckbox', $element, '', $text, $attributes);
            $mform->setType($element, PARAM_BOOL);
            if ($feature['alwayson']) {
                $mform->setDefault($element, 1);
                $mform->freeze($element);
            }

            // A feature can't be ticked until all the features it needs are, including the ones they need in turn, as a
            // disabled feature whose own requirement is unticked would still look available.
            foreach (feature_map::get_all_requirements($key) as $requiredkey) {
                $mform->disabledIf($element, 'feature_' . $requiredkey, 'notchecked');
            }
        }

        // Previewing the permissions changes nothing on the site, so it is always a secondary button. The main action is last,
        // as the primary button: until the site is connected to Microsoft 365, it is downloading the script that registers the
        // app; once it is connected, it is saving the features that Verify setup checks. What each button does is listed below
        // them, so that it is clear which one saves.
        $show = ['showpermissions' => ['permissions_show', 'permissions_show_help', false]];
        if (in_array(feature_map::FEATURE_INTEGRATION, $inuse, true)) {
            $buttons = $show + [
                'downloadscript' => ['permissions_download', 'permissions_download_help', false],
                'savefeatures' => ['permissions_save', 'permissions_save_help', true],
            ];
        } else {
            $buttons = $show + [
                'savefeatures' => ['permissions_save', 'permissions_save_help', false],
                'downloadscript' => ['permissions_download', 'permissions_download_help', true],
            ];
        }
        $elements = [];
        $help = '';
        foreach ($buttons as $name => [$label, $helpstring, $primary]) {
            $elements[] = $mform->createElement('submit', $name, get_string($label, 'local_o365'), [], $primary);
            $help .= html_writer::tag(
                'li',
                html_writer::tag('strong', get_string($label, 'local_o365')) . ': ' . get_string($helpstring, 'local_o365')
            );
        }
        $mform->addGroup($elements, 'buttons', '', ' ', false);
        $help = html_writer::tag('ul', $help, ['class' => 'list-unstyled text-muted small']);
        $mform->addElement('static', 'buttonshelp', '', $help);
        $mform->closeHeaderBefore('buttons');
    }

    /**
     * Set the ticked features.
     *
     * @param array $features Feature keys.
     */
    public function set_features(array $features): void {
        $data = [];
        foreach (array_keys(feature_map::get_features()) as $key) {
            $data['feature_' . $key] = in_array($key, $features, true) ? 1 : 0;
        }

        $this->set_data($data);
    }

    /**
     * Get the ticked features from the submitted data, and the features every site needs.
     *
     * A ticked feature is left out if a feature it needs is not ticked, as it can't be used without it. It is disabled on the
     * page in that case, so it is only submitted ticked without JavaScript.
     *
     * @param \stdClass $data The submitted data.
     * @return array Feature keys.
     */
    public static function get_features_from_data(\stdClass $data): array {
        $features = [];
        foreach (array_keys(feature_map::get_features()) as $key) {
            if (!empty($data->{'feature_' . $key})) {
                $features[] = $key;
            }
        }

        return feature_map::filter_features($features);
    }
}
