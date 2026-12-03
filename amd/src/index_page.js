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
 * Portal: narrows the list of catalogues by name and by provider, in the browser.
 *
 * @module     local_tresipuntmarket/index_page
 * @copyright  2026 Tresipunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define(['jquery'], function($) {
    'use strict';

    const SELECTORS = {
        SEARCH: '[data-region="portal-search"]',
        PROVIDER: '[data-action="provider"]',
        ITEM: '.tpm-portal__item',
        NOMATCH: '[data-region="portal-nomatch"]',
    };

    /**
     * Lower case and without accents, as the server writes data-search.
     *
     * @param {String} text
     * @returns {String}
     */
    const normalise = function(text) {
        return String(text || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    };

    /**
     * @param {String} region Root of the portal.
     */
    const init = function(region) {
        const root = $(region);
        let provider = '';

        const apply = function() {
            const words = normalise(root.find(SELECTORS.SEARCH).val()).split(/\s+/).filter(Boolean);
            let shown = 0;

            root.find(SELECTORS.ITEM).each(function() {
                const item = $(this);
                const text = String(item.data('search') || '');
                const match = (!provider || item.data('provider') === provider) && words.every(function(word) {
                    return text.indexOf(word) !== -1;
                });
                item.toggleClass('d-none', !match);
                shown += match ? 1 : 0;
            });

            root.find(SELECTORS.NOMATCH).toggleClass('d-none', shown > 0);
        };

        root.on('input', SELECTORS.SEARCH, apply);
        root.on('click', SELECTORS.PROVIDER, function(e) {
            e.preventDefault();
            provider = String($(e.currentTarget).data('provider') || '');
            root.find(SELECTORS.PROVIDER).attr('aria-pressed', 'false');
            $(e.currentTarget).attr('aria-pressed', 'true');
            apply();
        });
    };

    return {
        init: init,
    };
});
