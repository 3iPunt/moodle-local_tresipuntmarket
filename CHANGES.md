# Changelog — local_tresipuntmarket

All notable changes to this plugin are documented here.

## 2.0.0 — 2026-12-02 (`2026120202`)

Requires Moodle 4.5+ (supported: 4.5 – 5.3). Ships with the Moodle connector
`tresipuntmarket_moodle` 2.0.0 (`2026120200`).

### Added

- **Catalogues** — a catalogue is a connection of a connector, created in the
  panel: name, short description (HTML, with `{limit}`, `{name}` and `{site}`),
  logo, primary colour with an AA contrast preview, name in the header,
  connection, cache time, LTI 1.3 tool, how the courses open and state. A
  connector can have several. Keys and tokens are stored encrypted with Moodle's
  encryption API and never sent back to the browser. New tables
  `local_tresipuntmarket_catalog` and `local_tresipuntmarket_cat_tenant`.
- **Management panel** (`/local/tresipuntmarket/panel/`, new capability
  `local/tresipuntmarket:managecatalogs`) with the tabs Catalogues, Usage, Error
  log, Audit, Settings and Health, and the guide «How does Tresipunt Market
  work?».
- **Health** — status checks with the Check API, also in Reports › System
  status: permissions, error log cleanup, cron, Share my courses and, per active
  catalogue, connection, LTI tool (with a map of which value goes from one site
  to the other), recent errors and the connector's own checks. Each problem has
  «Fix» and «How to fix it»; «Check now» tests every active catalogue.
- **Usage** — courses imported per catalogue, most used contents and last
  imports, by period, with download. New table `local_tresipuntmarket_import`.
- **Error log** — new table `local_tresipuntmarket_errorlog` (connection,
  provider API, deployment, image and LTI tool errors, without keys or tokens):
  filters by catalogue, type and dates, «Download CSV», «Empty the log» or
  «Delete these N errors» after a confirmation page, and the same error of the
  same catalogue written once per hour. Setting `errorretention` (1–365 days,
  90 by default) and nightly scheduled task `cleanup_errorlog`.
- **Audit** — who did what in the last 12 months, from Moodle's standard log,
  with filters by catalogue, user, action and dates, and «Download CSV». It is
  not emptied from the panel.
- **Events** — `catalog_created`, `catalog_updated`, `catalog_deleted`,
  `catalog_connection_tested`, `course_imported`, `import_failed` and
  `errorlog_cleared`.
- **Moodle connector** (`tresipuntmarket_moodle`, in `provider/moodle/`) — other
  Moodle sites as catalogues, in two modes: *Tresipunt Market in the remote site*
  and *Only Moodle core* (UUID in a course custom field). «Test connection» says
  what to fix and where, and a Health check confirms that the LTI tool launches
  the remote site. It imports whole courses as single activity courses.
- **Share my courses** — the site as a catalogue for other sites: settings
  `share_enabled` and `share_category`, the web service «Tresipunt Market» with
  `local_tresipuntmarket_origin_get_status`, `_origin_search_courses` and
  `_origin_get_courses`, the capability `local/tresipuntmarket:consume`, the list
  of the service's tokens with «Revoke» (never their value), and a «Coming soon»
  card for the course shop.
- **How the courses open**, per catalogue (`launchcontainer`): as the LTI tool
  says, new window or embedded in the course page. Applied to the activity on
  import; teachers can change it later.
- **Cache time per catalogue** (`cachettl`): 1 hour by default, 0 disables it.
  It replaces the fixed hour of `db/caches.php`, and saving the catalogue
  empties its cache.
- **Catalogue selector** — a card per catalogue with logo, provider, description
  and the last known number of courses and languages, kept in the
  `catalogtotal_<id>` setting so they survive a cache purge. The selector never
  calls the source.
- **Moodle Workplace** — catalogues for every tenant or for some,
  `local/tresipuntmarket:view` and `:manage` for the Tenant administrator role
  (on install and upgrade), and a panel for tenant administrators (Catalogues
  read only and Usage of their tenant) in the settings of their tenant's
  category. Tenant texts only show on Workplace.
- **Duration filter as a range** — the «Duration» button opens a panel with
  bars of the courses found (whatever the duration chosen), from the shortest to
  the longest, and two thumbs that move with the mouse, a finger or the keyboard
  (arrows; Shift, Page Up and Page Down for five bars; Home and End). «Show N
  courses» says how many there are between the thumbs before applying it, and
  the panel says how many courses have no duration and are left out. Once
  chosen, the button shows the range («20 min – 1 h», «Over 20 min», «Up to
  1 h») with an × to remove it; on a phone the bars are in the filter sheet.
  The bars are drawn by the host, the same for every connector
  (`search\duration_histogram`); a connector only counts its contents by
  seconds. If the courses last about the same (less than 5 minutes apart), the
  filter is not shown.
