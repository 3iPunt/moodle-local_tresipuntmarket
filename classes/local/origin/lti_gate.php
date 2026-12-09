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

namespace local_tresipuntmarket\local\origin;

use moodle_exception;

/**
 * Stops the LTI launches of the client sites that are suspended, expired or revoked, and those of the courses a client
 * does not see.
 *
 * A registration of enrol_lti has no "disabled" state, and deleting it unenrols every learner, so the launches are
 * stopped in the scripts of enrol_lti, before they run (the callback of \core\hook\after_config, hook_callbacks):
 * - /enrol/lti/login.php, the OIDC login every LTI 1.3 launch starts with. The request is read as login.php reads it:
 *   $_REQUEST as it comes, with client_id taken from id when it is empty() ("0" too), and the registration found by
 *   issuer and client_id or by issuer and its unique id (issuer_database::findRegistrationByIssuer());
 * - /enrol/lti/launch.php and launch_deeplink.php, where the platform posts the id_token. Its body is read without
 *   checking the signature: enrol_lti checks it right after, and here it only says which registration (iss and aud)
 *   and which published course (the claim custom, id) it is. A launch already cached in the session (launchid) is read
 *   too. Besides the state, the scope of the client applies: a course it does not see does not open, even one it
 *   imported before.
 *
 * The script is recognised by its path normalised (double slashes, "." and "..", capitals) and by the file that runs.
 * A registration that no client owns is left alone, and so is a launch without the custom id (deep linking).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lti_gate {
    /** @var string Script of the OIDC login of enrol_lti, relative to the root of the site. */
    public const LOGIN_SCRIPT = '/enrol/lti/login.php';

    /** @var string Script of the resource link launches of enrol_lti. */
    public const LAUNCH_SCRIPT = '/enrol/lti/launch.php';

    /** @var string Script of the deep linking launches of enrol_lti. */
    public const DEEPLINK_SCRIPT = '/enrol/lti/launch_deeplink.php';

    /** @var string[] Scripts the gate watches. */
    public const SCRIPTS = [self::LOGIN_SCRIPT, self::LAUNCH_SCRIPT, self::DEEPLINK_SCRIPT];

    /** @var string[] States of a client whose launches are stopped. */
    public const BLOCKED_STATES = [client::STATE_SUSPENDED, client::STATE_EXPIRED, client::STATE_REVOKED];

    /** @var string Reason: the course launched is not in the scope of the client. */
    public const REASON_OUTOFSCOPE = 'outofscope';

    /** @var string Claim of the custom parameters of an LTI 1.3 launch; "id" is the uuid of the published course. */
    public const CLAIM_CUSTOM = 'https://purl.imsglobal.org/spec/lti/claim/custom';

    /**
     * Which script of the gate a request runs, if any.
     *
     * @param string $script Path of the request, relative to the root of the site ($SCRIPT)
     * @param string $filename File that runs ($_SERVER['SCRIPT_FILENAME']), '' if unknown
     * @return string|null One of SCRIPTS, or null
     */
    public static function match_script(string $script, string $filename = ''): ?string {
        global $CFG;
        $normal = self::normalise_path($script);
        foreach (self::SCRIPTS as $gated) {
            if ($normal === $gated) {
                return $gated;
            }
        }
        // The file, for a path the web server maps to it in another way (an alias, a case-insensitive disk).
        $names = array_map(static fn(string $path): string => basename($path), self::SCRIPTS);
        if ($filename === '' || !in_array(strtolower(basename(str_replace('\\', '/', $filename))), $names, true)) {
            return null;
        }
        $real = realpath($filename);
        if ($real === false) {
            return null;
        }
        foreach (self::SCRIPTS as $gated) {
            $core = realpath($CFG->dirroot . $gated);
            if ($core !== false && strcasecmp($real, $core) === 0) {
                return $gated;
            }
        }
        return null;
    }

    /**
     * Why a request has to stop, without side effects.
     *
     * @param string $script Script of the request, relative to the root of the site ($SCRIPT)
     * @param array $params What the script reads. login.php: the request ($_REQUEST), with iss, client_id and id. The
     *                      launches: id_token (of $_POST) and launchid
     * @return string|null State of the client (suspended, expired or revoked), REASON_OUTOFSCOPE, or null to let it go
     */
    public static function get_block_reason(string $script, array $params): ?string {
        $script = self::match_script($script);
        if ($script === self::LOGIN_SCRIPT) {
            return self::get_login_reason($params);
        }
        if ($script !== null) {
            return self::get_launch_reason($params);
        }
        return null;
    }

    /**
     * Body of an id_token (a JWT), without checking its signature.
     *
     * @param string $idtoken The id_token
     * @return array|null The claims; null if it is not a JWT
     */
    public static function decode_id_token(string $idtoken): ?array {
        $parts = explode('.', $idtoken);
        if (count($parts) !== 3) {
            return null;
        }
        // Base64url, as \Firebase\JWT\JWT::urlsafeB64Decode() reads it for enrol_lti.
        $body = $parts[1];
        $remainder = strlen($body) % 4;
        if ($remainder) {
            $body .= str_repeat('=', 4 - $remainder);
        }
        $json = base64_decode(strtr($body, '-_', '+/'));
        $claims = $json === false ? null : json_decode($json, true);
        return is_array($claims) ? $claims : null;
    }

    /**
     * Stop the current request if it is a launch of a client that is not active, or of a course it does not see.
     *
     * @return void
     * @throws moodle_exception origin_launchblocked, with the reason, if it has to stop
     */
    public static function check_request(): void {
        global $SCRIPT;
        $script = self::match_script((string)$SCRIPT, (string)($_SERVER['SCRIPT_FILENAME'] ?? ''));
        // Between deploying the code and running the upgrade, the table of the clients does not exist yet: the launches
        // must go on as before instead of failing on every LTI request of the site.
        if ($script === null || !share::is_origin_installed()) {
            return;
        }
        if ($script === self::LOGIN_SCRIPT) {
            // What login.php hands to LtiOidcLogin::getRedirectUrl(): the raw request.
            $params = $_REQUEST;
        } else {
            // What launch.php validates (LtiMessageLaunch::initialize($_POST)) and the launchid it reads.
            $params = [
                'id_token' => $_POST['id_token'] ?? null,
                'launchid' => optional_param('launchid', '', PARAM_RAW),
            ];
        }
        $reason = self::get_block_reason($script, $params);
        if ($reason !== null) {
            throw new moodle_exception(
                'origin_launchblocked',
                share::COMPONENT,
                '',
                get_string('origin_launchblocked_' . $reason, share::COMPONENT)
            );
        }
    }

    /**
     * Why an OIDC login has to stop: the registration of iss and client_id, or id when client_id is empty(), as
     * enrol/lti/login.php finds it.
     *
     * @param array $request The request
     * @return string|null
     */
    private static function get_login_reason(array $request): ?string {
        $iss = $request['iss'] ?? null;
        $clientid = $request['client_id'] ?? null;
        if (empty($clientid) && !empty($request['id'])) {
            $clientid = $request['id'];
        }
        // Anything but text makes enrol_lti fail on its own.
        if (!is_string($iss) || !is_string($clientid)) {
            return null;
        }
        return self::get_reason_for(lti_registration::find_by_launch($iss, $clientid), null);
    }

    /**
     * Why a launch has to stop: the one posted (id_token) and the one cached in the session (launchid), as launch.php
     * takes the latter when both come.
     *
     * @param array $params id_token and launchid
     * @return string|null
     */
    private static function get_launch_reason(array $params): ?string {
        $launches = [];
        if (is_string($params['id_token'] ?? null) && $params['id_token'] !== '') {
            $launches[] = self::decode_id_token($params['id_token']);
        }
        if (is_string($params['launchid'] ?? null) && $params['launchid'] !== '') {
            $launches[] = lti_registration::get_cached_launch($params['launchid']);
        }
        foreach (array_filter($launches) as $claims) {
            $iss = $claims['iss'] ?? null;
            $aud = $claims['aud'] ?? null;
            // The client_id is the first audience (LtiMessageLaunch::getAud()).
            if (is_array($aud)) {
                $aud = $aud[0] ?? null;
            }
            if (!is_scalar($iss) || !is_scalar($aud)) {
                continue;
            }
            $custom = $claims[self::CLAIM_CUSTOM] ?? null;
            $uuid = is_array($custom) && is_scalar($custom['id'] ?? null) ? (string)$custom['id'] : null;
            $reason = self::get_reason_for(lti_registration::find_by_launch((string)$iss, (string)$aud), $uuid);
            if ($reason !== null) {
                return $reason;
            }
        }
        return null;
    }

    /**
     * Why the launches of a registration have to stop: the state of its client and, with the course launched, its
     * scope.
     *
     * @param int|null $registrationid Registration of the launch
     * @param string|null $uuid Uuid of the published course launched, if known
     * @return string|null
     */
    private static function get_reason_for(?int $registrationid, ?string $uuid): ?string {
        if (!$registrationid) {
            return null;
        }
        $clients = client::get_records(['ltiregistrationid' => $registrationid], 'id');
        foreach ($clients as $client) {
            $state = $client->get_state();
            if (in_array($state, self::BLOCKED_STATES, true)) {
                return $state;
            }
        }
        $courseid = $clients && $uuid !== null ? lti_registration::get_course_of_resource($uuid) : null;
        if ($courseid) {
            foreach ($clients as $client) {
                if (!client_filter::for_client($client)->sees_course($courseid)) {
                    return self::REASON_OUTOFSCOPE;
                }
            }
        }
        return null;
    }

    /**
     * A path with "/" as separator, without "." nor "..", without double slashes and in lower case.
     *
     * @param string $path Path
     * @return string
     */
    private static function normalise_path(string $path): string {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }
        return strtolower('/' . implode('/', $parts));
    }
}
