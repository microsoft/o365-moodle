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
 * This page displays a course page in a Microsoft Teams tab.
 *
 * @package local_o365
 * @author Lai Wei <lai.wei@enovation.ie>
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2018 onwards Microsoft, Inc. (http://microsoft.com/)
 */

use core\url;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- This file is called from Microsoft Teams tab.
require_once(__DIR__ . '/../../config.php');

\local_o365\utils::require_features_enabled();
require_once($CFG->dirroot . '/local/o365/lib.php');

local_o365_apply_teams_theme();

echo "<link rel=\"stylesheet\" type=\"text/css\" href=\"styles.css\">";
echo "<script src=\"" . $CFG->wwwroot . "/local/o365/js/MicrosoftTeams.min.js\"></script>";
echo "<script src=\"" . $CFG->wwwroot . "/local/o365/js/msal-browser.min.js\"></script>";
echo "<script src=\"https://code.jquery.com/jquery-3.1.1.js\" crossorigin=\"anonymous\"></script>";

$id = required_param('id', PARAM_INT);
$logout = optional_param('logout', 0, PARAM_INT);

if ($logout) {
    require_sesskey();
    require_logout();
}

$USER->editing = false; // Turn off editing if the page is opened in iframe.

$redirecturl = new url('/local/o365/teams_tab_redirect.php');
$coursepageurl = new url('/course/view.php', ['id' => $id]);
$oidcloginurl = new url('/auth/oidc/index.php');
$externalloginurl = new url('/login/index.php');
$ssostarturl = new url('/local/o365/sso_start.php');
$ssologinurl = new url('/local/o365/sso_login.php');

// Output login pages.
echo html_writer::start_div('local_o365_manual_login');
// Microsoft Entra ID login box.
echo html_writer::tag(
    'button',
    get_string('sso_login', 'local_o365'),
    ['onclick' => 'login()', 'class' => 'local_o365_manual_login_button']
);
// Manual login link.
echo html_writer::tag(
    'button',
    get_string('other_login', 'local_o365'),
    ['onclick' => 'otherLogin()', 'class' => 'local_o365_manual_login_button']
);
echo html_writer::end_div();

$SESSION->wantsurl = $coursepageurl;

if ($USER->id) {
    // Not a server redirect: the pages of the Teams tab only keep the Teams theme once this iframe is marked as the
    // Teams tab, and that needs the Teams SDK handshake to have succeeded first, see
    // local_o365_get_teams_frame_marker_js(). Go on to the course once the handshake has succeeded or failed, also
    // when not embedded in Teams.
    //
    // There is deliberately no timer that goes on earlier: the course page is only themed as Teams if the marker is
    // already stored when it is requested, and nothing sets the marker afterwards, so a handshake that is merely slow
    // would leave the tab without the Teams theme from the first page on. The SDK always settles the promise: it
    // rejects at once when there is no parent window (the page is opened directly), and after 60 seconds when a
    // parent never answers.
    $js = local_o365_get_teams_frame_marker_js() . "
    var continued = false;

    function continueToCourse() {
        if (!continued) {
            continued = true;
            window.location.replace('" . $coursepageurl->out(false) . "');
        }
    }

    // The handshake is started inside a promise callback: if MicrosoftTeams.min.js failed to load, evaluating
    // microsoftTeams throws a ReferenceError, which has to reach continueToCourse() like any other failure instead of
    // stopping the script before there is a promise chain, which would leave the user on this page.
    Promise.resolve().then(function() {
        return microsoftTeams.app.initialize();
    }).then(function() {
        // Go on only once the marker has been verified and stored, see the note above about not going on earlier.
        return markTeamsFrame();
    }).then(continueToCourse).catch(continueToCourse);
    ";
    echo html_writer::script($js);
    exit;
}

$tenantid = get_config('local_o365', 'entratenantid');
if (!$tenantid) {
    $tenantid = 'common';
}

$js = local_o365_get_teams_frame_marker_js() . "
// Initialize Teams SDK - must wait for it to complete before using other Teams APIs.
// Started inside a promise callback so that a SDK that failed to load, which makes evaluating microsoftTeams throw,
// also reaches the manual login fallback below.
Promise.resolve().then(function() {
    return microsoftTeams.app.initialize();
}).then(function() {
    // The handshake succeeded, so this page is embedded in Teams: mark this iframe as the Teams tab, and go on only
    // once the marker has been verified and stored.
    return markTeamsFrame();
}).then(function() {
    if (!inIframe() && !isMobileApp()) {
        window.location.href = '" . $redirecturl->out(false) . "';
    }

    microsoftTeams.app.getContext().then(function (context) {
        if (context && context.theme) {
            setTheme(context.theme);
        }
    });

    // Start SSO login after initialization
    ssoLogin();
}).catch(function(error) {
    console.error('Teams SDK initialization failed: ' + error);
    // Show manual login if Teams SDK fails
    $('.local_o365_manual_login').css('display', 'block');
});

let tenantId = '{$tenantid}';

// MSAL configuration
const msalConfig = {
    auth: {
        clientId: '" . get_config('auth_oidc', 'clientid') . "',
        authority: 'https://login.microsoftonline.com/' + tenantId,
        redirectUri: '" . $CFG->wwwroot . "/local/o365/sso_end.php',
        navigateToLoginRequestUrl: false
    },
    cache: {
        cacheLocation: 'localStorage',
        storeAuthStateInCookie: false
    }
};

function setTheme(theme) {
    if (theme) {
        $('body').addClass(theme);
    }
}

function ssoLogin() {
    var isloggedin = " . (int) ($USER->id != 0) . ";

    if (!isloggedin) {
        microsoftTeams.authentication.getAuthToken()
            .then((result) => {
                const url = '" . $ssologinurl->out() . "';

                return fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type' : 'application/x-www-form-urlencoded',
                        'Authorization' : 'Bearer ' + result
                    },
                    mode: 'cors',
                    cache: 'default'
                }).then((response) => {
                    if (response.status == 200) {
                        window.location.replace('" . $coursepageurl->out() . "'); // Redirect.
                    } else {
                        // Manual login.
                        $('.local_o365_manual_login').css('display', 'block');
                    }
                });
            })
            .catch(function (error) {
                // Manual login.
                $('.local_o365_manual_login').css('display', 'block');
            });
    }
}

