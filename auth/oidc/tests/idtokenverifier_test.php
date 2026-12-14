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
 * ID token verifier test cases.
 *
 * @package auth_oidc
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2014 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace auth_oidc;

use Firebase\JWT\JWT;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests idtokenverifier.
 */
#[Group('auth_oidc')]
#[Group('office365')]
#[CoversClass(idtokenverifier::class)]
final class idtokenverifier_test extends \advanced_testcase {
    /** @var string Discovery document URL for the test configuration. */
    const DISCOVERY = 'https://login.example.com/tenant/v2.0/.well-known/openid-configuration';

    /** @var string JWKS URL for the test configuration. */
    const JWKSURI = 'https://login.example.com/tenant/discovery/keys';

    /**
     * Generate an RSA key pair.
     *
     * @param string $kid Key id.
     * @return array Private key resource and the matching JWK.
     */
    protected function generate_key(string $kid): array {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = openssl_pkey_get_details($key);
        $b64 = static fn(string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $jwk = [
            'kty' => 'RSA',
            'use' => 'sig',
            'kid' => $kid,
            'n' => $b64($details['rsa']['n']),
            'e' => $b64($details['rsa']['e']),
        ];
        return [$key, $jwk];
    }

    /**
     * Create a verifier whose HTTP fetches are served from memory.
     *
     * @param array $jwks The keys published by the provider.
     * @param string $issuer The issuer in the discovery document.
     * @param array $configoverrides Config overrides.
     * @return idtokenverifier
     */
    protected function get_verifier(array $jwks, string $issuer, array $configoverrides = []): idtokenverifier {
        $config = (object) array_merge([
            'authendpoint' => 'https://login.example.com/tenant/oauth2/v2.0/authorize',
            'tokenendpoint' => 'https://login.example.com/tenant/oauth2/v2.0/token',
            'idptype' => AUTH_OIDC_IDP_TYPE_MICROSOFT_IDENTITY_PLATFORM,
            'clientsecret' => 'secret',
        ], $configoverrides);
        return new class ($config, ['keys' => $jwks], $issuer) extends idtokenverifier {
            /** @var array Published keys. */
            protected $published;
            /** @var string Published issuer. */
            protected $publishedissuer;

            /**
             * Constructor.
             *
             * @param object $config Config.
             * @param array $published JWKS.
             * @param string $issuer Issuer.
             */
            public function __construct($config, array $published, string $issuer) {
                parent::__construct($config);
                $this->published = $published;
                $this->publishedissuer = $issuer;
            }

            /**
             * Serve the documents from memory.
             *
             * @param string $url URL.
             * @return array|null
             */
            protected function fetch_json(string $url): ?array {
                if ($url === idtokenverifier_test::DISCOVERY) {
                    return ['issuer' => $this->publishedissuer, 'jwks_uri' => idtokenverifier_test::JWKSURI];
                }
                if ($url === idtokenverifier_test::JWKSURI) {
                    return $this->published;
                }
                return null;
            }
        };
    }

    /**
     * Test the discovery URL derivation.
     */
    public function test_get_discovery_url(): void {
        $verifier = new idtokenverifier(
            (object) ['authendpoint' => 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize']
        );
        $this->assertSame(
            'https://login.microsoftonline.com/common/v2.0/.well-known/openid-configuration',
            $verifier->get_discovery_url()
        );
        $verifier = new idtokenverifier(
            (object) ['authendpoint' => 'https://login.microsoftonline.com/common/oauth2/authorize']
        );
        $this->assertSame(
            'https://login.microsoftonline.com/common/.well-known/openid-configuration',
            $verifier->get_discovery_url()
        );
        foreach (['organizations', 'consumers'] as $tenant) {
            $verifier = new idtokenverifier(
                (object) ['authendpoint' => 'https://login.microsoftonline.com/' . $tenant . '/oauth2/authorize']
            );
            $this->assertSame(
                'https://login.microsoftonline.com/common/.well-known/openid-configuration',
                $verifier->get_discovery_url()
            );
            $verifier = new idtokenverifier(
                (object) ['tokenendpoint' => 'https://login.microsoftonline.com/' . $tenant . '/oauth2/v2.0/token']
            );
            $this->assertSame(
                'https://login.microsoftonline.com/' . $tenant . '/v2.0/.well-known/openid-configuration',
                $verifier->get_discovery_url()
            );
        }
        $verifier = new idtokenverifier((object) [
            'idptype' => AUTH_OIDC_IDP_TYPE_OTHER,
            'authendpoint' => 'https://idp.example.com/organizations/oauth2/authorize',
        ]);
        $this->assertSame(
            'https://idp.example.com/organizations/.well-known/openid-configuration',
            $verifier->get_discovery_url()
        );
        $verifier = new idtokenverifier((object) ['authendpoint' => 'http://idp.example.com/authorize']);
        $this->assertNull($verifier->get_discovery_url());
    }

    /**
     * Test verification of valid and invalid tokens.
     */
    public function test_verify(): void {
        $this->resetAfterTest(true);
        [$private, $jwk] = $this->generate_key('kid1');
        [$otherprivate] = $this->generate_key('kid1');
        $issuer = 'https://login.example.com/{tenantid}/v2.0';
        $claims = ['sub' => 's', 'tid' => 'tid1', 'iss' => 'https://login.example.com/tid1/v2.0', 'exp' => time() + 3600];
        $verifier = $this->get_verifier([$jwk], $issuer);

        // Valid token.
        $verifier->verify(JWT::encode($claims, $private, 'RS256', 'kid1'));

        // Signed with a different key.
        $this->expectException(\moodle_exception::class);
        $verifier->verify(JWT::encode($claims, $otherprivate, 'RS256', 'kid1'));
    }

    /**
     * Data provider for test_verify_rejected.
     *
     * @return array
     */
    public static function dataprovider_rejected(): array {
        return [
            'wrong issuer' => [['iss' => 'https://evil.example.com/tid1/v2.0']],
            'wrong tenant in issuer' => [['tid' => 'tid2']],
            'missing issuer' => [['iss' => null]],
            'expired' => [['exp' => time() - 7200]],
        ];
    }

    /**
     * Test that tokens with bad claims are rejected.
     *
     * @param array $overrides Claim overrides.
     */
    #[DataProvider('dataprovider_rejected')]
    public function test_verify_rejected(array $overrides): void {
        $this->resetAfterTest(true);
        [$private, $jwk] = $this->generate_key('kid1');
        $claims = array_filter(array_merge(
            ['sub' => 's', 'tid' => 'tid1', 'iss' => 'https://login.example.com/tid1/v2.0', 'exp' => time() + 3600],
            $overrides
        ), static fn($value) => $value !== null);
        $verifier = $this->get_verifier([$jwk], 'https://login.example.com/{tenantid}/v2.0');
        $this->expectException(\moodle_exception::class);
        $verifier->verify(JWT::encode($claims, $private, 'RS256', 'kid1'));
    }

    /**
     * Test that an unsigned token is rejected.
     */
    public function test_verify_alg_none(): void {
        $this->resetAfterTest(true);
        [, $jwk] = $this->generate_key('kid1');
        $encode = static fn(array $data): string => rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');
        $token = $encode(['alg' => 'none', 'typ' => 'JWT']) . '.' . $encode(['sub' => 'admin', 'exp' => time() + 3600]) . '.';
        $verifier = $this->get_verifier([$jwk], 'https://login.example.com/tenant/v2.0');
        $this->expectException(\moodle_exception::class);
        $verifier->verify($token);
    }

    /**
     * Test that a Microsoft provider fails closed when the keys cannot be obtained.
     */
    public function test_verify_fails_closed(): void {
        $this->resetAfterTest(true);
        [$private] = $this->generate_key('kid1');
        $token = JWT::encode(['sub' => 's', 'exp' => time() + 3600], $private, 'RS256', 'kid1');
        $verifier = $this->get_verifier([], 'x', ['authendpoint' => 'http://insecure.example.com/authorize']);
        $this->expectException(\moodle_exception::class);
        $verifier->verify($token);
    }

    /**
     * Test HMAC tokens are verified with the client secret.
     */
    public function test_verify_hmac(): void {
        $this->resetAfterTest(true);
        $verifier = $this->get_verifier([], 'x');
        $claims = ['sub' => 's', 'exp' => time() + 3600];
        $verifier->verify(JWT::encode($claims, 'secret', 'HS256'));
        $this->expectException(\moodle_exception::class);
        $verifier->verify(JWT::encode($claims, 'wrongsecret', 'HS256'));
    }
}
