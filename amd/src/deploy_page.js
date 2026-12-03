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
 * Deploy page controller: creates the courses one by one and shows how each one went.
 *
 * @module     local_tresipuntmarket/deploy_page
 * @copyright  2025 3iPunt
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define([
    'jquery',
    'core/ajax',
    'core/templates',
    'core/str',
    'core/notification',
    'local_tresipuntmarket/storage',
    'local_tresipuntmarket/disclosure',
], function($, Ajax, Templates, Str, Notification, Storage, Disclosure) {
    'use strict';

    const SELECTORS = {
        LIST: '[data-region="local_tresipuntmarket_deploy_page_list"]',
        SUMMARY: '[data-region="deploy-summary"]',
        TITLE: '[data-region="deploy-title"]',
        INTRO: '[data-region="deploy-intro"]',
        PROGRESS: '[data-region="deploy-progress"]',
        PROGRESS_TITLE: '[data-region="progress-title"]',
        PROGRESS_BREAKDOWN: '[data-region="progress-breakdown"]',
        PROGRESS_BAR: '[data-region="progress-bar"]',
        PROGRESS_OK: '[data-region="progress-ok"]',
        PROGRESS_ERROR: '[data-region="progress-error"]',
        CATEGORY_LINK: '[data-region="category-link"]',
        RETRY: '[data-action="retry"]',
    };

    const TEMPLATES = {
        ITEM: 'local_tresipuntmarket/deploy_item',
    };

    /**
     * DeployPage constructor.
     *
     * @param {string} region
     * @constructor
     */
    function DeployPage(region) {
        this.node = $(region);
        this.catalogid = String(this.node.data('catalogid'));
        this.reviewUrl = String(this.node.data('reviewurl') || '');
        this.listNode = this.node.find(SELECTORS.LIST);

        this.payload = this.loadPayload();
        // State of each course by its position: pending, progress, completed or error.
        this.states = [];
        this.running = 0;

        // A picture that does not load leaves its coloured box instead of the broken image icon.
        this.node.get(0).addEventListener('error', function(e) {
            if (e.target && e.target.tagName === 'IMG') {
                e.target.remove();
            }
        }, true);
        Disclosure.init(this.node);
        this.node.on('click', SELECTORS.RETRY, this.onRetry.bind(this));

        if (!this.payload) {
            this.node.find(SELECTORS.PROGRESS).addClass('d-none');
            this.renderNothingToDeploy();
            return;
        }

        // The queue is taken out of storage before starting: reloading or coming back to this page
        // must not create the same courses again. The selection has been used, so it goes too.
        Storage.clearDeploy(this.catalogid);
        Storage.clearCart(this.catalogid);

        this.total = this.payload.items.length;
        this.states = this.payload.items.map(function() {
            return 'pending';
        });
        this.leaveWarning = function(e) {
            e.preventDefault();
            e.returnValue = '';
        };
        window.addEventListener('beforeunload', this.leaveWarning);

        this.renderInitialState().then(function() {
            this.deployNext(0);
            return null;
        }.bind(this)).catch(Notification.exception);
    }

    /**
     * Reads the deploy queue the import page left for this catalogue.
     *
     * @returns {Object|null} Null when there is nothing to deploy.
     */
    DeployPage.prototype.loadPayload = function() {
        const payload = Storage.getDeploy(this.catalogid);

        if (!payload || !Array.isArray(payload.items) || !payload.items.length) {
            return null;
        }

        return payload;
    };

    /**
     * Explains an empty page: reloaded after a deploy, or opened without importing.
     *
     * @returns {void}
     */
    DeployPage.prototype.renderNothingToDeploy = function() {
        Str.get_string('deploy_nothing', 'local_tresipuntmarket').then(function(text) {
            this.node.find(SELECTORS.SUMMARY).append(
                $('<div class="tpm-alert tpm-alert--info" role="status"></div>')
                    .append($('<p class="tpm-alert__text"></p>').text(text))
            );
            return null;
        }.bind(this)).catch(Notification.exception);
    };

    /**
     * Template context of a course.
     *
     * @param {Number} index
     * @param {Object} extra courseurl, error and warnings.
     * @returns {Object}
     */
    DeployPage.prototype.itemContext = function(index, extra) {
        const item = this.payload.items[index];
        const status = this.states[index];
        const warnings = (extra && Array.isArray(extra.warnings)) ? extra.warnings : [];

        return {
            id: item.id,
            index: index,
            name: item.name || item.id,
            image: item.image || '',
            category: item.categorylabel || '',
            categoryname: item.categoryname || '',
            statuspending: status === 'pending',
            statusprogress: status === 'progress',
            statuscompleted: status === 'completed',
            statuserror: status === 'error',
            courseurl: (extra && extra.courseurl) || '',
            error: (extra && extra.error) || '',
            errordetail: (extra && extra.errordetail) || '',
            warnings: warnings,
            haswarnings: warnings.length > 0,
            reviewurl: this.reviewUrl,
        };
    };

    /**
     * Render initial list (all items queued).
     *
     * @returns {Promise}
     */
    DeployPage.prototype.renderInitialState = function() {
        const promises = this.payload.items.map(function(item, index) {
            return Templates.render(TEMPLATES.ITEM, this.itemContext(index, null));
        }.bind(this));

        return Promise.all(promises).then(function(htmls) {
            this.listNode.html(htmls.join(''));
            this.updateProgress();
            return null;
        }.bind(this));
    };

    /**
     * Re-render a single item with its current state.
     *
     * @param {Number} index
     * @param {Object|null} extra courseurl, error and warnings.
     * @returns {Promise<void>}
     */
    DeployPage.prototype.updateItem = function(index, extra) {
        return Templates.render(TEMPLATES.ITEM, this.itemContext(index, extra)).then(function(html) {
            const id = String(this.payload.items[index].id);
            this.listNode.children().filter(function() {
                return String($(this).data('id')) === id;
            }).replaceWith(html);
            return null;
        }.bind(this));
    };

    /**
     * How many courses are in each state.
     *
     * @returns {{pending: Number, progress: Number, completed: Number, error: Number}}
     */
    DeployPage.prototype.counts = function() {
        const out = {pending: 0, progress: 0, completed: 0, error: 0};
        this.states.forEach(function(state) {
            out[state]++;
        });
        return out;
    };

    /**
     * Title, breakdown and bar of the progress: created and failed, each with its colour.
     *
     * @returns {void}
     */
    DeployPage.prototype.updateProgress = function() {
        const c = this.counts();
        const done = c.completed + c.error;
        const total = this.total || 0;
        const percent = function(n) {
            return total ? (Math.round(n / total * 1000) / 10) + '%' : '0';
        };

        this.node.find(SELECTORS.PROGRESS_BAR).attr({'aria-valuemax': total, 'aria-valuenow': done});
        this.node.find(SELECTORS.PROGRESS_OK).css('width', percent(c.completed));
        this.node.find(SELECTORS.PROGRESS_ERROR).css('width', percent(c.error));

        // "1 created · 1 with an error · 1 being created · 1 queued": only the states that have a course.
        const parts = [
            [c.completed, c.completed === 1 ? 'deploy_count_created_one' : 'deploy_count_created'],
            [c.error, c.error === 1 ? 'deploy_count_error_one' : 'deploy_count_error'],
            [c.progress, 'deploy_count_progress'],
            [c.pending, 'deploy_count_pending'],
        ].filter(function(part) {
            return part[0] > 0;
        });
        const requests = [{key: 'deploy_progress', component: 'local_tresipuntmarket', param: {done: done, total: total}}]
            .concat(parts.map(function(part) {
                return {key: part[1], component: 'local_tresipuntmarket', param: part[0]};
            }));

        Str.get_strings(requests).then(function(texts) {
            this.node.find(SELECTORS.PROGRESS_TITLE).text(texts[0]);
            this.node.find(SELECTORS.PROGRESS_BREAKDOWN).text(texts.slice(1).join(' · '));
            return null;
        }.bind(this)).catch(Notification.exception);
    };

    /**
     * Creates the course at a position and moves on to the next one.
     *
     * @param {Number} index
     * @returns {void}
     */
    DeployPage.prototype.deployNext = function(index) {
        if (index >= this.payload.items.length) {
            this.maybeFinish();
            return;
        }

        this.deployOne(index).then(function() {
            this.deployNext(index + 1);
            return null;
        }.bind(this)).catch(Notification.exception);
    };

    /**
     * Creates one course and shows how it went.
     *
     * @param {Number} index
     * @returns {Promise}
     */
    DeployPage.prototype.deployOne = function(index) {
        const item = this.payload.items[index];
        let created = false;

        this.states[index] = 'progress';
        this.running++;
        this.updateProgress();

        // A row that fails to show "being created" must not stop the queue.
        return this.updateItem(index, null).catch(function() {
            return null;
        }).then(function() {
            return Ajax.call([{
                methodname: 'local_tresipuntmarket_content_deploy',
                args: {
                    catalogid: parseInt(this.catalogid, 10),
                    item: {
                        id: item.id,
                        categoryid: Number(item.categoryid),
                        type: item.type,
                        format: item.type === 'single' ? 'singleactivity' : item.format
                    },
                },
            }])[0];
        }.bind(this)).then(function(response) {
            if (!response || !response.success) {
                // Empty message: the catch below falls back to the localised generic deploy error.
                const failure = new Error(response && response.error ? response.error : '');
                failure.errorcode = response && response.errorcode ? String(response.errorcode) : '';
                throw failure;
            }

            created = true;
            this.states[index] = 'completed';
            // Returned so the counter moves on once the item shows its link.
            return this.updateItem(index, {
                courseurl: response.data && response.data.courseurl ? response.data.courseurl : '',
                warnings: response.data && Array.isArray(response.data.warnings) ? response.data.warnings : []
            });
        }.bind(this)).catch(function(e) {
            if (created) {
                // The course exists and only its row failed to render: showing an error
                // would invite creating it again.
                window.console.error(e);
                return null;
            }

            this.states[index] = 'error';
            const message = (e && (e.error || e.message)) ? String(e.error || e.message) : '';
            // Code and time of the failure, the line an administrator looks for in the error log.
            const when = new Date().toLocaleString(document.documentElement.lang || undefined,
                {dateStyle: 'short', timeStyle: 'short'});
            const detail = [e && e.errorcode ? String(e.errorcode) : '', when].filter(Boolean).join(' · ');
            const render = function(msg) {
                return this.updateItem(index, {error: msg, errordetail: detail}).catch(function() {
                    return null;
                });
            }.bind(this);

            if (message) {
                return render(message);
            }
            return Str.get_string('deploy_error_generic', 'local_tresipuntmarket')
                .then(render)
                .catch(function() {
                    return render('');
                });
        }.bind(this)).then(function() {
            this.running--;
            this.updateProgress();
            return null;
        }.bind(this));
    };

    /**
     * Retries a failed course from its error panel.
     *
     * @param {Event} e
     * @returns {void}
     */
    DeployPage.prototype.onRetry = function(e) {
        e.preventDefault();
        const id = String($(e.currentTarget).data('id'));
        const index = this.payload ? this.payload.items.findIndex(function(item) {
            return String(item.id) === id;
        }) : -1;

        if (index === -1 || this.states[index] !== 'error') {
            return;
        }

        window.addEventListener('beforeunload', this.leaveWarning);
        this.setFinished(false);
        this.deployOne(index).then(function() {
            // The retried course gets the keyboard back on its own row.
            this.listNode.children().eq(index).find('a, button').first().trigger('focus');
            this.maybeFinish();
            return null;
        }.bind(this)).catch(Notification.exception);
    };

    /**
     * Closes the deploy when nothing is queued nor being created.
     *
     * @returns {void}
     */
    DeployPage.prototype.maybeFinish = function() {
        const c = this.counts();
        if (c.pending || c.progress || this.running) {
            return;
        }
        this.finish(c);
    };

    /**
     * Heading and introduction of a running or a finished deploy.
     *
     * @param {Boolean} finished
     * @param {Object} [counts]
     * @returns {Promise}
     */
    DeployPage.prototype.setFinished = function(finished, counts) {
        let title = 'deploy_heading';
        if (finished) {
            title = counts.error ? 'deploy_heading_done_errors' : 'deploy_heading_done';
        }
        const intro = finished ? 'deploy_intro_done' : 'deploy_intro';

        return Str.get_strings([
            {key: title, component: 'local_tresipuntmarket'},
            {key: intro, component: 'local_tresipuntmarket'},
        ]).then(function(texts) {
            this.node.find(SELECTORS.TITLE).text(texts[0]);
            this.node.find(SELECTORS.INTRO).text(texts[1]);
            return null;
        }.bind(this)).catch(Notification.exception);
    };

    /**
     * Closes the deploy: summary, link to the category and no more leave warning.
     *
     * @param {Object} counts
     * @returns {void}
     */
    DeployPage.prototype.finish = function(counts) {
        window.removeEventListener('beforeunload', this.leaveWarning);
        this.setFinished(true, counts);

        const categoryid = this.payload.global && this.payload.global.categoryid;
        const strings = [
            {key: 'deploy_summary', component: 'local_tresipuntmarket', param: {ok: counts.completed, total: this.total}},
        ];
        if (counts.error) {
            strings.push({key: 'deploy_summary_errors', component: 'local_tresipuntmarket', param: counts.error});
        }

        if (categoryid) {
            this.node.find(SELECTORS.CATEGORY_LINK)
                .attr('href', M.cfg.wwwroot + '/course/index.php?categoryid=' + encodeURIComponent(categoryid))
                .removeClass('d-none');
        }

        Str.get_strings(strings).then(function(texts) {
            const summary = this.node.find(SELECTORS.SUMMARY).empty();
            if (!counts.error) {
                // All created: the progress bar and the list already show it, so only screen readers hear it.
                summary.append($('<p class="sr-only visually-hidden" role="status"></p>').text(texts[0]));
                return null;
            }

            summary.append($('<div class="tpm-alert tpm-alert--warning" role="status"></div>')
                .append($('<p class="tpm-alert__text"></p>').text(texts[0]))
                .append($('<p class="tpm-alert__text"></p>').text(texts[1])));
            return null;
        }.bind(this)).catch(Notification.exception);
    };

    return {
        /**
         * Initialise module.
         *
         * @param {string} region
         * @returns {DeployPage}
         */
        init: function(region) {
            return new DeployPage(region);
        },
    };
});
