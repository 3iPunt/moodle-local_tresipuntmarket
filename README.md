<p align="center">
  <img src="pix/icon.svg" alt="" height="100">
</p>

<h1 align="center">Tresipunt Market</h1>

<p align="center">
  <img src="https://img.shields.io/badge/version-2.0.0-informational" alt="Version">
  <a href="https://moodle.org"><img src="https://img.shields.io/badge/Moodle-4.5%20--%205.3-orange?logo=moodle" alt="Moodle"></a>
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white" alt="PHP">
  <img src="https://img.shields.io/badge/License-GPL--3.0-green" alt="License">
  <a href="https://tresipunt.com"><img src="https://img.shields.io/badge/made%20by-Tresipunt-F84015" alt="Made by Tresipunt"></a>
</p>

<p align="center"><b>Courses from others, in your Moodle. Your courses, in theirs.</b></p>

<p align="center"><b>🇬🇧 English</b> · <a href="README.es.md">🇪🇸 Español</a> · <a href="README.ca.md">Català</a></p>

Tresipunt Market brings course catalogues into Moodle, from other Moodle sites
or from content providers such as GoodHabitz, and makes your Moodle a catalogue
for other sites:

- **Destination.** The administrator connects **catalogues** (another Moodle
  site or a content provider). Whoever has permission searches them from inside
  Moodle, chooses courses and imports them: each one becomes a regular Moodle
  course with an LTI 1.3 activity that opens the content where it lives. Nothing
  is copied into the site.
- **Origin.** As a **Catalogue provider**, the site offers a category of its own
  courses to other Moodle sites that have Tresipunt Market, and manages each
  client site: its access, what it sees and its activity.

The catalogues come from **connectors**, subplugins of type `tresipuntmarket`.
The plugin ships with the **Moodle connector** (`tresipuntmarket_moodle`), which
uses other Moodle sites as catalogues. A content provider joins in the same way,
with its own connector: one that already exists, such as **GoodHabitz by
Tresipunt** (`tresipuntmarket_goodhabitz`, available from Tresipunt), or a new
one for any other source (see *Development*). A **management panel** gathers the
catalogues, their usage, the error log, the audit, the settings and the health
of the set-up. It does not modify the Moodle core or the theme.

---

## ✨ What it does

- **Catalogues** — each catalogue is a connection to one source, created in the
  panel: its connector, its connection details, its LTI 1.3 tool and its look
  (logo, colour, short description). A connector can have several catalogues,
  for other accounts or other sites.
- **Search and selection** — a page per catalogue with a search box, filters
  (language, category and duration, when the catalogue offers them), paginated
  results and a selection of courses, limited by a setting. A filter in use
  takes the colour of the catalogue. The duration is a range: bars with the
  courses found, from the shortest to the longest, and two thumbs; the button
  says how many courses there are between them before applying it.
- **Import in three steps** — choose courses; choose the category (and, if the
  connector offers them, the import type and the course format) for all of them
  or course by course; the courses are created one by one while the page stays
  open.
- **A ready course per item** — a regular course with an *External tool*
  (LTI 1.3) activity that uses the catalogue's tool and opens as the catalogue
  says: as the tool says, in a new window or embedded in the course page.
- **Completion, if you want it** — completion tracking in the created courses,
  and activity completion by grade when the LTI tool sends grades back.
- **Catalogue provider** — the site acts as a catalogue for other Moodle sites,
  without anyone setting up web services, roles, tokens or LTI by hand: it
  prepares the site, creates each client with a kit to send, decides what each
  one sees and which courses are offered, and warns before an access expires.
- **Management panel** — Catalogues, Usage, Error log, Audit, Settings and
  Health tabs (see *Management panel* below).
- **Moodle Workplace** — catalogues open to every tenant or only to some, used
  by the administrator of each tenant. None of this shows on Moodle LMS.

## 🧭 Use cases

### A central content site that serves several campuses

An organisation builds its courses once on a content site, prepares it as a
*Catalogue provider* and creates a client per campus. Each campus adds that
site as a Moodle catalogue with its kit, searches it and imports the courses it
needs. Learners open the content on the content site through LTI 1.3, so it is
kept up to date in one place. A campus can see only some categories, and one
that stops paying is suspended without touching the others.

### Partners that share their catalogues

Several organisations offer some of their courses from their own Moodle sites.
One site creates a catalogue for each of them, with its own logo and colour, and
opens them all from the same catalogue selector.

### A content site where nothing can be installed

