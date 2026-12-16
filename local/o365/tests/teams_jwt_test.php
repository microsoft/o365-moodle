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

namespace local_o365;

use advanced_testcase;
use Firebase\JWT\JWT;
use moodle_exception;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Unit tests for the Teams SSO JWT validation in local_o365_validate_teams_jwt().
 *
 * @package   local_o365
 * @copyright 2026 onwards Microsoft, Inc. (http://microsoft.com/)
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('local_o365_validate_teams_jwt')]
#[Group('local_o365')]
#[Group('office365')]
final class teams_jwt_test extends advanced_testcase {
    /** @var string Tenant ID used in the tests. */
    private const TENANTID = '11111111-2222-3333-4444-555555555555';

    /** @var string OIDC client ID used in the tests. */
    private const CLIENTID = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';

    /** @var string Key ID of the test signing key. */
    private const KID = 'testkid';

    /** @var string PEM of the private key used to sign test tokens. */
    private string $privatekey;

    /**
     * Set up the configuration and seed the JWKS cache with a freshly generated signing key.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/local/o365/lib.php');

        set_config('entratenantid', self::TENANTID, 'local_o365');
        set_config('clientid', self::CLIENTID, 'auth_oidc');

        $resource = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($resource, $privatekey);
        $this->privatekey = $privatekey;
        $details = openssl_pkey_get_details($resource);

        $keyset = ['keys' => [[
            'kty' => 'RSA',
            'use' => 'sig',
            'kid' => self::KID,
            'n' => $this->base64url($details['rsa']['n']),
            'e' => $this->base64url($details['rsa']['e']),
        ]]];
        \cache::make('local_o365', 'jwks')->set(self::TENANTID, json_encode($keyset));
    }

    /**
     * Base64url-encode a binary string.
     *
     * @param string $data The data to encode.
     * @return string
     */
    private function base64url(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Sign a token with the test key.
     *
     * @param array $claims Claims to override or add. Pass 'aud' => null to omit the audience.
     * @return string
     */
    private function make_token(array $claims): string {
        $payload = array_filter($claims + [
            'iss' => 'https://login.microsoftonline.com/' . self::TENANTID . '/v2.0',
            'upn' => 'victim@example.com',
            'iat' => time() - 10,
            'nbf' => time() - 10,
            'exp' => time() + 3600,
        ], static fn($value) => $value !== null);

        return JWT::encode($payload, $this->privatekey, 'RS256', self::KID);
    }

    /**
     * Resolve the placeholders used by the data provider.
     *
     * @param mixed $aud The audience value, or an array of values.
     * @return mixed
     */
    private function resolve_aud($aud) {
        global $CFG;

        $apiuri = 'api://' . preg_replace("(^https?://)", "", $CFG->wwwroot) . '/' . self::CLIENTID;
        $replace = static fn($value) => is_string($value)
            ? str_replace(['{clientid}', '{apiuri}'], [self::CLIENTID, $apiuri], $value)
            : $value;

        return is_array($aud) ? array_map($replace, $aud) : $replace($aud);
    }

    /**
     * Tokens whose audience is this application are accepted.
     *
     * @param mixed $aud The audience claim, with placeholders.
     * @return void
     */
    #[DataProvider('valid_audience_provider')]
    public function test_valid_audience_is_accepted($aud): void {
        $token = $this->make_token(['aud' => $this->resolve_aud($aud)]);

        $payload = local_o365_validate_teams_jwt($token);

        $this->assertSame('victim@example.com', $payload->upn);
    }

    /**
     * Data provider for accepted audiences.
     *
     * @return array
     */
    public static function valid_audience_provider(): array {
        return [
            'client id (v2.0 token)' => ['{clientid}'],
            'application id uri (v1.0 token)' => ['{apiuri}'],
            'array containing client id' => [['api://another-app', '{clientid}']],
        ];
    }

    /**
     * Tokens issued for a different application, or without an audience, are rejected.
     *
     * @param mixed $aud The audience claim, with placeholders. Null omits the claim.
     * @return void
     */
    #[DataProvider('invalid_audience_provider')]
    public function test_invalid_audience_is_rejected($aud): void {
        $token = $this->make_token(['aud' => $this->resolve_aud($aud)]);

        try {
            local_o365_validate_teams_jwt($token);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (moodle_exception $e) {
            $this->assertSame('errorjwtinvalidaudience', $e->errorcode);
        }
    }

    /**
     * Data provider for rejected audiences.
     *
     * @return array
     */
    public static function invalid_audience_provider(): array {
        return [
            'another application in the tenant' => ['api://some-other-app-in-the-tenant'],
            'microsoft graph' => ['00000003-0000-0000-c000-000000000000'],
            'missing audience' => [null],
            'empty audience array' => [[]],
            'array without this application' => [['api://another-app', 'yet-another-app']],
            'client id as a substring' => ['{clientid}-extra'],
            'client id with a prefix' => ['x{clientid}'],
        ];
    }

    /**
     * Validation fails closed when no OIDC client ID is configured.
     *
     * @return void
     */
    public function test_missing_client_id_is_rejected(): void {
        set_config('clientid', '', 'auth_oidc');
        $token = $this->make_token(['aud' => self::CLIENTID]);

        try {
            local_o365_validate_teams_jwt($token);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (moodle_exception $e) {
            $this->assertSame('errorjwtinvalidaudience', $e->errorcode);
        }
    }

    /**
     * A token from another tenant is still rejected by the issuer check.
     *
     * @return void
     */
    public function test_invalid_issuer_is_rejected(): void {
        $token = $this->make_token([
            'aud' => self::CLIENTID,
            'iss' => 'https://login.microsoftonline.com/99999999-9999-9999-9999-999999999999/v2.0',
        ]);

        try {
            local_o365_validate_teams_jwt($token);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (moodle_exception $e) {
            $this->assertSame('errorjwtinvalidissuer', $e->errorcode);
        }
    }
}
