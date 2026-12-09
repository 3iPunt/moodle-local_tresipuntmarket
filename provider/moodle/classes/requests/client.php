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

namespace tresipuntmarket_moodle\requests;

use curl;
use moodle_exception;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');

/**
 * Client of the REST web services of a remote Moodle site.
 *
 * The token travels in the body of a POST, never in the URL, so it does not reach the access logs of either site.
 * TLS is verified as Moodle does for any request, and the request goes through the curl security of the site.
 *
 * Every failure becomes a moodle_exception of tresipuntmarket_moodle with a message that says what to fix (URL,
 * token, missing function, permission...). get_last_info() tells what the last call did, without the token, for the
 * error log.
 *
 * @package     tresipuntmarket_moodle
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client {
    /** @var string Component of the strings. */
    protected const COMPONENT = 'tresipuntmarket_moodle';

    /** @var int Timeout when the catalogue sets none, in seconds. */
    public const DEFAULT_TIMEOUT = 20;

    /** @var string Path of the REST server of Moodle. */
    public const REST_PATH = '/webservice/rest/server.php';

    /** @var string Function every service of the connector has: the first call of the connection test. */
    public const SITE_INFO_FUNCTION = 'core_webservice_get_site_info';

    /** @var string Prefix of the functions of Tresipunt Market in the remote site ("Share my courses"). */
    public const ORIGIN_PREFIX = 'local_tresipuntmarket_origin_';

    /** @var int cURL error of a timeout (CURLE_OPERATION_TIMEDOUT). */
    protected const CURL_TIMEOUT = 28;

    /**
     * cURL errors of TLS: connection, client certificate, cipher, peer certificate (51 in old libcurl, 60 now) and CA
     * file. As numbers, since not every PHP build defines all their constants.
     */
    protected const CURL_TLS_ERRORS = [35, 51, 58, 59, 60, 77];

    /** @var string Base URL of the remote site, without trailing slash. */
    protected string $baseurl;

    /** @var string Token of the remote site. */
    protected string $token;

    /** @var int Timeout, in seconds. */
    protected int $timeout;

    /** @var array What the last call did: function, host, HTTP code, time and error. Never the token. */
    protected array $lastinfo = [];

    /**
     * Constructor.
     *
     * @param string $baseurl URL of the remote site ($CFG->wwwroot there)
     * @param string $token Token of a web service user of the remote site
     * @param int $timeout Timeout in seconds; DEFAULT_TIMEOUT if 0
     */
    public function __construct(string $baseurl, string $token, int $timeout = 0) {
        $this->baseurl = self::normalise_url($baseurl);
        $this->token = $token;
        $this->timeout = $timeout > 0 ? $timeout : self::DEFAULT_TIMEOUT;
    }

    /**
     * URL of a site as the connector uses it: trimmed and without the trailing slash.
     *
     * @param string $url URL
     * @return string
     */
    public static function normalise_url(string $url): string {
        return rtrim(trim($url), '/');
    }

    /**
     * Base URL of the remote site.
     *
     * @return string
     */
    public function get_base_url(): string {
        return $this->baseurl;
    }

    /**
     * Host of the remote site, to name it in the messages.
     *
     * @return string
     */
    public function get_host(): string {
        return (string)(parse_url($this->baseurl, PHP_URL_HOST) ?: $this->baseurl);
    }

    /**
     * What the last call did, for the error log and the connection test: never the token.
     *
     * @return array function, host, http, elapsedms and error, when known
     */
    public function get_last_info(): array {
        return $this->lastinfo;
    }

    /**
     * Call a web service function of the remote site.
     *
     * @param string $function Function name (core_webservice_get_site_info...)
     * @param array $params Parameters of the function
     * @return mixed Decoded answer of the function
     * @throws moodle_exception With a message that says what to fix
     */
    public function call(string $function, array $params = []) {
        $this->lastinfo = ['function' => $function, 'host' => $this->get_host()];
        if ($this->baseurl === '' || !preg_match('#^https?://#i', $this->baseurl) || $this->token === '') {
            throw new moodle_exception('error_notconfigured', self::COMPONENT);
        }

        $body = array_merge($params, [
            'wstoken' => $this->token,
            'wsfunction' => $function,
            'moodlewsrestformat' => 'json',
        ]);

        $start = microtime(true);
        $response = $this->post($this->baseurl . self::REST_PATH, format_postdata_for_curlcall($body));
        $this->lastinfo['http'] = $response['http'];
        $this->lastinfo['elapsedms'] = (int)round((microtime(true) - $start) * 1000);
        if ($response['error'] !== '') {
            $this->lastinfo['error'] = $response['error'];
        }

        return $this->decode($function, $response);
    }

    /**
     * Send the request.
     *
     * Tests replace it to answer without network.
     *
     * @param string $url REST server URL
     * @param string $body Body of the POST, already encoded
     * @return array body (string), http (int), errno (int) and error (string)
     */
    protected function post(string $url, string $body): array {
        $curl = new curl();
        $result = $curl->post($url, $body, $this->get_curl_options());
        $info = $curl->get_info();
        return [
            'body' => is_string($result) ? $result : '',
            'http' => (int)($info['http_code'] ?? 0),
            'errno' => (int)$curl->get_errno(),
            'error' => (string)$curl->error,
        ];
    }

    /**
     * Options of the request.
     *
     * The token travels in the body, and the curl class of Moodle does not verify the certificate of the remote site
     * by default (CURLOPT_SSL_VERIFYPEER 0): without these two options, anyone in the middle could pose as the origin
     * and keep the token. A certificate this server does not trust ends in error_tls (CURL_TLS_ERRORS).
     *
     * @return array
     */
    protected function get_curl_options(): array {
        return [
            'CURLOPT_TIMEOUT' => $this->timeout,
            'CURLOPT_CONNECTTIMEOUT' => min($this->timeout, 10),
            'CURLOPT_HTTPHEADER' => ['Accept: application/json'],
            'CURLOPT_SSL_VERIFYPEER' => true,
            'CURLOPT_SSL_VERIFYHOST' => 2,
        ];
    }

    /**
     * Turn the answer into data or into an exception that says what to fix.
     *
     * @param string $function Function called
     * @param array $response Answer of post()
     * @return mixed
     * @throws moodle_exception
     */
    protected function decode(string $function, array $response) {
        $host = $this->get_host();

        if ($response['errno'] !== 0) {
            throw $this->transport_exception((int)$response['errno'], $response['error']);
        }
        if ($response['http'] === 0) {
            // The curl security of this site refused the address before sending anything.
            throw new moodle_exception('error_blocked', self::COMPONENT, '', $host, $response['error']);
        }
        if ($response['http'] === 403) {
            throw new moodle_exception('error_rest', self::COMPONENT, '', $host);
        }
        if ($response['http'] < 200 || $response['http'] >= 300) {
            throw new moodle_exception('error_http', self::COMPONENT, '', (object)[
                'host' => $host,
                'code' => $response['http'],
            ]);
        }

        $decoded = json_decode($response['body'], true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new moodle_exception('error_notjson', self::COMPONENT, '', $host, json_last_error_msg());
        }
        if (is_array($decoded) && isset($decoded['exception']) && isset($decoded['errorcode'])) {
            $this->lastinfo['errorcode'] = (string)$decoded['errorcode'];
            throw $this->remote_exception($function, $decoded);
        }
        return $decoded;
    }

    /**
     * Exception for a request that did not get an answer.
     *
     * @param int $errno cURL error number
     * @param string $error cURL error message
     * @return moodle_exception
     */
    protected function transport_exception(int $errno, string $error): moodle_exception {
        $host = $this->get_host();
        if ($errno === self::CURL_TIMEOUT) {
            return new moodle_exception('error_timeout', self::COMPONENT, '', (object)[
                'host' => $host,
                'seconds' => $this->timeout,
            ], $error);
        }
        if (in_array($errno, self::CURL_TLS_ERRORS, true)) {
            return new moodle_exception('error_tls', self::COMPONENT, '', $host, $error);
        }
        return new moodle_exception('error_unreachable', self::COMPONENT, '', $host, $error);
    }

    /**
     * Exception for an error the remote site answered.
     *
     * @param string $function Function called
     * @param array $error Error of the remote site: exception, errorcode, message and, in debug, debuginfo
     * @return moodle_exception
     */
    protected function remote_exception(string $function, array $error): moodle_exception {
        $message = trim(clean_param((string)($error['message'] ?? ''), PARAM_TEXT));
        $origin = strpos($function, self::ORIGIN_PREFIX) === 0;
        switch ((string)$error['errorcode']) {
            case 'invalidtoken':
                return new moodle_exception('error_token', self::COMPONENT);
            case 'accessexception':
                if ($function === self::SITE_INFO_FUNCTION) {
                    // Every service of the connector has this function: the token itself cannot use the service.
                    return new moodle_exception('error_access', self::COMPONENT, '', null, $message);
                }
                return new moodle_exception('error_function', self::COMPONENT, '', $function, $message);
            case 'servicenotavailable':
            case 'servicerequireslogin':
                return new moodle_exception('error_servicedisabled', self::COMPONENT, '', null, $message);
            case 'invalidrecord':
                // The function does not exist in the remote site.
                $errorcode = $origin ? 'error_noorigin' : 'error_nofunction';
                return new moodle_exception($errorcode, self::COMPONENT, '', $function, $message);
            case 'nopermissions':
                return $origin
                    ? new moodle_exception('error_consume', self::COMPONENT, '', null, $message)
                    : new moodle_exception('error_permission', self::COMPONENT, '', $message);
            case 'origin_notsharing':
                return new moodle_exception('error_remote_notsharing', self::COMPONENT);
            case 'origin_nocategory':
                return new moodle_exception('error_remote_nocategory', self::COMPONENT);
            case 'origin_ltidisabled':
                return new moodle_exception('error_remote_lti', self::COMPONENT);
            case 'origin_clientinactive':
                // The access of this site is suspended, expired, revoked or waiting for its LTI registration: the
                // message of the origin says which, in its language; the connection test says it in this one.
                return new moodle_exception('error_remote_clientinactive', self::COMPONENT, '', $message);
            default:
                $reason = $message !== '' ? $message : (string)$error['errorcode'];
                return new moodle_exception('error_remote', self::COMPONENT, '', $reason);
        }
    }
}
