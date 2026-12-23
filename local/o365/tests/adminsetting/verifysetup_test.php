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
 * Unit tests for the Verify setup admin setting.
 *
 * @package local_o365
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2026 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace local_o365\adminsetting;

use advanced_testcase;
use local_o365\permissions\feature_map;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/adminlib.php');

/**
 * Unit tests for the class verifysetup.
 *
 * @group local_o365
 * @group office365
 * @coversDefaultClass \local_o365\adminsetting\verifysetup
 */
final class verifysetup_test extends advanced_testcase {
    /**
     * A stored result only matches the features whose permissions it checked, in any order, and a result that doesn't say
     * which features it checked matches none.
     *
     * @return void
     * @covers ::result_matches_features
     */
    public function test_result_matches_features(): void {
        $features = [feature_map::FEATURE_SSO, feature_map::FEATURE_INTEGRATION];
        $result = (object) ['features' => $features];

        $this->assertTrue(verifysetup::result_matches_features($result, array_reverse($features)));
        $this->assertFalse(verifysetup::result_matches_features(
            $result,
            array_merge($features, [feature_map::FEATURE_ONENOTE])
        ));
        $this->assertFalse(verifysetup::result_matches_features((object) [], $features));
    }

    /**
     * A stored result that checked other features than the ones in use now is not shown, and the setup has to be verified
     * again.
     *
     * @return void
     * @covers ::output_html
     */
    public function test_output_html_hides_result_for_other_features(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('entratenant', 'contoso.onmicrosoft.com', 'local_o365');
        $setting = new verifysetup('local_o365/verifysetup', 'Verify setup', '');
        $changed = get_string('settings_verifysetup_featureschanged', 'local_o365');

        $result = (object) ['features' => feature_map::get_features_to_check()];
        set_config('verifysetupresult', serialize($result), 'local_o365');
        $this->assertStringNotContainsString($changed, $setting->output_html(''));

        $result->features = [feature_map::FEATURE_SSO];
        set_config('verifysetupresult', serialize($result), 'local_o365');
        $this->assertStringContainsString($changed, $setting->output_html(''));
    }
}
