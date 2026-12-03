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
 * Browser storage of the selection (cart) and of the deploy queue, one of each per catalogue:
 * two catalogues of the same connector (two accounts, two campuses) keep their own selection.
 *
 * Everything read is normalised: storage can hold duplicates, plain ids or broken JSON, and
 * sessionStorage itself can be unavailable.
 *
 * @module     local_tresipuntmarket/storage
 * @copyright  2026 Tresipunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define([], function() {
    'use strict';

    const PREFIX = 'tresipuntmarket_';

    const read = function(key) {
        try {
            const raw = window.sessionStorage.getItem(key);
            return raw ? JSON.parse(raw) : null;
        } catch (e) {
            // Broken JSON or no storage: treated as empty.
            return null;
        }
    };

    const write = function(key, value) {
        try {
            window.sessionStorage.setItem(key, JSON.stringify(value));
        } catch (e) {
            // Full or blocked storage: the page keeps working, only without memory.
        }
    };

    const remove = function(key) {
        try {
            window.sessionStorage.removeItem(key);
        } catch (e) {
            // Nothing to remove when there is no storage.
        }
    };

    /**
     * Cart entries without duplicates or entries with no id.
     *
     * @param {*} list What storage held.
     * @returns {Array<Object>}
     */
    const normalise = function(list) {
        if (!Array.isArray(list)) {
            return [];
        }

        const seen = new Set();
        const out = [];

        list.forEach(function(item) {
            const entry = (typeof item === 'string' || typeof item === 'number') ? {id: item} : item;
            if (!entry || entry.id === undefined || entry.id === null) {
                return;
            }

            const id = String(entry.id);
            if (!id || seen.has(id)) {
                return;
            }

            seen.add(id);
            out.push({
                id: id,
                name: String(entry.name || ''),
                image: String(entry.image || ''),
                meta: String(entry.meta || '')
            });
        });

        return out;
    };

    // Every function takes the catalogue id.
    return {
        getCart: function(catalogid) {
            return normalise(read(PREFIX + 'cart_' + catalogid));
        },
        setCart: function(catalogid, items) {
            write(PREFIX + 'cart_' + catalogid, normalise(items));
        },
        clearCart: function(catalogid) {
            remove(PREFIX + 'cart_' + catalogid);
        },
        getDeploy: function(catalogid) {
            return read(PREFIX + 'deploy_' + catalogid);
        },
        setDeploy: function(catalogid, payload) {
            write(PREFIX + 'deploy_' + catalogid, payload);
        },
        clearDeploy: function(catalogid) {
            remove(PREFIX + 'deploy_' + catalogid);
        }
    };
});
