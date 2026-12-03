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
 * Duration filter of a catalogue: the bars of the courses found and two thumbs from the shortest to the longest.
 *
 * The server sends the bars of the search without its duration (the other filters apply), so they stay still while
 * the thumbs move. The thumbs stop at the edges of the bars, and the courses between them are the ones the search
 * finds: the number shows before the duration is applied, without asking the server. On a wide screen the bars are in
 * a panel under the button; on a phone they are in the bottom sheet of the filters, and each change applies.
 *
 * @module     local_tresipuntmarket/duration_filter
 * @copyright  2026 Tresipunt (contacte@tresipunt.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define(['jquery', 'core/str', 'core/notification'], function($, Str, Notification) {
    'use strict';

    const COMPONENT = 'local_tresipuntmarket';

    /** Texts built here; the placeholders are filled in at once while a thumb moves. */
    const KEYS = [
        'duration_hours',
        'duration_hoursminutes',
        'duration_minutes',
        'filter_anyduration',
        'filter_duration_between',
        'filter_duration_over',
        'filter_duration_remove',
        'filter_duration_summary',
        'filter_duration_unknown',
        'filter_duration_upto',
        'filters_show_results'
    ];

    /** Bars a thumb jumps with Shift, Page Up or Page Down. */
    const BIG_STEP = 5;

    /** Room the panel keeps from the left edge of the window before it is aligned to the left of the button. */
    const EDGE_GAP = 8;

    const SELECTORS = {
        TRIGGER: '[data-action="duration-toggle"]',
        LABEL: '[data-region="duration-label"]',
        REMOVE: '[data-region="duration-remove"]',
        PANEL: '[data-region="duration-panel"]',
        SUMMARY: '[data-region="duration-summary"]',
        BARS: '[data-region="duration-bars"]',
        TRACK: '[data-region="duration-track"]',
        FILL: '[data-region="duration-fill"]',
        THUMB: '[data-thumb]',
        LOW: '[data-region="duration-low"]',
        HIGH: '[data-region="duration-high"]',
        FROM: '[data-region="duration-from"]',
        TO: '[data-region="duration-to"]',
        UNKNOWN: '[data-region="duration-unknown"]',
        APPLY: '[data-action="duration-apply"]',
        APPLY_LABEL: '[data-region="duration-apply-label"]',
        CLEAR: '[data-action="duration-clear"]'
    };

    /**
     * Fills the placeholders of a string of the plugin: {$a} or {$a->name}.
     *
     * @param {String} text String as the server sends it, unfilled.
     * @param {*} a Value, or object with the values.
     * @returns {String}
     */
    const fill = function(text, a) {
        return String(text || '').replace(/\{\$a(?:->(\w+))?\}/g, function(match, key) {
            if (key === undefined) {
                return String(a);
            }
            return a && a[key] !== undefined ? String(a[key]) : match;
        });
    };

    /**
     * @constructor
     * @param {jQuery} root The field of the filter ([data-region="duration"]).
     * @param {Object} options thousandsSep, isInline() (bottom sheet), onApply(min, max) and onChange(min, max).
     */
    function DurationFilter(root, options) {
        this.root = root;
        this.options = options;
        this.texts = {};
        this.bins = [];
        this.edges = [];
        this.total = 0;
        this.unknown = 0;
        // Thumbs: indexes of the edges they are on.
        this.from = 0;
        this.to = 0;
        // Duration applied to the search, in seconds: null on a side without a bound.
        this.min = null;
        this.max = null;
        this.dragging = null;

        this.ready = Str.get_strings(KEYS.map(function(key) {
            return {key: key, component: COMPONENT};
        })).then(function(texts) {
            KEYS.forEach(function(key, i) {
                this.texts[key] = texts[i];
            }.bind(this));
            return null;
        }.bind(this));

        this.register();
    }

    /**
     * Listens to the button, the panel and the thumbs (mouse, finger and keyboard).
     */
    DurationFilter.prototype.register = function() {
        this.root.on('click', SELECTORS.TRIGGER, function(e) {
            e.preventDefault();
            if (this.isOpen()) {
                this.close(true);
            } else {
                this.open();
            }
        }.bind(this));

        this.root.on('click', SELECTORS.APPLY, function(e) {
            e.preventDefault();
            this.apply();
        }.bind(this));

        this.root.on('click', SELECTORS.CLEAR, function(e) {
            e.preventDefault();
            this.close(false);
            this.options.onApply(null, null);
            this.focusTrigger();
        }.bind(this));

        this.root.on('keydown', SELECTORS.THUMB, this.keydown.bind(this));

        this.root.on('keydown', function(e) {
            if (e.key === 'Escape' && this.isOpen()) {
                e.stopPropagation();
                this.close(true);
            }
        }.bind(this));

        // Leaving the panel, with a click or the keyboard, closes it without applying.
        this.root.on('focusout', function(e) {
            const next = e.relatedTarget;
            if (this.isOpen() && next && !this.root.get(0).contains(next)) {
                this.close(false);
            }
        }.bind(this));
        document.addEventListener('pointerdown', function(e) {
            if (this.isOpen() && !this.root.get(0).contains(e.target)) {
                this.close(false);
            }
        }.bind(this));

        const track = this.root.find(SELECTORS.TRACK).get(0);
        if (track) {
            track.addEventListener('pointerdown', this.pointerdown.bind(this));
            track.addEventListener('pointermove', this.pointermove.bind(this));
            track.addEventListener('pointerup', this.pointerup.bind(this));
            track.addEventListener('pointercancel', this.pointerup.bind(this));
        }
    };

    /**
     * New bars after a search, and the duration applied to it.
     *
     * @param {Object|null} data Duration of the search service: supported, show, total, unknown and bins.
     * @param {Object} applied min and max in seconds, null on a side without a bound.
     * @returns {Promise}
     */
    DurationFilter.prototype.update = function(data, applied) {
        data = data || {};
        this.bins = Array.isArray(data.bins) ? data.bins.slice() : [];
        this.edges = this.bins.length ? [this.bins[0].from].concat(this.bins.map(function(bin) {
            return bin.to;
        })) : [];
        this.total = parseInt(data.total, 10) || 0;
        this.unknown = parseInt(data.unknown, 10) || 0;
        this.min = applied.min;
        this.max = applied.max;

        this.root.prop('hidden', !data.show);
        if (!this.edges.length) {
            this.close(false);
        }
        // A thumb held while the answer arrives stays where the finger is.
        if (!this.dragging) {
            this.placeThumbs();
        }

        return this.ready.then(function() {
            this.renderBars();
            this.render();
            this.renderButton();
            return null;
        }.bind(this)).catch(Notification.exception);
    };

    /**
     * Duration applied from outside (the × of the button, "Clear" of the bottom sheet...).
     *
     * @param {Number|null} min Seconds a course must exceed.
     * @param {Number|null} max Seconds a course may last at most.
     * @returns {Promise}
     */
    DurationFilter.prototype.setApplied = function(min, max) {
        this.min = min;
        this.max = max;
        this.placeThumbs();
        return this.ready.then(function() {
            this.render();
            this.renderButton();
            return null;
        }.bind(this)).catch(Notification.exception);
    };

    DurationFilter.prototype.isOpen = function() {
        return this.root.hasClass('is-open');
    };

    /**
     * Opens the panel under the button, with the thumbs where the duration applied is.
     */
    DurationFilter.prototype.open = function() {
        if (!this.edges.length) {
            return;
        }
        const panel = this.root.find(SELECTORS.PANEL);
        this.placeThumbs();
        this.render();
        this.root.addClass('is-open');
        panel.attr('role', 'dialog').removeClass('is-left');
        this.root.find(SELECTORS.TRIGGER).attr('aria-expanded', 'true');

        // Aligned to the right of the button, unless that takes it out of the window on the left.
        if (panel.get(0).getBoundingClientRect().left < EDGE_GAP) {
            panel.addClass('is-left');
        }
        this.thumb('min').trigger('focus');
    };

    /**
     * Closes the panel; the thumbs go back to the duration applied.
     *
     * @param {Boolean} moveFocus Whether the focus goes back to the button.
     */
    DurationFilter.prototype.close = function(moveFocus) {
        if (!this.isOpen()) {
            return;
        }
        this.root.removeClass('is-open');
        this.root.find(SELECTORS.PANEL).attr('role', 'group');
        this.root.find(SELECTORS.TRIGGER).attr('aria-expanded', 'false');
        this.placeThumbs();
        this.render();
        if (moveFocus) {
            this.focusTrigger();
        }
    };

    DurationFilter.prototype.focusTrigger = function() {
        this.root.find(SELECTORS.TRIGGER).trigger('focus');
    };

    /**
     * "Show N courses": applies the thumbs and closes the panel.
     */
    DurationFilter.prototype.apply = function() {
        const bounds = this.bounds();
        this.close(false);
        this.options.onApply(bounds.min, bounds.max);
        this.focusTrigger();
    };

    /**
     * A thumb moved and was let go. In the bottom sheet the duration applies at once; in the panel it waits for the
     * button.
     */
    DurationFilter.prototype.changed = function() {
        if (!this.options.isInline()) {
            return;
        }
        const bounds = this.bounds();
        this.min = bounds.min;
        this.max = bounds.max;
        this.renderButton();
        this.options.onChange(bounds.min, bounds.max);
    };

    /**
     * Seconds of the thumbs: a thumb at its end of the bars sets no bound, so the courses beyond (and, with both
     * there, those without a duration) are not left out.
     *
     * @returns {Object} min and max
     */
    DurationFilter.prototype.bounds = function() {
        const last = this.edges.length - 1;
        return {
            min: this.from > 0 ? this.edges[this.from] : null,
            max: this.to < last ? this.edges[this.to] : null
        };
    };

    /**
     * Courses the search finds with the thumbs where they are.
     *
     * @returns {Number}
     */
    DurationFilter.prototype.count = function() {
        const bounds = this.bounds();
        if (bounds.min === null && bounds.max === null) {
            return this.total + this.unknown;
        }
        let count = 0;
        for (let i = this.from; i < this.to; i++) {
            count += parseInt(this.bins[i].count, 10) || 0;
        }
        return count;
    };

    /**
     * Puts the thumbs on the edges nearest to the duration applied (the edges change with the other filters).
     */
    DurationFilter.prototype.placeThumbs = function() {
        const last = this.edges.length - 1;
        if (last < 1) {
            this.from = 0;
            this.to = 0;
            return;
        }
        let from = this.min === null ? 0 : this.indexAt(this.min);
        let to = this.max === null ? last : this.indexAt(this.max);
        if (to <= from) {
            if (from >= last) {
                from = last - 1;
                to = last;
            } else {
                to = from + 1;
            }
        }
        this.from = from;
        this.to = to;
    };

    /**
     * Index of the edge nearest to a number of seconds.
     *
     * @param {Number} value Seconds.
     * @returns {Number}
     */
    DurationFilter.prototype.indexAt = function(value) {
        let best = 0;
        this.edges.forEach(function(edge, i) {
            if (Math.abs(edge - value) < Math.abs(this.edges[best] - value)) {
                best = i;
            }
        }.bind(this));
        return best;
    };

    /**
     * Moves a thumb to an edge, never onto or past the other one.
     *
     * @param {String} which min or max.
     * @param {Number} index Edge.
     */
    DurationFilter.prototype.moveTo = function(which, index) {
        const last = this.edges.length - 1;
        if (which === 'min') {
            this.from = Math.max(0, Math.min(index, this.to - 1));
        } else {
            this.to = Math.min(last, Math.max(index, this.from + 1));
        }
        this.render();
    };

    /**
     * Seconds under a point of the track.
     *
     * @param {Number} x Horizontal position in the window.
     * @returns {Number}
     */
    DurationFilter.prototype.valueAt = function(x) {
        const box = this.root.find(SELECTORS.TRACK).get(0).getBoundingClientRect();
        const ratio = box.width > 0 ? Math.min(1, Math.max(0, (x - box.left) / box.width)) : 0;
        const low = this.edges[0];
        return low + ratio * (this.edges[this.edges.length - 1] - low);
    };

    /**
     * Thumb nearest to some seconds; with both on the same spot, the one on the side pressed.
     *
     * @param {Number} value Seconds.
     * @returns {String} min or max
     */
    DurationFilter.prototype.nearest = function(value) {
        const tomin = Math.abs(value - this.edges[this.from]);
        const tomax = Math.abs(value - this.edges[this.to]);
        if (tomin === tomax) {
            return value < this.edges[this.from] ? 'min' : 'max';
        }
        return tomin < tomax ? 'min' : 'max';
    };

    /**
     * Pressing a thumb grabs it; pressing the track moves the nearest one there.
     *
     * @param {PointerEvent} e
     */
    DurationFilter.prototype.pointerdown = function(e) {
        if ((e.button !== undefined && e.button !== 0) || this.edges.length < 2) {
            return;
        }
        const value = this.valueAt(e.clientX);
        const thumb = $(e.target).closest(SELECTORS.THUMB);
        const which = thumb.length ? String(thumb.attr('data-thumb')) : this.nearest(value);

        e.preventDefault();
        this.dragging = which;
        if (e.currentTarget.setPointerCapture) {
            e.currentTarget.setPointerCapture(e.pointerId);
        }
        this.moveTo(which, this.indexAt(value));
        // The keyboard carries on from the thumb moved.
        this.thumb(which).trigger('focus');
    };

    /**
     * @param {PointerEvent} e
     */
    DurationFilter.prototype.pointermove = function(e) {
        if (this.dragging) {
            this.moveTo(this.dragging, this.indexAt(this.valueAt(e.clientX)));
        }
    };

    DurationFilter.prototype.pointerup = function() {
        if (this.dragging) {
            this.dragging = null;
            this.changed();
        }
    };

    /**
     * Arrows move a thumb one bar (five with Shift), Page Up and Page Down five, Home and End to the ends; Enter applies.
     *
     * @param {KeyboardEvent} e
     */
    DurationFilter.prototype.keydown = function(e) {
        const which = String($(e.currentTarget).attr('data-thumb'));
        const current = which === 'min' ? this.from : this.to;
        const step = e.shiftKey ? BIG_STEP : 1;
        let index = null;

        switch (e.key) {
            case 'ArrowLeft':
            case 'ArrowDown':
                index = current - step;
                break;
            case 'ArrowRight':
            case 'ArrowUp':
                index = current + step;
                break;
            case 'PageDown':
                index = current - BIG_STEP;
                break;
            case 'PageUp':
                index = current + BIG_STEP;
                break;
            case 'Home':
                index = 0;
                break;
            case 'End':
                index = this.edges.length - 1;
                break;
            case 'Enter':
                if (this.isOpen()) {
                    e.preventDefault();
                    this.apply();
                }
                return;
            default:
                return;
        }
        e.preventDefault();
        this.moveTo(which, index);
        this.changed();
    };

    /**
     * @param {String} which min or max.
     * @returns {jQuery}
     */
    DurationFilter.prototype.thumb = function(which) {
        return this.root.find('[data-thumb="' + which + '"]');
    };

    /**
     * Bars as high as their share of the tallest one.
     */
    DurationFilter.prototype.renderBars = function() {
        const bars = this.root.find(SELECTORS.BARS).empty();
        const peak = Math.max.apply(null, this.bins.map(function(bin) {
            return parseInt(bin.count, 10) || 0;
        }).concat([1]));
        this.bins.forEach(function(bin) {
            $('<span class="tpm-duration__bar"></span>')
                .css('height', Math.round((parseInt(bin.count, 10) || 0) / peak * 100) + '%')
                .appendTo(bars);
        });
    };

    /**
     * Thumbs, the stretch between them, the bars in it and the texts of the panel.
     */
    DurationFilter.prototype.render = function() {
        if (this.edges.length < 2) {
            return;
        }
        const low = this.edges[0];
        const high = this.edges[this.edges.length - 1];
        const percent = function(value) {
            return ((value - low) / (high - low) * 100).toFixed(2) + '%';
        };
        const from = this.edges[this.from];
        const to = this.edges[this.to];

        this.root.find(SELECTORS.BARS).children().each(function(i, bar) {
            $(bar).toggleClass('is-in', i >= this.from && i < this.to);
        }.bind(this));
        this.root.find(SELECTORS.FILL).css({left: percent(from), width: ((to - from) / (high - low) * 100).toFixed(2) + '%'});

        [['min', from], ['max', to]].forEach(function(pair) {
            this.thumb(pair[0]).css('left', percent(pair[1])).attr({
                'aria-valuemin': Math.round(low / 60),
                'aria-valuemax': Math.round(high / 60),
                'aria-valuenow': Math.round(pair[1] / 60),
                'aria-valuetext': this.format(pair[1])
            });
        }.bind(this));

        this.root.find(SELECTORS.LOW).text(this.format(low));
        this.root.find(SELECTORS.HIGH).text(this.format(high));
        this.root.find(SELECTORS.FROM).text(this.format(from));
        this.root.find(SELECTORS.TO).text(this.format(to));
        this.root.find(SELECTORS.SUMMARY).text(fill(this.texts.filter_duration_summary, {
            count: this.number(this.total),
            min: this.format(low),
            max: this.format(high)
        }));
        this.root.find(SELECTORS.UNKNOWN)
            .text(this.unknown ? fill(this.texts.filter_duration_unknown, this.number(this.unknown)) : '')
            .prop('hidden', !this.unknown);

        const count = this.count();
        this.root.find(SELECTORS.APPLY_LABEL).text(fill(this.texts.filters_show_results, this.number(count)));
        this.root.find(SELECTORS.APPLY).prop('disabled', count === 0);
    };

    /**
     * The button says the duration applied, in the colour of the catalogue, with an × that removes it.
     */
    DurationFilter.prototype.renderButton = function() {
        const label = this.rangeText(this.min, this.max);
        this.root.toggleClass('is-active', label !== null);
        this.root.find(SELECTORS.LABEL).text(label === null ? this.texts.filter_anyduration : label);
        const remove = this.root.find(SELECTORS.REMOVE).prop('hidden', label === null);
        if (label !== null) {
            remove.attr('aria-label', fill(this.texts.filter_duration_remove, label));
        }
        // Without bars (what is left lasts about the same) there is nothing to choose: only the × works.
        this.root.find(SELECTORS.TRIGGER).prop('disabled', this.edges.length < 2);
    };

    /**
     * "20 min – 1 h", "Over 20 min", "Up to 1 h", or null without a duration.
     *
     * @param {Number|null} min Seconds a course must exceed.
     * @param {Number|null} max Seconds a course may last at most.
     * @returns {String|null}
     */
    DurationFilter.prototype.rangeText = function(min, max) {
        if (min === null && max === null) {
            return null;
        }
        if (min !== null && max !== null) {
            return fill(this.texts.filter_duration_between, {min: this.format(min), max: this.format(max)});
        }
        if (min !== null) {
            return fill(this.texts.filter_duration_over, this.format(min));
        }
        return fill(this.texts.filter_duration_upto, this.format(max));
    };

    /**
     * A duration as the card writes it (local_tresipuntmarket\local\durations): "45 min", "1 h 20 min", "6 h".
     *
     * @param {Number} seconds
     * @returns {String}
     */
    DurationFilter.prototype.format = function(seconds) {
        const total = Math.max(1, Math.round(seconds / 60));
        const hours = Math.floor(total / 60);
        const minutes = total % 60;
        if (!hours) {
            return fill(this.texts.duration_minutes, minutes);
        }
        if (!minutes) {
            return fill(this.texts.duration_hours, hours);
        }
        return fill(this.texts.duration_hoursminutes, {hours: hours, minutes: minutes});
    };

    /**
     * A whole number with the thousands separator of the language, as the server writes it ("3.147", "3,147").
     *
     * @param {Number} value
     * @returns {String}
     */
    DurationFilter.prototype.number = function(value) {
        return String(value).replace(/\B(?=(\d{3})+(?!\d))/g, this.options.thousandsSep);
    };

    return {
        /**
         * @param {jQuery} root The field of the filter.
         * @param {Object} options See the constructor.
         * @returns {DurationFilter}
         */
        init: function(root, options) {
            return new DurationFilter(root, options);
        }
    };
});
