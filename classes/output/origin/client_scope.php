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

namespace local_tresipuntmarket\output\origin;

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use moodle_url;

/**
 * "What it can see" in the record of a client (Prov-Cliente-alcance): the whole offer or a selection by categories
 * (the tree of the shared category, with its subcategories) and loose courses, with exclusions.
 *
 * Each box of the tree says whether the client sees it, so the form posts what is seen: cat[] (the categories ticked)
 * and course[] (the courses ticked), with scope (all or selection), id and sesskey, and action=scope. The rules follow
 * from them (the rule of the contract, client_manager::set_scope()):
 * - a ticked category whose parent is not ticked is included (with its subcategories);
 * - an unticked category whose parent is ticked is excluded;
 * - a ticked course whose category is not ticked is included on its own;
 * - an unticked course whose category is ticked is excluded.
 * origin_client_scope ticks and unticks the children with their category and keeps the summary, the loose courses and
 * the exclusions up to date. Shape of $data:
 * - clientid (int);
 * - scope (string): all or selection;
 * - tree (array): the shared category, with id, name, courses (array[], each with id and name) and children (the
 *   same, for each subcategory);
 * - rules (array[]): the rules of the client, each with itemtype (category or course), itemid (int) and included (1
 *   to include, 0 to exclude);
 * - actionurl (string|moodle_url), cancelurl (string|moodle_url) and sesskey (string).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client_scope implements named_templatable, renderable {
    /** @var array Data, see the class comment. */
    private array $data;

    /** @var array Rules by type, id and mode. */
    private array $rules = ['category' => [], 'course' => []];

    /** @var int Courses of the offer. */
    private int $total = 0;

    /** @var int Courses the client sees. */
    private int $visible = 0;

    /** @var array Loose courses ticked, for the chips. */
    private array $loose = [];

    /** @var array Exclusions, for their list. */
    private array $exclusions = [];

    /** @var array Every course of the offer, for the search of loose courses. */
    private array $courses = [];

    /**
     * Constructor.
     *
     * @param array $data Data, see the class comment
     */
    public function __construct(array $data) {
        $this->data = $data;
        foreach ($data['rules'] ?? [] as $rule) {
            $rule = (array) $rule;
            $type = ($rule['itemtype'] ?? '') === 'course' ? 'course' : 'category';
            $this->rules[$type][(int) ($rule['itemid'] ?? 0)] = (int) ($rule['included'] ?? 1);
        }
    }

    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/origin_client_scope';
    }

    /**
     * A category of the tree, with its courses and subcategories.
     *
     * @param array $node Category: id, name, courses and children
     * @param bool $parentchecked Whether its parent is seen whole
     * @param int $depth Depth under the shared category, 0 for its subcategories
     * @return array
     */
    private function category(array $node, bool $parentchecked, int $depth): array {
        $c = helper::COMPONENT;
        $id = (int) ($node['id'] ?? 0);
        $name = (string) ($node['name'] ?? '');
        $rule = $this->rules['category'][$id] ?? null;
        $checked = $rule === 1 || ($parentchecked && $rule !== 0);
        $excluded = $parentchecked && !$checked;
        if ($excluded) {
            $this->exclusions[] = ['type' => 'category', 'id' => $id, 'name' => $name];
        }

        $total = 0;
        $visible = 0;
        $courses = [];
        foreach ($node['courses'] ?? [] as $course) {
            $course = (array) $course;
            $cid = (int) ($course['id'] ?? 0);
            $cname = (string) ($course['name'] ?? '');
            $crule = $this->rules['course'][$cid] ?? null;
            $cchecked = $checked ? $crule !== 0 : $crule === 1;
            $cexcluded = $checked && !$cchecked;
            $total++;
            if ($cchecked) {
                $visible++;
            }
            if ($cexcluded) {
                $this->exclusions[] = ['type' => 'course', 'id' => $cid, 'name' => $cname, 'parent' => $name];
            }
            if ($cchecked && !$checked) {
                $this->loose[] = ['id' => $cid, 'name' => $cname, 'parent' => $name];
            }
            $this->courses[] = ['id' => $cid, 'name' => $cname, 'parent' => $name];
            $courses[] = [
                'id' => $cid,
                'name' => $cname,
                'checked' => $cchecked,
                'excluded' => $cexcluded,
            ];
        }

        $children = [];
        foreach ($node['children'] ?? [] as $child) {
            $child = $this->category((array) $child, $checked, $depth + 1);
            $total += $child['total'];
            $visible += $child['visible'];
            $children[] = $child;
        }

        $mixed = !$checked && $visible > 0;
        if ($excluded) {
            $note = get_string('origin_scope_note_excluded', $c);
        } else if ($checked || $mixed) {
            $note = get_string('origin_scope_note_count', $c, (object) ['visible' => $visible, 'total' => $total]);
        } else {
            $note = '';
        }
        $hasrules = $rule !== null || $mixed || ($checked && $visible < $total);

        return [
            'id' => $id,
            'name' => $name,
            'depth' => $depth,
            'checked' => $checked,
            'mixed' => $mixed,
            'excluded' => $excluded,
            'note' => $note,
            'collapsed' => !$hasrules && !array_filter($children, fn($child) => !$child['collapsed']),
            'courses' => $courses,
            'children' => $children,
            'hascontent' => !empty($courses) || !empty($children),
            'togglelabel' => get_string('origin_scope_toggle', $c, $name),
            'total' => $total,
            'visible' => $visible,
        ];
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $c = helper::COMPONENT;
        $d = $this->data;
        $tree = (array) ($d['tree'] ?? []);
        $rootincluded = ($this->rules['category'][(int) ($tree['id'] ?? 0)] ?? null) === 1;
        $root = $this->category($tree, $rootincluded, -1);
        $this->total = $root['total'];
        $this->visible = $root['visible'];

        $counts = [
            'categories' => count(array_filter($this->rules['category'], fn($included) => $included === 1)),
            'courses' => count($this->loose),
            'exclusions' => count($this->exclusions),
        ];
        $url = fn($u) => $u instanceof moodle_url ? $u->out(false) : (string) $u;
        $selection = ($d['scope'] ?? 'all') === 'selection';
        $percent = $this->total ? (int) round($this->visible * 100 / $this->total) : 0;

        return [
            'clientid' => (int) ($d['clientid'] ?? 0),
            'all' => !$selection,
            'selection' => $selection,
            'offercount' => $this->total,
            'alllabel' => get_string('origin_scope_all_count', $c, $this->total),
            'categoryname' => $root['name'],
            'nodes' => $root['children'],
            'rootcourses' => $root['courses'],
            'hasrootcourses' => !empty($root['courses']),
            'summary' => get_string('origin_scope_summary', $c, (object) [
                'visible' => $this->visible,
                'total' => $this->total,
            ]),
            'summarydetail' => get_string('origin_scope_summary_detail', $c, (object) $counts),
            'percent' => $percent,
            'loose' => $this->loose,
            'hasloose' => !empty($this->loose),
            'exclusions' => $this->exclusions,
            'hasexclusions' => !empty($this->exclusions),
            'coursesjson' => helper::json($this->courses),
            'empty' => $selection && $this->visible === 0,
            'actionurl' => $url($d['actionurl'] ?? ''),
            'cancelurl' => $url($d['cancelurl'] ?? ''),
            'sesskey' => (string) ($d['sesskey'] ?? ''),
        ];
    }
}