- Numbers with the thousands separator of the user's language (`local\numbers`),
  in the results («Showing 1–9 of 3,147 results») and the panel, and panel dates
  as «Today, 09:58» / «Yesterday, 11:15».
- PHPUnit tests, CI with `moodle-plugin-ci` in GitHub Actions and Bitbucket
  Pipelines, the LICENSE file, and README in English, Spanish and Catalan.

### Changed

- Visible name «Tresipunt Market» instead of «Content Market» / «content
  marketplace», in the strings, the capability names and the task name. The
  component is still `local_tresipuntmarket`.
- Connectors are configured per catalogue, not in global settings pages: a
  connector that had global settings moves them to a first catalogue in its own
  upgrade. The Moodle connector has no settings page.
- Search, import and deploy pages rebuilt: catalogue header with logo, name and
  description; selection button and drawer (bottom bar on mobile); per-course
  changes in step 2 kept when step 1 changes; category filter with its own
  combobox; filter sheet on mobile; dark mode; buttons and links in the
  catalogue's colour or the Tresipunt orange (`#F84015`).
- Filters in use take the colour of the catalogue with white text; the row of
  «Active filters» of the empty results is gone (its «Remove all filters»
  button stays).
- Durations read «45 min», «1 h 20 min» or «6 h» on the cards and in the
  filter, with language strings (`local\durations`); the cards said «45'» and
  «1h20'».
- Web service `local_tresipuntmarket_content_search`: `durationmin` (longer
  than) and `durationmax` (up to), in seconds, replace `duration`; the answer
  gives `filters.available.duration` (bars, total and courses without a
  duration) instead of the list `durations`.
- Connectors: `get_available_filters()` gives the number of contents of the
  search by duration in seconds (`null` if the connector cannot filter by
  duration) instead of labelled options, and `search_filter` carries a
  `duration_range` (`matches_duration()`, `without_duration()`).
- Origin service `local_tresipuntmarket_origin_search_courses`: optional
  `durationmin` and `durationmax`, and `durations` in the answer. The Moodle
  connector sends them only when a duration is chosen; an origin site older
  than this version rejects them, and then the search is repeated without them
  and the filter is not offered.
- Contents are identified as `<catalogid>:<contentid>`, and the content web
  services take the catalogue (`catalogid`).
- Settings grouped in sections (Catalogue, Completion, Import, Error log, Share
  my courses) with clearer names; *Available formats* is a list of checkboxes.
- *Passing grade* is out of 100, as the imported activity is graded: 50 by
  default (it was 5), and values above 100 are rejected.
- `version.php` declares Moodle 4.5 – 5.3 as supported (it was 4.5 – 5.1), also
  for the Moodle connector.
- Unexpected errors of a catalogue while searching, loading the selection or
  reading a content before creating the course go to the error log; the page
  gets a generic message, never paths or addresses.

### Fixed

- **Duration filter** — the options were worked out by GoodHabitz from the
  courses of the language of the interface while the search brought every
  language («≤ 50 min (71)» gave 804 courses), the last one was the whole
  catalogue, an option that no longer existed stayed at the end with its old
  number, and its texts were written in the code. The Moodle connector offered
  no duration and did not filter by it, although its cards showed it. A course
  without a duration no longer disappears without a word: the panel says how
  many there are.
- **Panel without `moodle/site:config`** — a role with `local/tresipuntmarket:managecatalogs` that does not
  configure the site could not open the panel: its page was only added to the site administration for
  `moodle/site:config`, and Moodle denies a page it does not find there. The panel and **Search content** are now
  added for every user, each with its own capability (`:managecatalogs` and `:view`); the settings still need
  `moodle/site:config`.
- **The saved key followed a new URL** — changing the URL of a catalogue and leaving the key empty kept the saved
  key, so **Test connection** or saving sent it to the new address. Now the key has to be typed again when the URL
  changes: the form says so and the test sends nothing.
- **Debugging notices on Moodle 5.3** — the search, selection and deploy services used the old `external_*`
  classes, renamed in Moodle 5.3; they now use `core_external`, available since 4.5.
