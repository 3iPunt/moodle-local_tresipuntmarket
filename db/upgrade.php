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
 * Upgrade steps for local_tresipuntmarket.
 *
 * @package     local_tresipuntmarket
 * @copyright   2025 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Execute the plugin upgrade steps from the given old version.
 *
 * @param int $oldversion Version we are upgrading from.
 * @return bool
 */
function xmldb_local_tresipuntmarket_upgrade(int $oldversion): bool {
    global $CFG, $DB;

    require_once($CFG->dirroot . '/local/tresipuntmarket/db/upgradelib.php');

    $dbman = $DB->get_manager();

    if ($oldversion < 2026073000) {
        // The local_tresipuntmarket_imports table was never used by the code:
        // drop it where it exists (it is no longer defined in install.xml).
        $table = new xmldb_table('local_tresipuntmarket_imports');
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }

        upgrade_plugin_savepoint(true, 2026073000, 'local', 'tresipuntmarket');
    }

    if ($oldversion < 2026112701) {
        // Catalogues: a connector is now configured per catalogue, not globally. The connectors move their
        // own settings to a first catalogue in their upgrade, which runs after this one (local subplugins are upgraded
        // after local plugins).
        $table = new xmldb_table('local_tresipuntmarket_catalog');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('provider', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('primarycolor', XMLDB_TYPE_CHAR, '7', null, null, null, null);
        $table->add_field('config', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('secrets', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('ltitypeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('scope', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'all');
        $table->add_field('enabled', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timelasttest', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lasttestok', XMLDB_TYPE_INTEGER, '1', null, null, null, null);
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);
        $table->add_index('provider', XMLDB_INDEX_NOTUNIQUE, ['provider']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_tresipuntmarket_cat_tenant');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('catalogid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('tenantid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('catalogid', XMLDB_KEY_FOREIGN, ['catalogid'], 'local_tresipuntmarket_catalog', ['id']);
        $table->add_index('catalogid-tenantid', XMLDB_INDEX_UNIQUE, ['catalogid', 'tenantid']);
        $table->add_index('tenantid', XMLDB_INDEX_NOTUNIQUE, ['tenantid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_tresipuntmarket_import');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('catalogid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('contentid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('catalogid', XMLDB_KEY_FOREIGN, ['catalogid'], 'local_tresipuntmarket_catalog', ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('cmid', XMLDB_KEY_FOREIGN, ['cmid'], 'course_modules', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('catalogid-contentid', XMLDB_INDEX_NOTUNIQUE, ['catalogid', 'contentid']);
        $table->add_index('timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_tresipuntmarket_errorlog');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('catalogid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('type', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('message', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('details', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('catalogid', XMLDB_KEY_FOREIGN, ['catalogid'], 'local_tresipuntmarket_catalog', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
        $table->add_index('type', XMLDB_INDEX_NOTUNIQUE, ['type']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Moodle Workplace: the tenant administrator role can now use the catalogues of its tenant.
        local_tresipuntmarket_add_tenant_admin_capabilities();

        upgrade_plugin_savepoint(true, 2026112701, 'local', 'tresipuntmarket');
    }

    if ($oldversion < 2026120101) {
        // The description is written in the editor, so it keeps its format; the plain text saved so far reads the
        // same as HTML. And the pages of a catalogue can leave its name out of their header.
        $table = new xmldb_table('local_tresipuntmarket_catalog');
        $fields = [
            new xmldb_field('descriptionformat', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1', 'description'),
            new xmldb_field('showname', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'primarycolor'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_plugin_savepoint(true, 2026120101, 'local', 'tresipuntmarket');
    }

    if ($oldversion < 2026120102) {
        // Each catalogue keeps its courses in cache as long as it says: an hour, as the fixed time so far.
        $table = new xmldb_table('local_tresipuntmarket_catalog');
        $field = new xmldb_field('cachettl', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '3600', 'config');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026120102, 'local', 'tresipuntmarket');
    }

    if ($oldversion < 2026120103) {
        // The last errors of a catalogue (Health, catalogue page) are read by catalogue and date.
        $table = new xmldb_table('local_tresipuntmarket_errorlog');
        $index = new xmldb_index('catalogid-timecreated', XMLDB_INDEX_NOTUNIQUE, ['catalogid', 'timecreated']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2026120103, 'local', 'tresipuntmarket');
    }

    if ($oldversion < 2026120200) {
        // How the courses of each catalogue open; the catalogues so far open them as their LTI tool says.
        $table = new xmldb_table('local_tresipuntmarket_catalog');
        $field = new xmldb_field('launchcontainer', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1', 'ltitypeid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026120200, 'local', 'tresipuntmarket');
    }

    if ($oldversion < 2026120201) {
        // 1.0.1 shipped 5 as the default passing grade, meant out of 10, but the deployed activity is graded out of
        // 100: a site that never changed it passed with 5 %. Only that default becomes 50; any other value was chosen
        // by the administrator and stays. It applies to the courses imported from now on.
        if ((string)get_config('local_tresipuntmarket', 'minimumpassinggrade') === '5') {
            set_config('minimumpassinggrade', '50', 'local_tresipuntmarket');
        }

        upgrade_plugin_savepoint(true, 2026120201, 'local', 'tresipuntmarket');
    }

    if ($oldversion < 2026120401) {
        // Catalogue provider: the client sites of this one and what each one sees. Nothing is created on the site (role,
        // settings, web services): "Prepare this site" does it when the administrator asks.
        $table = new xmldb_table('local_tresipuntmarket_client');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('url', XMLDB_TYPE_CHAR, '1333', null, null, null, null);
        $table->add_field('contact', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usercreated', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('tokenid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('tokenhint', XMLDB_TYPE_CHAR, '4', null, null, null, null);
        $table->add_field('expirymonths', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '12');
        $table->add_field('timeexpires', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('iprestriction', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('prevtokenid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('prevtokenuntil', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('ltiregistrationid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('status', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('scope', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'all');
        $table->add_field('timeexpirynotified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);
        $table->add_key('tokenid', XMLDB_KEY_FOREIGN, ['tokenid'], 'external_tokens', ['id']);
        $table->add_key('ltiregistrationid', XMLDB_KEY_FOREIGN, ['ltiregistrationid'], 'enrol_lti_app_registration', ['id']);
        $table->add_index('status', XMLDB_INDEX_NOTUNIQUE, ['status']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_tresipuntmarket_client_scope');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('clientid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('itemtype', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('itemid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('included', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('clientid', XMLDB_KEY_FOREIGN, ['clientid'], 'local_tresipuntmarket_client', ['id']);
        $table->add_index('clientid-itemtype-itemid', XMLDB_INDEX_UNIQUE, ['clientid', 'itemtype', 'itemid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026120401, 'local', 'tresipuntmarket');
    }

    return true;
}