The site that holds the content cannot install plugins. Its administrator adds a
course custom field with the UUID of each course published as an LTI tool and
creates a web service token. A Moodle catalogue in *Only Moodle core* mode reads
the courses through Moodle's own web services.

### Courses of a content provider such as GoodHabitz

An organisation that works with GoodHabitz installs the **GoodHabitz by
Tresipunt** connector and creates a catalogue with its API key. Its staff search
the GoodHabitz courses from Moodle, with their filters, and import the ones they
need. The GoodHabitz API returns the whole catalogue, so the connector keeps a
copy in Moodle's cache and filters and pages it in Moodle.

### A content provider with its own catalogue

A provider of learning content writes a connector: a subplugin that searches its
catalogue, lists its filters and says how each item is launched. Its customers
get the catalogue, import and panel screens without anyone building them. If its
API cannot filter, the connector reads the whole catalogue and Tresipunt Market
pages it; if it can, the connector passes the filters on and pages there.

## ⚙️ How it works

- **Connector, catalogue, content.** A connector is a subplugin in
  `local/tresipuntmarket/provider/<name>/`. A catalogue is a row of
  `local_tresipuntmarket_catalog`, and the connector is always used through one
  catalogue. Pages and web services identify each content as
  `<catalogid>:<contentid>`.
- **Entry point.** `/local/tresipuntmarket/` lists the active catalogues the
  user can use, with their logo, provider and the last known number of courses
  and languages (the selector never calls the source). With a single catalogue
  it opens it directly; with none, it says that no catalogue is connected.
- **Import.** The plugin reads each chosen content again from the connector,
  checks the catalogue's LTI tool and the user's permissions in the category, and
  creates the course, its activities and a usage row in one transaction: if
  something fails, nothing is left behind. The course image is downloaded first
  (JPG, PNG or GIF up to 5 MB); if it cannot be used, the course is created
  without it and with a warning.
- **Cache.** When a connector returns its whole catalogue (the Moodle connector
  in *Only Moodle core* mode), it is kept in the Moodle cache for the
  catalogue's **Cache time** (1 hour by default; 0 disables it). Saving the
  catalogue or purging Moodle's caches empties it.
- **Checks.** The plugin and each connector declare status checks with Moodle's
  Check API: they show in the Health tab and in **Reports › System status**.
