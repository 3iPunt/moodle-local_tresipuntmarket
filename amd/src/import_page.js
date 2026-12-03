// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.

/**
 * Import page controller: where and how each selected course is created.
 *
 * Step 1 sets the category, type and format for every course. In step 2 each course starts as
 * "As in step 1" and can be changed; changing step 1 afterwards never overwrites those changes.
 *
 * @module     local_tresipuntmarket/import_page
 * @copyright  2025 3iPunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define([
    'jquery',
    'core/ajax',
    'core/templates',
    'core/str',
    'core/notification',
    'core/form-autocomplete',
    'local_tresipuntmarket/storage',
    'local_tresipuntmarket/disclosure',
], function($, Ajax, Templates, Str, Notification, Autocomplete, Storage, Disclosure) {
    'use strict';

    const SELECTORS = {
        LIST: '[data-region="local_tresipuntmarket_import_page_list"]',
        NOTICES: '[data-region="import-notices"]',
        EMPTY: '[data-region="import-empty"]',
        TOTAL: '[data-region="import-total"]',
        READY: '[data-region="import-ready"]',
        WHERE: '[data-region="import-where"]',
        LABEL: '[data-region="import-label"]',

        GLOBAL_CATEGORY: 'select[data-input="category"]',
        GLOBAL_TYPE: 'input[data-input="type"]',
        GLOBAL_FORMAT: '#tpm-import-format',
        TYPE_HELP_SINGLE: '[data-region="type-help-single"]',
        TYPE_HELP_MULTI: '[data-region="type-help-multi"]',

        ITEM: '.import-course-item',
        ITEM_TYPE: 'select[data-input="type"]',
        ITEM_FORMAT: 'select[data-input="format"]',
        ITEM_BADGE: '[data-region="custom-badge"]',
        ITEM_ERROR: '[data-region="format-error"]',

        IMPORT_BUTTON: '[data-action="import"]',
    };

    const TEMPLATES = {
        IMPORT_ITEM: 'local_tresipuntmarket/import_item',
    };

    /** Value of the step 2 selects that follows step 1. */
    const GLOBAL = 'global';

    /**
     * ImportPage constructor.
     *
     * @param {string} region Root DOM selector
     * @param {Array<Object>} availableFormats Course formats the deploy accepts [{value,label},...]
     * @constructor
     */
    function ImportPage(region, availableFormats) {
        this.node = $(region);
        this.catalogid = String(this.node.data('catalogid'));
        this.deployUrl = String(this.node.data('deployurl') || '');
        this.listNode = this.node.find(SELECTORS.LIST);

        this.availableFormats = Array.isArray(availableFormats) ? availableFormats : [];

        this.itemsById = {};
        this.loading = true;

        this.strings = this.loadStrings();

        this.registerEvents();
        // A picture that does not load leaves its coloured box instead of the broken image icon.
        this.node.get(0).addEventListener('error', function(e) {
            if (e.target && e.target.tagName === 'IMG') {
                e.target.remove();
            }
        }, true);
        Disclosure.init(this.node);
        this.enhanceCategory();
        this.syncGlobalFormatState();

        this.renderFromStorage();
    }

    /**
     * Texts the JS builds itself, fetched once.
     *
     * @returns {Promise<Object>}
     */
    ImportPage.prototype.loadStrings = function() {
        const keys = ['import_ready_none', 'import_ready_note', 'import', 'select_category_search',
            'select_category_none', 'loading_courses'];
        return Str.get_strings(keys.map(function(key) {
            return {key: key, component: 'local_tresipuntmarket'};
        })).then(function(texts) {
            const out = {};
            keys.forEach(function(key, i) {
                out[key] = texts[i];
            });
            return out;
        }).catch(function() {
            return {};
        });
    };

    /**
     * Category with Moodle's searchable select: a site can have hundreds.
     *
     * @returns {void}
     */
    ImportPage.prototype.enhanceCategory = function() {
        const select = this.node.find(SELECTORS.GLOBAL_CATEGORY);
        if (!select.length) {
            return;
        }
        this.strings.then(function(strings) {
            return Autocomplete.enhance(
                '#' + select.attr('id'),
                false,
                '',
                strings.select_category_search || '',
                false,
                true,
                strings.select_category_none || ''
            );
        }).catch(Notification.exception);
    };

    /**
     * Register all DOM events.
     *
     * @returns {void}
     */
    ImportPage.prototype.registerEvents = function() {
        const root = this.node;

        root.on('change', SELECTORS.GLOBAL_TYPE, this.onGlobalChange.bind(this));
        root.on('change', SELECTORS.GLOBAL_FORMAT, this.onGlobalChange.bind(this));
        root.on('change', SELECTORS.GLOBAL_CATEGORY, this.checkImportAvailability.bind(this));

        root.on('change', SELECTORS.ITEM_TYPE, this.onItemChange.bind(this));
        root.on('change', SELECTORS.ITEM_FORMAT, this.onItemChange.bind(this));

        root.on('click', SELECTORS.IMPORT_BUTTON, this.onImportClick.bind(this));
    };

    /**
     * Get the ids kept in the selection of this catalogue.
     *
     * @returns {Array<string>}
     */
    ImportPage.prototype.getStoredItemIds = function() {
        return Storage.getCart(this.catalogid).map(function(item) {
            return item.id;
        });
    };

    /**
     * Load items data from backend.
     *
     * @param {Array<string>} ids
     * @returns {Promise<Array<Object>>}
     */
    ImportPage.prototype.loadItemsFromBackend = function(ids) {
        if (!ids.length) {
            return Promise.resolve([]);
        }

        return Ajax.call([{
            methodname: 'local_tresipuntmarket_content_items',
            args: {
                catalogid: parseInt(this.catalogid, 10),
                ids: ids,
            },
        }])[0].then(function(response) {
            // Conditions outside the throw: promise/always-return loses track of a branch inside its argument.
            if (!response || !response.success) {
                const message = response && response.error ? response.error : '';
                throw new Error(message);
            }

            const items = response.data && Array.isArray(response.data.items) ? response.data.items : [];
            return items;
        });
    };

    /**
     * Render items list.
     *
     * @param {Array<Object>} items
     * @returns {Promise<void>}
     */
    ImportPage.prototype.renderItems = function(items) {
        const formats = this.availableFormats;

        return Promise.all(
            items.map(function(item, index) {
                // The index names the fields of the course: content ids can hold any character.
                return Templates.render(TEMPLATES.IMPORT_ITEM, Object.assign({}, item, {formats: formats, index: index}));
            })
        ).then(function(htmls) {
            this.listNode.html(htmls.join(''));
            return null;
        }.bind(this));
    };

    /**
     * Render the courses of the selection.
     *
     * @returns {void}
     */
    ImportPage.prototype.renderFromStorage = function() {
        const ids = this.getStoredItemIds();

        this.listNode.empty();

        if (!ids.length) {
            this.loading = false;
            this.renderEmpty();
            return;
        }

        this.renderLoading();

        this.loadItemsFromBackend(ids)
            .then(function(items) {
                this.loading = false;
                this.listNode.empty();

                this.itemsById = {};
                items.forEach(function(item) {
                    if (item && item.id) {
                        this.itemsById[String(item.id)] = item;
                    }
                }.bind(this));

                // The selection may hold contents the catalogue no longer has: say so and forget them.
                const missing = ids.filter(function(id) {
                    return !this.itemsById[String(id)];
                }.bind(this));
                if (missing.length) {
                    Storage.setCart(this.catalogid, Storage.getCart(this.catalogid).filter(function(item) {
                        return missing.indexOf(item.id) === -1;
                    }));
                    const key = missing.length === 1 ? 'import_missing_one' : 'import_missing_items';
                    this.renderNotice(key, missing.length, 'warning');
                }

                if (!items.length) {
                    this.renderEmpty();
                    return null;
                }

                return this.renderItems(items);
            }.bind(this))
            .then(function() {
                this.refreshItems();
                return null;
            }.bind(this))
            .catch(function(e) {
                this.loading = false;
                this.listNode.empty();
                this.renderNotice('import_load_error', null, 'danger', e && e.message ? e.message : '');
                this.refreshItems();
            }.bind(this));
    };

    /**
     * Shows that the list is loading: it takes a few seconds with remote catalogues.
     *
     * @returns {void}
     */
    ImportPage.prototype.renderLoading = function() {
        this.checkImportAvailability();
        const status = $('<span class="sr-only visually-hidden" role="status"></span>');
        this.listNode.empty().append(
            $('<li class="tpm-items__loading" aria-busy="true"></li>')
                .append('<span class="spinner-border" aria-hidden="true"></span>')
                .append(status)
        );
        // The spinner says nothing to a screen reader: the status text does.
        this.strings.then(function(strings) {
            status.text(strings.loading_courses || '');
            return null;
        }).catch(Notification.exception);
    };

    /**
     * Nothing selected: what to do instead of an empty list.
     *
     * @returns {void}
     */
    ImportPage.prototype.renderEmpty = function() {
        this.node.find(SELECTORS.EMPTY).removeClass('d-none');
        this.refreshItems();
    };

    /**
     * A notice above the list.
     *
     * @param {String} key String of the plugin.
     * @param {*} param Its parameter.
     * @param {String} type warning or danger.
     * @param {String} [detail] Message of the catalogue, under the notice.
     * @returns {void}
     */
    ImportPage.prototype.renderNotice = function(key, param, type, detail) {
        Str.get_string(key, 'local_tresipuntmarket', param).then(function(text) {
            const notice = $('<div class="tpm-alert" role="status"></div>').addClass('tpm-alert--' + type)
                .append($('<p class="tpm-alert__text"></p>').text(text));
            if (detail) {
                notice.append($('<p class="tpm-alert__detail"></p>').text(detail));
            }
            this.node.find(SELECTORS.NOTICES).append(notice);
            return null;
        }.bind(this)).catch(Notification.exception);
    };

    /**
     * Global step 1 values.
     *
     * @returns {{category: string, categoryname: string, type: string, format: string}}
     */
    ImportPage.prototype.getGlobalConfig = function() {
        const category = this.node.find(SELECTORS.GLOBAL_CATEGORY);
        const type = this.node.find(SELECTORS.GLOBAL_TYPE + ':checked').val() || 'single';
        const format = this.node.find(SELECTORS.GLOBAL_FORMAT).val() || '';

        return {
            category: String(category.val() || ''),
            categoryname: (category.find('option:selected').text() || '').trim(),
            type: type,
            format: type === 'multi' ? format : '',
        };
    };

    /**
     * The format of step 1 only applies to several activities: disabled and empty otherwise.
     *
     * @returns {void}
     */
    ImportPage.prototype.syncGlobalFormatState = function() {
        const multi = this.getGlobalConfig().type === 'multi';
        const format = this.node.find(SELECTORS.GLOBAL_FORMAT);

        if (!multi) {
            format.val('');
        } else if (!format.val()) {
            format.val(this.defaultFormat());
        }
        format.prop('disabled', !multi);
        this.node.find(SELECTORS.TYPE_HELP_SINGLE).toggleClass('d-none', multi);
        this.node.find(SELECTORS.TYPE_HELP_MULTI).toggleClass('d-none', !multi);
    };

    ImportPage.prototype.onGlobalChange = function() {
        this.syncGlobalFormatState();
        this.refreshItems();
    };

    /**
     * A course changed to several activities gets the usual format, unless step 1 already gives one.
     *
     * @param {Event} e
     * @returns {void}
     */
    ImportPage.prototype.onItemChange = function(e) {
        const select = $(e.currentTarget);
        if (select.is(SELECTORS.ITEM_TYPE) && select.val() === 'multi') {
            const format = select.closest(SELECTORS.ITEM).find(SELECTORS.ITEM_FORMAT);
            if (format.val() === GLOBAL && !this.getGlobalConfig().format) {
                format.val(this.defaultFormat());
            }
        }
        this.refreshItems();
    };

    /**
     * Format proposed for several activities: custom sections (topics) when the site offers it.
     *
     * @returns {String}
     */
    ImportPage.prototype.defaultFormat = function() {
        const values = this.availableFormats.map(function(format) {
            return String(format.value);
        });
        return values.indexOf('topics') !== -1 ? 'topics' : (values[0] || '');
    };

    /**
     * Type and format a course will be created with.
     *
     * @param {jQuery} item Course of step 2.
     * @param {Object} global Values of step 1.
     * @returns {{type: string, format: string}}
     */
    ImportPage.prototype.effectiveConfig = function(item, global) {
        const ownType = item.find(SELECTORS.ITEM_TYPE).val() || GLOBAL;
        const ownFormat = item.find(SELECTORS.ITEM_FORMAT).val() || GLOBAL;
        const type = ownType === GLOBAL ? global.type : ownType;
        let format = '';
        if (type === 'multi') {
            format = ownFormat === GLOBAL ? global.format : ownFormat;
        }

        return {type: type, format: format};
    };

    /**
     * Brings every course of step 2 up to date: its format field, its "changed" badge and its
     * error, then the counters and the import button.
     *
     * @returns {void}
     */
    ImportPage.prototype.refreshItems = function() {
        const global = this.getGlobalConfig();
        const self = this;

        this.node.find(SELECTORS.ITEM).each(function() {
            const item = $(this);
            const typeSelect = item.find(SELECTORS.ITEM_TYPE);
            const formatSelect = item.find(SELECTORS.ITEM_FORMAT);
            const config = self.effectiveConfig(item, global);
            const multi = config.type === 'multi';

            // A course of one activity has no format to choose.
            if (!multi) {
                formatSelect.val(GLOBAL);
            }
            formatSelect.prop('disabled', !multi);

            const custom = typeSelect.val() !== GLOBAL || formatSelect.val() !== GLOBAL;
            item.attr('data-custom', custom ? '1' : '0');
            item.find(SELECTORS.ITEM_BADGE).toggleClass('d-none', !custom);

            const invalid = multi && !config.format;
            const error = item.find(SELECTORS.ITEM_ERROR);
            error.toggleClass('d-none', !invalid);
            formatSelect.toggleClass('is-invalid', invalid).attr('aria-invalid', invalid ? 'true' : 'false');
            if (invalid) {
                formatSelect.attr('aria-describedby', error.attr('id'));
            } else {
                formatSelect.removeAttr('aria-describedby');
            }
        });

        this.updateSummary(global);
        this.checkImportAvailability();
    };

    /**
     * Number of courses in the step 2 title and in the bar at the bottom.
     *
     * @param {Object} global Values of step 1.
     * @returns {void}
     */
    ImportPage.prototype.updateSummary = function(global) {
        const count = this.node.find(SELECTORS.ITEM).length;
        const node = this.node;

        node.find(SELECTORS.TOTAL).text(count ? '(' + count + ')' : '');

        const requests = [
            {key: count === 1 ? 'import_ready_one' : 'import_ready', component: 'local_tresipuntmarket', param: count},
            {key: count === 1 ? 'import_one' : 'import_n', component: 'local_tresipuntmarket', param: count},
        ];
        if (global.categoryname) {
            requests.push({key: 'import_ready_in', component: 'local_tresipuntmarket', param: global.categoryname});
        }

        Promise.all([Str.get_strings(requests), this.strings]).then(function(results) {
            const texts = results[0];
            const strings = results[1];
            node.find(SELECTORS.READY).text(count ? texts[0] : (strings.import_ready_none || ''));
            node.find(SELECTORS.LABEL).text(count ? texts[1] : (strings.import || ''));
            const where = global.categoryname ? texts[2] + ' · ' : '';
            node.find(SELECTORS.WHERE).text(count ? where + (strings.import_ready_note || '') : '');
            return null;
        }).catch(Notification.exception);
    };

    /**
     * Validate step 1.
     *
     * @returns {boolean}
     */
    ImportPage.prototype.isGlobalConfigValid = function() {
        const global = this.getGlobalConfig();

        if (!global.category || global.category === '0') {
            return false;
        }

        return global.type !== 'multi' || !!global.format;
    };

    /**
     * Validate the courses of step 2.
     *
     * @returns {boolean}
     */
    ImportPage.prototype.areItemsConfigValid = function() {
        const global = this.getGlobalConfig();
        const self = this;
        let valid = true;

        this.node.find(SELECTORS.ITEM).each(function() {
            const config = self.effectiveConfig($(this), global);
            if (config.type === 'multi' && !config.format) {
                valid = false;
                return false;
            }
            return true;
        });

        return valid;
    };

    /**
     * Enable or disable the import button based on validation.
     *
     * @returns {void}
     */
    ImportPage.prototype.checkImportAvailability = function() {
        const hasItems = this.node.find(SELECTORS.ITEM).length > 0;
        const enabled = !this.loading && hasItems && this.isGlobalConfigValid() && this.areItemsConfigValid();
        this.node.find(SELECTORS.IMPORT_BUTTON).prop('disabled', !enabled);
    };

    ImportPage.prototype.onImportClick = function(e) {
        e.preventDefault();

        if (!this.isGlobalConfigValid() || !this.areItemsConfigValid()) {
            return;
        }

        const self = this;
        const global = this.getGlobalConfig();
        const items = [];

        this.node.find(SELECTORS.ITEM).each(function() {
            const item = $(this);
            const id = String(item.attr('data-content-id') || '');
            if (!id) {
                return;
            }

            const config = self.effectiveConfig(item, global);
            const full = self.itemsById[id] || {};

            items.push({
                id: id,
                categoryid: global.category,
                categoryname: global.categoryname,
                type: config.type,
                format: config.type === 'multi' ? config.format : '0',
                name: String(full.name || ''),
                image: String(full.image || ''),
                language: String(full.language || ''),
                categorylabel: String(full.category || ''),
            });
        });

        if (!items.length) {
            return;
        }

        Storage.setDeploy(this.catalogid, {
            catalogid: this.catalogid,
            global: {
                categoryid: global.category,
                categoryname: global.categoryname,
                type: global.type,
                format: global.format,
            },
            items: items
        });

        window.location.assign(this.deployUrl);
    };

    return {
        /**
         * Initialise module.
         *
         * @param {string} region Root selector
         * @param {Array<Object>} availableFormats Available formats [{value,label},...]
         * @returns {ImportPage}
         */
        init: function(region, availableFormats) {
            return new ImportPage(region, availableFormats);
        },
    };
});
