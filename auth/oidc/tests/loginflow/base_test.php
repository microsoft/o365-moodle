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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace auth_oidc\loginflow;

use advanced_testcase;
use auth_oidc\idtokenverifier;
use auth_oidc\jwt;
use core\plugininfo\auth as auth_plugininfo;
use phpunit_util;

/**
 * Unit tests for the class \auth_oidc\loginflow\base.
 *
 * @package    auth_oidc
 * @copyright  2026 Enovation Solutions
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @group      auth_oidc
 * @group      office365
 * @coversDefaultClass \auth_oidc\loginflow\base
 */
final class base_test extends advanced_testcase {
    /**
     * Set up test environment.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);

        // Lib.php isn't autoloaded, and AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID below is defined there.
        require_once(__DIR__ . '/../../lib.php');

        auth_plugininfo::enable_plugin('oidc', 1);

        // Avoid the Microsoft identity platform IdP type, which forces a Graph API call regardless of field
        // mapping, so get_userinfo() takes the token-based path this test exercises.
        set_config('idptype', AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID, 'auth_oidc');
    }

    /**
     * get_userinfo() must leave the user's email unset when the IdP provided neither an email claim nor an
     * email-shaped user principal name, and placeholder generation is disabled (the default) — instead of
     * silently synthesizing an address.
     *
     * @return void
     * @covers ::get_userinfo
     */
    public function test_get_userinfo_leaves_email_unset_when_no_valid_email_and_generation_disabled(): void {
        $userinfo = $this->get_userinfo_for_token('jdoe', [
            'oid' => 'oid-jdoe',
            'upn' => 'CONTOSO\\jdoe',
            'given_name' => 'John',
            'family_name' => 'Doe',
        ]);

        $this->assertArrayNotHasKey('email', $userinfo);
    }

    /**
     * get_userinfo() must generate and apply a placeholder email address when the IdP provided no usable
     * email address and the site is configured to generate one.
     *
     * Regression test for https://github.com/microsoft/o365-moodle/issues/2839.
     *
     * @return void
     * @covers ::get_userinfo
     */
    public function test_get_userinfo_generates_placeholder_email_end_to_end(): void {
        set_config('generatedummyemail', 1, 'auth_oidc');
        set_config('dummyemaildomain', 'example.test', 'auth_oidc');

        $userinfo = $this->get_userinfo_for_token('jdoe', [
            'oid' => 'oid-jdoe',
            'upn' => 'CONTOSO\\jdoe',
            'given_name' => 'John',
            'family_name' => 'Doe',
        ]);

        $this->assertSame('contosojdoe@example.test', $userinfo['email']);
    }

    /**
     * get_userinfo() must still use a genuine email claim from the IdP in preference to generating a
     * placeholder address, even when placeholder generation is enabled.
     *
     * @return void
     * @covers ::get_userinfo
     */
    public function test_get_userinfo_prefers_email_claim_over_placeholder(): void {
        set_config('generatedummyemail', 1, 'auth_oidc');
        set_config('dummyemaildomain', 'example.test', 'auth_oidc');

        $userinfo = $this->get_userinfo_for_token('jdoe', [
            'oid' => 'oid-jdoe',
            'upn' => 'CONTOSO\\jdoe',
            'email' => 'john.doe@contoso.com',
            'given_name' => 'John',
            'family_name' => 'Doe',
        ]);

        $this->assertSame('john.doe@contoso.com', $userinfo['email']);
    }

    /**
     * Store an auth_oidc_token record carrying the given claims (used for both the ID token and access
     * token), and return the array produced by get_userinfo() for it.
     *
     * @param string $username The Moodle username the token is stored against.
     * @param array $claims The JWT claims to encode into the stored ID and access tokens.
     * @return array
     */
    private function get_userinfo_for_token(string $username, array $claims): array {
        global $DB;

        $encodedtoken = $this->encode_jwt($claims);

        $DB->insert_record('auth_oidc_token', (object) [
            'oidcuniqid' => 'oidcuniqid-' . $username,
            'username' => $username,
            'userid' => 0,
            'oidcusername' => $username,
            'useridentifier' => '',
            'scope' => '',
            'tokenresource' => '',
            'authcode' => '',
            'token' => $encodedtoken,
            'expiry' => time() + 3600,
            'refreshtoken' => '',
            'idtoken' => $encodedtoken,
        ]);

        $loginflow = new base();
        $userinfo = $loginflow->get_userinfo($username);
        $this->assertIsArray($userinfo);

        return $userinfo;
    }