- **Data.** Six tables: `local_tresipuntmarket_catalog` (catalogues, with the
  keys and tokens encrypted with Moodle's encryption API),
  `local_tresipuntmarket_cat_tenant` (Workplace tenants of a catalogue),
  `local_tresipuntmarket_import` (courses created from a catalogue, for the
  usage), `local_tresipuntmarket_errorlog` (error log),
  `local_tresipuntmarket_client` (client sites of the provider: never their
  token, only its last 4 characters) and `local_tresipuntmarket_client_scope`
  (what a client with a selection sees). The scheduled task
  `\local_tresipuntmarket\task\cleanup_errorlog` deletes old errors every night,
  and `\local_tresipuntmarket\task\notify_client_expiry` warns every morning of
  the accesses about to expire. The audit reads Moodle's standard log and has no
  table of its own.
- **The courses are yours.** They are regular Moodle courses: renaming, hiding
  or deleting them later is up to you. Disabling or deleting the catalogue does
  not touch them.

### Permissions

| Capability | What it allows | Given by default to |
|---|---|---|
| `local/tresipuntmarket:view` | Open the catalogues and search them | No role (on Workplace, *Tenant administrator*) |
| `local/tresipuntmarket:manage` | Import: create courses from a catalogue. It also needs `moodle/course:create`, `moodle/course:manageactivities` and `mod/lti:addinstance` in the target category | No role (on Workplace, *Tenant administrator*) |
| `local/tresipuntmarket:managecatalogs` | The management panel: catalogues (addresses and keys), errors, audit and health. `RISK_CONFIG` | No role |
| `local/tresipuntmarket:manageprovider` | The catalogue provider: clients (their service users, tokens, LTI registrations and contact), what they see and the offered courses. `RISK_CONFIG` and `RISK_PERSONAL`. *Prepare this site* and Provider › Settings also need `moodle/site:config`; preparing, offering or withdrawing a course, the permissions of *Publish as LTI tool* in that course | No role (never the tenant administrator of Workplace) |
| `local/tresipuntmarket:consume` | For the user of a client site's token: read the courses this site shares. The role «Tresipunt Market · Client site» that *Prepare this site* creates gives it, with `webservice/rest:use` | No role |

Without any change, only the site administrators use Tresipunt Market; the
Health tab says so.

### The Moodle connector

`tresipuntmarket_moodle`, in `provider/moodle/`, uses other Moodle sites as
catalogues. Each remote site is a catalogue (**Panel › Catalogues › New catalogue
› Moodle**) with these connection fields:

| Field | What to enter | Default |
|---|---|---|
| **URL of the Moodle site** | The remote site's address, as in its `$CFG->wwwroot`, without `/login` or `/my` | — |
| **Token** | A web service token of the remote site. Stored encrypted and never shown again | — |
| **Catalogue of the remote site** | The mode (below) | *Tresipunt Market in the remote site* |
| **Short name of the UUID field** | *Only Moodle core* mode: the course custom field that holds the UUID | `tmarket_uuid` |
| **Maximum wait (seconds)** | How long each call to the remote site can take | 20 |

Two modes, chosen per catalogue:

- **Tresipunt Market in the remote site (recommended)** — the remote site has
  this plugin as a *Catalogue provider*, and the token is the one of the kit it
  sent (a token of its web service «Tresipunt Market»). The remote site
  searches and paginates the courses that this client sees.
- **Only Moodle core** — the remote site installs nothing. The connector reads
  its courses with `core_course_get_courses_by_field` (the token's service also
  needs `core_webservice_get_site_info`), keeps them in the cache and searches
  them here. It lists the visible courses whose custom field holds a valid UUID
  of their LTI publication; their language arrives only if the token's user has
  `moodle/course:view` in their category.

To prepare the remote site for *Only Moodle core*:

1. In **Site administration › Courses › Course custom fields**, create a short
   text field with the short name of the catalogue (`tmarket_uuid` by default)
   and **Visible to: Everyone**: `core_course_get_courses_by_field` only returns
   the fields everyone can see. Give it a description for whoever fills it in,
   for example: «Copy here the `id` that Moodle gives this course when it is
   published as an LTI tool, in Course › More › Published as LTI tools. Do not
   make it up.»
2. Publish each course to offer as an LTI 1.3 tool (**Course › More ›
   Published as LTI tools**) and copy into the field the value after `id=` in
   its *Custom properties*.

Nobody chooses the UUID: Moodle generates it when it publishes the course, and
the LTI activity sends it back on each launch so that `enrol_lti` finds the
publication. A course whose field is empty or not a UUID is not listed; one
with the UUID of another publication, or of a deleted one, is listed but does
not launch.

In both modes:

- It imports whole courses, always as single activity courses: the LTI activity
  launches the remote course with the custom parameter `id=<uuid>`, which is how
  *Publish as LTI tool* (`enrol_lti`) finds it. The filters are language,
  category and duration, from the optional custom field `tmarket_duration` of
  the remote course (in minutes); a course without it is left out when a
  duration is chosen. In origin mode the duration filter needs Tresipunt Market
  2.0.0 on the remote site: with an older one it is not offered.
- **Test connection** says how many courses the catalogue sees or, if something
  fails, what to fix and on which site. Against a catalogue provider it also
  says when the token expires in less than 30 days, and why the access is not
  active (suspended, expired or revoked). The provider's name, short
  description and colour fill in those of a new catalogue when they are empty,
  and a Health check warns when the catalogue opens embedded and the provider
  does not allow frame embedding, or when the token is about to expire.
- The LTI 1.3 tool is set up once per pair of sites, in Moodle's own LTI
  screens: on the remote site, *Publish as LTI tool › Tool registration*; on
  this site, the tool in *Manage tools* of the External tool, chosen in the
  catalogue. The plugin does not register it. A Health check confirms that the
  tool launches `<catalogue URL>/enrol/lti/launch.php`, and the LTI help of the
  Health tab shows which value goes from one site to the other and which one is
  missing.
- Calls go through Moodle's cURL: the token travels in the POST body (never in
  the URL), HTTPS certificates are verified and the site's cURL blocked hosts
  list applies.

### Catalogue provider (origin)

The origin side is part of `local_tresipuntmarket` itself: any site with the
plugin can offer its courses. The Moodle connector is only needed on the site
that imports. Under the title of the panel, **Your catalogues** and
**Catalogue provider** switch between both roles; whoever only has
`:manageprovider` goes straight to the provider.

| Tab | Page | What it shows |
|---|---|---|
| **Summary** | `panel/origin.php` | Active clients (the pending ones apart), offered courses, learners who have arrived and launches, and *Needs attention*: accesses expired or about to expire, LTI connections not completed, clients without activity or with an empty selection, and offered courses that are not ready |
| **Clients** | `panel/origin_clients.php` | Each client with its state, what it sees, last access and expiry, and **New client** |
| **Offered courses** | `panel/origin_courses.php` | The courses of the shared category with their traffic light, and **Prepare**, **Offer** and **Withdraw**, one by one or several at once |
| **Settings** | `panel/origin_settings.php` | *Provider settings* (see *Configuration*) |
| **Health** | `panel/origin_health.php` | What stops the clients from seeing and opening the courses, or makes it worse, with its fix |

