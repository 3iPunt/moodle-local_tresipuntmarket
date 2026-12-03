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
 * Development only: loads the scenarios of the plugin (its seeders) into a pair of local or test sites.
 *
 * A scenario leaves two sites: an origin, which shares its courses with «Share my courses», and a destination, which
 * reads them as a catalogue. Each run works on one site, chosen with --role, and the three runs go in one pipe:
 *
 *   yaml2json.py … | origin run | destination run | registration run (on the origin again)
 *
 * - origin: settings, categories, roles, users, web services, tokens and courses published as LTI tools. It writes one
 *   line on stdout for the destination run: the scenarios, its address and the values of the tokens the catalogues use.
 *   Those values only travel through the pipe: never in argv, in a file or in the messages.
 * - destination: settings, categories, roles, users, the LTI 1.3 tool of the origin, the catalogues (the plugin keeps
 *   their token encrypted), the error log, the audit, imports and, in Moodle Workplace, tenants. It writes one line for
 *   the registration run: the client id and deployment id of its LTI tool.
 * - registration: on the origin, the LTI 1.3 registration of the destination and its deployment, so the courses
 *   imported in the destination launch with no manual step.
 *
 * Every element is looked up by its natural key (idnumber, shortname, username, name), so a second load creates
 * nothing and a new load restores what a test changed. Without --confirm nothing is written: the run says what it
 * would do. --remove deletes what the scenarios created, in reverse order, and nothing else. Messages go to stderr;
 * stdout only carries the line for the next run. Users get the password in the TIP_ADMIN_PASSWORD environment
 * variable, which is never written to the scenarios.
 *
 * @package    local_tresipuntmarket
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/webservice/lib.php');
require_once($CFG->dirroot . '/mod/lti/locallib.php');
require_once($CFG->dirroot . '/auth/lti/auth.php');

use core_course\customfield\course_handler;
use enrol_lti\local\ltiadvantage\entity\application_registration;
use enrol_lti\local\ltiadvantage\repository\application_registration_repository;
use enrol_lti\local\ltiadvantage\repository\context_repository;
use enrol_lti\local\ltiadvantage\repository\deployment_repository;
use enrol_lti\local\ltiadvantage\repository\resource_link_repository;
use enrol_lti\local\ltiadvantage\repository\user_repository;
use enrol_lti\local\ltiadvantage\service\application_registration_service;
use local_tresipuntmarket\deploy\deploy_options;
use local_tresipuntmarket\deploy\lti_deployer;
use local_tresipuntmarket\local\catalog\catalog;
use local_tresipuntmarket\local\catalog\catalog_manager;
use local_tresipuntmarket\local\log\error_logger;
use local_tresipuntmarket\local\origin\published_courses;
use local_tresipuntmarket\local\origin\share;

