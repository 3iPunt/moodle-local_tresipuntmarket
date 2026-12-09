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

use stdClass;

/**
 * What the administrator chose in "Prepare this site" (site_setup::run()).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setup_options {
    /** @var int Category to share, if one is chosen; 0 to create a new one. */
    public int $categoryid;

    /** @var string Name of the new category, when categoryid is 0. */
    public string $newcategoryname;

    /** @var bool Allow frame embedding on the whole site, so client sites can show the courses inside their pages. */
    public bool $frameembedding;

    /** @var bool Publish the visible courses of the category that are not published yet. Off unless asked. */
    public bool $publishcourses;

    /**
     * Constructor.
     *
     * @param int $categoryid Category to share, 0 to create one
     * @param string $newcategoryname Name of the new category
     * @param bool $frameembedding Allow frame embedding
     * @param bool $publishcourses Publish the visible courses of the category
     */
    public function __construct(
        int $categoryid = 0,
        string $newcategoryname = '',
        bool $frameembedding = false,
        bool $publishcourses = false
    ) {
        $this->categoryid = max(0, $categoryid);
        $this->newcategoryname = trim($newcategoryname);
        $this->frameembedding = $frameembedding;
        $this->publishcourses = $publishcourses;
    }

    /**
     * Options from the data of a form.
     *
     * @param stdClass $data categoryid, newcategoryname, frameembedding and publishcourses, all optional
     * @return self
     */
    public static function from_data(stdClass $data): self {
        return new self(
            (int)($data->categoryid ?? 0),
            (string)($data->newcategoryname ?? ''),
            !empty($data->frameembedding),
            !empty($data->publishcourses)
        );
    }

    /**
     * The options, to keep them in origin_prepared: the name of a new category is not needed once it exists.
     *
     * @return array
     */
    public function to_array(): array {
        return [
            'categoryid' => $this->categoryid,
            'frameembedding' => $this->frameembedding,
            'publishcourses' => $this->publishcourses,
        ];
    }
}
