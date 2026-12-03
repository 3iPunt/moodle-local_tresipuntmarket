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

namespace tresipuntmarket_moodle\tests;

use tresipuntmarket_moodle\requests\client;

/**
 * Client that answers from memory, without network: each function gets the answer set in $answers.
 *
 * An answer is the decoded data of the function, or a raw response (body, http, errno, error) under the key
 * "response" to simulate a transport or HTTP failure, or a function that gets the parameters and returns one of them.
 *
 * @package     tresipuntmarket_moodle
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_client extends client {
    /** @var array Answers by function name. */
    public static array $answers = [];

    /** @var array[] Calls made: function and parameters (without the token). */
    public static array $calls = [];

    /** @var int Times the token travelled in the body of a POST. */
    public static int $tokensent = 0;

    /**
     * Reset the answers and the calls.
     *
     * @return void
     */
    public static function reset(): void {
        self::$answers = [];
        self::$calls = [];
        self::$tokensent = 0;
    }

    /**
     * Options the real request would send, for the tests.
     *
     * @return array
     */
    public function curl_options(): array {
        return $this->get_curl_options();
    }

    /**
     * Answer from memory.
     *
     * @param string $url REST server URL
     * @param string $body Body of the POST
     * @return array body, http, errno and error
     */
    protected function post(string $url, string $body): array {
        parse_str($body, $params);
        $function = (string)($params['wsfunction'] ?? '');
        if (($params['wstoken'] ?? '') === $this->token && $this->token !== '' && strpos($url, 'token') === false) {
            self::$tokensent++;
        }
        unset($params['wstoken'], $params['wsfunction'], $params['moodlewsrestformat']);
        self::$calls[] = ['function' => $function, 'params' => $params];

        $answer = self::$answers[$function] ?? [
            'exception' => 'dml_missing_record_exception',
            'errorcode' => 'invalidrecord',
            'message' => 'Can not find data record in database.',
        ];
        if ($answer instanceof \Closure) {
            $answer = $answer($params);
        }
        if (isset($answer['response'])) {
            return $answer['response'] + ['body' => '', 'http' => 200, 'errno' => 0, 'error' => ''];
        }
        return ['body' => json_encode($answer), 'http' => 200, 'errno' => 0, 'error' => ''];
    }
}