    /**
     * Build a minimal, unsigned, encoded JWT string carrying the given claims, decodable by
     * \auth_oidc\jwt::instance_from_encoded().
     *
     * @param array $claims The claims to encode into the JWT payload.
     * @return string
     */
    private function encode_jwt(array $claims): string {
        $header = base64_encode(json_encode(['alg' => 'RS256']));
        $payload = base64_encode(json_encode($claims));

        return $header . '.' . $payload . '.signature';
    }

    /**
     * Data provider for test_is_user_from_additional_tenant.
     *
     * @return array
     */
    public static function is_user_from_additional_tenant_provider(): array {
        $hosting = 'abcdef12-3456-7890-abcd-ef1234567890';
        $other = '22222222-2222-2222-2222-222222222222';
        $endpoint = 'https://login.microsoftonline.com/' . $hosting . '/oauth2/v2.0/authorize';
        $commonendpoint = 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize';

        return [
            'Hosting tenant matches token' => [$hosting, '', $hosting, false],
            'Hosting tenant matches token, different case' => [$hosting, '', strtoupper($hosting), false],
            'Hosting tenant differs from token' => [$hosting, '', $other, true],
            'Token has no tenant ID' => [$hosting, '', null, true],
            'Token has no tenant ID and hosting tenant not recorded' => ['', '', null, true],
            'Hosting tenant not recorded, no tenant in endpoint' => ['', $commonendpoint, $other, false],
            'Hosting tenant not recorded, endpoint tenant matches token' => ['', $endpoint, $hosting, false],
            'Hosting tenant not recorded, endpoint tenant differs from token' => ['', $endpoint, $other, true],
            'Recorded hosting tenant takes precedence over endpoint' => [$other, $endpoint, $hosting, true],
        ];
    }

    /**
     * Test that users are only identified as coming from an additional tenant when the tenants can be compared.
     *
     * @param string $hostingtenantid The local_o365 entratenantid setting.
     * @param string $authendpoint The auth_oidc authendpoint setting.
     * @param string|null $tokentenantid The tid claim of the token, null for no claim.
     * @param bool $expected The expected result.
     * @return void
     * @dataProvider is_user_from_additional_tenant_provider
     * @covers ::is_user_from_additional_tenant
     */
    public function test_is_user_from_additional_tenant(
        string $hostingtenantid,
        string $authendpoint,
        ?string $tokentenantid,
        bool $expected
    ): void {
        set_config('entratenantid', $hostingtenantid, 'local_o365');
        set_config('authendpoint', $authendpoint, 'auth_oidc');

        $claims = ['sub' => 'subject'];
        if ($tokentenantid !== null) {
            $claims['tid'] = $tokentenantid;
        }
        $token = new jwt();
        $token->set_claims($claims);

        $loginflow = new base();
        $result = phpunit_util::call_internal_method($loginflow, 'is_user_from_additional_tenant', [$token], base::class);

        $this->assertSame($expected, $result);
    }

    /**
     * Test that get_userinfo() falls back to token based field mapping when the Graph API client cannot be created,
     * for example because the admin consent flow has not completed and there is no application token.
     *
     * @return void
     * @covers ::get_userinfo
     */
    public function test_get_userinfo_falls_back_to_token_when_graph_api_unavailable(): void {
        global $DB;

        if (!auth_oidc_is_local_365_installed()) {
            $this->markTestSkipped('This test requires local_o365 to be installed.');
        }

        // No hosting tenant recorded and no application token, so the Graph API client cannot be created.
        set_config('entratenantid', '', 'local_o365');
        set_config('idptype', AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM, 'auth_oidc');
        set_config('field_updatelocal_firstname', 'oncreate', 'auth_oidc');
        set_config('field_map_firstname', 'givenName', 'auth_oidc');

        $encode = static function (array $claims): string {
            return base64_encode(json_encode(['alg' => 'none'])) . '.' .
                rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=') . '.sig';
        };
        $claims = [
            'tid' => '33333333-3333-3333-3333-333333333333',
            'oid' => 'object-id',
            'preferred_username' => 'jane@example.com',
            'email' => 'jane@example.com',
            'given_name' => 'Jane',
            'family_name' => 'Doe',
        ];

        $DB->insert_record('auth_oidc_token', (object) [
            'oidcuniqid' => 'oidcuniqid',
            'username' => 'jane@example.com',
            'userid' => 0,
            'oidcusername' => 'jane@example.com',
            'scope' => 'openid',
            'resource' => 'resource',
            'authcode' => 'authcode',
            'token' => $encode($claims),
            'expiry' => time() + 3600,
            'refreshtoken' => 'refresh',
            'idtoken' => $encode($claims),
        ]);

        $loginflow = new base();
        $userinfo = $loginflow->get_userinfo('jane@example.com');

        $this->assertIsArray($userinfo);
        $this->assertSame('Jane', $userinfo['firstname']);
    }

