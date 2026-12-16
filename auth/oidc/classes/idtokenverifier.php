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
        if (is_array($cached) && isset($cached['jwks_uri'])) {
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
        $metadata = [
            'issuer' => $discovery['issuer'],
            'jwks_uri' => $discovery['jwks_uri'],
            'keys' => $jwks,
            'fetched' => $now,
        ];
        $cache->set($cachekey, $metadata);
        return $metadata;
    }

    /**
     * Get the application specific signing keys.
     *
     * Microsoft Entra ID publishes the signing keys of an application that uses a custom signing key (for example because of a
     * claims mapping policy) only at the key URL with the application id added, not in the default key set.
     *
     * @param string $jwksuri The key URL from the discovery document.
     * @param string $kid The key id that was not found in the default key set.
     * @param bool $cacheonly Only return cached keys that contain the key id and are still fresh, without any request.
     * @return array|null The key set, or null if there is none.
     */
    protected function get_application_keys(string $jwksuri, string $kid, bool $cacheonly = false): ?array {
        $clientid = (string) ($this->config->clientid ?? '');
        if ($clientid === '' || !$this->is_verification_mandatory()) {
            return null;
        }
        $url = $jwksuri . (strpos($jwksuri, '?') === false ? '?' : '&') . 'appid=' . rawurlencode($clientid);
        $cache = \cache::make_from_params(\cache_store::MODE_APPLICATION, 'auth_oidc', 'jwks');
        $cachekey = sha1($url);
        $cached = $cache->get($cachekey);
        $now = time();
        if (is_array($cached)) {
            $age = $now - $cached['fetched'];
            $haskid = false;
            foreach ($cached['keys']['keys'] as $key) {
                $haskid = $haskid || (($key['kid'] ?? null) === $kid);
            }
            if ($haskid ? $age < self::CACHE_TTL : (!$cacheonly && $age < self::REFRESH_INTERVAL)) {
                return $cached['keys'];
            }
        }
        if ($cacheonly) {
            return null;
        }
        // Throttle the fetches after a failed attempt, so unknown key ids cannot trigger a request on every login.
        $attemptkey = sha1($url . ':lastattempt');
        $lastattempt = $cache->get($attemptkey);
        if (is_int($lastattempt) && $now - $lastattempt < self::REFRESH_INTERVAL) {
            return is_array($cached) ? $cached['keys'] : null;
        }
        $jwks = $this->fetch_json($url);
        if (empty($jwks['keys']) || !is_array($jwks['keys'])) {
            // Only a completed failed attempt is recorded, so logins running at the same time as a fetch still try for themselves.
            $cache->set($attemptkey, time());
            return is_array($cached) ? $cached['keys'] : null;
        }
        $cache->set($cachekey, ['keys' => $jwks, 'fetched' => $now]);
        return $jwks;
    }

    /**
     * Check that an application specific key is valid for the tenant of the token.
     *
     * The keys of the application key set can carry an issuer that names the tenant they belong to. The tenant in it, if any, must
     * be the tenant of the token, both in its tid and in its issuer, so that a key of one tenant cannot vouch for a token of
     * another tenant.
     *
     * @param array $jwks The application specific key set.
     * @param string $kid The key id the token was signed with.
     * @param object $payload The verified token payload.
     * @return bool
     */
    protected function application_key_tenant_matches(array $jwks, string $kid, $payload): bool {
        foreach ($jwks['keys'] as $key) {
            if (($key['kid'] ?? null) !== $kid || empty($key['issuer']) || !is_string($key['issuer'])) {
                continue;
            }
            $guid = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
            if (preg_match('/' . $guid . '/i', $key['issuer'], $matches)) {
                if (empty($payload->tid) || !is_string($payload->tid) || strcasecmp($matches[0], $payload->tid) !== 0) {
                    return false;
                }
                // The issuer of the token must name the same tenant, as it may be checked against a fixed issuer only.
                $issuerguid = is_string($payload->iss ?? null) && preg_match('/' . $guid . '/i', $payload->iss, $issmatches);
                if (!$issuerguid || strcasecmp($matches[0], $issmatches[0]) !== 0) {
                    return false;
                }
            }
        }
        return true;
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
            $appkeys = null;
            if ($kid !== null && !isset($keys[$kid])) {
                // The application may use a custom signing key, published separately from the default key set.
                // Check the cached application keys first, so a known application key does not force a refresh of the default keys.
                if (!empty($metadata['jwks_uri'])) {
                    $appkeys = $this->get_application_keys($metadata['jwks_uri'], (string) $kid, true);
                }
                if ($appkeys === null) {
                    // The provider may have rotated its keys.
                    $refreshed = $this->get_provider_metadata(true);
                    if ($refreshed !== null) {
                        $metadata = $refreshed;
                        $keys = JWK::parseKeySet($metadata['keys'], $alg);
                    }
                    if (!isset($keys[$kid]) && !empty($metadata['jwks_uri'])) {
                        $appkeys = $this->get_application_keys($metadata['jwks_uri'], (string) $kid);
                    }
                }
                if ($appkeys !== null) {
                    // Preserve the key ids, which array_merge would renumber when they are numeric.
                    $keys = array_replace($keys, JWK::parseKeySet($appkeys, $alg));
                }
            }
            $payload = JWT::decode($encoded, $keys);
            if (!$this->issuer_matches($metadata['issuer'], $payload)) {
                utils::debug('Invalid issuer.', __METHOD__, $payload);
                throw new moodle_exception('errorauthinvalididtoken', 'auth_oidc');
            }
            if ($appkeys !== null && !$this->application_key_tenant_matches($appkeys, (string) $kid, $payload)) {
                utils::debug('Application key belongs to a different tenant.', __METHOD__, $payload);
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
