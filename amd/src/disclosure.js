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
 * Small panels opened by a button: the "+N" tags, the help of the import settings and the reason
 * a course failed.
 *
 * Plain disclosure (aria-expanded on the button, the panel next to it) instead of Bootstrap
 * popovers: those need different attributes in Bootstrap 4 and 5 and do not reach content the
 * JS paints later. One panel open at a time; Escape and a click outside close it.
 *
 * @module     local_tresipuntmarket/disclosure
 * @copyright  2026 Tresipunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define(['jquery'], function($) {
    'use strict';

    const SELECTORS = {
        TOGGLE: '[data-action="toggle-disclosure"]',
        CLOSE: '[data-action="close-disclosure"]',
        PANEL: '[data-region="disclosure"]',
    };

    /**
     * Panel a toggle controls.
     *
     * @param {jQuery} toggle
     * @returns {jQuery}
     */
    const panelOf = function(toggle) {
        const id = toggle.attr('aria-controls');
        const panel = id ? $(document.getElementById(id)) : $();
        return panel.length ? panel : toggle.parent().siblings(SELECTORS.PANEL).first();
    };

    /**
     * Closes every open panel inside the root.
     *
     * @param {jQuery} root
     * @param {jQuery|null} returnFocusTo Toggle that gets the focus back, if any.
     */
    const closeAll = function(root, returnFocusTo) {
        root.find(SELECTORS.TOGGLE + '[aria-expanded="true"]').each(function() {
            const toggle = $(this);
            toggle.attr('aria-expanded', 'false');
            panelOf(toggle).addClass('d-none');
        });
        if (returnFocusTo && returnFocusTo.length) {
            returnFocusTo.trigger('focus');
        }
    };

    /**
     * Listens for the toggles of a page region, including the ones painted later.
     *
     * @param {jQuery} root
     */
    const init = function(root) {
        if (root.data('tpmDisclosure')) {
            return;
        }
        root.data('tpmDisclosure', true);

        root.on('click', SELECTORS.TOGGLE, function(e) {
            e.preventDefault();
            const toggle = $(e.currentTarget);
            const open = toggle.attr('aria-expanded') === 'true';

            closeAll(root, null);
            if (!open) {
                toggle.attr('aria-expanded', 'true');
                panelOf(toggle).removeClass('d-none');
            }
        });

        root.on('click', SELECTORS.CLOSE, function(e) {
            e.preventDefault();
            const panel = $(e.currentTarget).closest(SELECTORS.PANEL);
            const toggle = root.find(SELECTORS.TOGGLE).filter(function() {
                return $(this).attr('aria-controls') === panel.attr('id');
            });
            closeAll(root, toggle);
        });

        root.on('keydown', function(e) {
            if (e.key !== 'Escape') {
                return;
            }
            const panel = $(e.target).closest(SELECTORS.PANEL);
            const toggle = panel.length
                ? root.find(SELECTORS.TOGGLE).filter(function() {
                    return $(this).attr('aria-controls') === panel.attr('id');
                })
                : $(e.target).filter(SELECTORS.TOGGLE + '[aria-expanded="true"]');
            if (toggle.length) {
                e.stopPropagation();
                closeAll(root, toggle);
            }
        });

        $(document).on('click', function(e) {
            const target = $(e.target);
            if (!target.closest(SELECTORS.PANEL).length && !target.closest(SELECTORS.TOGGLE).length) {
                closeAll(root, null);
            }
        });
    };

    return {
        init: init,
        closeAll: closeAll,
    };
});