    /**
     * Dataprovider for test_process_idtoken_claims.
     *
     * @return array
     */
    public static function dataprovider_process_idtoken_claims(): array {
        return [
            'valid' => [[], true],
            'valid array aud' => [['aud' => ['other', 'clientid']], true],
            'expired' => [['exp' => time() - 3600], false],
            'missing exp' => [['exp' => null], false],
            'not yet valid' => [['nbf' => time() + 3600], false],
            'wrong audience' => [['aud' => 'otherclient'], false],
            'missing audience' => [['aud' => null], false],
        ];
    }

    /**
     * Test process_idtoken validates the exp, nbf and aud claims.
     *
     * @dataProvider dataprovider_process_idtoken_claims
     * @covers \auth_oidc\loginflow\base::process_idtoken
     *
     * @param array $overrides Claims to override in the token.
     * @param bool $valid Whether the token should be accepted.
     */
    public function test_process_idtoken_claims(array $overrides, bool $valid): void {
        $this->resetAfterTest(true);
        set_config('clientid', 'clientid', 'auth_oidc');

        $claims = array_filter(array_merge([
            'sub' => 'subject',
            'oid' => 'objectid',
            'nonce' => 'nonce',
            'aud' => 'clientid',
            'exp' => time() + 3600,
        ], $overrides), static fn($value) => $value !== null);
        $encode = static fn(array $data): string => rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');
        $encoded = $encode(['alg' => 'RS256']) . '.' . $encode($claims) . '.signature';

        // The signature check is covered by idtokenverifier_test.
        $loginflow = new class extends base {
            /**
             * Skip signature verification.
             *
             * @return idtokenverifier
             */
            protected function get_idtoken_verifier(): idtokenverifier {
                return new class (new \stdClass()) extends idtokenverifier {
                    /**
                     * Accept any token.
                     *
                     * @param string $encoded Token.
                     */
                    public function verify(string $encoded): void {
                    }
                };
            }
        };
        if (!$valid) {
            $this->expectException(\moodle_exception::class);
            $this->expectExceptionMessage(get_string('errorauthinvalididtoken', 'auth_oidc'));
        }
        [$uniqid] = phpunit_util::call_internal_method($loginflow, 'process_idtoken', [$encoded, 'nonce'], base::class);
        $this->assertSame('objectid', $uniqid);
    }

    /**
     * Call a protected method of the login flow.
     *
     * @param base $loginflow
     * @param string $method
     * @param mixed ...$args
     * @return mixed
     */
    private function call_protected(base $loginflow, string $method, ...$args) {
        $reflection = new \ReflectionMethod($loginflow, $method);

        return $reflection->invoke($loginflow, ...$args);
    }

    /**
     * Data provider for test_get_oidc_username_from_token_claim_auto.
     *
     * @return array
     */
    public static function auto_binding_claim_provider(): array {
        require_once(__DIR__ . '/../../lib.php');

        $claims = [
            'upn' => 'jane@contoso.com',
            'preferred_username' => 'jane.preferred@contoso.com',
            'oid' => 'object-id',
            'sub' => 'subject',
        ];

        return [
            'External ID uses oid' => [AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID, $claims, 'object-id'],
            'External ID falls back to sub' => [
                AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID,
                ['preferred_username' => 'jane.preferred@contoso.com', 'sub' => 'subject'],
                'subject',
            ],
            'External ID does not use the sign-in name' => [
                AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID,
                ['preferred_username' => 'jane.preferred@contoso.com', 'email' => 'jane@contoso.com', 'oid' => 'object-id'],
                'object-id',
            ],
            'identity platform uses preferred_username' => [
                AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM, $claims, 'jane.preferred@contoso.com',
            ],
            'Entra ID uses upn' => [AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_ID, $claims, 'jane@contoso.com'],
        ];
    }