To start:

1. **Prepare this site**, from the Summary (it needs `moodle/site:config`). A
   page lists only what is missing and what changes on the whole site: web
   services, REST, the service «Tresipunt Market», *Publish as LTI tool*
   (`enrol_lti`), the LTI authentication (`auth_lti`), the role «Tresipunt
   Market · Client site» (no archetype, system context,
   `local/tresipuntmarket:consume` and `webservice/rest:use`), the shared
   category (an existing one or a new one) with *Share my courses* on, and the
   course custom field `tmarket_duration` (minutes). Optional: *Allow frame
   embedding*, for the clients that open the courses embedded, and publishing
   the visible courses of the category. On confirmation it does it all, leaves
   alone what is fine, goes on when a step fails (with a link to do it by hand)
   and writes each change in the audit and in Moodle's config changes report.
   Later, **Review and repair the settings** finds what has changed since then
   and puts it back.
2. **Offered courses.** Each course has a traffic light: what keeps it out of
   the catalogue (hidden, not published, publication off or out of its dates)
   and what makes it worse (no duration, image, summary, language or
   activities). **Prepare** publishes it as LTI 1.3 (the whole course) with the
   values of the settings, makes it visible and sets its duration and language;
   **Offer** and **Withdraw** turn its publication on and off. *Seen by* counts
   the active clients that see it. In the course, **More › Offer in the
   catalogue** (`origin_course.php`) does the same.
3. **New client**, in three steps: who it is (name, address of its Moodle and
   contact), its access (a new service user or an existing one, never an
   administrator; expiry of 3, 6, 12 or 24 months or none, 12 by default; IP
   restriction; the whole offer or a selection) and the **kit**: the address of
   this site, the token and the LTI registration URL, with **Copy** and **Copy
   everything (data and instructions)**. The token is shown only then: Market
   keeps its last 4 characters, never the token. Send it through a safe
   channel.
4. **The client** pastes the registration URL in **External tool › Manage
   tools** of its Moodle (the LTI tool sets itself up; the URL works once), and
   then creates a catalogue in its Tresipunt Market (**New catalogue › Moodle**,
   mode *Tresipunt Market in the remote site*) with the address, the token and
   that tool, and tests the connection. Until the registration is done the
   client shows as *Pending LTI registration* and cannot read the catalogue;
   then, as *Active*.

The record of a client (`panel/origin_client.php`) has four sections:

- **Access** — state, token (`••••a1b2`), expiry and IP restriction, with
  **Renew token** (the previous one keeps working 0, 1, 7, 15 or 30 days; 7 by
  default), **Suspend**, **Reactivate** and **Revoke** (typing its name).
- **What it can see** — the whole offer, or categories (with their
  subcategories) and courses, with exclusions inside an included category. A
  selection without rules sees nothing, and Health says so.
- **LTI connection** — whether its registration is complete and, while it is
  not, a new registration URL.
- **Activity** — last access, learners who have arrived (in total and in the
  last 30 days) and launches per week and per course.

What each action does:

- A suspended, expired or revoked client stops reading the catalogue (the
  origin services answer `origin_clientinactive`, and its *Test connection*
  says why) and its learners stop opening the courses: the plugin stops their
  launches in `/enrol/lti/login.php` and `launch.php`, with a message. Nothing
  is deleted: reactivating or renewing opens them again.
- Revoking deletes its tokens and, if the LTI registration is not complete, the
  registration. A complete one is kept, because deleting it would unenrol its
  learners. A revoked client cannot be reactivated: create a new one.
- Withdrawing a course disables its LTI publication and never deletes it: the
  UUID is kept, so what the clients already imported opens again when the
  course is offered again. What a client sees applies to the launches too: a
  course it no longer sees stops opening for it, even if it imported it
  before.
- *Launches* come from the course views of Moodle's standard log, because
  Moodle logs no LTI launch: without the standard log they show «—».
- Before a token expires, the administrators (or the users chosen in the
  settings) get a message, once per token.

**By hand, without the provider.** A client site can still be set up as in
earlier versions:

1. Turn on *Share my courses*, choose the shared category (Provider ›
   Settings) and publish each course with *Publish as LTI tool* (LTI 1.3, the
   whole course). A course is offered when it is visible, it is in the shared
   category or one of its subcategories, and its LTI enrolment is enabled and
   within its enrolment dates. Activities published on their own are not
   offered.
