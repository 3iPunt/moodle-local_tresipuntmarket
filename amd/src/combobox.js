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
 * Text box with a list that narrows while typing (ARIA combobox), over a native select.
 *
 * The select keeps the value: the search reads it, the filter chips and "Remove all" empty it and the
 * options are recalculated in it after each search. The text box only offers those options and writes
 * the choice back to the select with a change event. Moodle's autocomplete (core/form-autocomplete)
 * does not follow changes made to the select from outside, so it does not fit here.
 *
 * Markup: a [data-region="combobox"] with data-select (id of the select), an input[role="combobox"],
 * a [data-region="combo-popup"] with the ul[role="listbox"] and a [data-region="combo-empty"] message.
 * The nodes may be re-rendered: the events are delegated and the nodes looked up each time.
 *
 * @module     local_tresipuntmarket/combobox
 * @copyright  2026 Tresipunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define(['jquery'], function($) {
    'use strict';

    const SELECTORS = {
        ROOT: '[data-region="combobox"]',
        INPUT: '[data-region="combobox"] input[role="combobox"]',
        POPUP: '[data-region="combo-popup"]',
        LIST: '[role="listbox"]',
        EMPTY: '[data-region="combo-empty"]',
        OPTION: '[role="option"]',
    };

    /** The options carry their number of results, "Leadership (12)". */
    const COUNT = /\s*\((\d+)\)$/;

    /**
     * Lower case and without accents.
     *
     * @param {String} text
     * @returns {String}
     */
    const normalise = function(text) {
        return String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    };

    /**
     * Parts of a combobox from any node inside it.
     *
     * @param {jQuery} node
     * @returns {Object}
     */
    const parts = function(node) {
        const root = node.closest(SELECTORS.ROOT);
        const popup = root.find(SELECTORS.POPUP);
        return {
            root: root,
            input: root.find('input[role="combobox"]'),
            popup: popup,
            list: popup.find(SELECTORS.LIST),
            empty: popup.find(SELECTORS.EMPTY),
            select: $(document.getElementById(String(root.data('select') || ''))),
        };
    };

    /**
     * Options of the select as {value, label, count}.
     *
     * @param {jQuery} select
     * @returns {Array<Object>}
     */
    const optionsOf = function(select) {
        return select.find('option').map(function() {
            const text = $(this).text().trim();
            const count = text.match(COUNT);
            return {
                value: String(this.value),
                label: text.replace(COUNT, ''),
                count: count ? count[1] : '',
            };
        }).get();
    };

    /**
     * Text shown in the box for the value of the select: empty for "all", so the placeholder says it.
     *
     * @param {jQuery} select
     * @returns {String}
     */
    const chosenLabel = function(select) {
        if (!select.val()) {
            return '';
        }
        return select.find('option:selected').text().trim().replace(COUNT, '');
    };

    /**
     * @param {Object} p Parts.
     * @returns {Boolean} Whether the list is open.
     */
    const isOpen = function(p) {
        return p.input.attr('aria-expanded') === 'true';
    };

    /**
     * Fills the list with the options that match the text, and opens it.
     *
     * @param {Object} p Parts.
     * @param {String} text What is typed; empty for every option.
     */
    const open = function(p, text) {
        const words = normalise(text).split(/\s+/).filter(Boolean);
        const current = String(p.select.val() || '');
        const listid = p.list.attr('id');
        const list = p.list.get(0);

        list.textContent = '';
        optionsOf(p.select).forEach(function(option, index) {
            // "All categories" is offered only with nothing typed: it does not match a word.
            if (words.length && option.value === '') {
                return;
            }
            const label = normalise(option.label);
            if (!words.every(function(word) {
                return label.indexOf(word) !== -1;
            })) {
                return;
            }

            const item = document.createElement('li');
            item.id = listid + '-' + index;
            item.className = 'tpm-combo__option' + (option.value === current ? ' is-chosen' : '');
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', 'false');
            item.setAttribute('data-value', option.value);

            const name = document.createElement('span');
            name.textContent = option.label;
            item.appendChild(name);
            if (option.count !== '') {
                const count = document.createElement('span');
                count.className = 'tpm-combo__count';
                count.textContent = option.count;
                item.appendChild(count);
            }
            list.appendChild(item);
        });

        const any = list.children.length > 0;
        p.list.prop('hidden', !any);
        p.empty.prop('hidden', any);
        p.popup.prop('hidden', false);
        p.input.attr('aria-expanded', 'true').removeAttr('aria-activedescendant');
    };

    /**
     * Closes the list.
     *
     * @param {Object} p Parts.
     */
    const close = function(p) {
        p.popup.prop('hidden', true);
        p.input.attr('aria-expanded', 'false').removeAttr('aria-activedescendant');
    };

    /**
     * Moves the keyboard highlight to an option.
     *
     * @param {Object} p Parts.
     * @param {Number} index Position in the list; wraps around.
     */
    const activate = function(p, index) {
        const options = p.list.find(SELECTORS.OPTION);
        if (!options.length) {
            return;
        }
        const next = (index + options.length) % options.length;
        options.removeClass('is-active').attr('aria-selected', 'false');
        const option = options.eq(next).addClass('is-active').attr('aria-selected', 'true');
        p.input.attr('aria-activedescendant', option.attr('id'));
        if (option.get(0).scrollIntoView) {
            option.get(0).scrollIntoView({block: 'nearest'});
        }
    };

    /**
     * @param {Object} p Parts.
     * @returns {Number} Position of the highlighted option, or -1.
     */
    const activeIndex = function(p) {
        return p.list.find(SELECTORS.OPTION).index(p.list.find('.is-active'));
    };

    /**
     * Writes a value to the select and tells the page, which searches again.
     *
     * @param {Object} p Parts.
     * @param {String} value
     */
    const choose = function(p, value) {
        const changed = String(p.select.val() || '') !== value;
        p.select.val(value);
        p.input.val(chosenLabel(p.select));
        close(p);
        if (changed) {
            p.select.trigger('change');
        }
    };

    /**
     * Shows in every box the value its select holds, unless someone is typing in it.
     *
     * @param {jQuery} region Node that contains the comboboxes.
     */
    const sync = function(region) {
        $(region).find(SELECTORS.ROOT).each(function() {
            const p = parts($(this));
            if (isOpen(p) && p.input.is(':focus')) {
                return;
            }
            p.input.val(chosenLabel(p.select));
            p.input.prop('disabled', p.select.prop('disabled'));
        });
    };

    /**
     * Registers the delegated events on a region whose comboboxes may be re-rendered.
     *
     * @param {jQuery} region
     */
    const init = function(region) {
        const root = $(region);

        root.on('input.tpmcombo', SELECTORS.INPUT, function(e) {
            open(parts($(e.currentTarget)), e.currentTarget.value);
        });

        // A click shows every option, with the text selected so that typing replaces it.
        root.on('click.tpmcombo', SELECTORS.INPUT, function(e) {
            const p = parts($(e.currentTarget));
            if (isOpen(p)) {
                return;
            }
            open(p, '');
            e.currentTarget.select();
        });

        root.on('keydown.tpmcombo', SELECTORS.INPUT, function(e) {
            const p = parts($(e.currentTarget));
            const options = p.list.find(SELECTORS.OPTION);

            switch (e.key) {
                case 'ArrowDown':
                case 'ArrowUp': {
                    e.preventDefault();
                    // Closed, the arrows open every option on the one chosen (or the first or last).
                    const step = e.key === 'ArrowDown' ? 1 : -1;
                    const first = e.key === 'ArrowDown' ? 0 : -1;
                    if (!isOpen(p)) {
                        open(p, '');
                        const chosen = p.list.find(SELECTORS.OPTION).index(p.list.find('.is-chosen'));
                        activate(p, chosen !== -1 ? chosen : first);
                        return;
                    }
                    const index = activeIndex(p);
                    activate(p, index === -1 ? first : index + step);
                    return;
                }
                case 'Enter': {
                    if (!isOpen(p)) {
                        return;
                    }
                    e.preventDefault();
                    // With nothing highlighted, Enter takes the first match of what is typed.
                    let option = p.list.find('.is-active');
                    if (!option.length && e.currentTarget.value.trim() !== '') {
                        option = options.first();
                    }
                    if (option.length) {
                        choose(p, String(option.attr('data-value')));
                    } else {
                        p.input.val(chosenLabel(p.select));
                        close(p);
                    }
                    return;
                }
                case 'Escape': {
                    if (!isOpen(p)) {
                        return;
                    }
                    // Only the list closes: not the page dialogs or drawers around it.
                    e.preventDefault();
                    e.stopPropagation();
                    p.input.val(chosenLabel(p.select));
                    close(p);
                    return;
                }
                // Tab leaves the box: the focusout below decides.
                default:
                    return;
            }
        });

        // The pointer chooses without taking the focus out of the box.
        root.on('mousedown.tpmcombo', SELECTORS.ROOT + ' ' + SELECTORS.POPUP, function(e) {
            e.preventDefault();
        });

        root.on('click.tpmcombo', SELECTORS.ROOT + ' ' + SELECTORS.OPTION, function(e) {
            const option = $(e.currentTarget);
            const p = parts(option);
            choose(p, String(option.attr('data-value')));
            p.input.trigger('focus');
        });

        // Leaving the box: an emptied box means "all"; anything else half typed goes back to the choice.
        root.on('focusout.tpmcombo', SELECTORS.ROOT, function(e) {
            const p = parts($(e.currentTarget));
            if (e.relatedTarget && p.root.get(0).contains(e.relatedTarget)) {
                return;
            }
            if (p.input.val().trim() === '' && p.select.val()) {
                choose(p, '');
                return;
            }
            p.input.val(chosenLabel(p.select));
            close(p);
        });
    };

    return {
        init: init,
        sync: sync,
    };
});
