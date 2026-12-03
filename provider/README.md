# Connectors

This folder holds the connectors of Tresipunt Market: subplugins of type
`tresipuntmarket`, each one a source of content for the catalogue. Moodle
registers the subplugin type only if this folder exists, so it must stay in
place even when it holds no connector.

| Folder | Component | What it is |
|---|---|---|
| `moodle/` | `tresipuntmarket_moodle` | The Moodle connector, included with the plugin: other Moodle sites as content sources |
| `<name>/` | `tresipuntmarket_<name>` | Any other connector, installed separately |

## Installing another connector

1. Copy the connector into `provider/<name>/`, where `<name>` is the part of its
   component after `tresipuntmarket_` (`provider/example/` for
   `tresipuntmarket_example`).
2. Complete the installation from **Site administration › Notifications**.
3. Create a catalogue of it in the panel of Tresipunt Market
   (`/local/tresipuntmarket/panel/index.php?tab=catalogs`): its connection, its
   LTI tool and who can use it. A connector can have several catalogues, for
   example one per account.

## Writing a connector

A connector's main class, `\tresipuntmarket_<name>\<name>`, extends
`\local_tresipuntmarket\provider` (`classes/provider.php` of the plugin), which
documents what it has to implement. The Moodle connector in `moodle/` is a
complete example.