    /**
     * The automatic binding username claim depends on the IdP type, and uses stable identifiers for External ID.
     *
     * @dataProvider auto_binding_claim_provider
     * @param int $idptype
     * @param array $claims
     * @param string $expected
     * @return void
     * @covers ::get_oidc_username_from_token_claim
     */
    public function test_get_oidc_username_from_token_claim_auto(int $idptype, array $claims, string $expected): void {
        set_config('idptype', $idptype, 'auth_oidc');
        $idtoken = jwt::instance_from_encoded($this->encode_jwt($claims));

        $this->assertSame(
            $expected,
            $this->call_protected(new base(), 'get_oidc_username_from_token_claim', $idtoken, 'auto')
        );
    }

    /**
     * An explicitly selected binding username claim is used for External ID, instead of the automatic choice.
     *
     * @return void
     * @covers ::get_oidc_username_from_token_claim
     */
    public function test_get_oidc_username_from_token_claim_explicit_claim_with_external_id(): void {
        set_config('idptype', AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID, 'auth_oidc');
        $idtoken = jwt::instance_from_encoded($this->encode_jwt([
            'preferred_username' => 'jane@contoso.com',
            'oid' => 'object-id',
        ]));

        $this->assertSame(
            'jane@contoso.com',
            $this->call_protected(new base(), 'get_oidc_username_from_token_claim', $idtoken, 'preferred_username')
        );
    }

    /**
     * Data provider for test_get_oidc_username_from_token_claim_missing_explicit_claim().
     *
     * @return array
     */
    public static function missing_explicit_claim_provider(): array {
        return [
            'External ID falls back to oid' => [
                AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID,
                ['oid' => 'object-id', 'sub' => 'subject', 'preferred_username' => 'jane@contoso.com'],
                'object-id',
            ],
            'External ID falls back to sub without oid' => [
                AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID,
                ['sub' => 'subject', 'preferred_username' => 'jane@contoso.com'],
                'subject',
            ],
            'identity platform has no fallback' => [
                AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM,
                ['oid' => 'object-id', 'sub' => 'subject', 'preferred_username' => 'jane@contoso.com'],
                '',
            ],
        ];
    }

    /**
     * When the explicitly selected binding username claim is missing from the token, External ID uses the object ID,
     * or the subject, while the other IdP types are unchanged.
     *
     * @dataProvider missing_explicit_claim_provider
     * @param int $idptype
     * @param array $claims The claims of the token, which has no email claim.
     * @param string $expected
     * @return void
     * @covers ::get_oidc_username_from_token_claim
     */
    public function test_get_oidc_username_from_token_claim_missing_explicit_claim(
        int $idptype,
        array $claims,
        string $expected
    ): void {
        set_config('idptype', $idptype, 'auth_oidc');
        $idtoken = jwt::instance_from_encoded($this->encode_jwt($claims));

        $this->assertEmpty($idtoken->claim('email'));
        $this->assertEquals(
            $expected,
            $this->call_protected(new base(), 'get_oidc_username_from_token_claim', $idtoken, 'email')
        );
    }

    /**
     * A token can be created for an External ID user whose explicitly selected binding claim is missing from the ID token,
     * using the object ID, as the creation of the token of a first-time login requires a user identifier.
     *
     * The login itself cannot be completed in a unit test, as there is no session to regenerate.
     *
     * @return void
     * @covers ::createtoken
     * @covers ::get_oidc_username_from_token_claim
     */
    public function test_createtoken_for_external_id_with_missing_explicit_claim_uses_object_id(): void {
        global $DB;

        set_config('idptype', AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID, 'auth_oidc');
        set_config('bindingusernameclaim', 'email', 'auth_oidc');
        $idtoken = jwt::instance_from_encoded($this->encode_jwt([
            'oid' => 'a1b2c3d4-0000-4000-8000-000000000001',
            'sub' => 'subject',
            'preferred_username' => 'jdoe@contoso.onmicrosoft.com',
        ]));
        $tokenparams = [
            'access_token' => 'access-token',
            'id_token' => 'id-token',
            'expires_in' => 3600,
            'resource' => 'resource',
            'scope' => 'scope',
        ];

        $tokenrec = $this->call_protected(
            new base(),
            'createtoken',
            'a1b2c3d4-0000-4000-8000-000000000001',
            'a1b2c3d4-0000-4000-8000-000000000001',
            ['code' => 'authcode'],
            $tokenparams,
            $idtoken
        );

        $this->assertNotEmpty($tokenrec->id);
        $saved = $DB->get_record('auth_oidc_token', ['id' => $tokenrec->id], '*', MUST_EXIST);
        $this->assertSame('a1b2c3d4-0000-4000-8000-000000000001', $saved->useridentifier);
        $this->assertSame('a1b2c3d4-0000-4000-8000-000000000001', $saved->oidcusername);
    }