/**
 * Loader of the scenarios: one object per run, for one site and one role of the pipe.
 *
 * @package    local_tresipuntmarket
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class local_tresipuntmarket_seeder {
    /** @var string[] Roles of a run, in the order of the pipe. */
    public const ROLES = ['origin', 'destination', 'registration'];

    /** @var string Start of the line a run writes for the next one; anything else on stdin is passed to stderr. */
    private const MARKER = '{"tmarketseed":';

    /** @var int Version of that line. */
    private const FORMAT = 1;

    /** @var string Connector of the catalogues when the scenario does not name one. */
    private const PROVIDER = 'moodle';

    /** @var string Token value made up at load time, never kept anywhere else. */
    private const RANDOM = '{aleatorio}';

    /** @var string File name of the course images the loader generates. */
    private const IMAGE_NAME = 'tmarket-seed.png';

    /** @var int[] Context levels of the roles of the scenarios. */
    private const CONTEXT_LEVELS = ['sistema' => CONTEXT_SYSTEM, 'categoria' => CONTEXT_COURSECAT, 'curso' => CONTEXT_COURSE];

    /** @var int[] How a catalogue opens its courses (abrir_en), as catalog::LAUNCH_*. */
    private const LAUNCH = ['defecto' => 1, 'incrustado' => 2, 'ventana' => 4];

    /** @var int[] Who sees a course custom field (visible_para), as course_handler::*. */
    private const VISIBILITY = ['todos' => 2, 'profesores' => 1, 'nadie' => 0];

    /** @var string Role of this run: origin, destination or registration. */
    private string $role;

    /** @var bool Whether to write; without it the run only says what it would do. */
    private bool $confirm;

    /** @var bool Whether to delete what the scenarios created instead of loading them. */
    private bool $remove;

    /** @var int Time of the run: the base of the relative dates of the scenarios. */
    private int $now;

    /** @var testing_data_generator|null Generator of users, categories, courses and activities. */
    private ?testing_data_generator $generator = null;

    /** @var int[] Actions done or planned, by verb. */
    private array $counts = ['create' => 0, 'change' => 0, 'delete' => 0];

    /** @var int Problems that did not stop the run. */
    private int $problems = 0;

    /** @var int[] Ids of categories by idnumber; 0 while only planned (dry run). */
    private array $categories = [];

    /** @var int[] Ids of roles by shortname; 0 while only planned. */
    private array $roles = [];

    /** @var int[] Ids of users by username; 0 while only planned. */
    private array $users = [];

    /** @var array[] Ids of what a removal deletes in this run, by kind, so a dry run judges what is left. */
    private array $gone = ['course' => [], 'category' => [], 'user' => []];

    /** @var string[] Token values by name. In memory only: they leave this run on stdout, for the next one. */
    private array $tokens = [];

    /** @var string[] Names of the tokens of the origin, created or planned. */
    private array $tokennames = [];

    /** @var string[] UUID of the LTI 1.3 publication of each course of the origin, by shortname. */
    private array $uuids = [];

    /** @var array Data of the origin the destination run receives: url, lti, tokens, tokennames, cursos, ofrecidos. */
    private array $origin = [];

    /** @var int[] Ids of the LTI tools of the destination by name; 0 while planned. */
    private array $ltitypes = [];

    /** @var array[] LTI tools of the destination, for the registration run. */
    private array $registrations = [];

    /** @var int[] Ids of the catalogues by name; 0 while planned. */
    private array $catalogs = [];

    /** @var int[] Ids of the Workplace tenants by name; 0 while planned. */
    private array $tenants = [];

    /** @var bool Whether a course was deleted, to fix the course sort order once. */
    private bool $coursesdeleted = false;

    /**
     * Constructor.
     *
     * @param string $role origin, destination or registration
     * @param bool $confirm Whether to write
     * @param bool $remove Whether to delete what the scenarios created
     */
    public function __construct(string $role, bool $confirm, bool $remove) {
        $this->role = $role;
        $this->confirm = $confirm;
        $this->remove = $remove;
        $this->now = time();
    }

    /**
     * Run the loader on the input of stdin.
     *
     * @param string $input What stdin had
     * @return int Exit code: 0 if everything went well
     */
    public function run(string $input): int {
        global $CFG;

        // Core code may print (debugging, notices): to stderr, so that stdout only carries the line for the next run.
        ob_start(static function (string $buffer): string {
            if ($buffer !== '') {
                fwrite(STDERR, $buffer);
            }
            return '';
        }, 1);

        try {
            if (moodle_needs_upgrading()) {
                if ($this->confirm) {
                    $this->fail('This site has upgrades pending: run «tip upgrade <instance>» first.');
                }
                $this->note('this site has upgrades pending (tip upgrade <instance>): --confirm stops until it is upgraded.');
            }
            \core\session\manager::set_user(get_admin());
            $this->generator = new testing_data_generator();
            $data = $this->read_input($input);
            $this->log(($this->remove ? 'Removal' : 'Load') . " on {$CFG->wwwroot}" .
                ($this->confirm ? '' : ' (dry run: nothing is written)'));
            switch ($this->role) {
                case 'origin':
                    $this->run_origin($data['escenarios']);
                    break;
                case 'destination':
                    $this->run_destination($data);
                    break;
                default:
                    $this->run_registration($data);
            }
        } catch (Throwable $e) {
            $debug = $e instanceof moodle_exception && !empty($e->debuginfo) ? " ({$e->debuginfo})" : '';
            $this->log('ERROR: ' . $e->getMessage() . $debug);
            $this->log('Stopped: what was done before this error stays; run again once it is fixed.');
            ob_end_flush();
            return 1;
        }

        $this->summary();
        ob_end_flush();
        return $this->problems ? 1 : 0;
    }

    // Input, output and messages.

    /**
     * Read and check stdin: the scenarios (origin) or the line of the previous run.
     *
     * @param string $input What stdin had
     * @return array For the origin, ['escenarios' => list]; otherwise the line of the previous run
     */
    private function read_input(string $input): array {
        $input = trim($input);
        if ($input === '') {
            $this->fail($this->role === 'origin'
                ? 'Nothing on stdin: pipe the scenarios into this run (seeders/tools/yaml2json.py, see the seeders README).'
                : 'Nothing on stdin: the previous run of the pipe failed or did not run (see its messages above).');
        }

        $data = json_decode($input, true);
        if ($this->role === 'origin') {
            if (!is_array($data) || !array_is_list($data) || !$data) {
                $this->fail('Expected a JSON list of scenarios on stdin (seeders/tools/yaml2json.py).');
            }
            foreach ($data as $index => $scenario) {
                if (!is_array($scenario) || empty($scenario['nombre'])) {
                    $this->fail("Scenario {$index} has no «nombre».");
                }
                if (($scenario['plugin'] ?? '') !== 'local_tresipuntmarket') {
                    $this->fail("Scenario {$scenario['nombre']} is not of local_tresipuntmarket.");
                }
            }
            return ['escenarios' => $data];
        }

        if (!is_array($data) || !isset($data['tmarketseed'])) {
            $data = null;
            foreach (preg_split('/\R/', $input) as $line) {
                if (str_starts_with($line, self::MARKER)) {
                    $data = json_decode($line, true);
                } else if (trim($line) !== '') {
                    $this->log('previous run said: ' . $line);
                }
            }
        }
        if (!is_array($data) || (int)($data['tmarketseed'] ?? 0) !== self::FORMAT) {
            $this->fail('No data of the previous run on stdin: run the whole pipe of the seeders README.');
        }
        if (($data['stage'] ?? '') !== $this->role) {
            $this->fail("The previous run prepared the «{$data['stage']}» run, not this one: check the order of the pipe.");
        }
        if ((bool)($data['confirm'] ?? false) !== $this->confirm || (bool)($data['remove'] ?? false) !== $this->remove) {
            $this->fail('All the runs of the pipe take the same options: --confirm and --remove in all of them or in none.');
        }
        return $data;
    }

    /**
     * Write the line for the next run of the pipe.
     *
     * @param array $payload Data for the next run
     * @return void
     */
    private function emit(array $payload): void {
        $line = ['tmarketseed' => self::FORMAT] + $payload + ['confirm' => $this->confirm, 'remove' => $this->remove];
        fwrite(STDOUT, json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    }

    /**
     * Write a message on stderr.
     *
     * @param string $text Message
     * @return void
     */
    private function log(string $text): void {
        fwrite(STDERR, "[{$this->role}] {$text}" . PHP_EOL);
    }

    /**
     * Write a note: something skipped or worth knowing, not an error.
     *
     * @param string $text Note
     * @return void
     */
    private function note(string $text): void {
        $this->log("note: {$text}");
    }

    /**
     * Report a problem that does not stop the run (the exit code is 1 at the end).
     *
     * @param string $text Problem
     * @return void
     */
    private function problem(string $text): void {
        $this->problems++;
        $this->log("ERROR: {$text}");
    }

    /**
     * Stop the run.
     *
     * @param string $text Why
     * @return never
     * @throws moodle_exception Always
     */
    private function fail(string $text): never {
        throw new moodle_exception('generalexceptionmessage', 'error', '', $text);
    }

    /**
     * Count and announce an action.
     *
     * @param string $verb create, change or delete
     * @param string $what What
     * @return bool Whether to do it (--confirm)
     */
    private function plan(string $verb, string $what): bool {
        $this->counts[$verb]++;
        $this->log(($this->confirm ? '' : 'would ') . "{$verb} {$what}");
        return $this->confirm;
    }

    /**
     * Heading of a scenario.
     *
     * @param array $scenario Scenario
     * @return void
     */
    private function heading(array $scenario): void {
        $this->log("== {$scenario['nombre']} ==");
    }

    /**
     * Last lines: what was done or would be done.
     *
     * @return void
     */
    private function summary(): void {
        $c = $this->counts;
        if ($this->confirm) {
            $this->log("Done: {$c['create']} created, {$c['change']} changed, {$c['delete']} deleted.");
        } else {
            $this->log("Dry run: would create {$c['create']}, change {$c['change']} and delete {$c['delete']}. " .
                'Nothing was written: add --confirm to all the runs of the pipe.');
        }
        if ($this->problems) {
            $this->log("{$this->problems} problem(s): see the ERROR lines above.");
        }
    }

    // Helpers.

    /**
     * Turn a relative time of the scenarios (signed days, hours or minutes from now, or now) into a timestamp.
     *
     * @param mixed $value Relative time
     * @return int
     */
    private function time($value): int {
        $value = trim((string)$value);
        if ($value === 'now') {
            return $this->now;
        }
        if (!preg_match('/^([+-]\d+)([dhm])$/', $value, $matches)) {
            $this->fail("Invalid relative time: {$value}");
        }
        $units = ['d' => DAYSECS, 'h' => HOURSECS, 'm' => MINSECS];
        return $this->now + (int)$matches[1] * $units[$matches[2]];
    }

    /**
     * Seconds of a duration of the scenarios (1h, 30m, 45s, 2d or a number of seconds).
     *
     * @param mixed $value Duration
     * @return int
     */
    private function seconds($value): int {
        if (!preg_match('/^(\d+)([dhms]?)$/', trim((string)$value), $matches)) {
            $this->fail("Invalid duration: {$value}");
        }
        $units = ['d' => DAYSECS, 'h' => HOURSECS, 'm' => MINSECS, 's' => 1, '' => 1];
        return (int)$matches[1] * $units[$matches[2]];
    }

    /**
     * Courses of a site with each «count: N» entry repeated N times, {n} being 1 to N.
     *
     * @param array $courses Courses as in the scenario
     * @return array
     */
    private static function expand(array $courses): array {
        $expanded = [];
        foreach ($courses as $course) {
            $count = (int)($course['count'] ?? 0);
            unset($course['count']);
            if ($count <= 0) {
                $expanded[] = $course;
                continue;
            }
            for ($n = 1; $n <= $count; $n++) {
                $expanded[] = self::replace_n($course, (string)$n);
            }
        }
        return $expanded;
    }

    /**
     * Replace {n} in every text of a value.
     *
     * @param mixed $value Value
     * @param string $n Number
     * @return mixed
     */
    private static function replace_n($value, string $n) {
        if (is_array($value)) {
            return array_map(static fn($item) => self::replace_n($item, $n), $value);
        }
        return is_string($value) ? str_replace('{n}', $n, $value) : $value;
    }

    /**
     * Replace {aleatorio} in every text of a value by a value made up now.
     *
     * @param mixed $value Value
     * @return mixed
     */
    private static function replace_random($value) {
        if (is_array($value)) {
            return array_map(static fn($item) => self::replace_random($item), $value);
        }
        return $value === self::RANDOM ? random_string(32) : $value;
    }

    /**
     * Data of one site of a scenario.
     *
     * @param array $scenario Scenario
     * @param string $site origen or destino
     * @return array
     */
    private static function site(array $scenario, string $site): array {
        return (array)($scenario['sitios'][$site] ?? []);
    }

    /**
     * Settings of a site that a scenario after this one sets again (qa-funcional changes limit of basico).
     *
     * Only the last value is written, so loading the same scenarios again changes nothing. webserviceprotocols adds
     * values instead of replacing them, so every scenario keeps its own.
     *
     * @param array $scenarios Scenarios, in load order
     * @param int $index Position of the scenario being loaded
     * @param string $site origen or destino
     * @return bool[] component/name
     */
    private static function later_settings(array $scenarios, int $index, string $site): array {
        $keys = [];
        foreach (array_slice($scenarios, $index + 1) as $scenario) {
            foreach ((array)(self::site($scenario, $site)['ajustes'] ?? []) as $component => $values) {
                foreach (array_keys((array)$values) as $name) {
                    if ($name !== 'webserviceprotocols') {
                        $keys["{$component}/{$name}"] = true;
                    }
                }
            }
        }
        return $keys;
    }

    /**
     * Whether two URLs open the same page, whatever the case of the host or a final slash.
     *
     * @param string $first URL
     * @param string $second URL
     * @return bool
     */
    private static function same_url(string $first, string $second): bool {
        $normalise = static fn(string $url): string => rtrim(core_text::strtolower(trim($url)), '/');
        return $first !== '' && $normalise($first) === $normalise($second);
    }

    /**
     * Red, green and blue of a #rrggbb colour.
     *
     * @param string $hex Colour
     * @return int[]
     */
    private static function rgb(string $hex): array {
        $hex = ltrim(trim($hex), '#');
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            $hex = '808080';
        }
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /**
     * PNG bytes of a GD image.
     *
     * @param GdImage $image Image
     * @return string
     */
    private static function png(GdImage $image): string {
        ob_start();
        imagepng($image);
        return (string)ob_get_clean();
    }

    /**
     * Image of a course: its colour with a lighter band and a circle. The same colour gives the same bytes.
     *
     * @param string $color #rrggbb
     * @return string PNG bytes
     */
    private static function course_image_png(string $color): string {
        [$red, $green, $blue] = self::rgb($color);
        $image = imagecreatetruecolor(960, 540);
        imagefilledrectangle($image, 0, 0, 959, 539, imagecolorallocate($image, $red, $green, $blue));
        $light = imagecolorallocatealpha($image, 255, 255, 255, 100);
        imagefilledpolygon($image, [0, 540, 960, 160, 960, 540], $light);
        imagefilledellipse($image, 770, 150, 240, 240, $light);
        return self::png($image);
    }

    /**
     * Logo of a catalogue: its letters centred on its background. The same data gives the same bytes.
     *
     * @param array $logo texto, fondo and tinta
     * @return string PNG bytes
     */
    private static function logo_png(array $logo): string {
        global $CFG;

        $size = 256;
        $image = imagecreatetruecolor($size, $size);
        [$red, $green, $blue] = self::rgb((string)($logo['fondo'] ?? '#808080'));
        imagefilledrectangle($image, 0, 0, $size - 1, $size - 1, imagecolorallocate($image, $red, $green, $blue));
        [$red, $green, $blue] = self::rgb((string)($logo['tinta'] ?? '#ffffff'));
        $ink = imagecolorallocate($image, $red, $green, $blue);
        $text = core_text::substr((string)($logo['texto'] ?? ''), 0, 4);
        $font = $CFG->libdir . '/default.ttf';
        if (function_exists('imagettftext') && is_readable($font)) {
            $box = imagettfbbox(96, 0, $font, $text);
            $x = (int)(($size - ($box[2] - $box[0])) / 2 - $box[0]);
            $y = (int)(($size - ($box[1] - $box[7])) / 2 - $box[7]);
            imagettftext($image, 96, 0, $x, $y, $ink, $font, $text);
        } else {
            imagestring($image, 5, (int)(($size - 9 * strlen($text)) / 2), 120, $text, $ink);
        }
        return self::png($image);
    }

    // Elements both sites have.

    /**
     * Enable plugins, without disabling the others.
     *
     * @param array $plugins Plugin names by type (enrol, auth, mod...)
     * @return void
     */
    private function enable_plugins(array $plugins): void {
        foreach ($plugins as $type => $names) {
            $class = "\\core\\plugininfo\\{$type}";
            if (!class_exists($class)) {
                $this->fail("Unknown plugin type in plugins_activos: {$type}");
            }
            $enabled = (array)($class::get_enabled_plugins() ?? []);
            foreach ((array)$names as $name) {
                if (!core_component::get_component_directory("{$type}_{$name}")) {
                    $this->problem("{$type}_{$name} is not installed on this site.");
                    continue;
                }
                if (!isset($enabled[$name]) && $this->plan('change', "plugin {$type}_{$name}: enabled")) {
                    $class::enable_plugin($name, 1);
                }
            }
        }
    }

    /**
     * Set the settings of a site, with their entry in the config changes report.
     *
     * {categoria: <idnumber>} is the id of that category. webserviceprotocols takes its values on top of the enabled ones.
     *
     * @param array $settings Values by component (core or a plugin) and name
     * @param bool[] $skip component/name of the settings a later scenario of the run sets: only its value is written
     * @return void
     */
    private function settings(array $settings, array $skip = []): void {
        foreach ($settings as $component => $values) {
            $plugin = $component === 'core' ? null : (string)$component;
            foreach ((array)$values as $name => $value) {
                if (isset($skip["{$component}/{$name}"])) {
                    continue;
                }
                if (is_array($value) && isset($value['categoria'])) {
                    $idnumber = (string)$value['categoria'];
                    $value = $this->categoryid($idnumber);
                    if (!$value) {
                        $this->plan('change', "setting {$component}/{$name}: the id of category {$idnumber}, created in this run");
                        continue;
                    }
                }
                $current = get_config($plugin ?? 'core', $name);
                $current = $current === false ? null : (string)$current;
                $value = (string)$value;
                if ($plugin === null && $name === 'webserviceprotocols') {
                    $list = array_filter(explode(',', (string)$current));
                    $value = implode(',', array_unique(array_merge($list, explode(',', $value))));
                }
                if ($current !== $value && $this->plan('change', "setting {$component}/{$name}: «{$current}» → «{$value}»")) {
                    set_config($name, $value, $plugin);
                    add_to_config_log($name, $current, $value, $plugin);
                }
            }
        }
    }

    /**
     * Id of a category of the scenarios.
     *
     * @param string $idnumber Category idnumber
     * @return int 0 if it is only planned (dry run)
     */
    private function categoryid(string $idnumber): int {
        global $DB;
        if (!array_key_exists($idnumber, $this->categories)) {
            $id = $DB->get_field('course_categories', 'id', ['idnumber' => $idnumber]);
            if (!$id) {
                $this->fail("Category {$idnumber} is not in this scenario nor in a previous one.");
            }
            $this->categories[$idnumber] = (int)$id;
        }
        return $this->categories[$idnumber];
    }

    /**
     * Create a category if it is missing.
     *
     * @param array $data idnumber, nombre and padre (idnumber), optional
     * @return void
     */
    private function category(array $data): void {
        global $DB;
        $idnumber = (string)$data['idnumber'];
        $id = (int)$DB->get_field('course_categories', 'id', ['idnumber' => $idnumber]);
        if (!$id) {
            $parent = empty($data['padre']) ? 0 : $this->categoryid((string)$data['padre']);
            if ($this->plan('create', "category {$idnumber} «{$data['nombre']}»")) {
                if (!empty($data['padre']) && !$parent) {
                    $this->fail("The parent of {$idnumber} was not created.");
                }
                $id = (int)$this->generator->create_category([
                    'name' => $data['nombre'],
                    'idnumber' => $idnumber,
                    'parent' => $parent,
                ])->id;
            }
        }
        $this->categories[$idnumber] = $id;
    }

    /**
     * Define a role with its permissions, or put back the permissions a test removed.
     *
     * @param array $data shortname, nombre, contextos and permisos
     * @return void
     */
    private function define_role(array $data): void {
        global $DB;
        $shortname = (string)$data['shortname'];
        $levels = [];
        foreach ((array)($data['contextos'] ?? ['sistema']) as $level) {
            if (!isset(self::CONTEXT_LEVELS[$level])) {
                $this->fail("Unknown context of role {$shortname}: {$level}");
            }
            $levels[] = self::CONTEXT_LEVELS[$level];
        }
        foreach ((array)($data['permisos'] ?? []) as $capability) {
            if (!get_capability_info($capability)) {
                $this->fail("Unknown capability of role {$shortname}: {$capability}");
            }
        }

        $id = (int)$DB->get_field('role', 'id', ['shortname' => $shortname]);
        if (!$id) {
            if ($this->plan('create', "role {$shortname} («{$data['nombre']}»): " . implode(', ', (array)$data['permisos']))) {
                $id = (int)create_role((string)$data['nombre'], $shortname, '', '');
                set_role_contextlevels($id, $levels);
                foreach ((array)$data['permisos'] as $capability) {
                    assign_capability($capability, CAP_ALLOW, $id, context_system::instance()->id, true);
                }
            }
            $this->roles[$shortname] = $id;
            return;
        }

        $this->roles[$shortname] = $id;
        $current = array_map('intval', array_values(get_role_contextlevels($id)));
        if (array_diff($levels, $current) && $this->plan('change', "role {$shortname}: assignable in its contexts")) {
            set_role_contextlevels($id, array_unique(array_merge($current, $levels)));
        }
        $systemid = context_system::instance()->id;
        foreach ((array)$data['permisos'] as $capability) {
            $permission = $DB->get_field(
                'role_capabilities',
                'permission',
                ['roleid' => $id, 'capability' => $capability, 'contextid' => $systemid]
            );
            if ((int)$permission !== CAP_ALLOW && $this->plan('change', "role {$shortname}: allow {$capability}")) {
                assign_capability($capability, CAP_ALLOW, $id, $systemid, true);
            }
        }
    }

    /**
     * Id of a role: one of the scenarios or one of the site (manager, editingteacher...).
     *
     * @param string $shortname Role shortname
     * @return int 0 if it is only planned
     */
    private function roleid(string $shortname): int {
        global $DB;
        if (!array_key_exists($shortname, $this->roles)) {
            $id = $DB->get_field('role', 'id', ['shortname' => $shortname]);
            if (!$id) {
                $this->fail("Role {$shortname} is not in this scenario nor on this site.");
            }
            $this->roles[$shortname] = (int)$id;
        }
        return $this->roles[$shortname];
    }

    /**
     * Create a user if it is missing, with the password of the environment.
     *
     * @param array $data username, nombre and apellido
     * @return void
     */
    private function user(array $data): void {
        global $DB;
        $username = (string)$data['username'];
        $id = (int)$DB->get_field('user', 'id', ['username' => $username, 'deleted' => 0]);
        if (!$id && $this->plan('create', "user {$username}")) {
            $password = (string)getenv('TIP_ADMIN_PASSWORD');
            if ($password === '') {
                $this->note("TIP_ADMIN_PASSWORD is not set: {$username} cannot log in; use «Log in as».");
            }
            $id = (int)$this->generator->create_user([
                'username' => $username,
                'firstname' => $data['nombre'],
                'lastname' => $data['apellido'],
                'email' => $username . '@example.com',
                'auth' => 'manual',
                'password' => $password !== '' ? $password : random_string(32),
            ])->id;
        }
        $this->users[$username] = $id;
    }

    /**
     * Id of a user of the scenarios.
     *
     * @param string $username Username
     * @return int 0 if it is only planned
     */
    private function userid(string $username): int {
        global $DB;
        if (!array_key_exists($username, $this->users)) {
            $id = $DB->get_field('user', 'id', ['username' => $username, 'deleted' => 0]);
            if (!$id) {
                $this->fail("User {$username} is not in this scenario nor in a previous one.");
            }
            $this->users[$username] = (int)$id;
        }
        return $this->users[$username];
    }

    /**
     * Assign a role in the system or, with «categoria», in that category.
     *
     * @param array $data usuario, rol and categoria (idnumber), optional
     * @return void
     */
    private function assign_role(array $data): void {
        $userid = $this->userid((string)$data['usuario']);
        $roleid = $this->roleid((string)$data['rol']);
        $where = empty($data['categoria']) ? 'the system' : "category {$data['categoria']}";
        $categoryid = empty($data['categoria']) ? -1 : $this->categoryid((string)$data['categoria']);
        if ($userid && $roleid && $categoryid) {
            $context = $categoryid > 0 ? context_coursecat::instance($categoryid) : context_system::instance();
            if (user_has_role_assignment($userid, $roleid, $context->id)) {
                return;
            }
        }
        if ($this->plan('create', "role {$data['rol']} for {$data['usuario']} in {$where}")) {
            $context = $categoryid > 0 ? context_coursecat::instance($categoryid) : context_system::instance();
            role_assign($roleid, $userid, $context->id);
        }
    }

    /**
     * Delete a user of the scenarios. Never an administrator or the guest.
     *
     * @param string $username Username
     * @return void
     */
    private function remove_user(string $username): void {
        global $DB;
        $user = $DB->get_record('user', ['username' => $username, 'deleted' => 0]);
        if (!$user) {
            return;
        }
        if (is_siteadmin($user) || isguestuser($user)) {
            $this->note("{$username} is an administrator or the guest: kept.");
            return;
        }
        $this->gone['user'][(int)$user->id] = true;
        if ($this->plan('delete', "user {$username}")) {
            delete_user($user);
        }
    }

    /**
     * Delete a role of the scenarios, with its assignments. Never a role of Moodle (with an archetype).
     *
     * @param string $shortname Role shortname
     * @return void
     */
    private function remove_role(string $shortname): void {
        global $DB;
        $role = $DB->get_record('role', ['shortname' => $shortname]);
        if (!$role) {
            return;
        }
        if ((string)$role->archetype !== '') {
            $this->note("role {$shortname} is a role of Moodle ({$role->archetype}): kept.");
            return;
        }
        if ($this->plan('delete', "role {$shortname} and its assignments")) {
            delete_role((int)$role->id);
        }
    }

    /**
     * Delete a category of the scenarios if nothing is left in it.
     *
     * @param string $idnumber Category idnumber
     * @return void
     */
    private function remove_category(string $idnumber): void {
        global $DB;
        $category = $DB->get_record('course_categories', ['idnumber' => $idnumber]);
        if (!$category) {
            return;
        }
        $courses = array_diff_key(
            $DB->get_records_menu('course', ['category' => $category->id], '', 'id, id AS courseid'),
            $this->gone['course']
        );
        $children = array_diff_key(
            $DB->get_records_menu('course_categories', ['parent' => $category->id], '', 'id, id AS catid'),
            $this->gone['category']
        );
        if ($courses || $children) {
            $this->note("category {$idnumber} keeps " . count($courses) . ' course(s) and ' . count($children) .
                ' category(ies) the scenarios did not create: kept.');
            return;
        }
        $this->gone['category'][(int)$category->id] = true;
        if ($this->plan('delete', "category {$idnumber} «{$category->name}»")) {
            core_course_category::get((int)$category->id, MUST_EXIST, true)->delete_full(false);
        }
    }

    // Origin.

    /**
     * Origin run: load or remove the origin of each scenario and write the line for the destination run.
     *
     * @param array $scenarios Scenarios, in load order
     * @return void
     */
    private function run_origin(array $scenarios): void {
        global $CFG;

        // The destination imports, and finds what it imported, by these UUIDs: read them before a removal deletes the
        // courses, and also for the courses of a scenario loaded before (the course of basico that qa-funcional imports).
        foreach ($scenarios as $scenario) {
            $shortnames = array_merge(
                array_column(self::expand((array)(self::site($scenario, 'origen')['cursos'] ?? [])), 'shortname'),
                array_column((array)(self::site($scenario, 'destino')['importaciones'] ?? []), 'curso_origen')
            );
            foreach ($shortnames as $shortname) {
                $uuid = $this->find_course_uuid((string)$shortname);
                if ($uuid !== null) {
                    $this->uuids[$shortname] = $uuid;
                }
            }
        }

        foreach ($this->remove ? array_reverse($scenarios) : $scenarios as $index => $scenario) {
            $this->heading($scenario);
            $site = self::site($scenario, 'origen');
            if ($this->remove) {
                $this->remove_origin($site);
            } else {
                $this->load_origin($site, self::later_settings($scenarios, $index, 'origen'));
            }
        }
        if ($this->coursesdeleted) {
            fix_course_sortorder();
        }

        $offer = $this->expected_offer($scenarios);
        if (!$this->remove) {
            $this->report_offer($offer);
        }

        // Only the tokens a catalogue of the scenarios uses, and only when they are really going to be used.
        $tokens = [];
        if ($this->confirm && !$this->remove) {
            foreach ($scenarios as $scenario) {
                foreach ($this->destination_catalogs(self::site($scenario, 'destino'), true) as $catalog) {
                    $name = (string)($catalog['conexion']['token'] ?? '');
                    if (isset($this->tokens[$name])) {
                        $tokens[$name] = $this->tokens[$name];
                    }
                }
            }
            if ($tokens && stream_isatty(STDOUT)) {
                $this->note('stdout is a terminal: the token values are not written. Pipe this run into the destination ' .
                    'run (seeders README).');
                $tokens = [];
            }
        }

        $this->emit([
            'stage' => 'destination',
            'escenarios' => $scenarios,
            'origen' => [
                'url' => $CFG->wwwroot,
                'lti' => [
                    'launch' => (new moodle_url('/enrol/lti/launch.php'))->out(false),
                    'deeplink' => (new moodle_url('/enrol/lti/launch_deeplink.php'))->out(false),
                    'login' => (new moodle_url('/enrol/lti/login.php'))->out(false),
                    'jwks' => (new moodle_url('/enrol/lti/jwks.php'))->out(false),
                ],
                'tokens' => $tokens,
                'tokennames' => array_values(array_unique($this->tokennames)),
                'cursos' => $this->uuids,
                'ofrecidos' => $offer,
            ],
        ]);
    }

    /**
     * Load the origin of a scenario.
     *
     * @param array $site Origin data of the scenario
     * @param bool[] $skip Settings a later scenario of the run sets (see later_settings())
     * @return void
     */
    private function load_origin(array $site, array $skip): void {
        $this->enable_plugins((array)($site['plugins_activos'] ?? []));
        $this->custom_fields((array)($site['campos_curso'] ?? []));
        foreach ((array)($site['categorias'] ?? []) as $category) {
            $this->category($category);
        }
        $this->settings((array)($site['ajustes'] ?? []), $skip);
        foreach ((array)($site['definir_roles'] ?? []) as $role) {
            $this->define_role($role);
        }
        foreach ((array)($site['usuarios'] ?? []) as $user) {
            $this->user($user);
        }
        foreach ((array)($site['roles'] ?? []) as $assignment) {
            $this->assign_role($assignment);
        }
        foreach ((array)($site['servicios'] ?? []) as $service) {
            $this->service($service);
        }
        foreach ((array)($site['tokens'] ?? []) as $token) {
            $this->token($token);
        }
        foreach (self::expand((array)($site['cursos'] ?? [])) as $course) {
            $this->course($course);
        }
    }

    /**
     * Remove what a scenario created on the origin. Settings and enabled plugins stay as they are.
     *
     * @param array $site Origin data of the scenario
     * @return void
     */
    private function remove_origin(array $site): void {
        foreach (array_reverse((array)($site['tokens'] ?? [])) as $token) {
            $this->remove_token($token);
        }
        foreach (array_reverse(self::expand((array)($site['cursos'] ?? []))) as $course) {
            $this->remove_course((string)$course['shortname']);
        }
        foreach ((array)($site['servicios'] ?? []) as $service) {
            $this->remove_service((string)$service['shortname']);
        }
        foreach ((array)($site['usuarios'] ?? []) as $user) {
            $this->remove_user((string)$user['username']);
        }
        foreach ((array)($site['definir_roles'] ?? []) as $role) {
            $this->remove_role((string)$role['shortname']);
        }
        foreach (array_reverse((array)($site['categorias'] ?? [])) as $category) {
            $this->remove_category((string)$category['idnumber']);
        }
        $this->remove_custom_fields((array)($site['campos_curso'] ?? []));
    }

    /**
     * Create the course custom fields that are missing, in their category.
     *
     * @param array $data categoria (name) and campos: shortname, nombre, tipo, visible_para and descripcion
     * @return void
     */
    private function custom_fields(array $data): void {
        if (!$data) {
            return;
        }
        $handler = course_handler::create();
        $existing = [];
        foreach ($handler->get_fields() as $field) {
            $existing[$field->get('shortname')] = $field;
        }
        $missing = array_filter((array)($data['campos'] ?? []), static fn($field) => !isset($existing[$field['shortname']]));
        if (!$missing) {
            return;
        }

        $name = (string)($data['categoria'] ?? 'Tresipunt Market');
        $categoryid = 0;
        foreach ($handler->get_categories_with_fields() as $category) {
            if ($category->get('name') === $name) {
                $categoryid = (int)$category->get('id');
            }
        }
        if (!$categoryid && $this->plan('create', "course custom field category «{$name}»")) {
            $categoryid = (int)$this->generator->get_plugin_generator('core_customfield')
                ->create_category(['name' => $name])->get('id');
        }
        foreach ($missing as $field) {
            $visibility = self::VISIBILITY[$field['visible_para'] ?? 'todos'] ?? course_handler::VISIBLETOALL;
            if ($this->plan('create', "course custom field {$field['shortname']} «{$field['nombre']}»")) {
                $this->generator->get_plugin_generator('core_customfield')->create_field([
                    'categoryid' => $categoryid,
                    'shortname' => $field['shortname'],
                    'name' => $field['nombre'],
                    'type' => $field['tipo'] ?? 'text',
                    // What to fill in, for whoever edits the course: the UUID is not chosen, Moodle gives it.
                    'description' => (string)($field['descripcion'] ?? ''),
                    'configdata' => ['visibility' => $visibility, 'displaysize' => 50, 'maxlength' => 1333],
                ]);
            }
        }
    }

    /**
     * Delete the course custom fields of a scenario that no course uses any more, and their category if empty.
     *
     * @param array $data As custom_fields() takes it
     * @return void
     */
    private function remove_custom_fields(array $data): void {
        global $DB;
        if (!$data) {
            return;
        }
        $handler = course_handler::create();
        $shortnames = array_column((array)($data['campos'] ?? []), 'shortname');
        $left = 0;
        foreach ($handler->get_categories_with_fields() as $category) {
            if ($category->get('name') !== (string)($data['categoria'] ?? '')) {
                continue;
            }
            foreach ($category->get_fields() as $field) {
                $shortname = $field->get('shortname');
                if (!in_array($shortname, $shortnames, true)) {
                    $left++;
                    continue;
                }
                $courses = $DB->get_fieldset_select(
                    'customfield_data',
                    'instanceid',
                    'fieldid = :fieldid AND ' . $DB->sql_compare_text('value') . " <> ''",
                    ['fieldid' => $field->get('id')]
                );
                $courses = array_diff(array_map('intval', $courses), array_keys($this->gone['course']));
                if ($courses) {
                    $this->note("course custom field {$shortname} has values in " . count($courses) .
                        ' course(s) the scenario did not create (another scenario uses it): kept.');
                    $left++;
                    continue;
                }
                if ($this->plan('delete', "course custom field {$shortname}")) {
                    $handler->delete_field_configuration($field);
                }
            }
            if (!$left && $this->plan('delete', "course custom field category «{$category->get('name')}»")) {
                $handler->delete_category($category);
            }
        }
    }

    /**
     * Create a web service of its own, enabled and open to any user with a token, with its functions.
     *
     * @param array $data shortname, nombre and funciones
     * @return void
     */
    private function service(array $data): void {
        global $DB;
        $shortname = (string)$data['shortname'];
        foreach ((array)$data['funciones'] as $function) {
            if (!$DB->record_exists('external_functions', ['name' => $function])) {
                $this->fail("Unknown web service function of {$shortname}: {$function}");
            }
        }
        $webservice = new webservice();
        $service = $webservice->get_external_service_by_shortname($shortname);
        if ($service && !empty($service->component)) {
            $this->fail("Web service {$shortname} is the one of {$service->component}: give the scenario another shortname.");
        }
        if (!$service) {
            if (!$this->plan('create', "web service {$shortname} «{$data['nombre']}»: " . implode(', ', $data['funciones']))) {
                return;
            }
            $id = (int)$webservice->add_external_service((object)[
                'name' => $data['nombre'],
                'shortname' => $shortname,
                'enabled' => 1,
                'requiredcapability' => '',
                'restrictedusers' => 0,
                'downloadfiles' => 0,
                'uploadfiles' => 0,
            ]);
            $service = $webservice->get_external_service_by_id($id, MUST_EXIST);
        } else if (
            (!$service->enabled || $service->restrictedusers) &&
            $this->plan('change', "web service {$shortname}: enabled and open to any user with a token")
        ) {
            $DB->update_record('external_services', (object)['id' => $service->id, 'enabled' => 1, 'restrictedusers' => 0,
                'timemodified' => time()]);
        }
        foreach ((array)$data['funciones'] as $function) {
            if (
                !$webservice->service_function_exists($function, $service->id) &&
                $this->plan('change', "web service {$shortname}: add {$function}")
            ) {
                $webservice->add_external_function_to_service($function, $service->id);
            }
        }
    }

    /**
     * Delete a web service of the scenarios, with its tokens. Never the service of a plugin.
     *
     * @param string $shortname Service shortname
     * @return void
     */
    private function remove_service(string $shortname): void {
        $webservice = new webservice();
        $service = $webservice->get_external_service_by_shortname($shortname);
        if (!$service) {
            return;
        }
        if (!empty($service->component)) {
            $this->note("web service {$shortname} is the one of {$service->component}: kept.");
            return;
        }
        if ($this->plan('delete', "web service {$shortname} and its tokens")) {
            $webservice->delete_service((int)$service->id);
        }
    }

    /**
     * Create a permanent token if it is missing. Its value stays in memory, for the line of the destination run.
     *
     * @param array $data nombre, usuario, servicio (shortname) and caduca (relative time), optional
     * @return void
     */
    private function token(array $data): void {
        global $DB;
        $name = (string)$data['nombre'];
        $this->tokennames[] = $name;
        $validuntil = isset($data['caduca']) ? $this->time($data['caduca']) : 0;
        $userid = $this->userid((string)$data['usuario']);
        $service = $DB->get_record('external_services', ['shortname' => $data['servicio']]);
        if (!$service && $this->confirm) {
            $this->problem("token «{$name}»: web service {$data['servicio']} does not exist; add it in «servicios».");
            return;
        }
        if (!$service || !$userid) {
            // Service or user created in this run: only in a dry run.
            $this->plan('create', "token «{$name}» of {$data['usuario']} for {$data['servicio']}");
            return;
        }

        $tokens = $DB->get_records(
            'external_tokens',
            ['name' => $name, 'externalserviceid' => $service->id, 'tokentype' => EXTERNAL_TOKEN_PERMANENT],
            'id'
        );
        $token = reset($tokens);
        if ($token && (int)$token->userid !== $userid) {
            if ($this->plan('delete', "token «{$name}»: it was of another user")) {
                $DB->delete_records('external_tokens', ['id' => $token->id]);
            }
            $token = false;
        }
        if (!$token) {
            if (
                $this->plan('create', "token «{$name}» of {$data['usuario']} for {$data['servicio']}" .
                    ($validuntil ? ' (valid until ' . userdate($validuntil) . ')' : ''))
            ) {
                $this->tokens[$name] = \core_external\util::generate_token(
                    EXTERNAL_TOKEN_PERMANENT,
                    $service,
                    $userid,
                    context_system::instance(),
                    $validuntil,
                    '',
                    $name
                );
            }
            return;
        }
        if (
            abs((int)$token->validuntil - $validuntil) > MINSECS &&
            $this->plan('change', "token «{$name}»: valid until " . ($validuntil ? userdate($validuntil) : 'no date'))
        ) {
            $DB->set_field('external_tokens', 'validuntil', $validuntil, ['id' => $token->id]);
        }
        $this->tokens[$name] = (string)$token->token;
    }

    /**
     * Delete a token of the scenarios.
     *
     * @param array $data As token() takes it
     * @return void
     */
    private function remove_token(array $data): void {
        global $DB;
        $service = $DB->get_record('external_services', ['shortname' => $data['servicio']]);
        if (!$service) {
            return;
        }
        $ids = $DB->get_fieldset_select(
            'external_tokens',
            'id',
            'name = :name AND externalserviceid = :serviceid',
            ['name' => $data['nombre'], 'serviceid' => $service->id]
        );
        if ($ids && $this->plan('delete', "token «{$data['nombre']}»")) {
            $DB->delete_records_list('external_tokens', 'id', $ids);
        }
    }

    /**
     * Create a course with its activities, enrolments, LTI publication, custom fields and image; or put them back.
     *
     * @param array $data Course of the scenario (see the seeders README)
     * @return void
     */
    private function course(array $data): void {
        global $DB;
        $shortname = (string)$data['shortname'];
        $categoryid = $this->categoryid((string)$data['categoria']);
        $visible = ($data['visible'] ?? true) !== false;
        $lang = (string)($data['idioma'] ?? '');
        if ($lang !== '' && !get_string_manager()->translation_exists($lang, false)) {
            $this->note("{$shortname}: language «{$lang}» is not installed here; the course keeps it as its language anyway.");
        }
        $sections = (int)($data['secciones'] ?? 0);
        foreach ((array)($data['actividades'] ?? []) as $activity) {
            $sections = max($sections, (int)($activity['seccion'] ?? 1));
        }

        $course = $DB->get_record('course', ['shortname' => $shortname]);
        if (!$course) {
            $parts = count((array)($data['actividades'] ?? [])) . ' activities' .
                (empty($data['lti']) ? '' : ', LTI ' . ($data['lti']['version'] ?? '1.3')) .
                (empty($data['imagen']) ? '' : ', image');
            if (!$this->plan('create', "course {$shortname} «{$data['nombre']}» ({$parts})")) {
                return;
            }
            if (!$categoryid) {
                $this->fail("The category of {$shortname} was not created.");
            }
            $course = $this->generator->create_course([
                'category' => $categoryid,
                'shortname' => $shortname,
                'fullname' => $data['nombre'],
                'summary' => $data['resumen'] ?? '',
                'summaryformat' => FORMAT_HTML,
                'lang' => $lang,
                'visible' => (int)$visible,
                'format' => 'topics',
                'numsections' => max(1, $sections),
            ], ['createsections' => true]);
        } else {
            // What decides whether the course is offered, back to the scenario.
            $changes = [];
            if ((int)$course->visible !== (int)$visible) {
                $changes['visible'] = (int)$visible;
            }
            if ((string)$course->lang !== $lang) {
                $changes['lang'] = $lang;
            }
            if ($categoryid && (int)$course->category !== $categoryid) {
                $changes['category'] = $categoryid;
            }
            if ($changes && $this->plan('change', "course {$shortname}: " . implode(', ', array_keys($changes)))) {
                update_course((object)(['id' => $course->id] + $changes));
            }
        }

        foreach ((array)($data['matriculas'] ?? []) as $enrolment) {
            $userid = $this->userid((string)$enrolment['usuario']);
            if (
                (!$userid || !is_enrolled(context_course::instance($course->id), $userid)) &&
                $this->plan('create', "enrolment of {$enrolment['usuario']} in {$shortname} as {$enrolment['rol']}")
            ) {
                $this->generator->enrol_user($userid, $course->id, $enrolment['rol']);
            }
        }

        $cms = [];
        foreach (array_values((array)($data['actividades'] ?? [])) as $index => $activity) {
            $idnumber = (string)($activity['idnumber'] ?? $shortname . '-' . ($index + 1));
            $cmid = (int)$DB->get_field('course_modules', 'id', ['course' => $course->id, 'idnumber' => $idnumber]);
            if (!$cmid && $this->plan('create', "{$activity['tipo']} «{$activity['nombre']}» in {$shortname}")) {
                $cmid = (int)$this->generator->create_module($activity['tipo'], [
                    'course' => $course->id,
                    'section' => (int)($activity['seccion'] ?? 1),
                    'name' => $activity['nombre'],
                    'idnumber' => $idnumber,
                ])->cmid;
            }
            $cms[$idnumber] = $cmid;
        }

        $uuid = empty($data['lti']) ? null : $this->lti_tool($course, (array)$data['lti'], $cms);
        if ($uuid !== null && empty($data['lti']['actividad'])) {
            $this->uuids[$shortname] = $uuid;
        }
        $this->course_fields($course, (array)($data['campos'] ?? []), $uuid);
        if (!empty($data['imagen']['color'])) {
            $this->course_image($course, (string)$data['imagen']['color']);
        }
        if ($this->confirm) {
            rebuild_course_cache($course->id, true);
        }
    }

    /**
     * Publish a course (or one of its activities) with enrol_lti, or put back its status and dates.
     *
     * @param stdClass $course Course
     * @param array $data version (1.3 or 1.1), inscripcion_desde, inscripcion_hasta, activa and actividad, optional
     * @param int[] $cms Course module ids of the course by idnumber
     * @return string|null UUID of the LTI 1.3 publication; null for LTI 1.1 or if it is only planned
     */
    private function lti_tool(stdClass $course, array $data, array $cms): ?string {
        global $DB, $CFG;
        $legacy = (string)($data['version'] ?? '1.3') === '1.1';
        $version = $legacy ? 'LTI-1p0/LTI-2p0' : published_courses::LTI_VERSION;
        $cmid = 0;
        if (!empty($data['actividad'])) {
            if (!array_key_exists($data['actividad'], $cms)) {
                $this->fail("{$course->shortname}: the LTI publication names activity {$data['actividad']}, not in the course.");
            }
            $cmid = $cms[$data['actividad']];
        }
        $what = "LTI {$data['version']} publication of " . ($cmid || !empty($data['actividad']) ? "{$data['actividad']} in " : '') .
            $course->shortname;
        if (!empty($data['actividad']) && !$cmid) {
            // The activity is created in this run: only in a dry run.
            $this->plan('create', $what);
            return null;
        }

        $status = ($data['activa'] ?? true) === false ? ENROL_INSTANCE_DISABLED : ENROL_INSTANCE_ENABLED;
        $start = isset($data['inscripcion_desde']) ? $this->time($data['inscripcion_desde']) : 0;
        $end = isset($data['inscripcion_hasta']) ? $this->time($data['inscripcion_hasta']) : 0;
        $contextid = $cmid ? context_module::instance($cmid)->id : context_course::instance($course->id)->id;

        $tool = $DB->get_record_sql(
            "SELECT elt.id, elt.uuid, elt.ltiversion, e.id AS enrolid, e.status, e.enrolstartdate, e.enrolenddate
               FROM {enrol_lti_tools} elt
               JOIN {enrol} e ON e.id = elt.enrolid
              WHERE e.courseid = :courseid AND e.enrol = :enrol AND elt.contextid = :contextid
           ORDER BY elt.id",
            ['courseid' => $course->id, 'enrol' => 'lti', 'contextid' => $contextid],
            IGNORE_MULTIPLE
        );
        $plugin = enrol_get_plugin('lti');

        if (!$tool) {
            $dates = ($start ? ', enrolment from ' . userdate($start) : '') . ($end ? ', until ' . userdate($end) : '');
            $state = $status === ENROL_INSTANCE_DISABLED ? ', disabled' : '';
            if (!$this->plan('create', $what . $dates . $state)) {
                return null;
            }
            $fields = [
                'name' => '',
                'contextid' => $contextid,
                'ltiversion' => $version,
                'status' => $status,
                'enrolstartdate' => $start,
                'enrolenddate' => $end,
                'enrolperiod' => 0,
                'maxenrolled' => 0,
                // As the form of enrol_lti proposes them.
                'roleinstructor' => $this->roleid('editingteacher'),
                'rolelearner' => $this->roleid('student'),
                'provisioningmodeinstructor' => $legacy ? null : auth_plugin_lti::PROVISIONING_MODE_PROMPT_NEW_EXISTING,
                'provisioningmodelearner' => $legacy ? null : auth_plugin_lti::PROVISIONING_MODE_AUTO_ONLY,
                'secret' => $legacy ? random_string(32) : null,
                'gradesync' => 1,
                'gradesynccompletion' => 0,
                'membersync' => 1,
                'membersyncmode' => \enrol_lti\helper::MEMBER_SYNC_ENROL_AND_UNENROL,
                'maildisplay' => (int)(get_config('enrol_lti', 'emaildisplay') ?: 2),
                'city' => (string)get_config('enrol_lti', 'city'),
                'country' => (string)get_config('enrol_lti', 'country'),
                'timezone' => (string)(get_config('enrol_lti', 'timezone') ?: '99'),
                'lang' => (string)(get_config('enrol_lti', 'lang') ?: $CFG->lang),
                'institution' => (string)get_config('enrol_lti', 'institution'),
            ];
            $enrolid = $plugin->add_instance($course, $fields);
            return $legacy ? null : (string)$DB->get_field('enrol_lti_tools', 'uuid', ['enrolid' => $enrolid], MUST_EXIST);
        }

        if ($tool->ltiversion !== $version) {
            $this->problem("{$what}: it is published as {$tool->ltiversion}; delete that publication to load the scenario.");
            return null;
        }
        if (
            (int)$tool->status !== $status && $this->plan('change', "{$what}: " .
                ($status === ENROL_INSTANCE_ENABLED ? 'enabled' : 'disabled'))
        ) {
            $plugin->update_status($DB->get_record('enrol', ['id' => $tool->enrolid], '*', MUST_EXIST), $status);
        }
        // Relative dates: the window moves with the load, so the course is offered (or not) whenever it is loaded.
        if (
            (abs((int)$tool->enrolstartdate - $start) > MINSECS || abs((int)$tool->enrolenddate - $end) > MINSECS) &&
            $this->plan('change', "{$what}: enrolment dates")
        ) {
            $DB->update_record('enrol', (object)['id' => $tool->enrolid, 'enrolstartdate' => $start, 'enrolenddate' => $end,
                'timemodified' => time()]);
        }
        return $legacy ? null : (string)$tool->uuid;
    }

    /**
     * UUID of the LTI 1.3 publication of a course, if there is one.
     *
     * @param string $shortname Course shortname
     * @return string|null
     */
    private function find_course_uuid(string $shortname): ?string {
        global $DB;
        $uuid = $DB->get_field_sql(
            "SELECT elt.uuid
               FROM {enrol_lti_tools} elt
               JOIN {enrol} e ON e.id = elt.enrolid
               JOIN {course} c ON c.id = e.courseid
               JOIN {context} ctx ON ctx.id = elt.contextid AND ctx.contextlevel = :level AND ctx.instanceid = c.id
              WHERE c.shortname = :shortname AND elt.ltiversion = :version
           ORDER BY elt.id",
            ['level' => CONTEXT_COURSE, 'shortname' => $shortname, 'version' => published_courses::LTI_VERSION],
            IGNORE_MULTIPLE
        );
        return $uuid ? (string)$uuid : null;
    }

    /**
     * Set the values of the course custom fields; {lti} is the UUID of its LTI 1.3 publication.
     *
     * @param stdClass $course Course
     * @param array $values Values by field shortname
     * @param string|null $uuid UUID of the publication, null if there is none yet
     * @return void
     */
    private function course_fields(stdClass $course, array $values, ?string $uuid): void {
        if (!$values) {
            return;
        }
        $handler = course_handler::create();
        $fields = [];
        foreach ($handler->get_fields() as $field) {
            $fields[$field->get('shortname')] = true;
        }
        $current = (array)$handler->export_instance_data_object((int)$course->id, true);
        $data = ['id' => (int)$course->id];
        foreach ($values as $shortname => $value) {
            if ($value === '{lti}' && $uuid === null) {
                if ($this->confirm) {
                    $this->problem("{$course->shortname}: field {$shortname} takes the UUID of its LTI 1.3 publication, " .
                        'and the course has none.');
                } else {
                    $this->plan('change', "{$course->shortname}: field {$shortname} = UUID of its LTI publication");
                }
                continue;
            }
            $value = $value === '{lti}' ? $uuid : (string)$value;
            if (!isset($fields[$shortname])) {
                if (!$this->confirm) {
                    $this->plan('change', "{$course->shortname}: field {$shortname} = {$value}");
                    continue;
                }
                $this->fail("Course custom field {$shortname} does not exist: add it in «campos_curso».");
            }
            if ((string)($current[$shortname] ?? '') !== $value) {
                $data['customfield_' . $shortname] = $value;
            }
        }
        if (count($data) > 1) {
            $names = implode(', ', array_map(static fn($key) => substr($key, 12), array_keys(array_slice($data, 1))));
            if ($this->plan('change', "{$course->shortname}: fields {$names}")) {
                $handler->instance_form_save((object)$data);
            }
        }
    }

    /**
     * Put the generated image of a course in its course image area.
     *
     * @param stdClass $course Course
     * @param string $color #rrggbb
     * @return void
     */
    private function course_image(stdClass $course, string $color): void {
        $png = self::course_image_png($color);
        $fs = get_file_storage();
        $context = context_course::instance($course->id);
        $files = $fs->get_area_files($context->id, 'course', 'overviewfiles', 0, 'filename', false);
        foreach ($files as $file) {
            if ($file->get_filename() === self::IMAGE_NAME && $file->get_contenthash() === sha1($png)) {
                return;
            }
        }
        if ($this->plan($files ? 'change' : 'create', "image of {$course->shortname} ({$color})")) {
            $fs->delete_area_files($context->id, 'course', 'overviewfiles', 0);
            $fs->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'course',
                'filearea' => 'overviewfiles',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => self::IMAGE_NAME,
            ], $png);
        }
    }

    /**
     * Delete a course of the scenarios.
     *
     * @param string $shortname Course shortname
     * @return void
     */
    private function remove_course(string $shortname): void {
        global $DB;
        $course = $DB->get_record('course', ['shortname' => $shortname]);
        if (!$course || (int)$course->id === SITEID) {
            return;
        }
        $this->gone['course'][(int)$course->id] = true;
        if ($this->plan('delete', "course {$shortname}")) {
            delete_course($course, false);
            $this->coursesdeleted = true;
        }
    }

    /**
     * What the scenarios of this run offer once loaded, as the plugin would count it.
     *
     * Origin mode: visible courses in the shared category tree, published whole with LTI 1.3, enabled and open to
     * enrolment now. Core mode: visible courses with a value in the UUID field of each core catalogue.
     *
     * @param array $scenarios Scenarios
     * @return array origin (int) and core (counts by field)
     */
    private function expected_offer(array $scenarios): array {
        global $DB;
        $parents = [];
        $shared = '';
        $fields = [];
        foreach ($scenarios as $scenario) {
            $site = self::site($scenario, 'origen');
            foreach ((array)($site['categorias'] ?? []) as $category) {
                $parents[$category['idnumber']] = (string)($category['padre'] ?? '');
            }
            $setting = $site['ajustes']['local_tresipuntmarket']['share_category']['categoria'] ?? null;
            if ($setting !== null) {
                $shared = (string)$setting;
            }
            foreach ($this->destination_catalogs(self::site($scenario, 'destino'), true) as $catalog) {
                if (($catalog['conexion']['modo'] ?? '') === 'core') {
                    $fields[(string)($catalog['conexion']['campo_uuid'] ?? 'tmarket_uuid')] = 0;
                }
            }
        }
        if ($shared === '' && ($category = share::get_category())) {
            $shared = (string)$DB->get_field('course_categories', 'idnumber', ['id' => $category->id]);
        }
        $parent = static function (string $idnumber) use ($parents, $DB): string {
            if (array_key_exists($idnumber, $parents)) {
                return $parents[$idnumber];
            }
            return (string)$DB->get_field_sql(
                'SELECT p.idnumber FROM {course_categories} c JOIN {course_categories} p ON p.id = c.parent
                  WHERE c.idnumber = :idnumber',
                ['idnumber' => $idnumber]
            );
        };

        $origin = 0;
        foreach ($scenarios as $scenario) {
            foreach (self::expand((array)(self::site($scenario, 'origen')['cursos'] ?? [])) as $course) {
                if (($course['visible'] ?? true) === false) {
                    continue;
                }
                $lti = (array)($course['lti'] ?? []);
                $published = $lti && (string)($lti['version'] ?? '1.3') === '1.3' && empty($lti['actividad']);
                foreach ($fields as $field => $count) {
                    $value = (string)($course['campos'][$field] ?? '');
                    if ($value !== '' && ($value !== '{lti}' || $published)) {
                        $fields[$field]++;
                    }
                }
                $open = ($lti['activa'] ?? true) !== false
                    && (!isset($lti['inscripcion_desde']) || $this->time($lti['inscripcion_desde']) <= $this->now)
                    && (!isset($lti['inscripcion_hasta']) || $this->time($lti['inscripcion_hasta']) > $this->now);
                $intree = false;
                for ($idnumber = (string)$course['categoria'], $depth = 0; $idnumber !== '' && $depth < 50; $depth++) {
                    if ($idnumber === $shared) {
                        $intree = true;
                        break;
                    }
                    $idnumber = $parent($idnumber);
                }
                if ($published && $open && $intree) {
                    $origin++;
                }
            }
        }
        return ['origin' => $origin, 'core' => $fields];
    }

    /**
     * Say what the scenarios offer and, after a load, what this site offers now.
     *
     * @param array $offer See expected_offer()
     * @return void
     */
    private function report_offer(array $offer): void {
        global $DB;
        $core = [];
        foreach ($offer['core'] as $field => $count) {
            $core[] = "field {$field} {$count}";
        }
        $this->log("Offer of the scenarios of this run: origin mode {$offer['origin']}" .
            ($core ? '; core mode, ' . implode(', ', $core) : '') . '.');
        if (!$this->confirm) {
            return;
        }
        $category = share::get_category();
        $now = $category && share::is_enabled() ? (new published_courses($category))->count() : 0;
        $core = [];
        foreach (array_keys($offer['core']) as $field) {
            $count = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT c.id)
                   FROM {course} c
                   JOIN {customfield_data} d ON d.instanceid = c.id
                   JOIN {customfield_field} f ON f.id = d.fieldid
                   JOIN {customfield_category} fc ON fc.id = f.categoryid AND fc.component = :component AND fc.area = :area
                  WHERE f.shortname = :shortname AND c.visible = 1 AND " . $DB->sql_compare_text('d.value') . " <> ''",
                ['component' => 'core_course', 'area' => 'course', 'shortname' => $field]
            );
            $core[] = "field {$field} {$count}";
        }
        $this->log("Offered now by this site: origin mode {$now} (Share my courses " .
            (share::is_enabled() ? 'on' : 'off') . ')' . ($core ? '; core mode, ' . implode(', ', $core) : '') . '.');
    }

    // Destination.

    /**
     * Catalogues of the destination of a scenario: its own and, in Moodle Workplace (or when asked), those of tenants.
     *
     * @param array $site Destination data of the scenario
     * @param bool $all Whether to include those of Workplace whatever this site is
     * @return array[]
     */
    private function destination_catalogs(array $site, bool $all = false): array {
        $catalogs = (array)($site['catalogos'] ?? []);
        if ($all || catalog_manager::is_tenancy_available()) {
            $catalogs = array_merge($catalogs, (array)($site['workplace']['catalogos'] ?? []));
        }
        return $catalogs;
    }

    /**
     * Destination run: load or remove the destination of each scenario and write the line for the registration run.
     *
     * @param array $data Line of the origin run
     * @return void
     */
    private function run_destination(array $data): void {
        global $CFG;
        $this->origin = (array)($data['origen'] ?? []);
        $scenarios = (array)($data['escenarios'] ?? []);
        $workplace = catalog_manager::is_tenancy_available();

        foreach ($this->remove ? array_reverse($scenarios) : $scenarios as $index => $scenario) {
            $this->heading($scenario);
            $site = self::site($scenario, 'destino');
            if (!empty($site['workplace']) && !$workplace) {
                $this->note('this site is not Moodle Workplace: tenants, their users and their catalogues are skipped.');
            }
            if ($this->remove) {
                $this->remove_destination($site, $workplace);
            } else {
                $this->load_destination($site, $workplace, self::later_settings($scenarios, $index, 'destino'));
            }
        }
        if ($this->coursesdeleted) {
            fix_course_sortorder();
        }
        if (!$this->remove) {
            $this->report_destination($scenarios);
        }

        $this->emit([
            'stage' => 'registration',
            'plataforma' => [
                'url' => $CFG->wwwroot,
                'auth' => (new moodle_url('/mod/lti/auth.php'))->out(false),
                'jwks' => (new moodle_url('/mod/lti/certs.php'))->out(false),
                'token' => (new moodle_url('/mod/lti/token.php'))->out(false),
            ],
            'herramientas' => $this->registrations,
        ]);
    }

    /**
     * Load the destination of a scenario.
     *
     * @param array $site Destination data of the scenario
     * @param bool $workplace Whether this site is Moodle Workplace
     * @param bool[] $skip Settings a later scenario of the run sets (see later_settings())
     * @return void
     */
    private function load_destination(array $site, bool $workplace, array $skip): void {
        $this->enable_plugins((array)($site['plugins_activos'] ?? []));
        foreach ((array)($site['categorias'] ?? []) as $category) {
            $this->category($category);
        }
        $this->settings((array)($site['ajustes'] ?? []), $skip);
        foreach ((array)($site['definir_roles'] ?? []) as $role) {
            $this->define_role($role);
        }
        foreach ((array)($site['usuarios'] ?? []) as $user) {
            $this->user($user);
        }
        foreach ((array)($site['roles'] ?? []) as $assignment) {
            $this->assign_role($assignment);
        }
        if ($workplace && !empty($site['workplace'])) {
            $this->tenants((array)$site['workplace']);
        }
        foreach ((array)($site['herramientas_lti'] ?? []) as $tool) {
            $this->lti_type($tool);
        }
        $disable = (array)($site['auditoria']['desactivar_despues'] ?? []);
        foreach ($this->destination_catalogs($site) as $catalog) {
            $this->catalog($catalog, in_array($catalog['nombre'], $disable, true));
        }
        foreach ($disable as $name) {
            $this->disable_catalog((string)$name);
        }
        foreach ((array)($site['registro_errores'] ?? []) as $row) {
            $this->error_row($row);
        }
        foreach ((array)($site['importaciones'] ?? []) as $import) {
            $this->import($import);
        }
    }

    /**
     * Remove what a scenario created on the destination. Settings, enabled plugins and audit events stay.
     *
     * @param array $site Destination data of the scenario
     * @param bool $workplace Whether this site is Moodle Workplace
     * @return void
     */
    private function remove_destination(array $site, bool $workplace): void {
        foreach (array_reverse((array)($site['importaciones'] ?? [])) as $import) {
            $this->remove_import($import);
        }
        foreach ((array)($site['registro_errores'] ?? []) as $row) {
            $this->remove_error_row($row);
        }
        foreach (array_reverse($this->destination_catalogs($site)) as $catalog) {
            $this->remove_catalog((string)$catalog['nombre'], (string)($catalog['conector'] ?? self::PROVIDER));
        }
        foreach ((array)($site['herramientas_lti'] ?? []) as $tool) {
            $this->remove_lti_type((string)$tool['nombre']);
        }
        $users = (array)($site['usuarios'] ?? []);
        if ($workplace) {
            $users = array_merge($users, (array)($site['workplace']['usuarios'] ?? []));
        }
        foreach ($users as $user) {
            $this->remove_user((string)$user['username']);
        }
        foreach ((array)($site['definir_roles'] ?? []) as $role) {
            $this->remove_role((string)$role['shortname']);
        }
        foreach (array_reverse((array)($site['categorias'] ?? [])) as $category) {
            $this->remove_category((string)$category['idnumber']);
        }
        if ($workplace) {
            foreach ((array)($site['workplace']['tenants'] ?? []) as $tenant) {
                $this->remove_tenant((string)$tenant['nombre']);
            }
        }
    }

    /**
     * URLs of enrol_lti in the origin, from the line of the origin run.
     *
     * @return string[] launch, deeplink, login and jwks
     */
    private function origin_lti(): array {
        $lti = (array)($this->origin['lti'] ?? []);
        foreach (['launch', 'deeplink', 'login', 'jwks'] as $key) {
            if (empty($lti[$key])) {
                $this->fail('The line of the origin run has no LTI URLs: run the origin run first, in the same pipe.');
            }
        }
        return $lti;
    }

    /**
     * Configuration of the LTI 1.3 tool of the origin, as the dynamic registration of enrol_lti leaves it.
     *
     * @param string $name Name of the tool
     * @param string $uniqueid Id of the registration in the origin (its login URL)
     * @param string|null $clientid Client id to keep, null to let mod_lti generate one
     * @return stdClass
     */
    private function lti_type_config(string $name, string $uniqueid, ?string $clientid): stdClass {
        $lti = $this->origin_lti();
        $config = [
            'lti_typename' => $name,
            'lti_toolurl' => $lti['launch'],
            'lti_description' => '',
            'lti_ltiversion' => LTI_VERSION_1P3,
            'lti_organizationid_default' => LTI_DEFAULT_ORGID_SITEID,
            'lti_coursevisible' => LTI_COURSEVISIBLE_PRECONFIGURED,
            'lti_contentitem' => 1,
            'lti_toolurl_ContentItemSelectionRequest' => $lti['deeplink'],
            'lti_keytype' => LTI_JWK_KEYSET,
            'lti_publickeyset' => $lti['jwks'],
            'lti_initiatelogin' => (new moodle_url($lti['login'], ['id' => $uniqueid]))->out(false),
            'lti_redirectionuris' => $lti['launch'] . PHP_EOL . $lti['deeplink'],
            'lti_customparameters' => '',
            'lti_launchcontainer' => LTI_LAUNCH_CONTAINER_EMBED_NO_BLOCKS,
            // Grades, members, names and emails: the scopes and claims enrol_lti asks for when it registers itself.
            'lti_acceptgrades' => LTI_SETTING_DELEGATE,
            'ltiservice_gradesynchronization' => 2,
            'ltiservice_memberships' => 1,
            'ltiservice_toolsettings' => 0,
            'lti_sendname' => LTI_SETTING_ALWAYS,
            'lti_sendemailaddr' => LTI_SETTING_ALWAYS,
        ];
        if ($clientid !== null) {
            $config['lti_clientid'] = $clientid;
        }
        return (object)$config;
    }

    /**
     * Create the LTI 1.3 tool of the origin as a site tool, active, or point it back at the origin.
     *
     * The registration run then registers this site on the origin with the client id and deployment id (the tool id).
     *
     * @param array $data nombre, sitio (origen) and registro (dinamico)
     * @return void
     */
    private function lti_type(array $data): void {
        global $DB, $CFG;
        $name = (string)$data['nombre'];
        if (($data['sitio'] ?? 'origen') !== 'origen') {
            $this->fail("LTI tool {$name}: only tools of the origin («sitio: origen») can be registered.");
        }
        $lti = $this->origin_lti();
        $entry = [
            'herramienta' => $name,
            'registro' => $name . ' · ' . parse_url($CFG->wwwroot, PHP_URL_HOST),
            'url' => $lti['launch'],
            'uniqueid' => '',
            'clientid' => '',
            'deploymentid' => '',
        ];

        $type = $DB->get_record('lti_types', ['name' => $name, 'course' => SITEID], '*', IGNORE_MULTIPLE);
        if (!$type) {
            $this->ltitypes[$name] = 0;
            if ($this->plan('create', "LTI 1.3 tool «{$name}» of {$this->origin['url']}, active")) {
                $uniqueid = bin2hex(random_bytes(30));
                $typeid = (int)lti_add_type(
                    (object)['state' => LTI_TOOL_STATE_CONFIGURED, 'course' => SITEID],
                    $this->lti_type_config($name, $uniqueid, null)
                );
                $this->ltitypes[$name] = $typeid;
                $entry = ['uniqueid' => $uniqueid, 'deploymentid' => (string)$typeid,
                    'clientid' => (string)$DB->get_field('lti_types', 'clientid', ['id' => $typeid])] + $entry;
            }
            $this->registrations[] = $entry;
            return;
        }

        $this->ltitypes[$name] = (int)$type->id;
        $config = lti_get_type_config($type->id);
        parse_str((string)parse_url((string)($config['initiatelogin'] ?? ''), PHP_URL_QUERY), $query);
        $uniqueid = (string)($query['id'] ?? '');
        if ($type->ltiversion !== LTI_VERSION_1P3 || $uniqueid === '' || empty($type->clientid)) {
            $this->problem("LTI tool «{$name}» exists but is not an LTI 1.3 tool of enrol_lti: rename or delete it.");
            return;
        }
        $changes = [];
        if (!self::same_url((string)$type->baseurl, $lti['launch'])) {
            $changes[] = "opens {$lti['launch']}";
        }
        if ((int)$type->state !== LTI_TOOL_STATE_CONFIGURED) {
            $changes[] = 'active';
        }
        if ($changes && $this->plan('change', "LTI tool «{$name}»: " . implode(', ', $changes))) {
            lti_update_type(
                (object)['id' => $type->id, 'state' => LTI_TOOL_STATE_CONFIGURED],
                $this->lti_type_config($name, $uniqueid, (string)$type->clientid)
            );
        }
        $this->registrations[] = ['uniqueid' => $uniqueid, 'clientid' => (string)$type->clientid,
            'deploymentid' => (string)$type->id] + $entry;
    }

    /**
     * Delete an LTI tool of the scenarios if no activity uses it. The registration run deletes its registration.
     *
     * @param string $name Name of the tool
     * @return void
     */
    private function remove_lti_type(string $name): void {
        global $DB;
        $type = $DB->get_record('lti_types', ['name' => $name, 'course' => SITEID], '*', IGNORE_MULTIPLE);
        if (!$type) {
            return;
        }
        $courses = array_diff(array_map('intval', $DB->get_fieldset_select(
            'lti',
            'course',
            'typeid = :typeid',
            ['typeid' => $type->id]
        )), array_keys($this->gone['course']));
        if ($courses) {
            $this->note("LTI tool «{$name}» is used by " . count($courses) . ' activity(ies) the scenario did not create: kept.');
            return;
        }
        $config = lti_get_type_config($type->id);
        parse_str((string)parse_url((string)($config['initiatelogin'] ?? ''), PHP_URL_QUERY), $query);
        if (!empty($query['id'])) {
            $this->registrations[] = ['herramienta' => $name, 'uniqueid' => (string)$query['id']];
        }
        if ($this->plan('delete', "LTI tool «{$name}»")) {
            lti_delete_type($type->id);
        }
    }

    /**
     * Create a catalogue with catalog_manager::create(), or put it back as the scenario says, and test it if asked.
     *
     * @param array $data Catalogue of the scenario (see the seeders README)
     * @param bool $disablelater Whether it is created enabled and disabled afterwards (audit)
     * @return void
     */
    private function catalog(array $data, bool $disablelater): void {
        global $DB;
        $name = (string)$data['nombre'];
        $provider = (string)($data['conector'] ?? self::PROVIDER);
        $connection = (array)($data['conexion'] ?? []);

        if (!empty($connection['sitio'])) {
            if (empty($this->origin['url'])) {
                $this->fail("Catalogue «{$name}» uses the origin: run the origin run first, in the same pipe.");
            }
            $url = (string)$this->origin['url'];
        } else {
            $url = (string)($connection['url'] ?? '');
        }
        $config = ['url' => $url, 'mode' => (string)($connection['modo'] ?? 'origin')];
        if ($config['mode'] === 'core') {
            $config['uuidfield'] = (string)($connection['campo_uuid'] ?? 'tmarket_uuid');
        }
        if (isset($connection['timeout'])) {
            $config['timeout'] = (string)$connection['timeout'];
        }

        $tokenname = (string)($connection['token'] ?? '');
        $random = $tokenname === self::RANDOM;
        $token = $random ? random_string(32) : ($this->origin['tokens'][$tokenname] ?? null);
        if (!$random && !in_array($tokenname, (array)($this->origin['tokennames'] ?? []), true)) {
            $this->problem("Catalogue «{$name}»: the origin has no token «{$tokenname}» in these scenarios.");
            return;
        }

        $tool = (string)($data['herramienta_lti'] ?? '');
        $typeid = 0;
        if ($tool !== '') {
            if (!array_key_exists($tool, $this->ltitypes)) {
                $this->ltitypes[$tool] = (int)$DB->get_field(
                    'lti_types',
                    'id',
                    ['name' => $tool, 'course' => SITEID],
                    IGNORE_MULTIPLE
                );
            }
            $typeid = $this->ltitypes[$tool];
            if (!$typeid && $this->confirm) {
                $this->problem("Catalogue «{$name}»: LTI tool «{$tool}» does not exist; the catalogue is left without tool.");
            }
        }

        $tenantids = [];
        foreach ((array)($data['ambito']['tenants'] ?? []) as $tenant) {
            if (!array_key_exists($tenant, $this->tenants)) {
                $this->fail("Catalogue «{$name}»: tenant «{$tenant}» is not in the scenario.");
            }
            $tenantids[] = $this->tenants[$tenant];
        }

        $wanted = [
            'name' => $name,
            'description' => (string)($data['descripcion'] ?? ''),
            'descriptionformat' => FORMAT_HTML,
            'primarycolor' => strtolower((string)($data['color'] ?? '')),
            'showname' => (int)(($data['mostrar_nombre'] ?? true) !== false),
            'launchcontainer' => self::LAUNCH[$data['abrir_en'] ?? 'defecto'] ?? catalog::LAUNCH_DEFAULT,
            'ltitypeid' => $typeid,
            'scope' => $tenantids ? catalog::SCOPE_TENANTS : catalog::SCOPE_ALL,
        ];
        if (isset($data['cache'])) {
            $wanted['cachettl'] = $this->seconds($data['cache']);
        }
        if (!$disablelater) {
            $wanted['enabled'] = (int)(($data['activo'] ?? true) !== false);
        }
        $logo = empty($data['logo']) ? null : self::logo_png((array)$data['logo']);

        $id = (int)$DB->get_field(catalog::TABLE, 'id', ['name' => $name, 'provider' => $provider], IGNORE_MULTIPLE);
        if (!$id) {
            $this->catalogs[$name] = 0;
            $what = "catalogue «{$name}» ({$provider}, {$config['mode']}" .
                ($config['mode'] === 'core' ? ", field {$config['uuidfield']}" : '') . ", {$url}" .
                ($random ? ', made-up token' : ", token «{$tokenname}»") . ($tool !== '' ? ", tool «{$tool}»" : '') .
                (($wanted['enabled'] ?? 1) ? '' : ', disabled') . ($tenantids ? ', tenants only' : '') . ')';
            if (!$this->plan('create', $what)) {
                if (!empty($data['probar'])) {
                    $this->log("would test the connection of «{$name}»");
                }
                return;
            }
            if ($token === null) {
                $this->problem("Catalogue «{$name}»: the origin run did not send the value of token «{$tokenname}»; run the " .
                    'whole pipe with --confirm in all the runs.');
                return;
            }
            $record = (object)($wanted + [
                'provider' => $provider,
                'enabled' => 1,
                'config' => $config,
                'secrets' => ['token' => $token],
                'tenantids' => $tenantids,
                'logo' => $logo === null ? 0 : $this->draft_file('logo.png', $logo),
            ]);
            $catalog = catalog_manager::create($record);
            $this->catalogs[$name] = (int)$catalog->get('id');
        } else {
            $this->catalogs[$name] = $id;
            $catalog = catalog_manager::get($id);
            $changes = [];
            foreach ($wanted as $field => $value) {
                if ($field === 'ltitypeid' && !$typeid) {
                    continue;
                }
                if ((string)$catalog->get($field) !== (string)$value) {
                    $changes[] = $field;
                }
            }
            $current = (array)$catalog->get('config');
            foreach ($config as $key => $value) {
                if ((string)($current[$key] ?? '') !== $value) {
                    $changes[] = "config {$key}";
                }
            }
            $currenttenants = $catalog->get_tenant_ids();
            sort($currenttenants);
            $sortedtenants = $tenantids;
            sort($sortedtenants);
            if ($tenantids && $currenttenants !== array_map('intval', $sortedtenants)) {
                $changes[] = 'tenants';
            }
            $logofile = $catalog->get_logo_file();
            if ($logo !== null && (!$logofile || $logofile->get_contenthash() !== sha1($logo))) {
                $changes[] = 'logo';
            }
            // Only a token of the origin is compared, and only its value is read: never shown. A new address takes the
            // token again, made-up ones included: catalog_manager does not move a saved secret to another URL.
            $moved = catalog_manager::changes_address($catalog, $config);
            $newtoken = $token !== null && ($moved || (!$random && $catalog->get_secret('token') !== $token));
            if ($newtoken || $moved) {
                $changes[] = 'token';
            }
            if ($changes && $this->plan('change', "catalogue «{$name}»: " . implode(', ', $changes))) {
                if ($moved && !$newtoken) {
                    $this->problem("Catalogue «{$name}»: its URL changes and the origin run did not send the value of token " .
                        "«{$tokenname}»; run the whole pipe with --confirm in all the runs.");
                    return;
                }
                $record = (object)($wanted + ['config' => $config, 'tenantids' => $tenantids]);
                if ($newtoken) {
                    $record->secrets = ['token' => $token];
                }
                if (in_array('logo', $changes, true)) {
                    $record->logo = $this->draft_file('logo.png', $logo);
                }
                if (!$typeid) {
                    unset($record->ltitypeid);
                }
                catalog_manager::update($catalog, $record);
            }
        }

        if (!empty($data['probar']) && $this->confirm) {
            $result = catalog_manager::test_connection($catalog);
            $message = error_logger::redact_text($result->get_message(), $token === null ? [] : [$token]);
            $this->log("test of «{$name}»: " . ($result->is_ok() ? 'OK' : 'FAILED') . " · {$message}");
        } else if (!empty($data['probar'])) {
            $this->log("would test the connection of «{$name}»");
        }
    }

    /**
     * Put a file in a new draft area of the current user, for the forms API.
     *
     * @param string $filename File name
     * @param string $content Content
     * @return int Draft item id
     */
    private function draft_file(string $filename, string $content): int {
        global $USER;
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
        return $draftid;
    }

    /**
     * Disable a catalogue created enabled, so the audit has its catalog_updated event.
     *
     * @param string $name Catalogue name
     * @return void
     */
    private function disable_catalog(string $name): void {
        $id = $this->catalogs[$name] ?? null;
        if ($id === null) {
            $this->problem("auditoria: catalogue «{$name}» is not in the scenario.");
            return;
        }
        $catalog = $id ? catalog_manager::get($id) : null;
        if ((!$catalog || $catalog->get('enabled')) && $this->plan('change', "catalogue «{$name}»: disabled (audit)")) {
            catalog_manager::set_enabled($catalog, false);
        }
    }

    /**
     * Delete a catalogue of the scenarios with the errors it logged. Its imports stop counting (catalog_manager).
     *
     * @param string $name Catalogue name
     * @param string $provider Its connector: a catalogue of another connector with the same name is not of the scenario
     * @return void
     */
    private function remove_catalog(string $name, string $provider): void {
        global $DB;
        $ids = $DB->get_fieldset_select(
            catalog::TABLE,
            'id',
            'name = :name AND provider = :provider',
            ['name' => $name, 'provider' => $provider]
        );
        foreach ($ids as $id) {
            $errors = $DB->count_records(error_logger::TABLE, ['catalogid' => $id]);
            if ($this->plan('delete', "catalogue «{$name}»" . ($errors ? " and its {$errors} error(s)" : ''))) {
                $DB->delete_records(error_logger::TABLE, ['catalogid' => $id]);
                catalog_manager::delete(catalog_manager::get((int)$id));
            }
        }
    }

    /**
     * Id of a catalogue of the scenarios, for the error log and the imports.
     *
     * @param string $name Catalogue name
     * @return int|null Null if it does not exist; 0 if it is only planned
     */
    private function catalogid(string $name): ?int {
        global $DB;
        if (!array_key_exists($name, $this->catalogs)) {
            $id = $DB->get_field(catalog::TABLE, 'id', ['name' => $name], IGNORE_MULTIPLE);
            if (!$id) {
                return null;
            }
            $this->catalogs[$name] = (int)$id;
        }
        return $this->catalogs[$name];
    }

    /**
     * Row of the error log where to find one of the scenario, by type and message.
     *
     * @param array $data Row of the scenario
     * @return stdClass|null id, catalogid and timecreated
     */
    private function find_error_row(array $data): ?stdClass {
        global $DB;
        $message = error_logger::redact_text((string)$data['mensaje']);
        $row = $DB->get_record_select(
            error_logger::TABLE,
            'type = :type AND ' . $DB->sql_compare_text('message', 1333) . ' = ' . $DB->sql_compare_text(':message', 1333),
            ['type' => $data['tipo'], 'message' => $message],
            'id, catalogid, timecreated',
            IGNORE_MULTIPLE
        );
        return $row ?: null;
    }

    /**
     * Write a row of the error log with error_logger::log(), which removes secrets, and give it its date.
     *
     * @param array $data tipo, catalogo (name), fecha (relative), mensaje and detalles
     * @return void
     */
    private function error_row(array $data): void {
        global $DB;
        if (!in_array($data['tipo'] ?? '', error_logger::TYPES, true)) {
            $this->fail('Unknown error log type: ' . ($data['tipo'] ?? ''));
        }
        $catalogid = null;
        if (!empty($data['catalogo'])) {
            $catalogid = $this->catalogid((string)$data['catalogo']);
            if ($catalogid === null) {
                $this->problem("registro_errores: catalogue «{$data['catalogo']}» does not exist; row skipped.");
                return;
            }
        }
        $time = $this->time($data['fecha']);
        $what = "error log row ({$data['tipo']}, {$data['fecha']}" . (empty($data['catalogo']) ? '' : ", «{$data['catalogo']}»") .
            ')';
        $row = $this->find_error_row($data);
        if (!$row) {
            if ($this->plan('create', $what) && $catalogid !== 0) {
                $id = error_logger::log(
                    $catalogid,
                    (string)$data['tipo'],
                    (string)$data['mensaje'],
                    (array)self::replace_random((array)($data['detalles'] ?? []))
                );
                if (!$id) {
                    $this->problem("{$what} could not be written (see the debugging above).");
                    return;
                }
                $DB->set_field(error_logger::TABLE, 'timecreated', $time, ['id' => $id]);
            }
            return;
        }
        $changes = [];
        if (abs((int)$row->timecreated - $time) > MINSECS) {
            $changes['timecreated'] = $time;
        }
        if ($catalogid !== 0 && (int)$row->catalogid !== (int)$catalogid) {
            $changes['catalogid'] = $catalogid;
        }
        if ($changes && $this->plan('change', "{$what}: " . implode(', ', array_keys($changes)))) {
            $DB->update_record(error_logger::TABLE, (object)(['id' => $row->id] + $changes));
        }
    }

    /**
     * Delete a row of the error log of the scenarios.
     *
     * @param array $data As error_row() takes it
     * @return void
     */
    private function remove_error_row(array $data): void {
        global $DB;
        $row = $this->find_error_row($data);
        if ($row && $this->plan('delete', "error log row ({$data['tipo']}, {$data['fecha']})")) {
            $DB->delete_records(error_logger::TABLE, ['id' => $row->id]);
        }
    }

    /**
     * Import a course of the origin with the deployment of the plugin, as the user of the scenario.
     *
     * Skipped when the catalogue has no active LTI 1.3 tool: the deployment needs it.
     *
     * @param array $data catalogo, curso_origen (shortname), categoria (idnumber) and usuario
     * @return void
     */
    private function import(array $data): void {
        global $DB;
        $name = (string)$data['catalogo'];
        $what = "import of {$data['curso_origen']} from «{$name}» into {$data['categoria']} as {$data['usuario']}";
        $catalogid = $this->catalogid($name);
        $uuid = $this->origin['cursos'][$data['curso_origen']] ?? null;
        $categoryid = $this->categoryid((string)$data['categoria']);
        $userid = $this->userid((string)$data['usuario']);
        if ($catalogid === null) {
            $this->problem("{$what}: the catalogue does not exist.");
            return;
        }
        if ($uuid === null && $this->confirm) {
            $this->note("{$what} skipped: {$data['curso_origen']} is not a course published with LTI 1.3 in the scenarios " .
                'of this pipe (load the scenario it comes from in the same pipe).');
            return;
        }
        if (!$catalogid || $uuid === null || !$categoryid || !$userid) {
            // Something it needs is created in this run: only in a dry run.
            $this->plan('create', $what . ' (if its LTI tool is active)');
            return;
        }
        if ($DB->record_exists('local_tresipuntmarket_import', ['catalogid' => $catalogid, 'contentid' => $uuid])) {
            return;
        }
        $catalog = catalog_manager::get($catalogid);
        try {
            lti_deployer::validate_tool_type((int)$catalog->get('ltitypeid'));
        } catch (Throwable $e) {
            $this->note("{$what} skipped: the catalogue has no active LTI 1.3 tool ({$e->getMessage()}).");
            return;
        }
        if (!$this->plan('create', $what)) {
            return;
        }
        $user = core_user::get_user($userid, '*', MUST_EXIST);
        \core\session\manager::set_user($user);
        try {
            $provider = $catalog->get_provider_instance();
            $contents = $provider->get_contents([$uuid]);
            if (!$contents) {
                $this->problem("{$what}: the origin does not offer that course.");
                return;
            }
            $result = $provider->deploy(reset($contents), new deploy_options($categoryid, 'single'));
            $this->log("imported: {$result['courseurl']}");
        } catch (Throwable $e) {
            $this->problem("{$what}: " . error_logger::redact_text($e->getMessage(), $catalog->get_secret_values()));
        } finally {
            \core\session\manager::set_user(get_admin());
        }
    }

    /**
     * Delete the course an import of the scenarios created.
     *
     * @param array $data As import() takes it
     * @return void
     */
    private function remove_import(array $data): void {
        global $DB;
        $catalogid = $this->catalogid((string)$data['catalogo']);
        $uuid = $this->origin['cursos'][$data['curso_origen']] ?? null;
        $userid = $DB->get_field('user', 'id', ['username' => $data['usuario'], 'deleted' => 0]);
        if (!$catalogid || $uuid === null || !$userid) {
            return;
        }
        $imports = $DB->get_records(
            'local_tresipuntmarket_import',
            ['catalogid' => $catalogid, 'contentid' => $uuid, 'userid' => $userid]
        );
        foreach ($imports as $import) {
            $course = $DB->get_record('course', ['id' => $import->courseid]);
            if (!$course) {
                continue;
            }
            $this->gone['course'][(int)$course->id] = true;
            if ($this->plan('delete', "course {$course->shortname} imported from «{$data['catalogo']}»")) {
                delete_course($course, false);
                $DB->delete_records('local_tresipuntmarket_import', ['id' => $import->id]);
                $this->coursesdeleted = true;
            }
        }
    }

    /**
     * Moodle Workplace: tenants and their users, with their tenant administrators.
     *
     * @param array $data tenants (nombre) and usuarios (username, nombre, apellido, tenant, admin_tenant)
     * @return void
     */
    private function tenants(array $data): void {
        global $DB;
        $manager = new \tool_tenant\manager();
        foreach ((array)($data['tenants'] ?? []) as $tenant) {
            $name = (string)$tenant['nombre'];
            $record = $DB->get_record('tool_tenant', ['name' => $name], 'id, archived', IGNORE_MULTIPLE);
            if ($record && $record->archived) {
                $this->problem("tenant «{$name}» is archived: restore it in Workplace to load the scenario.");
            }
            $id = $record ? (int)$record->id : 0;
            if (!$record && $this->plan('create', "tenant «{$name}»")) {
                $id = (int)$manager->create_tenant((object)['name' => $name])->get('id');
            }
            $this->tenants[$name] = $id;
        }

        $admins = [];
        foreach ((array)($data['usuarios'] ?? []) as $user) {
            $this->user($user);
            $userid = $this->users[$user['username']];
            $tenant = (string)($user['tenant'] ?? '');
            if ($tenant === '') {
                continue;
            }
            if (!array_key_exists($tenant, $this->tenants)) {
                $this->fail("User {$user['username']}: tenant «{$tenant}» is not in the scenario.");
            }
            $tenantid = $this->tenants[$tenant];
            if (
                (!$userid || !$tenantid || \tool_tenant\tenancy::get_tenant_id($userid) !== $tenantid) &&
                $this->plan('change', "user {$user['username']}: in tenant «{$tenant}»")
            ) {
                $manager->allocate_user($userid, $tenantid, 'local_tresipuntmarket', 'devtools/seed_scenario.php');
            }
            if (!empty($user['admin_tenant'])) {
                $admins[$tenant][] = $userid;
            }
        }
        foreach ($admins as $tenant => $userids) {
            $tenantid = $this->tenants[$tenant];
            $current = $tenantid ? array_map('intval', array_values($manager->get_tenant_admins($tenantid))) : [];
            if (
                (!$tenantid || array_diff($userids, $current)) &&
                $this->plan('change', "tenant «{$tenant}»: administrators " . count($userids))
            ) {
                // The call replaces the administrators: the current ones are kept.
                $manager->assign_tenant_admin_role($tenantid, array_values(array_unique(array_merge($current, $userids))));
            }
        }
    }

    /**
     * Delete a tenant of the scenarios once none of its users is left. Workplace deletes the users of a tenant with it.
     *
     * @param string $name Tenant name
     * @return void
     */
    private function remove_tenant(string $name): void {
        global $DB;
        $tenant = $DB->get_record('tool_tenant', ['name' => $name], 'id, archived', IGNORE_MULTIPLE);
        if (!$tenant) {
            return;
        }
        $users = $DB->get_fieldset_sql(
            'SELECT tu.userid FROM {tool_tenant_user} tu JOIN {user} u ON u.id = tu.userid AND u.deleted = 0
              WHERE tu.tenantid = :tenantid',
            ['tenantid' => $tenant->id]
        );
        $users = array_diff(array_map('intval', $users), array_keys($this->gone['user']));
        if ($users) {
            $this->note("tenant «{$name}» has " . count($users) . ' user(s) the scenario did not create: kept.');
            return;
        }
        if ($this->plan('delete', "tenant «{$name}»")) {
            $manager = new \tool_tenant\manager();
            if (!$tenant->archived) {
                $manager->archive_tenant((int)$tenant->id);
            }
            $manager->delete_tenant((int)$tenant->id);
        }
    }

    /**
     * Say what each catalogue should show and what the error log of the scenarios holds.
     *
     * @param array $scenarios Scenarios
     * @return void
     */
    private function report_destination(array $scenarios): void {
        global $DB;
        $offer = (array)($this->origin['ofrecidos'] ?? []);
        $rows = [];
        $retention = null;
        foreach ($scenarios as $scenario) {
            $site = self::site($scenario, 'destino');
            foreach ($this->destination_catalogs($site) as $catalog) {
                if (empty($catalog['conexion']['sitio'])) {
                    continue;
                }
                $mode = (string)($catalog['conexion']['modo'] ?? 'origin');
                $field = (string)($catalog['conexion']['campo_uuid'] ?? 'tmarket_uuid');
                $count = $mode === 'core' ? ($offer['core'][$field] ?? '?') : ($offer['origin'] ?? '?');
                $off = ($catalog['activo'] ?? true) === false ? ', disabled' : '';
                $this->log("expected: «{$catalog['nombre']}» ({$mode}{$off}) {$count} course(s) of the scenarios of this run");
            }
            $rows = array_merge($rows, (array)($site['registro_errores'] ?? []));
            $retention = $site['ajustes']['local_tresipuntmarket']['errorretention'] ?? $retention;
        }
        if (!$rows) {
            return;
        }

        $retention = (int)($retention ?? error_logger::get_retention_days());
        $types = array_fill_keys(error_logger::TYPES, 0);
        $recent = $old = $none = $cleanup = 0;
        $bycatalog = [];
        foreach ($rows as $row) {
            $time = $this->time($row['fecha']);
            $types[$row['tipo']]++;
            $recent += (int)($time >= $this->now - 7 * DAYSECS);
            $old += (int)($time < $this->now - 30 * DAYSECS);
            $cleanup += (int)($time < $this->now - $retention * DAYSECS);
            if (empty($row['catalogo'])) {
                $none++;
            } else {
                $bycatalog[$row['catalogo']] = ($bycatalog[$row['catalogo']] ?? 0) + 1;
            }
        }
        $parts = [];
        foreach ($types as $type => $count) {
            $parts[] = "{$type} {$count}";
        }
        $catalogs = [];
        foreach ($bycatalog as $name => $count) {
            $catalogs[] = "«{$name}» {$count}";
        }
        $this->log('expected error log of the scenarios: ' . count($rows) . ' row(s): ' . implode(' · ', $parts) .
            "; last 7 days {$recent}; older than 30 days {$old}; without catalogue {$none}; " . implode(', ', $catalogs) .
            "; the cleanup with {$retention} days of retention deletes {$cleanup}.");

        if ($this->confirm) {
            $found = array_fill_keys(error_logger::TYPES, 0);
            foreach ($rows as $row) {
                if ($this->find_error_row($row)) {
                    $found[$row['tipo']]++;
                }
            }
            $parts = [];
            foreach ($found as $type => $count) {
                $parts[] = "{$type} {$count}";
            }
            $this->log('error log rows of the scenarios on this site: ' . array_sum($found) . ': ' . implode(' · ', $parts) .
                ' (besides, the failed connection tests log their own rows).');
        }
    }

    // Registration (origin).

    /**
     * Registration run: on the origin, register each LTI tool of the destination (platform) and its deployment.
     *
     * @param array $data Line of the destination run
     * @return void
     */
    private function run_registration(array $data): void {
        $tools = (array)($data['herramientas'] ?? []);
        if (!$tools) {
            $this->log('No LTI tools in the scenarios: nothing to register.');
            return;
        }
        $platform = (array)($data['plataforma'] ?? []);
        $launch = (new moodle_url('/enrol/lti/launch.php'))->out(false);
        foreach ($tools as $tool) {
            if (!$this->remove && !self::same_url((string)($tool['url'] ?? ''), $launch)) {
                $this->fail("The LTI tool «{$tool['herramienta']}» of the destination opens {$tool['url']}, not this site " .
                    "({$launch}): run this stage on the origin of the pipe.");
            }
            if ($this->remove) {
                $this->remove_registration($tool);
            } else {
                $this->register($tool, $platform);
            }
        }
    }

    /**
     * Register the destination as an LTI 1.3 platform of this site, with the deployment of its tool.
     *
     * The same as the dynamic registration of enrol_lti, without the browser: the registration takes the id of the login
     * URL of the tool, and the platform URLs and client id the destination run sent.
     *
     * @param array $tool herramienta, registro, uniqueid, clientid and deploymentid
     * @param array $platform url, auth, jwks and token of the destination
     * @return void
     */
    private function register(array $tool, array $platform): void {
        $what = "LTI 1.3 registration «{$tool['registro']}» (platform {$platform['url']})";
        if ((string)$tool['uniqueid'] === '') {
            // The tool of the destination is created in this run: only in a dry run.
            $this->plan('create', "{$what} and its deployment");
            return;
        }
        $repository = new application_registration_repository();
        $deployments = new deployment_repository();
        $registration = $repository->find_by_uniqueid((string)$tool['uniqueid']);
        $other = $repository->find_by_platform((string)$platform['url'], (string)$tool['clientid']);
        if ($other && $other->get_uniqueid() !== (string)$tool['uniqueid']) {
            $this->problem("{$what}: this platform and client id are already registered as «{$other->get_name()}». Delete it " .
                'in Site administration > Plugins > Enrolments > Publish as LTI tool > Tool registration.');
            return;
        }

        $urls = [
            'platformid' => $platform['url'],
            'clientid' => $tool['clientid'],
            'authenticationrequesturl' => $platform['auth'],
            'jwksurl' => $platform['jwks'],
            'accesstokenurl' => $platform['token'],
        ];
        $save = false;
        if (!$registration) {
            $save = $this->plan('create', $what);
            if ($save) {
                $registration = application_registration::create_draft((string)$tool['registro'], (string)$tool['uniqueid']);
            }
        } else {
            $changes = [];
            foreach ($urls as $field => $value) {
                $current = $registration->{'get_' . $field}();
                if ((string)($current instanceof moodle_url ? $current->out(false) : $current) !== (string)$value) {
                    $changes[] = $field;
                }
            }
            if (!$registration->is_complete()) {
                $changes[] = 'complete';
            }
            $save = $changes && $this->plan('change', "{$what}: " . implode(', ', $changes));
        }
        if ($save) {
            $registration->set_platformid(new moodle_url($urls['platformid']));
            $registration->set_clientid((string)$urls['clientid']);
            $registration->set_authenticationrequesturl(new moodle_url($urls['authenticationrequesturl']));
            $registration->set_jwksurl(new moodle_url($urls['jwksurl']));
            $registration->set_accesstokenurl(new moodle_url($urls['accesstokenurl']));
            if (!$registration->is_complete()) {
                $registration->complete_registration();
            }
            $registration = $repository->save($registration);
        }

        $deploymentid = (string)$tool['deploymentid'];
        if (!$registration || !$registration->get_id()) {
            $this->plan('create', "deployment {$deploymentid} of «{$tool['registro']}»");
            return;
        }
        if (
            !$deployments->find_by_registration($registration->get_id(), $deploymentid) &&
            $this->plan('create', "deployment {$deploymentid} of «{$tool['registro']}»")
        ) {
            $deployments->save($registration->add_tool_deployment((string)$tool['herramienta'], $deploymentid));
        }
    }

    /**
     * Delete the registration of an LTI tool the destination run deleted, with its deployments.
     *
     * @param array $tool herramienta and uniqueid
     * @return void
     */
    private function remove_registration(array $tool): void {
        $repository = new application_registration_repository();
        $registration = $repository->find_by_uniqueid((string)$tool['uniqueid']);
        if ($registration && $this->plan('delete', "LTI 1.3 registration «{$registration->get_name()}» and its deployments")) {
            (new application_registration_service(
                $repository,
                new deployment_repository(),
                new resource_link_repository(),
                new context_repository(),
                new user_repository()
            ))->delete_application_registration($registration->get_id());
        }
    }
}