function inIframe () {
    try {
        return window.self !== window.top;
    } catch (e) {
        return true;
    }
}

/**
 * This is hacky check for access from Teams mobile app.
 * It only tells if the userAgent contains the key words.
 * Providing userAgent is not modified, this will tell if the visit is from a mobile device.
 * If a visitor visits teams web site from mobile browser, Teams will tell the visitor to download mobile app and prevent access
 * by default.
 * However, if the visitor enables 'mobile mode' or equivalent, the message can be bypassed, thus this check may fail.
 */
function isMobileApp() {
    if(/Android|iPhone|iPad|iPod/i.test(navigator.userAgent)) {
        return true;
    } else {
        return false;
    }
}

function login() {
    microsoftTeams.authentication.authenticate({
        url: '" . $ssostarturl->out(false) . "',
        width: 600,
        height: 400
    }).then(function (result) {
        // MSAL - check if user is authenticated
        const msalInstance = new msal.PublicClientApplication(msalConfig);
        msalInstance.initialize().then(() => {
            const accounts = msalInstance.getAllAccounts();
            if (accounts.length > 0) {
                // login using the authenticated account
                window.location.href = '" . $oidcloginurl->out(false) . "';
            } else {
                console.error('Error: No authenticated account found. This should never happen.');
                // At this point sso login does not work. redirect to normal Moodle login page.
                window.location.href = '" . $externalloginurl->out(false) . "';
            }
        }).catch(function (error) {
            console.error('MSAL initialization failed: ' + error);
            // MSAL initialization failed. redirect to normal Moodle login page.
            window.location.href = '" . $externalloginurl->out(false) . "';
        });
    }).catch(function (reason) {
        console.log('Login failed: ' + reason);
        if (reason === 'CancelledByUser' || reason === 'FailedToOpenWindow') {
            console.log('Login was blocked by popup blocker or canceled by user.');
        }
        // At this point sso login does not work. redirect to normal Moodle login page.
        window.location.href = '" . $externalloginurl->out(false) . "';
    });
}

function otherLogin() {
    window.location.href = '" . $externalloginurl->out(false) . "';
}
";

echo html_writer::script($js);