    /**
     * User restrictions are applied for the Microsoft IdP types, but not for External ID.
     *
     * @return void
     * @covers ::checkrestrictions
     */
    public function test_checkrestrictions_is_skipped_for_external_id(): void {
        set_config('bindingusernameclaim', 'preferred_username', 'auth_oidc');
        set_config('userrestrictions', '^nobody@', 'auth_oidc');
        $idtoken = jwt::instance_from_encoded($this->encode_jwt([
            'preferred_username' => 'jane@contoso.com',
            'oid' => 'object-id',
        ]));

        set_config('idptype', AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM, 'auth_oidc');
        $this->assertFalse($this->call_protected(new base(), 'checkrestrictions', $idtoken));

        set_config('idptype', AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID, 'auth_oidc');
        $this->assertTrue($this->call_protected(new base(), 'checkrestrictions', $idtoken));
    }

    /**
     * User restrictions that the user meets are still passed for the Microsoft IdP types.
     *
     * @return void
     * @covers ::checkrestrictions
     */
    public function test_checkrestrictions_passes_matching_restriction(): void {
        set_config('idptype', AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM, 'auth_oidc');
        set_config('bindingusernameclaim', 'preferred_username', 'auth_oidc');
        set_config('userrestrictions', '^jane@', 'auth_oidc');
        $idtoken = jwt::instance_from_encoded($this->encode_jwt(['preferred_username' => 'jane@contoso.com']));

        $this->assertTrue($this->call_protected(new base(), 'checkrestrictions', $idtoken));
    }

    /**
     * The field mapping of External ID users uses the information from the tokens.
     *
     * @return void
     * @covers ::get_userinfo
     */
    public function test_get_userinfo_for_external_id_uses_token_claims(): void {
        set_config('idptype', AUTH_OIDC_IDP_TYPE_MICROSOFT_ENTRA_EXTERNAL_ID, 'auth_oidc');
        set_config('field_map_firstname', 'givenName', 'auth_oidc');
        set_config('field_map_lastname', 'surname', 'auth_oidc');

        $userinfo = $this->get_userinfo_for_token('jdoe', [
            'oid' => 'oid-jdoe',
            'preferred_username' => 'jdoe@contoso.onmicrosoft.com',
            'email' => 'john.doe@contoso.com',
            'given_name' => 'John',
            'family_name' => 'Doe',
        ]);

        $this->assertSame('John', $userinfo['firstname']);
        $this->assertSame('Doe', $userinfo['lastname']);
        $this->assertSame('john.doe@contoso.com', $userinfo['email']);
    }

    /**
     * A date received in a custom claim and mapped to a datetime custom profile field must be converted to a
     * timestamp by the token based field mapping, instead of being saved as the raw string.
     *
     * @return void
     * @covers ::apply_configured_fieldmap_from_token
     */
    public function test_get_userinfo_converts_date_claim_for_datetime_profile_field(): void {
        global $CFG, $DB;

        $CFG->forcetimezone = 'Europe/Dublin';

        $categoryid = $DB->insert_record('user_info_category', (object)['name' => 'OIDC test', 'sortorder' => 1]);
        $DB->insert_record('user_info_field', (object)[
            'shortname' => 'oidchiredate',
            'name' => 'Hire date',
            'datatype' => 'datetime',
            'description' => '',
            'descriptionformat' => FORMAT_HTML,
            'categoryid' => $categoryid,
            'sortorder' => 1,
            'required' => 0,
            'locked' => 0,
            'visible' => 2,
            'forceunique' => 0,
            'signup' => 0,
            'defaultdata' => '',
            'defaultdataformat' => 0,
            'param1' => 2000,
            'param2' => 2100,
            'param3' => 0,
        ]);

        set_config('customclaims', 'hiredate', 'auth_oidc');
        set_config('field_map_profile_field_oidchiredate', 'hiredate', 'auth_oidc');

        $userinfo = $this->get_userinfo_for_token('jdoe', [
            'oid' => 'oid-jdoe',
            'preferred_username' => 'jdoe@contoso.onmicrosoft.com',
            'email' => 'john.doe@contoso.com',
            'hiredate' => '2026/12/14',
        ]);

        $expected = (new \DateTime('2026-12-14 00:00:00', new \DateTimeZone('Europe/Dublin')))->getTimestamp();
        $this->assertSame($expected, $userinfo['profile_field_oidchiredate']);
    }
}
