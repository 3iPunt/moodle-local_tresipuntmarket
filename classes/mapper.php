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

namespace local_tresipuntmarket;

use moodle_exception;

/**
 * Content mapper class.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mapper {
    /**
     * Create a Content object from provider data.
     *
     * @param array $data
     * @return content
     * @throws moodle_exception
     */
    public static function from_provider_data(array $data): content {
        if (empty($data['id'])) {
            throw new moodle_exception('contentmissingid', 'local_tresipuntmarket');
        } else {
            $id = $data['id'];
        }

        if (empty($data['name'])) {
            throw new moodle_exception('contentmissingname', 'local_tresipuntmarket');
        } else {
            $name = $data['name'];
        }

        $language = $data['language'];
        $duration = $data['duration'];
        $image = $data['image'];
        $description = $data['description'] ?? '';
        $category = $data['category'] ?? '';
        $categoryid = $data['categoryid'] ?? '';
        $lti = $data['lti'] ?? [];
        $raw = $data['raw'] ?? [];

        return new content($id, $name, $lti, $description, $image, $language, $duration, $category, $categoryid, $raw);
    }
}
