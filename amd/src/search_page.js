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
 * Search page of a catalogue: search, filters, pagination, uses and the selection of courses.
 *
 * @module     local_tresipuntmarket/search_page
 * @author     2025 3iPunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define([
    'jquery',
    'core/ajax',
    'core/templates',
    'core/str',
    'core/notification',
    'core/toast',
    'core/modal',
    'core/local/aria/focuslock',
    'local_tresipuntmarket/storage',
    'local_tresipuntmarket/disclosure',
    'local_tresipuntmarket/combobox',
    'local_tresipuntmarket/duration_filter'
], function($, Ajax, Templates, Str, Notification, Toast, Modal, FocusLock, Storage, Disclosure, Combobox, DurationFilter) {
    'use strict';

    const SERVICES = {
        CONTENT_SEARCH: 'local_tresipuntmarket_content_search'
    };

    const SELECTORS = {
        FILTERS_REGION: '[data-region="local_tresipuntmarket_filters"]',
        SEARCH_INNER: '[data-region="local_tresipuntmarket_search_inner"]',
        RESULTS: '[data-region="local_tresipuntmarket_results"]',
        SEARCH_INPUT: 'input[data-filter="q"]',
        FILTER_SELECT: 'select[data-filter]',
        CONTENT_ITEM: '[data-region="local_tresipuntmarket_content"]',
        ADD_ACTION: '[data-action="add"]',
        REMOVE_CARD: '[data-action="remove-card"]',
        USAGE: '[data-action="usage"]',
        RETRY: '[data-action="retry"]',
        PAGINATION_BUTTON: '[data-region="local_tresipuntmarket_pagination"] button[data-page]',
        FILTERS_OPEN: '[data-action="open-filters"]',
        FILTERS_CLOSE: '[data-action="close-filters"]',
        FILTERS_CLEAR: '[data-action="clear-filters"]',
        FILTER_CLEAR: '[data-action="clear-filter"]',
        FILTERS_PANEL: '[data-region="filters-panel"]',
        FILTERS_BACKDROP: '[data-region="filters-backdrop"]',
        FILTERS_COUNT: '[data-region="filters-count"]',
        FILTERS_APPLY: '[data-region="filters-apply"]',
        DURATION: '[data-region="duration"]',
        DURATION_MIN: 'input[data-filter="durationmin"]',
        DURATION_MAX: 'input[data-filter="durationmax"]',
        COMBO_INPUT: '.tpm-combo__input',
        CART: '[data-region="local_tresipuntmarket_cart"]',
        CART_DRAWER: '[data-region="cart-drawer"]',
        CART_DOCK: '[data-region="cart-dock"]',
        CART_BACKDROP: '[data-region="cart-backdrop"]',
        CART_EXPAND: '[data-action="expand"]',
        CART_COLLAPSE: '[data-action="collapse"]',
        CART_TOGGLE: '#tpm-cart-toggle',
        CART_ITEMS: '[data-region="local_tresipuntmarket_selected"]',
        CART_EMPTY: '[data-region="cart-empty"]',
        CART_FULL: '[data-region="cart-full"]',
        CART_METER: '[data-region="cart-meter"]',
        CART_METER_BAR: '[data-region="cart-meter-bar"]',
        CART_TOTAL: '[data-region="current-total"]',
        CART_REMOVE: '[data-action="remove"]',
        CART_REMOVE_ALL: '[data-action="remove-all"]',
        CART_IMPORT: '[data-action="import"]',
        CART_STATUS: '[data-region="cart-status"]',
        SELECTION_BAR: '[data-region="selection-bar"]',
    };

    const TEMPLATES = {
        SEARCH_INNER: 'local_tresipuntmarket/search_inner',
        RESULTS_LOADING: 'local_tresipuntmarket/results_loading',
        CART_ITEM: 'local_tresipuntmarket/cart_item',
        SEARCH_ERROR: 'local_tresipuntmarket/search_error',
        USAGE: 'local_tresipuntmarket/usage_modal'
    };

    /** Phone width: filters in a bottom sheet. */
    const PHONE = '(max-width: 575.98px)';

    /** Below a tablet the selection is a bar at the bottom and a full screen panel; above, a panel beside the results. */
    const NARROW = '(max-width: 767.98px)';

    /** Space between the selection block and the navbar above it and the edge of the page right of it. */
    const DOCK_GAP = 12;

    /** Space the results leave between their last column and the selection block. */
    const DOCK_SPACE = 24;

    /** Lowest height of the side panel, however little of it is in sight. */
    const CART_MIN_HEIGHT = 280;

    /** Space left under the side panel, as in styles.css. */
    const CART_BOTTOM_GAP = 16;

    /** How long the course just added stays highlighted in the panel. */
    const HIGHLIGHT_MS = 2500;

    /** Placeholder cards while a search runs: as many as the cards on screen, within these bounds. */
    const SKELETONS = {MIN: 3, MAX: 12};

    /**
     * @constructor
     * @param {String} region Root of the page.
     */
    function SearchPage(region) {
        this.node = $(region);
        this.catalogid = String(this.node.data('catalogid'));
        this.name = String(this.node.data('name') || '');
        this.importUrl = String(this.node.data('importurl') || '');
        this.indexUrl = String(this.node.data('indexurl') || '');
        this.reviewUrl = String(this.node.data('reviewurl') || '');
        this.showDetails = String(this.node.data('showdetails')) === '1';
        // Read as text: jQuery would turn some separators into other values.
        this.thousandsSep = this.node.attr('data-thousandssep') || '';
        this.phone = window.matchMedia ? window.matchMedia(PHONE) : {matches: false};
        this.narrow = window.matchMedia ? window.matchMedia(NARROW) : {matches: false};

        this.currentPage = 1;
        this.loading = false;
        this.pendingSearch = false;
        this.rendered = false;
        this.scrollOnRender = false;
        this.lastTotal = null;
        this.skeletonHtml = '';
        this.itemsById = new Map();
        // Duration filter, once the filters of the first search are painted, and the bars of the last search.
        this.duration = null;
        this.lastDuration = null;

        this._cartLayoutFrame = null;
        this._highlightTimer = null;
        this._cartTrigger = null;
        this._filtersTrigger = null;
        this._searchTimer = null;
        // Focus locks are a stack shared with Moodle dialogs: only what was locked here is released.
        this._cartLocked = false;
        this._filtersLocked = false;

        this.cart = {
            items: new Map(),
            limit: parseInt(this.node.data('limit'), 10) || 0
        };

        this.strings = this.loadStrings();

        this.refreshNodes();
        this.registerEvents();
        // A picture that does not load leaves its coloured box instead of the broken image icon.
        this.node.get(0).addEventListener('error', function(e) {
            if (e.target && e.target.tagName === 'IMG') {
                e.target.remove();
            }
        }, true);
        Disclosure.init(this.node);
        Combobox.init(this.node);
        // The cart lives outside the results, so it is there from the first paint.
        this.restoreCart();
        this.prepareSkeletons();
        this.executeSearch();
    }

    /**
     * Texts the JS builds itself, fetched once.
     *
     * @returns {Promise<Object>}
     */
    SearchPage.prototype.loadStrings = function() {
        const keys = ['cart_open_aria', 'cart_open_aria_nolimit', 'cart_close'];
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

    SearchPage.prototype.refreshNodes = function() {
        this.filtersNode = this.node.find(SELECTORS.FILTERS_REGION);
        this.innerNode = this.node.find(SELECTORS.SEARCH_INNER);
    };

    /**
     * Searches after a pause in the typing.
     */
    SearchPage.prototype.scheduleSearch = function() {
        this.cancelScheduledSearch();
        this._searchTimer = setTimeout(function() {
            this._searchTimer = null;
            this.executeSearch();
        }.bind(this), 400);
    };

    SearchPage.prototype.cancelScheduledSearch = function() {
        if (this._searchTimer) {
            clearTimeout(this._searchTimer);
            this._searchTimer = null;
        }
    };

    /**
     * Registers the delegated events once: the nodes they target are re-rendered.
     */
    SearchPage.prototype.registerEvents = function() {
        this.node.on('input.tpm', SELECTORS.SEARCH_INPUT, function(e) {
            const value = (e.target.value || '').trim();

            // Short words match too much: search from three characters, or when the field is cleared.
            if (value.length >= 3 || value.length === 0) {
                this.setPage(1);
                this.scheduleSearch();
            }
        }.bind(this));

        // Enter in the search box searches now instead of waiting for the pause.
        this.node.on('keydown.tpm', SELECTORS.SEARCH_INPUT, function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                this.cancelScheduledSearch();
                this.setPage(1);
                this.executeSearch();
            }
        }.bind(this));

        this.node.on('change.tpm', SELECTORS.FILTER_SELECT, function() {
            this.markActiveFilters();
            this.setPage(1);
            this.executeSearch();
        }.bind(this));

        this.node.on('click.tpm', SELECTORS.PAGINATION_BUTTON, function(e) {
            e.preventDefault();

            const page = parseInt($(e.currentTarget).data('page'), 10);
            if (!page || page < 1) {
                return;
            }

            this.setPage(page);
            this.scrollOnRender = true;
            this.executeSearch();
        }.bind(this));

        this.node.on('click.tpm', SELECTORS.RETRY, function(e) {
            e.preventDefault();
            this.executeSearch();
        }.bind(this));

        // The card button toggles: a second click takes the content out of the selection.
        this.node.on('click.tpm', SELECTORS.ADD_ACTION, function(e) {
            e.preventDefault();

            const card = $(e.currentTarget).closest(SELECTORS.CONTENT_ITEM);
            const id = String(card.data('id'));

            if (this.cart.items.has(id)) {
                this.removeFromCart(id);
                return;
            }
            this.addToCart(this.cartEntry(id, card), $(e.currentTarget));
        }.bind(this));

        this.node.on('click.tpm', SELECTORS.REMOVE_CARD, function(e) {
            e.preventDefault();
            const id = String($(e.currentTarget).data('content-id'));
            this.removeFromCart(id);
            // The remove button hides itself: the focus stays on the card, on its add button.
            $(e.currentTarget).closest(SELECTORS.CONTENT_ITEM).find(SELECTORS.ADD_ACTION).trigger('focus');
        }.bind(this));

        this.node.on('click.tpm', SELECTORS.USAGE, function(e) {
            e.preventDefault();
            this.openUsage(String($(e.currentTarget).data('content-id')), $(e.currentTarget));
        }.bind(this));

        this.registerFilterSheetEvents();
        this.registerCartEvents();
    };

    /**
     * Filters on a phone: a bottom sheet with the selects, and the chips of the empty results.
     */
    SearchPage.prototype.registerFilterSheetEvents = function() {
        this.node.on('click.tpm', SELECTORS.FILTERS_OPEN, function(e) {
            e.preventDefault();
            this.openFilters($(e.currentTarget));
        }.bind(this));

        this.node.on('click.tpm', SELECTORS.FILTERS_CLOSE, function(e) {
            e.preventDefault();
            this.closeFilters(true);
        }.bind(this));

        this.node.on('keydown.tpm', SELECTORS.FILTERS_PANEL, function(e) {
            if (e.key === 'Escape' && this.filtersNode.find(SELECTORS.FILTERS_PANEL).hasClass('is-open')) {
                e.stopPropagation();
                this.closeFilters(true);
            }
        }.bind(this));

        // In the sheet, "Clear" empties the selects; in the empty results it removes the search too.
        this.node.on('click.tpm', SELECTORS.FILTERS_CLEAR, function(e) {
            e.preventDefault();
            const inSheet = $(e.currentTarget).closest(SELECTORS.FILTERS_PANEL).length > 0;
            this.clearFilters(inSheet ? ['language', 'category', 'duration'] : null);
        }.bind(this));

        // The × of the duration: the button stays, without a duration, and keeps the keyboard.
        this.node.on('click.tpm', SELECTORS.FILTER_CLEAR, function(e) {
            e.preventDefault();
            const key = String($(e.currentTarget).data('filter'));
            this.clearFilters([key]);
            if (key === 'duration' && this.duration) {
                this.duration.focusTrigger();
            }
        }.bind(this));
    };

    /**
     * Selection: drawer, bar on a phone, removal, clearing and the way to the import page.
     */
    SearchPage.prototype.registerCartEvents = function() {
        // The selection button (and the bar on a phone) is a switch: it opens and closes from the same spot.
        this.node.on('click.tpm', SELECTORS.CART_EXPAND, function(e) {
            e.preventDefault();
            if (this.isCartOpen()) {
                this.closeCart(true);
                return;
            }
            this.openCart(true, $(e.currentTarget));
        }.bind(this));

        this.node.on('click.tpm', SELECTORS.CART_COLLAPSE, function(e) {
            e.preventDefault();
            this.closeCart(true);
        }.bind(this));

        this.node.on('keydown.tpm', SELECTORS.CART + ', ' + SELECTORS.CART_TOGGLE, function(e) {
            if (e.key === 'Escape' && this.isCartOpen()) {
                e.stopPropagation();
                this.closeCart(true);
            }
        }.bind(this));

        this.node.on('click.tpm', SELECTORS.CART_REMOVE, function(e) {
            e.preventDefault();
            const item = $(e.currentTarget).closest('li');
            const next = item.next().length ? item.next() : item.prev();
            this.removeFromCart(String($(e.currentTarget).data('content-id')));
            // Keep the keyboard in the list: on the next course, or on the drawer when it empties.
            if (next.length) {
                next.find(SELECTORS.CART_REMOVE).trigger('focus');
            } else {
                this.node.find(SELECTORS.CART_DRAWER).trigger('focus');
            }
        }.bind(this));

        this.node.on('click.tpm', SELECTORS.CART_REMOVE_ALL, function(e) {
            e.preventDefault();
            this.clearCart();
        }.bind(this));

        this.node.on('click.tpm', SELECTORS.CART_IMPORT, function(e) {
            e.preventDefault();
            this.goToImport();
        }.bind(this));

        // Rotating or resizing across 768px changes the selection from the fixed block to the bar and full screen.
        if (this.narrow.addEventListener) {
            this.narrow.addEventListener('change', function() {
                if (this.isCartOpen()) {
                    this.closeCart(false);
                }
                this.updateCartCounters();
                this.layoutCart();
            }.bind(this));
        }
        if (this.phone.addEventListener) {
            this.phone.addEventListener('change', function() {
                this.closeFilters(false);
                if (this.duration) {
                    this.duration.close(false);
                }
            }.bind(this));
        }

        // The selection block is fixed, so scrolling does not move it: only the window, Moodle's drawers (which
        // narrow the page without resizing the window) and the width of the block itself do.
        const relayout = this.scheduleCartLayout.bind(this);
        window.addEventListener('resize', relayout);
        const parent = this.node.parent().get(0);
        const dock = this.node.find(SELECTORS.CART_DOCK).get(0);
        if (window.ResizeObserver) {
            const observer = new window.ResizeObserver(relayout);
            [parent, dock].forEach(function(element) {
                if (element) {
                    observer.observe(element);
                }
            });
        }
        this.layoutCart();
    };

    SearchPage.prototype.getFilters = function() {
        const params = {};

        this.filtersNode.find('[data-filter]').each(function() {
            const $el = $(this);
            const key = $el.data('filter');
            let value = $el.val();

            if (typeof value === 'string') {
                value = value.trim();
            }

            if (value !== '' && value !== null && value !== '0') {
                params[key] = value;
            }
        });

        params.page = this.currentPage || 1;

        return params;
    };

    /**
     * Runs a search with the current filters.
     *
     * A search asked for while another one runs is queued, not dropped: only the latest one runs
     * afterwards, with whatever the filters hold then.
     */
    SearchPage.prototype.executeSearch = function() {
        if (this.loading) {
            this.pendingSearch = true;
            return;
        }

        this.loading = true;
        this.pendingSearch = false;
        this.showLoading();

        const params = this.getFilters();

        Ajax.call([{
            methodname: SERVICES.CONTENT_SEARCH,
            args: Object.assign({catalogid: parseInt(this.catalogid, 10)}, params)
        }])[0]
            .then(function(response) {
                if (!response || !response.success) {
                    throw new Error((response && response.error) ? response.error : '');
                }
                return this.prepareContext(response.data);
            }.bind(this))
            .then(function(context) {
                return Templates.render(TEMPLATES.SEARCH_INNER, context);
            })
            .then(function(html) {
                this.applyResults(html);
                return null;
            }.bind(this))
            .catch(function(problem) {
                return this.renderSearchError(problem);
            }.bind(this))
            .then(function() {
                this.hideLoading();
                this.loading = false;

                if (this.pendingSearch) {
                    this.executeSearch();
                }
                return null;
            }.bind(this))
            .catch(Notification.exception);
    };

    /**
     * Adds to the search data what the templates need and the service does not know.
     *
     * @param {Object} data Data of the search service.
     * @returns {Object}
     */
    SearchPage.prototype.prepareContext = function(data) {
        // The service is the source of truth for the page it returned.
        if (data.pagination && data.pagination.page) {
            this.currentPage = parseInt(data.pagination.page, 10) || (this.currentPage || 1);
        }
        if (data.cart && data.cart.limit !== undefined) {
            this.cart.limit = parseInt(data.cart.limit, 10) || 0;
        }

        this.itemsById.clear();
        (data.items || []).forEach(function(item) {
            this.itemsById.set(String(item.id), item);
        }.bind(this));

        const pagination = data.pagination || {};
        // As the language of the user writes it ("3.147", "3,147"), from the server.
        this.lastTotal = pagination.has_total ? (pagination.totaltext || String(pagination.total)) : null;
        data.showpager = !!(pagination.prev || pagination.next);

        const filters = data.filters || {};
        this.lastDuration = (filters.available || {}).duration || null;
        data.hasactivefilters = this.hasActiveFilters(filters.state || {});

        return data;
    };

    /**
     * Whether a search has any filter, the words included: then the empty results offer to remove them all.
     *
     * @param {Object} state Filter state of the search service.
     * @returns {Boolean}
     */
    SearchPage.prototype.hasActiveFilters = function(state) {
        return ['q', 'language', 'category', 'durationmin', 'durationmax'].some(function(key) {
            const value = state[key];
            return value !== undefined && value !== null && value !== '' && String(value) !== '0';
        });
    };

    /**
     * Puts a rendered search in the page.
     *
     * The first time the whole block goes in. After that only the results change: the search field
     * and the filters keep the focus and what is being typed.
     *
     * @param {String} html Rendered search_inner.
     */
    SearchPage.prototype.applyResults = function(html) {
        if (!this.rendered) {
            this.node.find(SELECTORS.SEARCH_INNER).replaceWith(html);
            this.refreshNodes();
            this.rendered = true;
            this.markCartButtons();
            this.refreshDuration();
            this.updateFilterSummary();
            return;
        }

        const fresh = $('<div>').html(html);

        this.node.find(SELECTORS.RESULTS).replaceWith(fresh.find(SELECTORS.RESULTS));

        fresh.find(SELECTORS.FILTER_SELECT).each(function(index, element) {
            const key = $(element).data('filter');
            this.updateSelectOptions(this.filtersNode.find('select[data-filter="' + key + '"]'), $(element));
        }.bind(this));

        this.markCartButtons();
        this.refreshDuration();
        this.updateFilterSummary();

        if (this.scrollOnRender) {
            this.scrollOnRender = false;
            const results = this.node.find(SELECTORS.RESULTS);
            if (results.length && results.get(0).scrollIntoView) {
                results.get(0).scrollIntoView({block: 'start'});
            }
            // The page button that had the focus is gone: the keyboard continues from the results.
            results.attr('tabindex', '-1').trigger('focus');
        }
    };

    /**
     * Replaces the options of a filter without replacing the select.
     *
     * The options are recalculated for the current results, so the chosen one may not come back.
     * It is kept anyway: otherwise the select would show "all" while the filter still applies.
     *
     * @param {jQuery} current Select in the page.
     * @param {jQuery} fresh Select just rendered.
     */
    SearchPage.prototype.updateSelectOptions = function(current, fresh) {
        if (!current.length) {
            return;
        }

        const value = current.val();
        const chosen = current.find('option:selected').clone();

        current.empty().append(fresh.children('option').clone());

        if (value) {
            const present = current.find('option').filter(function() {
                return this.value === value;
            }).length > 0;

            if (!present) {
                current.append(chosen);
            }
            current.val(value);
        }
    };

    /**
     * The filter of the first search: the duration control, and the bars of each search with the duration applied.
     */
    SearchPage.prototype.refreshDuration = function() {
        if (!this.duration) {
            const node = this.filtersNode.find(SELECTORS.DURATION);
            if (!node.length) {
                return;
            }
            this.duration = DurationFilter.init(node, {
                thousandsSep: this.thousandsSep,
                isInline: function() {
                    return this.phone.matches;
                }.bind(this),
                onApply: function(min, max) {
                    this.setDurationInputs(min, max);
                    this.duration.setApplied(min, max);
                    this.markActiveFilters();
                    this.setPage(1);
                    this.executeSearch();
                }.bind(this),
                // In the bottom sheet each change of a thumb searches, after a pause as when typing.
                onChange: function(min, max) {
                    this.setDurationInputs(min, max);
                    this.markActiveFilters();
                    this.setPage(1);
                    this.scheduleSearch();
                }.bind(this)
            });
        }
        if (!this.lastDuration) {
            return;
        }
        // The service drops a duration the connector of the catalogue cannot filter by: the page does too.
        if (!this.lastDuration.supported) {
            this.setDurationInputs(null, null);
        }
        this.duration.update(this.lastDuration, this.getDurationInputs());
    };

    /**
     * Duration of the next search, in seconds.
     *
     * @returns {Object} min and max, null on a side without a bound
     */
    SearchPage.prototype.getDurationInputs = function() {
        const read = function(input) {
            const value = parseInt(input.val(), 10);
            return value > 0 ? value : null;
        };
        return {
            min: read(this.filtersNode.find(SELECTORS.DURATION_MIN)),
            max: read(this.filtersNode.find(SELECTORS.DURATION_MAX))
        };
    };

    /**
     * @param {Number|null} min Seconds a course must exceed.
     * @param {Number|null} max Seconds a course may last at most.
     */
    SearchPage.prototype.setDurationInputs = function(min, max) {
        this.filtersNode.find(SELECTORS.DURATION_MIN).val(min === null ? '' : String(min));
        this.filtersNode.find(SELECTORS.DURATION_MAX).val(max === null ? '' : String(max));
    };

    /**
     * A filter in use takes the colour of the catalogue (the category in its box), and the phone button counts them.
     */
    SearchPage.prototype.markActiveFilters = function() {
        let active = 0;
        this.filtersNode.find(SELECTORS.FILTER_SELECT).each(function() {
            const on = !!$(this).val();
            $(this).toggleClass('is-active', on);
            if (on) {
                active++;
            }
        });
        const category = !!this.filtersNode.find('select[data-filter="category"]').val();
        this.filtersNode.find(SELECTORS.COMBO_INPUT).toggleClass('is-active', category);

        const duration = this.getDurationInputs();
        if (duration.min !== null || duration.max !== null) {
            active++;
        }

        this.filtersNode.find(SELECTORS.FILTERS_COUNT).text(active ? String(active) : '').toggleClass('d-none', !active);
    };

    /**
     * Filters in use and the total on the button of the sheet.
     */
    SearchPage.prototype.updateFilterSummary = function() {
        // The category box shows what its select holds now: options recalculated, a filter removed...
        Combobox.sync(this.filtersNode);
        this.markActiveFilters();

        const apply = this.filtersNode.find(SELECTORS.FILTERS_APPLY);
        if (this.lastTotal === null) {
            return;
        }
        Str.get_string('filters_show_results', 'local_tresipuntmarket', this.lastTotal).then(function(text) {
            apply.text(text);
            return null;
        }).catch(Notification.exception);
    };

    /**
     * Empties some filters (or all, search included) and searches again.
     *
     * @param {Array<String>|null} keys Filters to empty; null for all.
     */
    SearchPage.prototype.clearFilters = function(keys) {
        const all = keys === null;
        if (!all && keys.indexOf('duration') !== -1) {
            keys = keys.concat(['durationmin', 'durationmax']);
        }
        this.filtersNode.find('[data-filter]').each(function() {
            const $el = $(this);
            const key = String($el.data('filter'));
            if (key === 'page' || (!all && keys.indexOf(key) === -1)) {
                return;
            }
            $el.val('');
        });
        if (this.duration && (all || keys.indexOf('durationmin') !== -1)) {
            this.duration.setApplied(null, null);
        }
        Combobox.sync(this.filtersNode);
        this.markActiveFilters();

        this.setPage(1);
        this.executeSearch();

        // The button of the empty results that was pressed disappears with them: the keyboard goes to the search box.
        if (all && !this.filtersNode.find(SELECTORS.FILTERS_PANEL).hasClass('is-open')) {
            this.filtersNode.find(SELECTORS.SEARCH_INPUT).trigger('focus');
        }
    };

    /**
     * Opens the bottom sheet of filters (phone).
     *
     * @param {jQuery} trigger Button that opened it, to give it the focus back.
     */
    SearchPage.prototype.openFilters = function(trigger) {
        const panel = this.filtersNode.find(SELECTORS.FILTERS_PANEL);
        this._filtersTrigger = trigger;

        panel.addClass('is-open').attr({role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'tpm-filters-title'});
        this.filtersNode.find(SELECTORS.FILTERS_BACKDROP).removeClass('d-none');
        this.filtersNode.find(SELECTORS.FILTERS_OPEN).attr('aria-expanded', 'true');

        if (this.phone.matches && !this._filtersLocked) {
            FocusLock.trapFocus(panel.get(0));
            this._filtersLocked = true;
        }
        panel.find('select').first().trigger('focus');
    };

    /**
     * Closes the bottom sheet of filters.
     *
     * @param {Boolean} moveFocus Whether the focus goes back to the button that opened it.
     */
    SearchPage.prototype.closeFilters = function(moveFocus) {
        const panel = this.filtersNode.find(SELECTORS.FILTERS_PANEL);
        if (!panel.hasClass('is-open')) {
            return;
        }

        panel.removeClass('is-open').removeAttr('role aria-modal aria-labelledby');
        this.filtersNode.find(SELECTORS.FILTERS_BACKDROP).addClass('d-none');
        this.filtersNode.find(SELECTORS.FILTERS_OPEN).attr('aria-expanded', 'false');
        if (this._filtersLocked) {
            FocusLock.untrapFocus();
            this._filtersLocked = false;
        }

        if (moveFocus && this._filtersTrigger) {
            this._filtersTrigger.trigger('focus');
        }
    };

    /**
     * Shows why the search failed, with a retry button, instead of leaving old results or a blank page.
     *
     * @param {Object} problem Error of the service or of the request.
     * @returns {Promise}
     */
    SearchPage.prototype.renderSearchError = function(problem) {
        const detail = (problem && (problem.message || problem.error)) ? String(problem.message || problem.error) : '';

        return Templates.render(TEMPLATES.SEARCH_ERROR, {
            name: this.name,
            detail: detail,
            showdetails: this.showDetails,
            indexurl: this.indexUrl,
            reviewurl: this.reviewUrl
        }).then(function(html) {
            const results = this.node.find(SELECTORS.RESULTS);

            if (results.length && this.rendered) {
                results.html(html).attr('aria-busy', 'false');
            } else {
                // The first search failed: the error replaces the placeholders and the empty filters.
                this.node.find(SELECTORS.SEARCH_INNER).html(html);
            }
            return null;
        }.bind(this)).catch(function(renderError) {
            // Even the error box failed: show the original error the Moodle way.
            Notification.exception(problem && problem.message ? problem : renderError);
        });
    };

    SearchPage.prototype.setPage = function(page) {
        const p = parseInt(page, 10);

        this.currentPage = (!p || p < 1) ? 1 : p;

        const pageNode = this.node.find('[data-filter="page"]');
        if (pageNode.length) {
            pageNode.val(String(this.currentPage));
        }
    };

    /**
     * Renders the placeholder cards once, so later searches can show them at once.
     */
    SearchPage.prototype.prepareSkeletons = function() {
        const skeletons = [];
        for (let i = 0; i < SKELETONS.MAX; i++) {
            skeletons.push({n: i});
        }
        Templates.render(TEMPLATES.RESULTS_LOADING, {skeletons: skeletons}).then(function(html) {
            this.skeletonHtml = html;
            return null;
        }.bind(this)).catch(function() {
            // Without placeholders the results are only dimmed while loading.
        });
    };

    /**
     * Placeholder cards where the results are, as many as there were, while a search runs.
     */
    SearchPage.prototype.showLoading = function() {
        const results = this.node.find(SELECTORS.RESULTS);
        results.attr('aria-busy', 'true');

        if (!this.rendered || !this.skeletonHtml) {
            return;
        }

        const count = Math.min(SKELETONS.MAX, Math.max(SKELETONS.MIN, results.find(SELECTORS.CONTENT_ITEM).length));
        const loading = $('<div>').html(this.skeletonHtml);
        loading.find('.tpm-skeleton').slice(count).remove();
        results.empty().append(loading.contents());
    };

    SearchPage.prototype.hideLoading = function() {
        this.node.find(SELECTORS.RESULTS).attr('aria-busy', 'false');
    };

    /**
     * What the selection keeps of a card: enough to paint the drawer without asking the catalogue.
     *
     * @param {String} id
     * @param {jQuery} card
     * @returns {Object}
     */
    SearchPage.prototype.cartEntry = function(id, card) {
        const item = this.itemsById.get(id) || {};
        const meta = [item.category, item.duration].filter(function(part) {
            return !!part;
        }).join(' · ');

        return {
            id: id,
            name: item.name || card.find('.item-name').text().trim(),
            image: item.image || card.find('img').first().attr('src') || '',
            meta: meta
        };
    };

    /**
     * Opens the selection.
     *
     * @param {Boolean} moveFocus Whether the focus goes into it: only when the person opened it.
     * @param {jQuery} [trigger] Button that opened it, to give it the focus back.
     */
    SearchPage.prototype.openCart = function(moveFocus, trigger) {
        const drawer = this.node.find(SELECTORS.CART_DRAWER);
        if (!drawer.length) {
            return;
        }

        this._cartTrigger = trigger && trigger.length ? trigger : this.node.find(SELECTORS.CART_TOGGLE);
        drawer.removeClass('d-none');
        this.node.find(SELECTORS.CART_EXPAND).attr('aria-expanded', 'true');
        this.updateToggleLabel(this.cart.items.size);

        if (this.narrow.matches) {
            // Below a tablet the selection covers the page down to the bar, whose button closes it: the two are a
            // dialog together and keep the keyboard inside.
            const cart = this.node.find(SELECTORS.CART);
            const bar = this.node.find(SELECTORS.SELECTION_BAR).removeClass('d-none');
            drawer.css('bottom', bar.outerHeight() + 'px');
            cart.attr({role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'tpm-cart-title'});
            this.node.find(SELECTORS.CART_BACKDROP).removeClass('d-none');
            if (!this._cartLocked) {
                FocusLock.trapFocus(cart.get(0));
                this._cartLocked = true;
            }
        } else {
            // A panel under the button, fixed at the top right; the results make room for it, so it covers nothing
            // and does not trap the keyboard.
            this.node.addClass('is-cart-open');
            this.layoutCart();
        }

        // The keyboard goes into the list; Escape brings it back to the button.
        if (moveFocus) {
            drawer.get(0).focus({preventScroll: true});
        }
    };

    /**
     * Asks for the selection block to be laid out again on the next frame (resize, drawers).
     */
    SearchPage.prototype.scheduleCartLayout = function() {
        if (this._cartLayoutFrame) {
            return;
        }
        this._cartLayoutFrame = window.requestAnimationFrame(function() {
            this._cartLayoutFrame = null;
            this.layoutCart();
        }.bind(this));
    };

    /**
     * Lays out the selection block from 768px: fixed under Moodle's navbar and at the right edge of the page (left of
     * the block drawer when it is open), the room the results leave for it, and a panel as tall as the window allows
     * under the button. Below 768px the bar and the full screen panel take over and the block has no place.
     */
    SearchPage.prototype.layoutCart = function() {
        const node = this.node.get(0);
        const dock = this.node.find(SELECTORS.CART_DOCK).get(0);
        if (!dock) {
            return;
        }
        if (this.narrow.matches) {
            dock.style.top = '';
            dock.style.right = '';
            node.style.removeProperty('--tpm-dock-reserve');
            return;
        }

        const viewport = document.documentElement.clientWidth;
        const navbar = document.querySelector('.navbar.fixed-top');
        const top = Math.max(0, navbar ? Math.round(navbar.getBoundingClientRect().bottom) : 0) + DOCK_GAP;
        // The page ends left of the block drawer, and its own scrollbar (if it scrolls) is not part of it.
        const page = document.getElementById('page') || document.body;
        const box = page.getBoundingClientRect();
        const edge = Math.min(viewport, box.left + page.clientLeft + page.clientWidth);
        dock.style.top = top + 'px';
        dock.style.right = Math.max(0, Math.round(viewport - edge + DOCK_GAP)) + 'px';

        // What the block covers of the column, plus the gap, is room the results give up.
        const reserve = Math.ceil(node.getBoundingClientRect().right - dock.getBoundingClientRect().left + DOCK_SPACE);
        node.style.setProperty('--tpm-dock-reserve', Math.max(0, reserve) + 'px');

        const drawer = this.node.find(SELECTORS.CART_DRAWER).get(0);
        if (drawer && this.isCartOpen()) {
            const start = drawer.getBoundingClientRect().top;
            drawer.style.maxHeight = Math.max(CART_MIN_HEIGHT, Math.floor(window.innerHeight - start - CART_BOTTOM_GAP)) + 'px';
        }
    };

    /**
     * Runs a change of layout keeping an element at the same height in the window: the card whose button was
     * pressed does not run away when the results get narrower to make room for the panel.
     *
     * @param {jQuery} element
     * @param {Function} change
     */
    SearchPage.prototype.keepInPlace = function(element, change) {
        const target = element && element.length ? element.get(0) : null;
        const before = target ? target.getBoundingClientRect().top : 0;
        change();
        if (target) {
            const shift = target.getBoundingClientRect().top - before;
            if (Math.abs(shift) > 1) {
                // At once: Bootstrap 5 makes scrolling smooth, and the card would jump away and glide back.
                window.scrollBy({top: shift, left: 0, behavior: 'instant'});
            }
        }
    };

    /**
     * Closes the selection.
     *
     * @param {Boolean} moveFocus Whether the focus goes back to the button that opened it.
     */
    SearchPage.prototype.closeCart = function(moveFocus) {
        const drawer = this.node.find(SELECTORS.CART_DRAWER);
        if (!drawer.length || drawer.hasClass('d-none')) {
            return;
        }

        drawer.addClass('d-none').css({bottom: '', maxHeight: ''});
        this.node.removeClass('is-cart-open');
        this.layoutCart();
        this.node.find(SELECTORS.CART).removeAttr('role aria-modal aria-labelledby');
        this.node.find(SELECTORS.CART_EXPAND).attr('aria-expanded', 'false');
        this.node.find(SELECTORS.CART_BACKDROP).addClass('d-none');
        if (this._cartLocked) {
            FocusLock.untrapFocus();
            this._cartLocked = false;
        }
        this.updateCartCounters();

        if (moveFocus) {
            const trigger = this._cartTrigger && this._cartTrigger.is(':visible')
                ? this._cartTrigger
                : this.node.find(SELECTORS.CART_EXPAND).filter(':visible').first();
            trigger.trigger('focus');
        }
    };

    /**
     * Adds a content to the selection.
     *
     * From 768px the panel opens and stays open, with the course highlighted and in sight, but the keyboard stays
     * on the button pressed, which now says "Added"; below that only the bar changes. Either way it is said aloud.
     *
     * @param {Object} content Entry of the selection (cartEntry).
     * @param {jQuery} [trigger] Button pressed, kept in its place on screen while the results make room.
     */
    SearchPage.prototype.addToCart = function(content, trigger) {
        if (this.cart.items.has(content.id)) {
            return;
        }

        if (this.isCartFull()) {
            this.flashCartLimit(false);
            return;
        }

        this.cart.items.set(content.id, content);

        const rendered = this.renderCartItem(content);
        this.updateCartCounters();
        this.markCartButtons();
        this.persistCart();

        if (!this.narrow.matches && !this.isCartOpen()) {
            this.keepInPlace(trigger, this.openCart.bind(this, false));
        }
        rendered.then(function(item) {
            this.highlightCartItem(item);
            return null;
        }.bind(this)).catch(Notification.exception);
        this.announceChange('cart_status_added', content.name);

        if (this.isCartFull()) {
            // Said once, when it happens: the cards that can no longer be added show it too.
            this.flashCartLimit(true);
        }
    };

    SearchPage.prototype.isCartFull = function() {
        return this.cart.limit > 0 && this.cart.items.size >= this.cart.limit;
    };

    /**
     * Paints a course of the selection at the end of the list.
     *
     * @param {Object} content Entry of the selection.
     * @returns {Promise<jQuery>} Its item in the list (empty if it could not be painted).
     */
    SearchPage.prototype.renderCartItem = function(content) {
        return Templates.render(TEMPLATES.CART_ITEM, content).then(function(html) {
            const list = this.node.find(SELECTORS.CART_ITEMS).append(html);
            return list.children('li').filter(function() {
                return String($(this).data('content-id')) === String(content.id);
            });
        }.bind(this)).catch(function(error) {
            Notification.exception(error);
            return $();
        });
    };

    /**
     * Highlights the course just added in the open panel and scrolls the list, not the page, to show it.
     *
     * @param {jQuery} item Item of the list.
     */
    SearchPage.prototype.highlightCartItem = function(item) {
        if (!item || !item.length || !this.isCartOpen()) {
            return;
        }

        this.node.find(SELECTORS.CART_ITEMS).children('.is-new').removeClass('is-new');
        item.addClass('is-new');
        // The list scrolls inside the panel; if the panel itself is short of room, it scrolls too.
        [this.node.find(SELECTORS.CART_ITEMS).get(0), this.node.find(SELECTORS.CART_DRAWER).get(0)].forEach(function(box) {
            const area = box.getBoundingClientRect();
            const own = item.get(0).getBoundingClientRect();
            if (own.bottom > area.bottom) {
                box.scrollTop += Math.ceil(own.bottom - area.bottom);
            } else if (own.top < area.top) {
                box.scrollTop -= Math.ceil(area.top - own.top);
            }
        });

        clearTimeout(this._highlightTimer);
        this._highlightTimer = setTimeout(function() {
            item.removeClass('is-new');
        }, HIGHLIGHT_MS);
    };

    /**
     * Says what an addition or a removal leaves: "Added «X». 3 of 10".
     *
     * @param {String} key cart_status_added or cart_status_removed.
     * @param {String} name Name of the course.
     */
    SearchPage.prototype.announceChange = function(key, name) {
        if (!name) {
            return;
        }
        const size = this.cart.items.size;
        const limit = this.cart.limit;
        const requests = [limit > 0
            ? {key: key, component: 'local_tresipuntmarket', param: {name: name, count: size, limit: limit}}
            : {key: key + '_nolimit', component: 'local_tresipuntmarket', param: {name: name, count: size}}];
        // Full with the panel open: the panel shows its notice and no toast says it, so it goes with the addition.
        if (key === 'cart_status_added' && this.isCartFull() && this.isCartOpen()) {
            requests.push({key: 'cart_limit_reached', component: 'local_tresipuntmarket', param: limit});
        }
        Str.get_strings(requests).then(function(texts) {
            this.announce(texts.join('. '));
            return null;
        }.bind(this)).catch(Notification.exception);
    };

    /**
     * Text for screen readers, in the status region of the selection.
     *
     * @param {String} text
     */
    SearchPage.prototype.announce = function(text) {
        this.node.find(SELECTORS.CART_STATUS).text(text);
    };

    /**
     * Counters, meter, notices and buttons that depend on how many courses are selected.
     */
    SearchPage.prototype.updateCartCounters = function() {
        const size = this.cart.items.size;
        const full = this.isCartFull();

        this.node.find(SELECTORS.CART_TOTAL).text(size);
        this.node.find(SELECTORS.CART_IMPORT).prop('disabled', size === 0);
        this.node.find(SELECTORS.CART_REMOVE_ALL).prop('disabled', size === 0);
        this.node.find(SELECTORS.CART_EMPTY).toggleClass('d-none', size > 0);
        this.node.find(SELECTORS.CART_FULL).toggleClass('d-none', !full);
        this.node.find(SELECTORS.CART_TOGGLE).toggleClass('is-full', full);
        this.node.find(SELECTORS.CART_METER).attr('aria-valuenow', size).toggleClass('is-full', full);
        this.node.find(SELECTORS.CART_METER_BAR).css('width', this.cart.limit
            ? Math.min(100, Math.round(size / this.cart.limit * 100)) + '%' : '0');
        this.node.find(SELECTORS.SELECTION_BAR).toggleClass('d-none', size === 0 && !this.isCartOpen());
        this.updateToggleLabel(size);
    };

    /**
     * Name of the selection button for screen readers, with how many courses it holds.
     *
     * @param {Number} size Courses in the selection.
     */
    SearchPage.prototype.updateToggleLabel = function(size) {
        const limit = this.cart.limit;
        const open = this.isCartOpen();
        const toggle = this.node.find(SELECTORS.CART_TOGGLE);
        this.strings.then(function(strings) {
            let text = limit > 0
                ? (strings.cart_open_aria || '').replace('{$a->count}', size).replace('{$a->limit}', limit)
                : (strings.cart_open_aria_nolimit || '').replace('{$a}', size);
            // Open, it names the closing and keeps the visible counter, so voice control finds it by it.
            if (open && strings.cart_close) {
                text = strings.cart_close.replace('{$a}', toggle.children('span').last().text().trim());
            }
            if (text) {
                toggle.attr('aria-label', text);
            }
            return null;
        }).catch(Notification.exception);
    };

    /**
     * Marks the cards of the contents already selected, and the ones that no longer fit.
     */
    SearchPage.prototype.markCartButtons = function() {
        const items = this.cart.items;
        const full = this.isCartFull();
        // Position of each content in the selection, as the badge of its card shows it.
        const order = Array.from(items.keys());

        this.node.find(SELECTORS.CONTENT_ITEM).each(function() {
            const card = $(this);
            const position = order.indexOf(String(card.data('id')));
            const inCart = position !== -1;
            const blocked = full && !inCart;
            const button = card.find(SELECTORS.ADD_ACTION);

            card.toggleClass('is-selected', inCart);
            card.find('[data-region="selected-badge"]').toggleClass('d-none', !inCart);
            card.find('[data-region="selected-order"]').text(inCart ? ' · ' + (position + 1) : '');
            card.find(SELECTORS.REMOVE_CARD).toggleClass('d-none', !inCart);

            button.attr('aria-pressed', inCart ? 'true' : 'false');
            // Still focusable when blocked: pressing it says why nothing happens.
            button.attr('aria-disabled', blocked ? 'true' : 'false');
            // "Add" and "Added" stay in the button, one over the other, so it keeps its width: the class shows one.
            button.toggleClass('added', inCart).toggleClass('is-blocked', blocked);
            button.find('[data-region="add-label"], [data-region="added-label"]').toggleClass('d-none', blocked);
            button.find('[data-region="full-label"]').toggleClass('d-none', !blocked);
        });
    };

    SearchPage.prototype.persistCart = function() {
        Storage.setCart(this.catalogid, Array.from(this.cart.items.values()));
    };

    /**
     * Loads the selection kept for this catalogue, without duplicates, broken entries or more than fit.
     */
    SearchPage.prototype.restoreCart = function() {
        const container = this.node.find(SELECTORS.CART_ITEMS);
        if (!container.length) {
            return;
        }

        container.empty();
        this.cart.items.clear();

        Storage.getCart(this.catalogid).forEach(function(item) {
            if (this.isCartFull()) {
                return;
            }
            this.cart.items.set(item.id, item);
            this.renderCartItem(item);
        }.bind(this));

        this.updateCartCounters();
    };

    SearchPage.prototype.removeFromCart = function(contentId) {
        const entry = this.cart.items.get(contentId);
        this.cart.items.delete(contentId);

        this.node
            .find(SELECTORS.CART_ITEMS)
            .find('[data-content-id]')
            .filter(function() {
                return String($(this).data('content-id')) === contentId;
            })
            .closest('li')
            .remove();

        this.updateCartCounters();
        this.markCartButtons();
        this.persistCart();
        if (entry) {
            this.announceChange('cart_status_removed', entry.name);
        }
    };

    /**
     * Tells why nothing more can be added when the selection is full: once, in the open panel, which has its own
     * notice and says it aloud, or in a toast when it is closed.
     *
     * @param {Boolean} added Whether it follows an addition, whose announcement already says it when the panel is open.
     */
    SearchPage.prototype.flashCartLimit = function(added) {
        const marks = this.node.find(SELECTORS.CART_DRAWER + ', ' + SELECTORS.CART_TOGGLE + ', ' + SELECTORS.SELECTION_BAR);

        marks.addClass('cart-limit-reached');
        setTimeout(function() {
            marks.removeClass('cart-limit-reached');
        }, 1000);

        const open = this.isCartOpen();
        if (added && open) {
            return;
        }

        Str.get_string('cart_limit_reached', 'local_tresipuntmarket', this.cart.limit).then(function(message) {
            if (open) {
                this.announce(message);
            } else {
                Toast.add(message, {type: 'warning'});
            }
            return null;
        }.bind(this)).catch(Notification.exception);
    };

    SearchPage.prototype.clearCart = function() {
        if (!this.cart.items.size) {
            return;
        }

        Notification.saveCancelPromise(
            Str.get_string('confirm', 'core'),
            Str.get_string('confirm_clear_cart', 'local_tresipuntmarket'),
            Str.get_string('yes', 'core')
        ).then(function() {
            this.cart.items.clear();
            this.node.find(SELECTORS.CART_ITEMS).empty();
            this.updateCartCounters();
            this.markCartButtons();
            Storage.clearCart(this.catalogid);
            return Str.get_string('cart_empty', 'local_tresipuntmarket');
        }.bind(this)).then(function(text) {
            this.announce(text);
            return null;
        }.bind(this)).catch(function() {
            // Cancelled: the selection stays as it was.
        });
    };

    SearchPage.prototype.goToImport = function() {
        if (!this.cart.items.size || !this.importUrl) {
            return;
        }

        window.location.href = this.importUrl;
    };

    /**
     * "Used in N courses": the courses that already use the content, in a Moodle dialog.
     *
     * @param {String} id
     * @param {jQuery} trigger Button that opened it, to give it the focus back.
     */
    SearchPage.prototype.openUsage = function(id, trigger) {
        const item = this.itemsById.get(id);
        if (!item) {
            return;
        }

        const context = Object.assign({}, item, {
            style: this.node.attr('style') || '',
            inselection: this.cart.items.has(id),
            canadd: !this.isCartFull()
        });

        Modal.create({
            // The title is set as HTML: the name of the catalogue goes escaped.
            title: $('<span>').text(item.name).html(),
            body: Templates.render(TEMPLATES.USAGE, context),
            show: true,
            removeOnClose: true,
            returnElement: trigger
        }).then(function(modal) {
            // The dialog is outside the page root: a picture that does not load leaves its coloured box here too.
            modal.getRoot().get(0).addEventListener('error', function(e) {
                if (e.target && e.target.tagName === 'IMG') {
                    const box = document.createElement('span');
                    box.className = e.target.className;
                    e.target.replaceWith(box);
                }
            }, true);
            modal.getRoot().on('click', '[data-action="add-again"]', function(e) {
                e.preventDefault();
                const card = this.node.find(SELECTORS.CONTENT_ITEM).filter(function() {
                    return String($(this).data('id')) === id;
                });
                this.addToCart(this.cartEntry(id, card), card.find(SELECTORS.ADD_ACTION));
                modal.hide();
            }.bind(this));
            return modal;
        }.bind(this)).catch(Notification.exception);
    };

    SearchPage.prototype.isCartOpen = function() {
        const drawer = this.node.find(SELECTORS.CART_DRAWER);
        return drawer.length > 0 && !drawer.hasClass('d-none');
    };

    return {
        init: function(region) {
            return new SearchPage(region);
        }
    };
});