2. For each client site, a user and a token of the web service **«Tresipunt
   Market»** for that user (**Create a token**). Assign the user, in the system
   context, a role with no archetype (so that upgrades do not add permissions to
   it) that allows `local/tresipuntmarket:consume` and `webservice/rest:use`.
   Without the second one, the web service refuses the token
   (`accessexception`). Enabling the mobile web service allows
   `webservice/rest:use` to every authenticated user, but it can be taken away
   in their role: with the permission in the client's role, the token does not
   depend on it. The user is not enrolled in any course: the token only reads
   the catalogue.
3. Send the client the site address, its token and the LTI data.

A token created by hand belongs to no client: it sees the whole offer, and
Health lists it as a token without a client.

The web service «Tresipunt Market» (short name `local_tresipuntmarket`) is
installed enabled, with `core_webservice_get_site_info` and the three origin
functions. They only answer when *Share my courses* is on and the user has
`:consume`, and only with the courses that the client of the token sees.

## 📋 Requirements

| Requirement | Version |
|---|---|
| Moodle | 4.5 or later (`requires` 2024100705). Supported branches declared in `version.php`: 4.5 – 5.3 |
| Moodle Workplace | The same code; tenant scopes appear only when Workplace is installed |
| PHP | 8.1+ |
| Other plugins | None. At least one connector: the Moodle connector is included |
| On the importing site | An *External tool* (LTI 1.3) site tool for each catalogue |
| On a remote Moodle site | Web services and REST, *Publish as LTI tool* (`enrol_lti`) and the LTI authentication (`auth_lti`) enabled, and a token. Either Tresipunt Market as a *Catalogue provider* (its *Prepare this site* leaves all of it ready), or a course custom field with the UUID (*Only Moodle core* mode) |

## 🚀 Installation

1. Copy the code into `local/tresipuntmarket/` (on Moodle 5.1 and later,
   `public/local/tresipuntmarket/`), or upload the ZIP from **Site
   administration › Plugins › Install plugins**. The Moodle connector comes
   inside, in `provider/moodle/`. Any other connector is installed separately in
   `provider/<name>/`, such as `tresipuntmarket_goodhabitz` (GoodHabitz by
   Tresipunt), which is not part of this plugin.
2. Complete the installation from **Site administration › Notifications**
   (or by CLI: `php admin/cli/upgrade.php --non-interactive`).
3. Purge the caches (**Site administration › Development › Purge caches**
   or `php admin/cli/purge_caches.php`).
4. Give `local/tresipuntmarket:view` and `local/tresipuntmarket:manage` to the
   roles that will import courses, `local/tresipuntmarket:managecatalogs` to
   whoever manages the catalogues without being a site administrator, and
   `local/tresipuntmarket:manageprovider` to whoever manages the catalogue
   provider.
5. Create the LTI 1.3 tool and the first catalogue in the management panel, and
   test its connection.

> ⚠️ **Upgrading Market with a ZIP removes the other connectors.** The plugin
> installer of Moodle deletes the whole `local/tresipuntmarket/` folder before
> unzipping the new version (`core_plugin_manager::install_plugins()` calls
> `remove_plugin_folder()`). The connectors that do not come inside, such as
> `tresipuntmarket_goodhabitz` in `provider/goodhabitz/`, disappear from the
> disk and show as «Missing from disk!»:
>
> - install them again right after;
> - do not press **Uninstall**;
> - Moodle keeps a copy of the previous version, connectors included, in
>   `moodledata/temp/core_plugin/code_manager/archive/`.

Upgrading from 1.0.x creates the six tables; a connector that had global
settings moves them to a first catalogue in its own upgrade. Nothing of the
catalogue provider is set up on install or upgrade: *Prepare this site* does it
when the site starts offering courses.

| What | Where | Who |
|---|---|---|
| Management panel | **Site administration › Plugins › Local plugins › Tresipunt Market › Management panel**, or `/local/tresipuntmarket/panel/` | `:managecatalogs` |
| Search and import | `/local/tresipuntmarket/`. The menu entry **Search content**, in the same category, shows to users with `:view` in the system context | `:view` (`:manage` to import) |
| Settings | **Panel › Settings**, or **… › Tresipunt Market › Settings** | `moodle/site:config` |
| Catalogue provider | **Panel › Catalogue provider**, or **… › Tresipunt Market › Catalogue provider** (`/local/tresipuntmarket/panel/origin.php`) | `:manageprovider` |
| Offer a course | In the course, **More › Offer in the catalogue** | `:manageprovider` and `moodle/course:update` in the course |
| Panel of a tenant (Workplace) | Settings of the tenant's category › **Tresipunt Market: catalogues and usage** | Tenant administrator |

