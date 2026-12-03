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

namespace local_tresipuntmarket\local;

/**
 * Result of testing the connection of a catalogue.
 *
 * Connectors return it from provider::test_connection() and the panel shows it next to the "Test connection"
 * button, so the message must be readable by an administrator and the details must never carry secrets.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class connection_result {
    /** @var bool Whether the catalogue answered as expected. */
    private bool $ok;

    /** @var string Plain-language message for the administrator. */
    private string $message;

    /** @var array Technical details (HTTP code, service, time...), without secrets. */
    private array $details;

    /**
     * Constructor.
     *
     * @param bool $ok Whether the connection works
     * @param string $message Plain-language message
     * @param array $details Technical details, without secrets
     */
    public function __construct(bool $ok, string $message, array $details = []) {
        $this->ok = $ok;
        $this->message = $message;
        $this->details = $details;
    }

    /**
     * A working connection.
     *
     * @param string $message Plain-language message; the generic one if empty
     * @param array $details Technical details, without secrets
     * @return self
     */
    public static function success(string $message = '', array $details = []): self {
        if ($message === '') {
            $message = get_string('connection_ok', 'local_tresipuntmarket');
        }
        return new self(true, $message, $details);
    }

    /**
     * A failed connection.
     *
     * @param string $message Plain-language message saying what failed
     * @param array $details Technical details, without secrets
     * @return self
     */
    public static function failure(string $message, array $details = []): self {
        return new self(false, $message, $details);
    }

    /**
     * Whether the connection works.
     *
     * @return bool
     */
    public function is_ok(): bool {
        return $this->ok;
    }

    /**
     * Plain-language message.
     *
     * @return string
     */
    public function get_message(): string {
        return $this->message;
    }

    /**
     * Technical details, without secrets.
     *
     * @return array
     */
    public function get_details(): array {
        return $this->details;
    }

    /**
     * Copy with extra details, for the caller to add what only it knows (such as the elapsed time).
     *
     * @param array $details Details to add; they replace those with the same key
     * @return self
     */
    public function with_details(array $details): self {
        return new self($this->ok, $this->message, $details + $this->details);
    }

    /**
     * Export for a web service or a template.
     *
     * @return array{ok: bool, message: string, details: array}
     */
    public function to_array(): array {
        return [
            'ok' => $this->ok,
            'message' => $this->message,
            'details' => $this->details,
        ];
    }
}
