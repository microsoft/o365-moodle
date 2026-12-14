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
 * ID token signature and issuer verification.
 *
 * @package auth_oidc
 * @author Enovation Solutions
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright (C) 2014 onwards Microsoft, Inc. (http://microsoft.com/)
 */

namespace auth_oidc;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use moodle_exception;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/lib/filelib.php');

/**
 * Verifies the signature and issuer of an id_token using the identity provider's published signing keys (JWKS).
 */
class idtokenverifier {
    /** @var int Seconds the cached discovery document and keys are used for. */
    const CACHE_TTL = DAYSECS;

    /** @var int Minimum seconds between forced key refreshes, to limit fetches triggered by unknown key ids. */
    const REFRESH_INTERVAL = 300;

    /** @var int Allowed clock skew in seconds. */
    const LEEWAY = 300;

    /** @var object Plugin configuration. */
    protected $config;

    /**
     * Constructor.
     *
     * @param object $config The auth_oidc configuration.
     */
    public function __construct($config) {
        $this->config = $config;
    }

    /**
     * Derive the OpenID Connect discovery document URL from the configured endpoints.
     *
     * @return string|null The URL, or null if it cannot be derived.
     */
    public function get_discovery_url(): ?string {
        $endpoint = (string) ($this->config->authendpoint ?? '');
        if ($endpoint === '') {
            $endpoint = (string) ($this->config->tokenendpoint ?? '');
        }
        $parts = parse_url($endpoint);
        if (empty($parts['scheme']) || strtolower($parts['scheme']) !== 'https' || empty($parts['host'])) {
            return null;
        }
        $base = 'https://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $path = $parts['path'] ?? '';

        if (preg_match('#^(.*)/oauth2/v2\.0/(authorize|token)$#', $path, $matches)) {
            return $base . $matches[1] . '/v2.0/.well-known/openid-configuration';
        }
        if (preg_match('#^(.*)/oauth2/(authorize|token)$#', $path, $matches)) {
            $tenantpath = $matches[1];
            if ($this->is_verification_mandatory()) {
                // The version 1.0 discovery document does not exist for the Microsoft organizations and consumers tenants,
                // but the common one is served and lists the same signing keys and the {tenantid} issuer template.
                $tenantpath = preg_replace('#/(organizations|consumers)$#i', '/common', $tenantpath);
            }
            return $base . $tenantpath . '/.well-known/openid-configuration';
        }
        if (preg_match('#^(.*)/(authorize|token)$#', $path, $matches)) {
            return $base . $matches[1] . '/.well-known/openid-configuration';
        }
        return null;
    }

    /**
     * Whether verification is mandatory, i.e. the provider is a Microsoft one whose keys can always be discovered.
     *
     * @return bool
     */
    protected function is_verification_mandatory(): bool {
        $idptype = $this->config->idptype ?? null;
        return $idptype === null
            || (int) $idptype !== AUTH_OIDC_IDP_TYPE_OTHER;
    }

    /**
     * Fetch and decode a JSON document.
     *
     * @param string $url The HTTPS URL to fetch.
     * @return array|null The decoded document, or null on failure.
     */
    protected function fetch_json(string $url): ?array {
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            return null;
        }
        $curl = new \curl();
        $response = $curl->get($url, [], ['CURLOPT_TIMEOUT' => 10, 'CURLOPT_CONNECTTIMEOUT' => 5]);
        $info = $curl->get_info();
        if ($curl->get_errno() || empty($info['http_code']) || (int) $info['http_code'] !== 200) {
            return null;
        }
        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Get the discovery document and the signing keys, from cache when possible.
     *
     * @param bool $forcerefresh Ignore the cached keys (subject to a minimum refresh interval).
     * @return array|null Array with 'issuer' and 'keys', or null if they could not be obtained.
     */
    protected function get_provider_metadata(bool $forcerefresh = false): ?array {
        $discoveryurl = $this->get_discovery_url();
        if ($discoveryurl === null) {
            return null;
        }
        $cache = \cache::make_from_params(\cache_store::MODE_APPLICATION, 'auth_oidc', 'jwks');
        $cachekey = sha1($discoveryurl);
        $cached = $cache->get($cachekey);
        $now = time();
        if (is_array($cached)) {
            $age = $now - $cached['fetched'];
            if ($forcerefresh ? $age < self::REFRESH_INTERVAL : $age < self::CACHE_TTL) {
                return $cached;
            }
        }

        $discovery = $this->fetch_json($discoveryurl);
        if (empty($discovery['jwks_uri']) || empty($discovery['issuer'])) {
            return is_array($cached) ? $cached : null;
        }
        $jwks = $this->fetch_json($discovery['jwks_uri']);
        if (empty($jwks['keys']) || !is_array($jwks['keys'])) {
            return is_array($cached) ? $cached : null;
        }
        $metadata = ['issuer' => $discovery['issuer'], 'keys' => $jwks, 'fetched' => $now];
        $cache->set($cachekey, $metadata);
        return $metadata;
    }

    /**
     * Check that a token's issuer matches the provider's issuer.
     *
     * @param string $expected The issuer from the discovery document, possibly containing a {tenantid} placeholder.
     * @param object $payload The verified token payload.
     * @return bool
     */
    protected function issuer_matches(string $expected, $payload): bool {
        if (empty($payload->iss) || !is_string($payload->iss)) {
            return false;
        }
        if (strpos($expected, '{tenantid}') !== false) {
            if (empty($payload->tid) || !is_string($payload->tid)) {
                return false;
            }
            $expected = str_replace('{tenantid}', $payload->tid, $expected);
        }
        return hash_equals($expected, $payload->iss);
    }

    /**
     * Verify the signature, time claims and issuer of an id_token.
     *
     * @param string $encoded The encoded id_token.
     * @throws moodle_exception If the token cannot be verified.
     */
    public function verify(string $encoded): void {
        $parts = explode('.', $encoded);
        $header = count($parts) === 3 ? json_decode(base64_decode(strtr($parts[0], '-_', '+/')), true) : null;
        if (!is_array($header) || empty($header['alg']) || !is_string($header['alg'])) {
            throw new moodle_exception('errorauthinvalididtoken', 'auth_oidc');
        }
        $alg = $header['alg'];

        $previousleeway = JWT::$leeway;
        JWT::$leeway = self::LEEWAY;
        try {
            if (in_array($alg, ['HS256', 'HS384', 'HS512'], true)) {
                // Symmetric algorithms are verified with the client secret, as required by OpenID Connect Core 10.1.
                $secret = (string) ($this->config->clientsecret ?? '');
                if ($secret === '') {
                    throw new moodle_exception('errorauthinvalididtoken', 'auth_oidc');
                }
                JWT::decode($encoded, new Key($secret, $alg));
                return;
            }

            $metadata = $this->get_provider_metadata();
            if ($metadata === null) {
                if ($this->is_verification_mandatory()) {
                    utils::debug('Could not obtain signing keys.', __METHOD__);
                    throw new moodle_exception('errorauthinvalididtoken', 'auth_oidc');
                }
                // Other providers whose discovery document cannot be located are not verified.
                utils::debug('Signing keys not available for this provider, signature not verified.', __METHOD__);
                return;
            }

            $kid = $header['kid'] ?? null;
            $keys = JWK::parseKeySet($metadata['keys'], $alg);
            if ($kid !== null && !isset($keys[$kid])) {
                // The provider may have rotated its keys.
                $refreshed = $this->get_provider_metadata(true);
                if ($refreshed !== null) {
                    $metadata = $refreshed;
                    $keys = JWK::parseKeySet($metadata['keys'], $alg);
                }
            }
            $payload = JWT::decode($encoded, $keys);
            if (!$this->issuer_matches($metadata['issuer'], $payload)) {
                utils::debug('Invalid issuer.', __METHOD__, $payload);
                throw new moodle_exception('errorauthinvalididtoken', 'auth_oidc');
            }
        } catch (moodle_exception $e) {
            throw $e;
        } catch (\Throwable $e) {
            utils::debug('Id token verification failed: ' . $e->getMessage(), __METHOD__);
            throw new moodle_exception('errorauthinvalididtoken', 'auth_oidc');
        } finally {
            JWT::$leeway = $previousleeway;
        }
    }
}