## 🔧 Configuration

### General settings

In the **Settings** tab of the panel, or in **Site administration › Plugins ›
Local plugins › Tresipunt Market › Settings**:

| Section | Setting | Default | Effect |
|---|---|---|---|
| Catalogue | **Courses per page** (`perpage`) | 9 | Courses on each page of results |
| | **Courses per selection** (`limit`) | 10 | Most courses created at once; 0 means no limit |
| Completion | **Completion tracking in the courses created** (`enablecompletiononimport`) | Off | The activity is completed when viewed, and the course completes with it |
| | **Complete by grade** (`enablegradecompletion`) | Off | Completes the activity when the passing grade is reached. Only if the LTI tool sends grades back; otherwise it is completed when viewed |
| | **Passing grade** (`minimumpassinggrade`) | 50 | Out of 100, with a dot for decimals. Only used with *Complete by grade* |
| Import | **Available formats** (`import_formats`) | *Custom sections* (`topics`) | Formats offered when a connector imports courses with several activities. The Moodle connector does not use them |
| Error log | **Error log retention (days)** (`errorretention`) | 90 | From 1 to 365. The scheduled task deletes older errors every night |

Connectors with a settings page of their own add it under **Content
providers**, in the same category. The Moodle connector has none: its connection
is in each catalogue.

### Provider settings

In **Catalogue provider › Settings**, or **… › Tresipunt Market › Catalogue
provider settings** (`moodle/site:config`):

| Section | Setting | Default | Effect |
|---|---|---|---|
| Share my courses | **Offer courses to other Moodle sites** (`share_enabled`) | Off | Turns the site into a catalogue for other sites. *Prepare this site* turns it on |
| | **Shared category** (`share_category`) | None | Its visible courses, and those of its subcategories, are offered. Before saving another one, the page says how many offered courses and active clients the change affects |
| Access of the client sites | **Expiry of the tokens** (`origin_expiry`) | 12 months | 3, 6, 12 or 24 months, or no expiry. **Renew token** gives the same time again |
| | **Warn before a token expires (days)** (`origin_expirywarn`) | 30 | By email and notification; 0 does not warn |
| | **Who gets the warning** (`origin_expirynotify`) | `admins` | `admins` for the site administrators, and the ids of other users, separated by commas |
| | **Warn when a client site is inactive (days)** (`origin_inactivedays`) | 90 | It shows under *Needs attention* |
| Publication of the courses | **Role of the teachers** and **Role of the learners** (`origin_roleinstructor`, `origin_rolelearner`) | Editing teacher and Student | Role in the course of whoever opens it from a client site. *Prepare* uses these values |
| | **Accounts of the learners** (`origin_provisioning`) | Created automatically | Or ask to link an account they already have on this site |
| | **Send the grades to the client site** (`origin_gradesync`) and **Only with the course completed** (`origin_gradesynccompletion`) | On and off | Grades back to the course of the client site |
| | **Keep the enrolments up to date** (`origin_membersync`) | On | Learners who leave the course in the client site are unenrolled here too |
| Identity of the provider | **Name**, **Short description** and **Colour** (`origin_name`, `origin_description`, `origin_color`) | Name of the site, empty, empty | What the client sites get when they create the catalogue: they fill in its name, description (up to 160 characters) and colour (AA contrast on white). With a preview |

### Catalogues

**Panel › Catalogues › New catalogue**: choose the provider, then fill in the
form.

| Section | Field | What it does |
|---|---|---|
| Identity | **Name** | The name whoever searches sees |
| | **Short description** | Shown under the name, in the header of the catalogue and of the import steps. HTML with links, up to 160 characters of text, with the variables `{limit}` (courses per import), `{name}` (the catalogue) and `{site}` (your site) |
| | **Name in the header** | Shows the name under the logo. On by default; turn it off when the logo already says it (screen readers still read it) |
| | **Logo of the catalogue** | PNG, WebP, JPG or GIF up to 512 KB. Without one, the connector's logo (the Moodle logo in a Moodle catalogue) |
| | **Primary colour** | `#rrggbb` for the buttons, links and pagination of the catalogue's pages, with a preview and an AA contrast warning. Empty: the Tresipunt orange, `#F84015` |
| Scope (Workplace only) | **Who uses it** | All tenants, or only the tenants chosen |
| Connection | Connector fields | Address, key or token and options of the connector. Keys and tokens are stored encrypted and never shown again: leave the field empty to keep them. If the address changes, type them again: the saved ones are never sent to another address. **Test connection** checks them before saving |
| | **Cache time** | How long the catalogue's courses are kept before asking the source again. 1 hour by default; 0 asks every time |
| LTI tool | **LTI tool** | Required: an LTI 1.3 site tool |
| | **How the courses open** | *As the LTI tool says (recommended)*, *New window* or *Embedded in the page of the course*. Applied to the activity of each course created; teachers can change it later in the activity settings. Choose *New window* for sources that cannot be embedded |
| State | **Active** | An active catalogue shows in the search and is checked in Health |

