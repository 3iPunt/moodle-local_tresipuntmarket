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

namespace local_tresipuntmarket\output\panel;

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;
use moodle_url;

/**
 * Usage tab: imports per catalogue, most used contents and the last imports (Panel-Uso).
 *
 * @package     local_tresipuntmarket
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class usage implements named_templatable, renderable {
    /** @var string[] Periods of the summary. */
    public const PERIODS = ['all', '30days', 'year'];

    /** @var int Most used contents listed. */
    private const TOP = 6;

    /** @var access Access of the user. */
    private access $access;

    /** @var string Period. */
    private string $period;

    /** @var string HTML of the report of the last imports. */
    private string $report;

    /**
     * Constructor.
     *
     * @param access $access Access of the user
     * @param string $period One of PERIODS
     * @param string $report HTML of the report of the last imports
     */
    public function __construct(access $access, string $period, string $report) {
        $this->access = $access;
        $this->period = in_array($period, self::PERIODS, true) ? $period : 'all';
        $this->report = $report;
    }

    /**
     * Start of the period.
     *
     * @return int Time, 0 for always
     */
    private function get_since(): int {
        return self::get_period_start($this->period);
    }

    /**
     * Start of a period, also for the report of the last imports, so the tab has a single period control.
     *
     * @param string $period One of PERIODS
     * @return int Time, 0 for always
     */
    public static function get_period_start(string $period): int {
        switch ($period) {
            case '30days':
                return time() - 30 * DAYSECS;
            case 'year':
                return make_timestamp((int)date('Y'), 1, 1);
            default:
                return 0;
        }
    }

    /**
     * Thumbnail of a content: the image of the last course created from it, or the pattern Moodle draws for a course
     * without one. The catalogue is not asked: its image would cost a call to its API for each content.
     *
     * @param renderer_base $output Renderer
     * @param int $courseid Last course created from the content, 0 if none
     * @return string
     */
    private function get_thumbnail(renderer_base $output, int $courseid): string {
        if (!$courseid) {
            return '';
        }
        $image = \core_course\external\course_summary_exporter::get_course_image((object)['id' => $courseid]);
        return $image ? (string)$image : $output->get_generated_image_for_id($courseid);
    }

    /**
     * Template.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_tresipuntmarket/panel_usage';
    }

    /**
     * Export for template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_tresipuntmarket';
        $since = $this->get_since();
        $categories = $this->access->categoryids;
        $catalogs = $this->access->get_catalogs();
        $usage = catalog_source::get_usage_by_catalog($since, $categories);
        $total = catalog_source::count_imports($since, $categories);
        $recent = catalog_source::count_imports(time() - 30 * DAYSECS, $categories);
        $providers = catalog_source::get_providers();
        $dateformat = get_string('strftimedatetimeshort', 'core_langconfig');

        // One ranking for both lists, with the same query and order a ranking of the top ones alone would use: the most
        // used content of each catalogue is the first of its rows, and the most used contents are its first rows.
        $ranking = catalog_source::get_top_contents(500, $since, $categories);
        $topbycatalog = [];
        foreach ($ranking as $row) {
            $topbycatalog[(int)$row->catalogid] = $topbycatalog[(int)$row->catalogid] ?? $row->name;
        }

        // The logos of the cards, with one query. The ranking shows the icon of the kind of provider instead: at 20 px a
        // wide logo cannot be read.
        catalog_source::preload_logos($catalogs);
        $cards = [];
        foreach ($catalogs as $id => $catalog) {
            $use = $usage[$id] ?? null;
            $count = $use->total ?? 0;
            $provider = $providers[(string)$catalog->get('provider')] ?? null;
            $account = catalog_source::get_account($catalog, $provider);
            $cards[] = [
                'id' => $id,
                'name' => format_string($catalog->get('name')),
                'url' => (new moodle_url('/local/tresipuntmarket/catalog.php', ['id' => $id]))->out(false),
                'logourl' => catalog_source::get_logo_url($catalog),
                'sub' => implode(' · ', array_filter([$provider->label ?? '', $account,
                    $catalog->get('enabled') ? '' : get_string('panel_status_disabled', $component)])),
                'disabled' => !$catalog->get('enabled'),
                'total' => $count,
                'recent' => $use->recent ?? 0,
                'percent' => $total ? (int)round($count / $total * 100) : 0,
                'top' => $topbycatalog[$id] ?? '',
                'last' => $use && $use->lasttime ? userdate($use->lasttime, $dateformat) : '',
            ];
        }

        $names = array_map(fn($catalog) => format_string($catalog->get('name')), $catalogs);
        $toplist = [];
        $rows = array_slice($ranking, 0, self::TOP);
        $max = $rows ? max(array_map(fn($row) => $row->total, $rows)) : 0;
        foreach ($rows as $i => $row) {
            $catalogid = (int)$row->catalogid;
            $toplist[] = [
                'position' => $i + 1,
                'name' => $row->name,
                'imageurl' => $this->get_thumbnail($output, (int)$row->courseid),
                'catalog' => $names[$catalogid] ?? get_string('panel_report_nocatalog', $component),
                'iconurl' => isset($catalogs[$catalogid]) ?
                    (string)($providers[(string)$catalogs[$catalogid]->get('provider')]->iconurl ?? '') : '',
                'total' => $row->total,
                'totaltext' => get_string(
                    $row->total === 1 ? 'panel_usage_courses_one' : 'panel_usage_courses',
                    $component,
                    $row->total
                ),
                'percent' => $max ? (int)round($row->total / $max * 100) : 0,
            ];
        }

        $periods = [];
        foreach (self::PERIODS as $period) {
            $periods[] = ['value' => $period, 'label' => get_string('panel_usage_period_' . $period, $component),
                'selected' => $period === $this->period];
        }

        return [
            'summary' => get_string(
                $total === 1 ? 'panel_usage_summary_one' : 'panel_usage_summary',
                $component,
                (object)['total' => $total, 'recent' => $recent]
            ),
            'actionurl' => (new moodle_url('/local/tresipuntmarket/panel/index.php'))->out(false),
            'periods' => $periods,
            'cards' => $cards,
            'hascards' => !empty($cards),
            'top' => $toplist,
            'hastop' => !empty($toplist),
            'report' => $this->report,
            'tenant' => !$this->access->is_site(),
        ];
    }
}