- **Catalogue form preview** — unchecking *Name in the header* kept the name in the live preview; the preview now
  follows the checkbox, also when the form opens for a catalogue saved without the name.
- **Usage tab on Moodle Workplace** — the tenant filter passed a column to `sql_like()`, which Moodle reports as a
  possible SQL injection (debugging message); it now uses a plain `LIKE` over the category path.
- **Passing grade of 5 out of 100** — 1.0.1 shipped 5 as the default *Passing grade*, while the activity is
  graded out of 100. The upgrade turns that default into 50 for the courses imported from now on; any other
  value chosen by the administrator stays.
- **The Moodle connector did not verify the certificate of the remote site** — the client used the default of
  Moodle's curl class (`CURLOPT_SSL_VERIFYPEER` 0) while the token travels in the body of the request. It now
  verifies the certificate and its host name; an untrusted certificate fails with the message about the
  certificate of the remote site.
- Imported courses started on 1 January 1970: they now start today.
- Completion: the course criteria are added only with *Completion tracking in
  the courses created* and when the activity has completion, so courses no
  longer stay incomplete for ever. With a tool that sends no grades, *Complete
  by grade* falls back to completion on view, with a warning.
- A failed import no longer leaves an empty, visible course: the LTI tool and
  the capabilities in the category are checked first, and the course, its
  activities and the usage row are created in one transaction.
- Course image: only JPG, PNG or GIF up to 5 MB, detected by content (never
  SVG), with time limits; otherwise the course is created without it and with a
  warning.
- The per-course format only offers the *Available formats*.
- Imports with several activities no longer give two activities the same ID
  number.
- Catalogue descriptions are cleaned before they are shown, and a content with
  HTML no longer breaks the whole search.
- The usage dialog («In N courses») lists only courses the user can see (on
  Workplace, those of their tenant), opens on Moodle 5.x and is read once per
  page of results.
- Search: filter options sorted as the user's language sorts them, a page past
  the last one shows the last one, and very large page numbers no longer fail.

## 1.0.1 — 2026-11-27 (`2026112700`)

Maintenance release. Requires Moodle 4.5+ (supported: 4.5 – 5.1).

### Fixed

- **Settings link of each connector** — the link in the plugins overview now
  opens that connector's own settings page; it always pointed to the same page.
- **Help popovers** — they carry both the Bootstrap 4 and the Bootstrap 5
  attributes, so they open on Moodle 4.5 and on 5.x.

### Changed

- Course completion criteria and aggregation of the imported courses are created
  through the Moodle completion API instead of direct writes to its tables.
- `db/subplugins.json` declares `subplugintypes` as well as the legacy
  `plugintypes` key, so Moodle 5.1 and later no longer log a deprecation notice
  (MDL-83705).

## 1.0.0 — 2026-07-31 (`2026073100`)

First stable release. Requires Moodle 4.5+ (supported: 4.5 – 5.1).

### Security

- **Web services check context and permissions** — the three web services
  validate their context and require capabilities: `local/tresipuntmarket:view`
  to search and list items, and `local/tresipuntmarket:manage` plus
  `moodle/course:create` in the target category to deploy. Before, any logged-in
  user could call them. The capabilities are also declared in `db/services.php`.
- **Web service off by default** — the predefined web service is no longer
  enabled on installation, and it now has a short name.

### Added

- Privacy API provider: the plugin stores no personal data.
- Spanish and Catalan language packs.

### Fixed

- **English language pack in English** — it was in Spanish. Every string used
  by the code and the templates is now defined (error messages, import wizard
  labels, capability names), and unused strings are removed.
- **Hardcoded texts** — the search box placeholder (it was in Spanish in the
  template), the content mapper exceptions and the generic deploy error are now
  translatable strings.
- **Popovers on dynamically rendered content** (deploy error message, import tag
  badges and the type and format help buttons) — they were invisible on Moodle
  5.x (Bootstrap 5). They are now initialised with explicit options that work
  with Bootstrap 4 (Moodle 4.5) and Bootstrap 5 (Moodle 5.x).

### Removed

- The unused `local_tresipuntmarket_imports` table. The upgrade drops it on
  existing installations.

### Notes

- `version.php` declares the supported Moodle branches (4.5 – 5.1) and the
  maturity is stable.
- README in English with a Spanish copy, this change log and `.gitattributes` for
  clean release packaging.

## 0.1.0

Initial version: catalogue UI (search, filters, cart, import wizard), the
`tresipuntmarket` subplugin type for content connectors, and course deployment
with LTI 1.3 activities.