Disabling a catalogue takes it out of the search. Deleting it asks first and
says how many courses were imported from it: they keep working, but stop counting
as its usage. The LTI tool is not touched.

## 🛒 Use

1. **Choose a catalogue.** *Which catalogue do you want to bring courses from?*
   shows a card per catalogue with its logo, provider, description and the last
   known number of courses and languages.
2. **Search and select.** Search box, filters and pages of results. Each card
   says whether the content is already used in courses of the site (*In N
   courses*, with the list). **Add** puts the course in the selection, up to
   *Courses per selection*; the selection is kept in the browser tab, one per
   catalogue.
3. **Import.** The category where the courses will be created (only those where
   the user can create courses; on Workplace, those of their tenant) and, if the
   connector offers them, the import type (*Single activity* or *Several
   activities*) and the course format, for all the courses or course by course.
4. **Create.** The courses are created one by one from the page, which must stay
   open. Each one ends in *Created*, with **Go to the course**, or in an error,
   with **Retry**.

Each imported course is visible, in the chosen category, with the name,
description and image of the content, and an *External tool* (LTI 1.3) activity
graded out of 100 that uses the catalogue's tool. Completion follows the
settings above.

## 📊 Management panel

`/local/tresipuntmarket/panel/`, for `local/tresipuntmarket:managecatalogs`. It
opens on **Catalogues**.

| Tab | What it shows |
|---|---|
| **Catalogues** | Each catalogue with its state, courses imported, last import and last connection test, filtered by state. **New catalogue**, edit, test, enable or disable, open in the search and delete. The guide *How does Tresipunt Market work?* explains both roles |
| **Usage** | Courses imported per catalogue, most used contents and last imports, by period (Always, Last 30 days, This year), with download |
| **Error log** | Connection, provider API, deployment, image and LTI tool errors. Filters (catalogue, including *No catalogue*; type; from; to), **Download CSV**, and **Empty the log** or, with filters, **Delete these N errors**, after a confirmation page. The same error of the same catalogue is written once per hour: the log says that something fails and since when. Keys and tokens are never stored |
| **Audit** | Who did what in the last 12 months, from Moodle's standard log: catalogues created, changed, deleted or tested, courses imported or failed, error log emptied and settings changed (a key or token only as changed, never its value). Filters (catalogue, user, action, from, to) and **Download CSV**. It is not emptied from the panel; how long it lasts is *Keep logs for* of the standard log (`loglifetime`) |
| **Settings** | The general settings (needs `moodle/site:config`) |
| **Health** | What fails or is missing, each with **Fix** and *How to fix it*: permissions, error log cleanup, cron and, for each active catalogue, connection, LTI tool, errors of the last 24 hours and the connector's own checks. **Check now** tests every active catalogue again. The checks of the provider are in its own Health |

Dates read *Today, 09:58* and *Yesterday, 11:15*, and numbers carry the
thousands separator of the user's language, here and in the search pages
(*Showing 1–9 of 3,147 results*).

With `:manageprovider`, the switch under the title goes to the **Catalogue
provider** and its tabs (see *Catalogue provider (origin)*).

On Moodle Workplace, a tenant administrator opens the panel from the settings of
their tenant's category and only sees **Catalogues** (read only) and **Usage**,
both limited to their tenant. The catalogue provider belongs to the whole site:
it does not show in a tenant's panel.

## 🗑️ Uninstallation

Uninstall the plugin from **Site administration › Plugins › Plugins overview**;
Moodle uninstalls its connectors with it and deletes its tables (catalogues,
usage, error log and client sites), its settings and its web services, with
their tokens. The courses and activities it created are regular Moodle courses
and stay on the site, and so do the LTI tools, the LTI publications and
registrations, the role «Tresipunt Market · Client site» and the service users
of the clients: remove them by hand if they are no longer needed.

## 🔒 Privacy

