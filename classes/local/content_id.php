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

use local_tresipuntmarket\local\catalog\catalog;
use moodle_exception;

/**
 * Content ids as the interface and the web services see them: "<catalogid>:<contentid>".
 *
 * Two catalogues of the same connector can return the same content id (two accounts of the same provider), so the
 * selection, the import and the usage need the catalogue in the id. The connectors never see this form: they keep
 * working with their own ids.
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class content_id {
    /** @var string Separator between the catalogue id and the content id. */
    public const SEPARATOR = ':';

    /**
     * Build the id of a content of a catalogue.
     *
     * @param int $catalogid Catalogue id
     * @param string $contentid Content id in the connector
     * @return string
     */
    public static function build(int $catalogid, string $contentid): string {
        return $catalogid . self::SEPARATOR . $contentid;
    }

    /**
     * Split an id into its catalogue id and its content id.
     *
     * Only the first separator counts, so a connector can use the separator in its own ids.
     *
     * @param string $id Id as "<catalogid>:<contentid>"
     * @return array{0: int, 1: string} Catalogue id and content id
     * @throws moodle_exception If it is not a content id of a catalogue
     */
    public static function parse(string $id): array {
        if (!preg_match('/^([1-9]\d*):(.+)$/s', $id, $matches)) {
            throw new moodle_exception('invalidcontentid', 'local_tresipuntmarket', '', s($id));
        }
        return [(int)$matches[1], $matches[2]];
    }

    /**
     * Connector ids of the given ids, all of which must belong to the catalogue.
     *
     * @param catalog $catalog Catalogue
     * @param string[] $ids Ids as "<catalogid>:<contentid>"
     * @return string[] Content ids in the connector, without repetitions
     * @throws moodle_exception If an id is not valid or belongs to another catalogue
     */
    public static function to_content_ids(catalog $catalog, array $ids): array {
        $catalogid = (int)$catalog->get('id');
        $contentids = [];
        foreach ($ids as $id) {
            [$idcatalog, $contentid] = self::parse((string)$id);
            if ($idcatalog !== $catalogid) {
                throw new moodle_exception('invalidcontentid', 'local_tresipuntmarket', '', s((string)$id));
            }
            $contentids[$contentid] = $contentid;
        }
        return array_values($contentids);
    }
}