[$options, $unrecognised] = cli_get_params(
    ['role' => '', 'confirm' => false, 'remove' => false, 'help' => false],
    ['h' => 'help']
);
if ($unrecognised) {
    cli_error('Unknown option(s): ' . implode(', ', $unrecognised) . '. See --help.');
}
if ($options['help'] || !in_array($options['role'], local_tresipuntmarket_seeder::ROLES, true)) {
    fwrite(STDERR, "Loads the Tresipunt Market scenarios (seeders) into an origin and a destination site. Local or test sites only.

The three runs go in one pipe; see the README of the seeders for the exact commands:

  yaml2json.py basico qa-funcional \\
    | docker exec -i … <origin> php …/devtools/seed_scenario.php --role=origin \\
    | docker exec -i … <destination> php …/devtools/seed_scenario.php --role=destination \\
    | docker exec -i … <origin> php …/devtools/seed_scenario.php --role=registration

Options:
  --role=origin        Reads the scenarios (JSON list) on stdin and loads the origin part. Writes one line on stdout for
                       the destination run, with the values of the tokens: never run it without the pipe.
  --role=destination   Reads that line and loads the destination part. Writes one line for the registration run.
  --role=registration  On the origin again: registers the LTI 1.3 tool of the destination (platform and deployment).
  --confirm            Writes. Without it, every run only says what it would do.
  --remove             Deletes what the scenarios created (by their natural keys), instead of loading them.
  -h, --help           This help.

Use the same --confirm and --remove in the three runs. Users get the password in the TIP_ADMIN_PASSWORD environment
variable (docker exec -e TIP_ADMIN_PASSWORD, without value); without it they can only be used with «Log in as».
");
    exit($options['help'] ? 0 : 1);
}

$seeder = new local_tresipuntmarket_seeder((string)$options['role'], !empty($options['confirm']), !empty($options['remove']));
exit($seeder->run((string)stream_get_contents(STDIN)));