The plugin stores who imported each course (usage), who was working when an
error happened (error log), who last changed each catalogue and, as a catalogue
provider, the service user, the contact and who last changed each client site,
all in the system context, and declares them through the Privacy API. On a
deletion request, the user's errors are deleted and the user is removed from the
usage, catalogue and client rows, which stay. A client whose service user is
deleted is revoked, without the user or the contact: its tokens of the service
«Tresipunt Market» are deleted, and so is its LTI registration if it was not
complete. The provider sends the client sites its courses and its identity,
never data of a user; the learners who arrive by LTI are kept by *Publish as
LTI tool*, which declares them. Connectors read catalogues without sending user
data: the Moodle connector sends the remote site only the words typed in the
search. Learner data reach the source only when a learner opens an imported
activity, through Moodle's standard LTI 1.3 activity, which declares them in its
own privacy metadata.

## 🛠️ Development

A connector is a subplugin of type `tresipuntmarket` in `provider/<name>/`, with
the component `tresipuntmarket_<name>`. Its main class,
`\tresipuntmarket_<name>\<name>`, extends `\local_tresipuntmarket\provider`
(`classes/provider.php`) and is always built with its catalogue. It implements
`search()`, `get_contents_by_ids()` and `get_available_filters()`, and can
define its connection fields (`get_config_definition()`), its import types
(`get_import_types()`), the LTI custom parameters (`get_lti_custom_parameters()`),
the activities of each course (`get_deploy_activities()`), the connection test
(`test_connection()`), its status checks (`get_status_checks()`), whether it
allows several catalogues (`supports_multiple_catalogs()`) and what it forgets
when a catalogue is deleted (`on_catalog_deleted()`). The Moodle
connector, in `provider/moodle/`, is a complete example;
[`provider/README.md`](provider/README.md) explains how to install another one.

For the duration filter, `get_available_filters()` gives how many contents of
the search last each number of seconds (0 for those without a duration),
whatever the duration chosen, or `null` if the connector cannot filter by
duration; Tresipunt Market draws the same bars for every connector. `search()`
keeps the contents that `search_filter::matches_duration()` accepts.

| Web service | Use | Capability |
|---|---|---|
| `local_tresipuntmarket_content_search` | Search a catalogue with filters and pagination (AJAX) | `:view` |
| `local_tresipuntmarket_content_items` | Read the selected contents (AJAX) | `:view` |
| `local_tresipuntmarket_content_deploy` | Create one course (AJAX) | `:manage` and `moodle/course:create` |
| `local_tresipuntmarket_catalog_test_connection` | Test a catalogue, saved or from its form (AJAX) | `:managecatalogs` |
| `local_tresipuntmarket_origin_get_status`, `local_tresipuntmarket_origin_search_courses`, `local_tresipuntmarket_origin_get_courses` | Catalogue provider: status, search and courses by UUID, for the client sites (REST), filtered by what the client of the token sees. `get_status` adds, optional, `client` (state, expiry of the token and scope) and `identity` (name, description and colour) | `:consume` |
| `local_tresipuntmarket_origin_scope_courses` | Search the courses of the offer for *What it can see* (AJAX) | `:manageprovider` |
| `local_tresipuntmarket_origin_category_impact` | What changing the shared category would do to the offer and the clients (AJAX) | `:manageprovider` |

Events: `catalog_created`, `catalog_updated`, `catalog_deleted`,
`catalog_connection_tested`, `course_imported`, `import_failed` and
`errorlog_cleared`; for the catalogue provider, `site_prepared`,
`site_repaired`, `client_created`, `client_updated`, `client_scope_updated`,
`client_token_renewed`, `client_suspended`, `client_reactivated`,
`client_revoked`, `client_registration_regenerated`, `course_prepared`,
`course_offered` and `course_withdrawn`. None carries a token. All of them show
in the Audit.

PHPUnit tests are in `tests/` and `provider/moodle/tests/`. The CI runs
`moodle-plugin-ci` in GitHub Actions (`.github/workflows/ci.yml`) and Bitbucket
Pipelines (`bitbucket-pipelines.yml`).

```bash
# JavaScript, after changing anything under amd/src/ (run it from this folder)
npx grunt amd
```

Changes by version: [CHANGES.md](CHANGES.md).

## 📄 License

[GNU GPL v3 or later](https://www.gnu.org/copyleft/gpl.html) — 2025-2026 [Tresipunt](https://tresipunt.com) (contacte@tresipunt.com)

---

<p align="center">
  <a href="https://tresipunt.com"><img src="pix/tresipunt_logo.png" alt="Tresipunt" height="100"></a>
</p>
