/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 *  @package   jchoptimize/core
 *  @author    Samuel Marshall <samuel@jch-optimize.net>
 *  @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 *  @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

/**
 * Drives an AI-assisted optimization run one step at a time against the
 * Admin\Ajax\OptimizationRun step endpoint (see core's AGENTS.md,
 * "Optimization Run Step Engine"). This file is platform-neutral - each
 * platform provides `window.jchOptimizationRunConfig` (see below) and
 * mounts a single container element with a `data-jch-optimization-run` id;
 * everything else (the endpoint URL shape, the nonce) is configuration, not
 * something this file special-cases per platform.
 *
 * The container is the dashboard card, which only shows a one-line summary and a button. The panel itself works in a
 * Bootstrap modal of a fixed height whose body scrolls, following the bottom while a run the admin started goes on: the panel
 * changes height a lot from stage to stage, and in the card it pushed the rest of the dashboard around.
 *
 * window.jchOptimizationRunConfig = {
 *     ajaxUrl: string,          // the full step-endpoint URL, e.g.
 *                               // "…/index.php?option=com_jchoptimize&task=ajax.optimizationrun"
 *                               // or "…/admin-ajax.php?action=jch_optimization_run"
 *     extraParams: object,      // sent with every call, e.g. WordPress's nonce field
 *     mountId: string,          // the container element's id
 *     modalParentId: string,    // optional: the element the modal is added to (default the body), e.g. the
 *                               // wrapper WordPress's admin UI scopes Bootstrap's CSS to
 *     defaultBaselineUrl: string,
 *     dashboardRefresh: string[], // optional: CSS selectors of the dashboard's parts that show the site's settings
 *                               // (switches, mode, notifications), brought up to date after a run changes them (see
 *                               // refreshDashboard())
 *     i18n: object,             // a handful of translated strings, see render() below
 * }
 */

const POLL_MIN_MS = 3000;

const TERMINAL_ACTIONS = ['done', 'review', 'cancelled'];

// The steps that change what the site has saved (its settings, its mode, its page cache, its optimized images), so
// that the dashboard behind the panel no longer shows the site as it is (see refreshDashboard()).
const SITE_CHANGING_STEPS = ['apply_preview', 'optimize_images', 'persist', 'rollback', 'set_development', 'cancel'];

// Told to the page once refreshDashboard() has brought the dashboard up to date; `detail.elements` are the parts whose
// content was replaced, for the platform's script to set up again (popovers, cache sizes).
const DASHBOARD_REFRESHED_EVENT = 'jch-optimize:dashboard-refreshed';

// The answers of a web server or proxy that gave up waiting for the site, rather than the site failing: 504, and
// Cloudflare's 522 and 524.
const GATEWAY_TIMEOUTS = [504, 522, 524];

// A step whose answer never arrived (a gateway such as Cloudflare gives up after 100 seconds, while the service goes on
// with the step) is picked up again by itself, as Continue would (recover()): the run is read again and driven from
// where it is. The panel stops and says so only after this many recoveries in a row that found the run where it was,
// or once the service has been out of reach this long.
const RECOVERIES_WITHOUT_PROGRESS = 3;
const RECOVERY_GIVE_UP_MS = 5 * 60 * 1000;
const RECOVERY_WAIT_MS = 5000;

// How close to the bottom (px) the modal body must be for new content to keep it scrolled to the bottom.
const FOLLOW_SLACK_PX = 32;

// How often the run's progress feed is asked for what's new, alongside the steps (which can each wait minutes on the
// AI). The service allows a site 60 requests a minute; the steps' own polls take about 20 of them.
const FEED_POLL_MS = 4000;

function config() {
    return window.jchOptimizationRunConfig || {};
}

function t(key, fallback) {
    return (config().i18n && config().i18n[key]) || fallback;
}

async function callStep(step, extra = {}) {
    const cfg = config();
    const body = new URLSearchParams({ ...cfg.extraParams, step, ...extra });

    let response;
    let text;

    try {
        response = await fetch(cfg.ajaxUrl, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body,
            credentials: 'same-origin',
        });
        text = await response.text();
    } catch {
        // The request never got an answer: the connection dropped, or the browser is offline.
        throw transientError();
    }

    let decoded;

    try {
        decoded = JSON.parse(text);
    } catch {
        throw notStepAnswer(response);
    }

    // WordPress's admin-ajax.php answers `0` or `-1` itself, not a JSON object, when the login has ended or the nonce
    // has expired: the step endpoint never ran either.
    if (decoded === null || typeof decoded !== 'object') {
        throw response.status >= 500 ? notStepAnswer(response) : sessionError();
    }

    // decoded.success is the Ajax transport's own envelope (Core\Admin\Json) - false only when the
    // PHP handler itself threw. decoded.data is the analysis service's response, which has its own,
    // separate success flag; a hard failure there (no run to fall back on, e.g. enrollment conflict)
    // is surfaced the same way.
    if (decoded.success === false) {
        throw new Error(decoded.message || t('unknownError', 'Something went wrong.'));
    }

    const payload = decoded.data ?? decoded;

    // A real, non-recoverable failure here (a provider error, a state conflict) still carries the
    // run for context - e.g. so its current state stays visible - but that must never be read as
    // "this call succeeded, keep going." Treating success:false as non-fatal just because a `run`
    // happened to be attached caused driveLoop() to read the reverted state (next_action still
    // 'plan') and immediately retry with no backoff, hammering the endpoint until the rate limiter
    // caught it - the actual failure (e.g. "no remaining credit") was never shown at all.
    if (payload && payload.success === false) {
        const error = new Error(payload.message || t('unknownError', 'Something went wrong.'));
        error.run = payload.run ?? null;
        // Licensing and enrollment refusals carry a stable reason and where the customer manages their licenses
        error.code = typeof payload.error === 'string' ? payload.error : null;
        error.accountUrl = safeUrl(payload.account_url);
        error.details = payload.details && typeof payload.details === 'object' ? payload.details : {};
        throw error;
    }

    // A refusal from the analysis service always carries success: false (above). An HTTP error without one is a gateway
    // in front of the service giving up, such as a 504 while a `plan` step's AI call was still running (2026-10-29): the
    // run went on there and was waiting for the next step. Taking that empty answer for the run blanked the panel.
    if (payload && typeof payload.http_status === 'number' && payload.http_status >= 400) {
        throw transientError();
    }

    return payload;
}

/**
 * A page instead of the step endpoint's answer. A timeout (a 504 while a step was still working) is the connection's
 * failure; any other server error is the site's PHP stopping partway, which happened on a site whose memory limit an
 * image step went over (2026-11-13) and was reported as a timeout. A page sent as a success is the admin answering
 * itself: its login has ended, or it wants the login confirmed again. On www.jch-optimize.net (2026-11-27) the
 * administrator added a two-factor method in another tab partway through a run, Joomla answered every later step with
 * its two-factor page (HTTP 200), and the panel said the server couldn't be reached, though nothing had gone to the
 * service at all.
 */
function notStepAnswer(response) {
    if (response.status >= 500 && !GATEWAY_TIMEOUTS.includes(response.status)) {
        return siteError(response.status);
    }

    return response.ok ? sessionError() : transientError();
}

/** The admin's login has ended or must be confirmed again: the run is where it was, and Continue goes on once it is. */
function sessionError() {
    const error = new Error(t('sessionError', 'Your site asked for your login again instead of running this step, so the run is waiting where it was. Reload this page and log in, or confirm your login (such as with a two-factor code) if asked. Then open this window again and click Continue.'));
    error.transient = true;
    error.session = true;

    return error;
}

/** A failure of the connection, not of the run: the run may well have gone on, so the panel offers to continue it. */
function transientError() {
    const error = new Error(t('transientError', 'The server took too long to answer, or couldn’t be reached. The run may still be going: Continue picks it up where it is.'));
    error.transient = true;
    // The connection's failure, not the site's or its login's: the panel picks the run up again by itself (recover()).
    error.connection = true;

    return error;
}

/** The service out of reach for minutes, after the panel tried to pick the run up by itself. */
function unreachableError() {
    const error = new Error(t('unreachableError', 'Your site couldn’t reach the optimization service for several minutes. The run is safe where it is: Continue picks it up once the connection is back.'));
    error.transient = true;

    return error;
}

/** What says a run has moved: its state, step, attempt, investigation round and message. */
function runFingerprint(run) {
    const progress = (run && run.progress) || {};

    return JSON.stringify([run && run.state, run && run.next_action, progress.stage, progress.correction_attempt, (progress.investigation || {}).round, run && run.status_message]);
}

/**
 * The site's own server failed while running a step, so the step didn't finish there. The run is where it was on the
 * analysis service, and the panel offers to continue it; the reason is in the site's PHP error log.
 */
function siteError(status) {
    const error = new Error(t('siteError', 'Your site’s server reported an error while running this step (HTTP %s). This usually means PHP ran out of memory or time; your site’s PHP error log has the reason. The run is still there: Continue picks it up where it is.')
        .replace('%s', String(status)));
    error.transient = true;

    return error;
}

class OptimizationRunPanel {
    constructor(card, modal) {
        this.card = card;
        this.modal = modal;
        this.body = modal.querySelector('.modal-body');
        this.root = modal.querySelector('.jch-optimization-run__content');
        this.footer = modal.querySelector('.modal-footer');
        this.run = null;
        this.stopped = false;
        // The failure shown under a run that stopped partway, while the key form is open over it (see editAi()).
        this.stepError = null;
        this.pollTimer = null;
        // Whether the AI provider/key form is open over an already-configured panel (see renderIdle()).
        this.editingAi = false;
        // A one-shot confirmation shown above the idle form, then cleared.
        this.idleNotice = null;
        // Whether the panel last showed a failure, for the card's summary.
        this.failed = false;
        // Whether new content scrolls the modal body to the bottom: from when the admin starts or resumes a run, or
        // scrolls to the bottom themselves, until they scroll up to read something. Never on opening the window, which
        // shows the top: where the run is, or the outcome and report of the last one (developer's request, 2026-11-23).
        this.followBottom = false;
        // The run's progress feed (see startFeed()): one element for the run's lifetime, kept across renders.
        this.feed = null;
        this.feedRunId = null;
        this.feedAfter = 0;
        this.feedTimer = null;
        // The run whose feed was folded away when it ended (see renderRun()).
        this.feedFoldedFor = null;
        // The run and summary state last brought into view at the top (see renderRun()).
        this.reportShownFor = null;
        // The run whose summary request got no answer the panel could read, and the service still had it pending after
        // the panel had looked again for a while (see summarize()): its report offers to write it again.
        this.summaryLostFor = null;
        // Whether the panel has asked for the site's latest run since the page loaded (see showLatestFinished()).
        this.latestAsked = false;
        this.endedUnseenNotice = false;
        // Whether a step changed what the site has saved since the dashboard was last drawn (see refreshDashboard()).
        this.dashboardStale = false;

        this.card.innerHTML = `
            <p class="jch-optimization-run__summary d-flex align-items-center gap-2">
                <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                <span class="jch-optimization-run__summary-text"></span>
            </p>
            <button type="button" class="jch-optimization-run__open btn btn-primary button button-primary"></button>
        `;
        this.card.querySelector('.jch-optimization-run__open').addEventListener('click', () => this.open());

        this.body.addEventListener('scroll', () => {
            this.followBottom = this.body.scrollHeight - this.body.scrollTop - this.body.clientHeight <= FOLLOW_SLACK_PX;
        });
        // The window opens at the top, whatever it followed before it was closed.
        this.modal.addEventListener('show.bs.modal', () => {
            this.followBottom = false;
            this.body.scrollTop = 0;
        });
        // Once it has a height again too, in case the browser kept the body's old position while it was hidden.
        this.modal.addEventListener('shown.bs.modal', () => {
            if (!this.followBottom) {
                this.body.scrollTop = 0;
            }
        });
        // Closed partway through a run, the dashboard comes back into view: show it what the run has changed so far.
        this.modal.addEventListener('hidden.bs.modal', () => this.refreshDashboard());
        // Every render goes through the content's DOM, so this one observer keeps the card and the scroll in step.
        new MutationObserver(() => {
            this.renderSummary();
            this.scrollToBottom();
        }).observe(this.root, { childList: true, subtree: true, characterData: true });
    }

    open() {
        window.bootstrap.Modal.getOrCreateInstance(this.modal, { backdrop: 'static' }).show();

        if (!this.run && !this.latestAsked) {
            this.showLatestFinished();
        }
    }

    /**
     * A run that ended while no tab drove it (abandoned, then ended by the service) or before its summary was asked
     * for: shown once the panel opens, and its summary asked for. Asking also files it in the site's run history (the
     * Ajax step saves any run that carries its report). Asked once per page load; a run this tab is showing wins.
     */
    async showLatestFinished() {
        this.latestAsked = true;
        let latest;

        try {
            latest = await callStep('latest');
        } catch {
            return;
        }

        const run = latest && (latest.run ?? null);

        if (this.run || !run || !run.run_id) {
            return;
        }

        // A run still going that no tab here is driving (the page was reloaded, or the window closed with the browser):
        // shown where it is, with Continue, instead of the start form. Not driven by itself, since another tab may
        // still be driving it. On www.jch-optimize.net (2026-11-27) the start form offered Start for a run waiting in
        // fine tuning; Start resumed it, but didn't say it would.
        if (!TERMINAL_ACTIONS.includes(run.next_action)) {
            this.run = run;
            this.waitingNotice = true;
            this.stopped = true;
            this.renderRun();

            return;
        }

        if (!run.summary || run.summary.state !== 'pending') {
            return;
        }

        this.run = run;
        this.endedUnseenNotice = true;
        this.stopped = false;
        this.driveLoop();
    }

    scrollToBottom() {
        if (this.followBottom) {
            this.body.scrollTop = this.body.scrollHeight;
        }
    }

    /**
     * Brings the dashboard behind the panel up to date once a run has changed what the site has saved, so its switches
     * don't show the settings from before the run until the page is reloaded (developer's request, 2026-11-16). Asked
     * for when a run ends and when the window closes; it does nothing unless a step has changed the site since.
     */
    refreshDashboard() {
        if (!this.dashboardStale) {
            return;
        }

        this.dashboardStale = false;

        refreshDashboard().catch(() => {
            // The dashboard is as it was: try again the next time the window closes.
            this.dashboardStale = true;
        });
    }

    /**
     * The run's controls stay in the modal's footer, in view however long the content above them grows. Close is
     * always there, as the header's X is: it only hides the window, and a run carries on (the card shows where it
     * is). It sits apart from "Cancel run", which stops the run.
     */
    setActions(buttons) {
        const close = button(t('close', 'Close'), 'jch-optimization-run__close btn btn-secondary button', () => {});
        close.setAttribute('data-bs-dismiss', 'modal');
        this.footer.replaceChildren(close, ...buttons);
        this.footer.classList.remove('d-none');
    }

    /** The card's one line about where things stand, and what its button opens. */
    renderSummary() {
        const run = this.run;
        let text;
        let label = t('open', 'Open');
        let busy = false;

        if (this.failed) {
            text = run
                ? t('summaryRunFailed', 'The run stopped with an error. Open it to see why.')
                : t('summaryFailed', 'Something went wrong. Open the panel to see why.');
        } else if (run) {
            const progress = run.progress || {};
            label = t('showRun', 'Show the run');

            if (run.next_action === 'wait_for_site_fix') {
                text = t('summaryPaused', 'The run is paused until an issue on your site is fixed.');
            } else if (run.next_action === 'fix_pagespeed_key') {
                text = t('summaryPausedPagespeed', 'The run is paused: Google stopped answering its PageSpeed Insights key.');
            } else if (TERMINAL_ACTIONS.includes(run.next_action) && summaryPending(run)) {
                busy = true;
                text = t('summaryStageSummary', 'Run in progress: stage %p of %t, writing the summary.').replace('%p', String(progress.stage_position)).replace('%t', String(progress.stages_total));
            } else if (TERMINAL_ACTIONS.includes(run.next_action)) {
                text = t('summaryFinished', 'Last run: %s.').replace('%s', outcomeLabel((run.result && run.result.outcome) || run.state));
            } else {
                busy = true;
                const name = stageName(progress.stage);
                text = progress.stages_total
                    ? (name ? t('summaryStageNamed', 'Run in progress: stage %p of %t (%s).').replace('%s', name) : t('summaryStage', 'Run in progress: stage %p of %t.'))
                        .replace('%p', String(progress.stage_position)).replace('%t', String(progress.stages_total))
                    : t('summaryRunning', 'Run in progress.');
            }
        } else if (!this.status) {
            busy = true;
            text = t('loading', 'Loading…');
        } else if (!this.status.enrolled) {
            text = t('notEnrolled', 'This site is not yet enrolled for AI-assisted optimization.');
            label = t('setUp', 'Set up');
        } else if (!this.status.ai_configured) {
            text = t('summaryNeedsAi', 'Add your AI provider and AI API key to start optimizing.');
            label = t('setUp', 'Set up');
        } else if (debugOutput(this.status).length) {
            text = t('summaryDebugOn', 'Turn off your site’s debug mode to start a run.');
            label = t('open', 'Open');
        } else if (this.status.development_mode) {
            text = t('summaryDevelopmentMode', 'Switch JCH Optimize to Production mode to start a run.');
            label = t('open', 'Open');
        } else {
            text = t('summaryReady', 'Choose a page and start a run.');
            label = t('startRun', 'Start optimization run');
        }

        this.card.querySelector('.jch-optimization-run__summary .spinner-border').classList.toggle('d-none', !busy);
        this.card.querySelector('.jch-optimization-run__summary-text').textContent = text;
        this.card.querySelector('.jch-optimization-run__open').textContent = label;
    }

    async init() {
        this.renderLoading();
        // The service says, with what to expect from a run, whether a run needs the site's own PageSpeed key (in
        // production it does; the development host shares its own). Asked alongside the local status, so the forms
        // know before the owner fills them in; a service that can't be reached says nothing, and refuses a start
        // without a key itself (`pagespeed_key_required`).
        const service = callStep('expectations').catch(() => null);

        try {
            const status = await callStep('status');
            this.status = status;
        } catch (e) {
            this.renderError(e);
            return;
        }

        this.takeService(await service);

        // The site's latest run may have been shown while this was waiting (showLatestFinished())
        if (!this.run) {
            this.renderIdle();
        }
    }

    /** What the service's `expectations` step said: kept for the start form, and whether a PageSpeed key is required. */
    takeService(response) {
        this.service = response && typeof response === 'object' ? response : null;
        this.serviceFresh = this.service !== null;

        if (this.service && typeof this.service.pagespeed_key_required === 'boolean') {
            this.pagespeedRequired = this.service.pagespeed_key_required;
        }
    }

    /** A run can't start yet: the service requires the site's own PageSpeed key, and none is saved. */
    needsPagespeedKey() {
        return this.pagespeedRequired === true && !(this.status && this.status.pagespeed_configured === true);
    }

    /** Asked in the panel, not with a browser dialog: what disconnecting does, and a way back. */
    renderDisconnect() {
        this.setActions([]);
        this.root.innerHTML = `
            <div class="jch-optimization-run__disconnect-confirm alert alert-warning">
                <p class="mb-2">${t('disconnectIntro', 'Disconnecting removes this site’s enrollment from JCH Optimize here. Your AI provider and PageSpeed keys are kept, and so are the settings earlier runs applied. To run again, enroll the site again. To move your AI Optimization license to another site, release this one from your account.')}</p>
                <div class="d-flex align-items-center flex-wrap gap-3">
                    <button type="button" class="jch-optimization-run__disconnect-yes btn btn-danger button">${t('disconnect', 'Disconnect this site')}</button>
                    <button type="button" class="jch-optimization-run__disconnect-no btn btn-link button-link p-0">${t('cancel', 'Cancel')}</button>
                </div>
            </div>
        `;
        this.root.querySelector('.jch-optimization-run__disconnect-yes').addEventListener('click', () => this.disconnect());
        this.root.querySelector('.jch-optimization-run__disconnect-no').addEventListener('click', () => this.renderIdle());
    }

    async disconnect() {
        this.renderLoading();

        try {
            await callStep('disconnect');
            this.status = await callStep('status');
        } catch (e) {
            this.renderError(e);
            return;
        }

        this.run = null;
        this.renderIdle();
    }

    async enroll() {
        this.renderLoading();

        try {
            await callStep('enroll');
            this.status = await callStep('status');
        } catch (e) {
            this.renderError(e);
            return;
        }

        this.renderIdle();
    }

    /**
     * The key is checked with the AI provider before it is saved, with the form left as it is: a key the provider
     * refuses is explained there, and the admin can correct it without typing it all again.
     */
    async saveConfiguration(provider, apiKey, pagespeedKey = '', removePagespeedKey = false) {
        const save = this.root.querySelector('.jch-optimization-run__save-config');
        const formError = this.root.querySelector('.jch-optimization-run__form-error');
        let result;

        save.disabled = true;
        formError.className = 'jch-optimization-run__form-error alert alert-info';
        formError.textContent = t('aiChecking', 'Checking the key with your AI provider…');

        try {
            result = await callStep('configure', {
                ai_provider: provider,
                ai_api_key: apiKey,
                pagespeed_api_key: pagespeedKey,
                remove_pagespeed_key: removePagespeedKey ? '1' : '0',
            });
        } catch (e) {
            if (isAiKeyRefusal(e)) {
                save.disabled = false;
                formError.className = 'jch-optimization-run__form-error alert alert-danger';
                formError.textContent = refusalMessage(e);
                return;
            }

            this.renderError(e);
            return;
        }

        try {
            this.status = await callStep('status');
        } catch (e) {
            this.renderError(e);
            return;
        }

        this.editingAi = false;

        // Changed for a run that stopped on its key or account: that run goes on with the new key
        if (this.liveRun()) {
            this.continueRun();
            return;
        }

        this.idleNotice = result && result.key_check === 'accepted'
            ? { kind: 'success', text: t('aiSavedAccepted', 'AI provider settings saved. Your AI provider accepted the key.') }
            : { kind: 'warning', text: t('aiSavedNotChecked', 'AI provider settings saved, but the key couldn’t be checked just now. It will be checked again when a run starts.') };
        this.renderIdle();
    }

    /**
     * @param {string} continueRun The id of an earlier run that ended below the target without the Advanced Features:
     * the new run carries on from it, from Reduce Unused CSS, on the settings the site has, instead of starting over.
     */
    async startRun(baselineUrl, hasJourneyCoverage, keepSettings, continueRun = '') {
        this.stopped = false;
        this.followBottom = true;
        this.renderLoading();

        try {
            const result = await callStep('start', {
                baseline_url: baselineUrl,
                has_journey_coverage: hasJourneyCoverage ? '1' : '0',
                keep_settings: keepSettings ? '1' : '0',
                ...(continueRun ? { continue_run: continueRun } : {}),
            });
            this.run = result.run ?? result;
            // The site already had an active run; the step endpoint resumed it instead of
            // erroring, since a fresh "start" click has nothing else useful to do with it.
            this.resumedNotice = result.resumed === true;
        } catch (e) {
            this.renderError(e);
            return;
        }

        this.driveLoop();
    }

    async cancel() {
        if (!this.run) {
            return;
        }

        this.stopped = true;
        this.dashboardStale = true;

        try {
            this.run = (await callStep('cancel', { run_id: this.run.run_id })).run ?? this.run;
        } catch (e) {
            this.handleStepError(e);
            return;
        }

        this.renderRun();
    }

    /**
     * The owner fixed the site issue the run paused for: the service checks the original page again and goes on. Or the
     * owner saw to the run's PageSpeed key (`fix_pagespeed_key`), with a key of the site's own to save first when they
     * typed one: the step it couldn't measure is measured again.
     */
    async resume(pagespeedKey = '') {
        if (!this.run) {
            return;
        }

        this.stopped = false;
        this.followBottom = true;

        try {
            this.run = (await callStep('resume', { run_id: this.run.run_id, ...(pagespeedKey ? { pagespeed_api_key: pagespeedKey } : {}) })).run ?? this.run;
        } catch (e) {
            this.handleStepError(e);
            return;
        }

        if (pagespeedKey && this.status) {
            this.status.pagespeed_configured = true;
        }

        this.driveLoop();
    }

    /** The key typed in the paused run's PageSpeed form, checked as the AI provider form checks it; null if it can't be a key. */
    pausedPagespeedKey() {
        const input = this.root.querySelector('.jch-optimization-run__paused-pagespeed-key');
        const error = this.root.querySelector('.jch-optimization-run__paused-pagespeed-error');
        const key = input ? input.value.trim() : '';

        if (key !== '' && !/^[A-Za-z0-9_-]{20,128}$/.test(key)) {
            if (error) {
                error.textContent = t('pagespeedKeyInvalid', 'That PageSpeed Insights key doesn’t look like a Google API key. Copy it again from the Google Cloud console.');
            }

            return null;
        }

        return key;
    }

    /** Repeatedly acts on `next_action` until the run reaches a terminal state or is cancelled locally. */
    async driveLoop() {
        if (this.stopped || !this.run) {
            return;
        }

        this.renderRun();
        const action = this.run.next_action;
        const runId = this.run.run_id;

        try {
            if (action === 'wait') {
                // A plan request holds the run for longer than any request can live: its process was stopped (PHP's
                // time limit, a restart), and a new plan request takes the run over (the service decides).
                const planning = (this.run.progress || {}).planning;

                if (planning && planning.for_seconds >= planning.taken_over_after_seconds) {
                    const result = await callStep('plan', { run_id: runId });
                    this.run = result.run ?? result;
                    this.recovery = null;
                    this.driveLoop();
                    return;
                }

                const delayMs = Math.max(POLL_MIN_MS, (this.run.poll_after_seconds || 3) * 1000);
                this.pollTimer = window.setTimeout(() => this.pollAndContinue(runId), delayMs);
                return;
            }

            if (['plan', 'apply_preview', 'optimize_images', 'persist', 'rollback', 'set_development'].includes(action)) {
                if (action === 'plan') {
                    // The AI provider call behind this step can legitimately take up to ~2
                    // minutes (connect/request timeout plus one retry - see the analysis
                    // service's AGENTS.md). Say so here, next to the run's own state/progress
                    // rendered above, so nobody reloads and re-clicks "Start" thinking it's stuck
                    // - that's exactly what exhausted the AI-planner rate limit in testing.
                    const investigation = (this.run.progress || {}).investigation;
                    this.appendBusyNotice(investigation
                        ? t('planBusyRound', 'Asking the AI planner for round %r of up to %m of its investigation - this can take up to two minutes. Please don’t close or reload this page.')
                            .replace('%r', String(investigation.round + 1)).replace('%m', String(investigation.rounds_max))
                        : t('planBusy', 'Asking the AI planner for the next step - this can take up to two minutes. Please don’t close or reload this page.'));
                }

                if (action === 'optimize_images') {
                    // Up to a minute of image optimization per step, through the plugin's own Optimize Images.
                    this.appendBusyNotice(t('imagesBusy', 'Optimizing the page’s images - each step takes up to a minute. Please don’t close or reload this page.'));
                }

                // Marked before the step, not after: one that fails partway may have saved something all the same.
                this.dashboardStale = this.dashboardStale || SITE_CHANGING_STEPS.includes(action);

                const result = await callStep(action, { run_id: runId });
                this.run = result.run ?? result;
                this.recovery = null;
                this.driveLoop();
                return;
            }

            // A finished run's summary, written by the site's AI on its key: asked for once, when the run's poll says it
            // is pending. The report stands without it, so a failure here is shown with the report, not as an error.
            if (TERMINAL_ACTIONS.includes(action) && summaryPending(this.run) && this.summaryAskedFor !== runId) {
                await this.summarize(runId);
                return;
            }

            // done / review / cancelled, or paused (wait_for_site_fix, fix_pagespeed_key) until the owner resumes:
            // nothing further to do automatically.
            this.renderRun();
        } catch (e) {
            if (e.connection && this.run && this.run.run_id) {
                this.recover(runId);
                return;
            }

            this.handleStepError(e);
        }
    }

    /**
     * A step's answer never arrived: on seenearme (2026-11-30) Cloudflare gave up on a `plan` step after 100 seconds,
     * while the service took 105 to finish it, and the panel stopped with an error though the run had gone on. The run
     * is read again and driven from where it is, as Continue does: on to its next step if it moved, waiting while the
     * service still works on it, the step again if it never reached the service. Only recoveries in a row that find the
     * run where it was, or the service out of reach for minutes, stop the panel with the error.
     */
    async recover(runId) {
        const fingerprint = runFingerprint(this.run);

        if (this.recovery && this.recovery.fingerprint === fingerprint) {
            this.recovery.still++;
        } else {
            this.recovery = { fingerprint, still: 0 };
        }

        if (this.recovery.still >= RECOVERIES_WITHOUT_PROGRESS) {
            this.recovery = null;
            this.handleStepError(transientError());
            return;
        }

        this.renderRun();
        this.appendBusyNotice(t('recovering', 'The connection to your site was cut off before this step answered (a server or proxy time limit). The run carries on: checking where it is now…'));
        const since = Date.now();

        while (!this.stopped) {
            await new Promise((resolve) => window.setTimeout(resolve, RECOVERY_WAIT_MS));

            if (this.stopped) {
                return;
            }

            try {
                const result = await callStep('show', { run_id: runId });
                this.run = result.run ?? result;
                break;
            } catch (e) {
                if (!e.connection) {
                    this.handleStepError(e);
                    return;
                }

                if (Date.now() - since > RECOVERY_GIVE_UP_MS) {
                    this.recovery = null;
                    this.handleStepError(unreachableError());
                    return;
                }
            }
        }

        if (!this.stopped) {
            this.driveLoop();
        }
    }

    /** Asks for the run's summary in the admin's language, then shows the run with it (or with why it is missing). */
    async summarize(runId) {
        this.summaryAskedFor = runId;
        this.summaryLostFor = null;
        this.renderRun();
        this.appendBusyNotice(t('summaryBusy', 'Writing the run’s summary with your AI provider - this can take a minute.'));

        try {
            const result = await callStep('summarize', { run_id: runId, language: adminLanguage() });
            this.run = result.run ?? result;
        } catch (e) {
            if (e.run) {
                this.run = e.run;
            } else {
                // No answer the panel could read (a dropped connection, a gateway's or the site's own time limit): the
                // service may well have written it. On seenearme's run c08219df it was written in 67 seconds and the
                // panel showed the summary as the step still to come until it was reloaded (2026-11-30). The run is
                // read again until the summary is no longer pending, as recover() does for a step.
                await this.awaitSummary(runId);
            }
        }

        this.renderRun();
    }

    /**
     * Reads the run again every few seconds (RECOVERY_WAIT_MS) until its summary is no longer pending, for about as long
     * as a step's recovery waits (RECOVERY_GIVE_UP_MS). Still pending then, or unreadable, the report offers to write it again.
     */
    async awaitSummary(runId) {
        for (let attempt = 0; attempt < RECOVERY_GIVE_UP_MS / RECOVERY_WAIT_MS && !this.stopped; attempt++) {
            await new Promise((resolve) => window.setTimeout(resolve, RECOVERY_WAIT_MS));

            if (this.stopped) {
                return;
            }

            try {
                const result = await callStep('show', { run_id: runId });
                this.run = result.run ?? result;
            } catch (e) {
                if (!e.connection) {
                    break;
                }

                continue;
            }

            if (!this.run || !summaryPending(this.run)) {
                return;
            }
        }

        this.summaryLostFor = runId;
    }

    async pollAndContinue(runId) {
        if (this.stopped) {
            return;
        }

        try {
            const result = await callStep('show', { run_id: runId });
            this.run = result.run ?? result;
        } catch (e) {
            if (e.connection && this.run && this.run.run_id) {
                this.recover(runId);
                return;
            }

            this.handleStepError(e);
            return;
        }

        this.driveLoop();
    }

    /**
     * A step failure never retries itself (that's the whole fix - see callStep()'s own comment):
     * this always stops the loop. A connection's failure is picked up again first (recover()), which drives the run
     * from its state as the service has it, and comes here only when that finds no progress. When the failure carried the run's current state, that's shown
     * alongside the error rather than losing it, since the run is often still perfectly healthy
     * (e.g. still `ready`, waiting on the next attempt) - only this one step attempt failed.
     */
    handleStepError(e) {
        // The last state the panel saw, with a way to continue from wherever the run is now.
        if (e.transient && this.run && this.run.run_id) {
            this.renderRun();
            this.appendErrorNotice(e);
            return;
        }

        if (e.run) {
            this.run = e.run;
            this.renderRun();
            this.appendErrorNotice(e);
            return;
        }

        this.renderError(e);
    }

    /** A run that hasn't finished: a failed step left it where it was, so it can go on from there. */
    liveRun() {
        return Boolean(this.run && this.run.run_id && !TERMINAL_ACTIONS.includes(this.run.next_action));
    }

    /** Picks the run up where it is now, after a failed step (the connection, or the AI account once it is fixed). */
    continueRun() {
        this.recovery = null;
        this.waitingNotice = false;
        this.stopped = false;
        this.stepError = null;
        this.renderRun();
        this.pollAndContinue(this.run.run_id);
    }

    /**
     * `message` is phase-specific (see driveLoop()) because a plain "Loading…" invites exactly
     * the mistake that tripped the AI-planner rate limit in testing: a `plan` call can legitimately
     * sit for up to ~2 minutes (the provider's own timeout/retry budget - see the analysis
     * service's AGENTS.md, "AnthropicOptimizationPlannerProvider"), and with no indication of that,
     * a reasonable admin reloads and clicks "Start" again, which is itself a real, budgeted call.
     */
    renderLoading(message) {
        this.failed = false;
        this.setActions([]);
        this.root.innerHTML = `
            <div class="jch-optimization-run__status d-flex align-items-center gap-2 text-muted">
                <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                <span>${escapeHtml(message || t('loading', 'Loading…'))}</span>
            </div>
        `;
    }

    /** `error` is an Error from callStep() (with a refusal's code, account link and details when there is one) or a message. */
    renderError(error) {
        this.failed = true;
        // A run still going can still be stopped: a step that fails each time it is continued must not leave it stuck
        this.setActions(this.liveRun()
            ? [button(t('cancelRun', 'Cancel run'), 'jch-optimization-run__cancel btn btn-danger button', () => this.cancel())]
            : []);
        this.root.innerHTML = '';
        this.root.appendChild(this.errorNotice(error, 'mb-0'));
    }

    /**
     * A failure explained for the admin: licensing and enrollment refusals get their own wording, a link to where
     * the customer manages their licenses, and a way forward - enroll again when the service asks for it, otherwise
     * try again (after, say, releasing the license from another site).
     */
    errorNotice(error, spacing) {
        const notice = document.createElement('div');
        notice.className = `jch-optimization-run__error alert alert-danger ${spacing}`;

        const message = document.createElement('p');
        message.className = 'mb-2';
        message.textContent = refusalMessage(error);
        notice.appendChild(message);

        const code = typeof error === 'object' ? error.code : null;

        // Every step would get the login page too until the login is done again, which this page can't do itself
        if (typeof error === 'object' && error.session) {
            notice.appendChild(button(t('reloadPage', 'Reload this page'), 'btn btn-outline-secondary button', () => window.location.reload()));

            return notice;
        }

        if (typeof error === 'object' && error.transient) {
            notice.appendChild(button(
                this.run && this.run.run_id ? t('continueRun', 'Continue') : t('tryAgain', 'Try again'),
                'btn btn-outline-secondary button',
                () => {
                    if (!this.run || !this.run.run_id) {
                        this.init();
                        return;
                    }

                    this.continueRun();
                },
            ));

            return notice;
        }

        // A step failed on a run that is still going (the service put it back where it was): it can go on from there
        const live = this.liveRun();

        if (!code && !live) {
            message.className = 'mb-0';
            return notice;
        }

        const actions = document.createElement('div');
        actions.className = 'd-flex align-items-center flex-wrap gap-3';
        const continueButton = (className) => button(t('continueRun', 'Continue'), className, () => this.continueRun());

        // A site whose activation is gone (never linked, released, deleted) can only claim one again by enrolling, as can
        // one whose enrollment the service doesn't know (made with another service)
        if (['license_required', 'license_released', 'license_not_found', 'site_auth_failed'].includes(code)) {
            actions.appendChild(button(t('enrollAgain', 'Enroll this site again'), 'btn btn-primary button button-primary', () => this.enroll()));
        } else if (code === 'pagespeed_key_required') {
            // A start the service refused without the site's own key: the form asks for it from now on
            this.pagespeedRequired = true;
            actions.appendChild(button(t('pagespeedAdd', 'Add your PageSpeed key'), 'btn btn-primary button button-primary', () => this.editAi()));
        } else if (isAiKeyRefusal(error)) {
            // As a run starts, or partway through one (the account ran out of credit, the key was revoked): another
            // key, or credit, then start again or go on with the same run
            if (live && code === 'ai_no_credit') {
                const hint = document.createElement('p');
                hint.className = 'mb-2';
                hint.textContent = t('noCreditContinue', 'The run is kept where it stopped. Add credit with your AI provider, then click Continue.');
                notice.appendChild(hint);
                actions.appendChild(continueButton('btn btn-primary button button-primary'));
                actions.appendChild(button(t('changeAi', 'Change AI provider / key'), 'btn btn-outline-secondary button', () => this.editAi()));
            } else {
                actions.appendChild(button(t('changeAi', 'Change AI provider / key'), 'btn btn-primary button button-primary', () => this.editAi()));
                actions.appendChild(live ? continueButton('btn btn-outline-secondary button') : button(t('tryAgain', 'Try again'), 'btn btn-outline-secondary button', () => this.init()));
            }
        } else if (live) {
            actions.appendChild(continueButton('btn btn-outline-secondary button'));
        } else {
            actions.appendChild(button(t('tryAgain', 'Try again'), 'btn btn-outline-secondary button', () => this.init()));
        }

        if (error.accountUrl) {
            const link = document.createElement('a');
            link.href = error.accountUrl;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.textContent = t('manageLicenses', 'Manage your licenses');
            actions.appendChild(link);
        }

        notice.appendChild(actions);

        return notice;
    }

    /** The AI provider/key form, over the start form or over a run that stopped on its key or account. */
    editAi() {
        this.editingAi = true;
        this.renderIdle();
    }

    /** Adds a busy indicator below whatever renderRun() just drew, without replacing it. */
    appendBusyNotice(message) {
        const notice = document.createElement('div');
        notice.className = 'jch-optimization-run__busy alert alert-info d-flex align-items-center gap-2 mt-2 mb-0';
        notice.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span><span></span>';
        notice.lastElementChild.textContent = message;
        this.root.appendChild(notice);
    }

    /** Adds a failure notice below whatever renderRun() just drew, without replacing it (see handleStepError()). */
    appendErrorNotice(error) {
        this.failed = true;
        // Kept so the run's notice comes back if the admin opens the key form from it and cancels
        this.stepError = error;
        this.root.appendChild(this.errorNotice(error, 'mt-2 mb-0'));
    }

    renderIdle() {
        const cfg = config();
        this.failed = false;
        this.followBottom = false;
        this.setActions([]);

        if (!this.status.enrolled) {
            this.root.innerHTML = `
                <p>${t('notEnrolled', 'This site is not yet enrolled for AI-assisted optimization.')}</p>
                <button type="button" class="jch-optimization-run__enroll btn btn-primary button button-primary">${t('enroll', 'Enroll this site')}</button>
            `;
            this.root.querySelector('.jch-optimization-run__enroll').addEventListener('click', () => this.enroll());
            return;
        }

        if (!this.status.ai_configured || this.editingAi) {
            this.renderAiForm();
            return;
        }

        const notice = this.idleNotice;
        this.idleNotice = null;
        const debug = debugOutput(this.status);
        const development = Boolean(this.status.development_mode);
        const needsKey = this.needsPagespeedKey();
        // Offered only once a run from scratch has set the site up (the service's `can_keep_settings`, which refuses
        // `keep_settings` before then with `keep_settings_needs_full_run`); a service out of reach offers nothing.
        const canKeep = Boolean(this.service && this.service.can_keep_settings === true);
        // The service is built with a newer core than this site's (its `core`), and refuses to start a run on this one
        // with `core_update_required`: say so before the owner sets a run up
        const updateNeeded = Boolean(this.service && this.service.core && this.service.core.compatible === false);

        this.root.innerHTML = `
            ${updateNeeded ? `<div class="jch-optimization-run__update-required alert alert-warning">
                <p class="mb-0">${escapeHtml(coreUpdateMessage())}</p>
            </div>` : ''}
            ${notice ? `<div class="jch-optimization-run__notice alert alert-${notice.kind === 'warning' ? 'warning' : 'success'}">${escapeHtml(notice.text)}</div>` : ''}
            ${debug.length ? `<div class="jch-optimization-run__debug alert alert-warning">
                <p class="mb-2">${t('debugOnIntro', 'A run can’t start while your site shows debug output to visitors: it changes the page on every load, so nothing the run measures could be trusted. Turn off:')}</p>
                <ul class="mb-2">${debug.map((label) => `<li>${escapeHtml(label)}</li>`).join('')}</ul>
                <button type="button" class="jch-optimization-run__debug-recheck btn btn-outline-secondary button">${t('checkAgain', 'Check again')}</button>
            </div>` : ''}
            ${development ? `<div class="jch-optimization-run__development alert alert-warning">
                <p class="mb-2">${t('developmentModeIntro', 'A run can’t start while JCH Optimize is in Development mode: your pages aren’t optimized in it, so the run couldn’t preview its changes. Switching to Production mode puts your saved settings in front of your visitors, so check your site after you switch.')}</p>
                <button type="button" class="jch-optimization-run__development-recheck btn btn-outline-secondary button">${t('checkAgain', 'Check again')}</button>
            </div>` : ''}
            ${needsKey ? `<div class="jch-optimization-run__pagespeed-required alert alert-warning">
                <p class="mb-2">${t('pagespeedRequiredIntro', 'A run needs your own PageSpeed Insights API key: it measures your pages on it. The key is free from Google Cloud.')}${pagespeedHowTo(this.status)}</p>
                <button type="button" class="jch-optimization-run__pagespeed-add btn btn-outline-secondary button">${t('pagespeedAdd', 'Add your PageSpeed key')}</button>
            </div>` : ''}
            <div class="jch-optimization-run__expectations"></div>
            <div class="mb-3">
                <label class="form-label">${t('baselineUrl', 'Page to optimize against')}</label>
                <input type="text" class="jch-optimization-run__baseline form-control" style="box-sizing:border-box;max-width:100%;" value="${escapeHtml(cfg.defaultBaselineUrl || '')}">
            </div>
            <div class="form-check mb-1">
                <input type="checkbox" class="jch-optimization-run__journey-coverage form-check-input" id="jch-optimization-run__journey-coverage">
                <label class="form-check-label" for="jch-optimization-run__journey-coverage">${t('hasJourneyCoverage', 'Allow Advanced Features (higher risk, but higher optimization)')}</label>
            </div>
            <p class="jch-optimization-run__hint form-text text-muted">${t('hasJourneyCoverageHint', 'They usually gain the most: a run without them may end below the target, and then offers to continue with them. They can break interactive elements (menus, forms) that a visual check won’t catch. For the home page: a run on another page uses the Advanced Features your site already has, ticked or not.')}</p>
            ${canKeep ? `<div class="form-check mb-1">
                <input type="checkbox" class="jch-optimization-run__keep-settings form-check-input" id="jch-optimization-run__keep-settings">
                <label class="form-check-label" for="jch-optimization-run__keep-settings">${t('keepSettings', 'Keep my current settings and fine-tune them')}</label>
            </div>
            <p class="jch-optimization-run__hint form-text text-muted">${t('keepSettingsHint', 'For the home page, which is otherwise optimized again from its default settings. The run only fine-tunes the settings an earlier run set up, and won’t turn on Reduce Unused CSS or JavaScript if they are off.')}</p>` : ''}
            <p class="jch-optimization-run__hint form-text text-muted">${t('diagnosticsNotice', 'If the run stops for review, what it observed on your public pages and the AI’s prompts and answers are kept for support, and a support ticket is opened for you. They are deleted once the ticket is closed and reviewed.')}</p>
            <div class="d-flex align-items-center flex-wrap gap-3">
                <button type="button" class="jch-optimization-run__start btn btn-primary button button-primary"${debug.length || development || needsKey || updateNeeded ? ' disabled' : ''}>${t('startRun', 'Start optimization run')}</button>
                <button type="button" class="jch-optimization-run__change-ai btn btn-link button-link p-0">${t('changeAi', 'Change AI provider / keys')}</button>
                <button type="button" class="jch-optimization-run__disconnect btn btn-link button-link p-0">${t('disconnect', 'Disconnect this site')}</button>
            </div>
            <div class="jch-optimization-run__pagespeed mt-3"></div>
        `;
        this.root.querySelector('.jch-optimization-run__start').addEventListener('click', () => {
            const baselineUrl = this.root.querySelector('.jch-optimization-run__baseline').value.trim();
            const hasJourneyCoverage = this.root.querySelector('.jch-optimization-run__journey-coverage').checked;
            const keep = this.root.querySelector('.jch-optimization-run__keep-settings');
            const keepSettings = keep !== null && keep.checked;
            this.startRun(baselineUrl, hasJourneyCoverage, keepSettings);
        });
        this.root.querySelector('.jch-optimization-run__change-ai').addEventListener('click', () => {
            this.editingAi = true;
            this.renderIdle();
        });
        this.root.querySelector('.jch-optimization-run__disconnect').addEventListener('click', () => this.renderDisconnect());

        for (const recheck of this.root.querySelectorAll('.jch-optimization-run__debug-recheck, .jch-optimization-run__development-recheck')) {
            recheck.addEventListener('click', () => this.init());
        }

        const addKey = this.root.querySelector('.jch-optimization-run__pagespeed-add');

        if (addKey) {
            addKey.addEventListener('click', () => this.editAi());
        }

        this.renderPagespeedKey(this.root.querySelector('.jch-optimization-run__pagespeed'));
        this.loadExpectations(this.root.querySelector('.jch-optimization-run__expectations'));

        const history = document.createElement('div');
        history.className = 'jch-optimization-run__history mt-4';
        this.root.appendChild(history);
        this.loadHistory(history);
    }

    /** Which PageSpeed Insights key the site's runs measure on; the key itself is set in the AI provider form. */
    renderPagespeedKey(container) {
        // Asked for above the start form instead (renderIdle())
        if (this.needsPagespeedKey()) {
            container.innerHTML = '';
            return;
        }

        container.innerHTML = `<p class="form-text text-muted mb-0">${this.status.pagespeed_configured === true
            ? t('pagespeedOwn', 'PageSpeed Insights: runs measure your pages on your own API key.')
            : t('pagespeedShared', 'PageSpeed Insights: runs measure your pages on our shared API key, whose daily limit every site shares. Add your own free key with Change AI provider / keys.')}${pagespeedHowTo(this.status)}</p>`;
    }

    /**
     * What a run is like, from recent runs on every site: asked of the service each time the start form is shown, and
     * left out when it can't say (too few runs yet, or the service can't be reached).
     */
    async loadExpectations(container) {
        let expectations;

        try {
            // The answer init() asked for, once; a new one each time the form is shown after that
            if (!this.serviceFresh) {
                this.takeService(await callStep('expectations'));
            }

            this.serviceFresh = false;
            expectations = this.service ? this.service.expectations : null;
        } catch {
            return;
        }

        if (!expectations || typeof expectations.runs !== 'number' || !container.isConnected) {
            return;
        }

        container.innerHTML = expectationsHtml(expectations, this.status);
    }

    /**
     * Starts the run that carries on from one that ended below the target without the Advanced Features: allowed
     * this time, from Reduce Unused CSS, on the settings the site has now.
     */
    continueAdvancedButton(pageUrl, runId) {
        return button(t('continueAdvanced', 'Continue with Advanced Features'), 'jch-optimization-run__continue-advanced btn btn-primary button button-primary', () => {
            this.run = null;
            this.startRun(pageUrl, true, false, runId);
        });
    }

    /**
     * A past run's Delete button, asked again beside it rather than with a browser dialog (the run's summary line wraps,
     * so a long page address doesn't push the button out of sight). Deleting removes the run's
     * row from this site's history, and the list is read again. The service's copy stays, and the panel files the site's
     * latest run again when it opens only while that run's summary is still to be written (the Ajax `latest` step).
     */
    renderDeleteRun(slot, runId, container) {
        slot.innerHTML = '';
        slot.append(button(t('deleteRun', 'Delete'), 'jch-optimization-run__delete-run btn btn-sm btn-outline-danger button button-small', () => {
            slot.innerHTML = `
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <span class="small">${escapeHtml(t('deleteRunConfirm', 'Delete this run from the history?'))}</span>
                    <button type="button" class="jch-optimization-run__delete-run-yes btn btn-sm btn-danger button button-small">${escapeHtml(t('deleteRun', 'Delete'))}</button>
                    <button type="button" class="jch-optimization-run__delete-run-no btn btn-sm btn-link button-link p-0">${escapeHtml(t('cancel', 'Cancel'))}</button>
                </div>
            `;
            slot.querySelector('.jch-optimization-run__delete-run-no').addEventListener('click', () => this.renderDeleteRun(slot, runId, container));
            slot.querySelector('.jch-optimization-run__delete-run-yes').addEventListener('click', async (event) => {
                event.currentTarget.disabled = true;

                try {
                    await callStep('delete_run', { run_id: runId });
                } catch (e) {
                    slot.innerHTML = `<span class="small text-danger">${escapeHtml(e.message)}</span>`;
                    return;
                }

                container.innerHTML = '';
                this.loadHistory(container);
            });
        }));
    }

    /** The site's past runs, newest first, each opening to its report and summary. A local read: no call to the service. */
    async loadHistory(container) {
        let runs;

        try {
            runs = (await callStep('history')).runs;
        } catch {
            return;
        }

        if (!Array.isArray(runs) || !runs.length || !container.isConnected) {
            return;
        }

        container.innerHTML = `
            <p class="fw-bold mb-1">${t('pastRuns', 'Past runs')}</p>
            ${runs.map((past) => `
                <div class="jch-optimization-run__past-run border-top py-2 d-flex align-items-start gap-2" data-run-id="${escapeHtml(past.run_id)}">
                    <details class="flex-grow-1" style="min-width: 0; overflow-wrap: anywhere;">
                        <summary>${escapeHtml([
                            formatDate(past.finished_at),
                            past.page_url,
                            outcomeLabel(past.outcome || past.state),
                            scoreLine('mobile', past.scores && past.scores.mobile),
                            scoreLine('desktop', past.scores && past.scores.desktop),
                        ].filter(Boolean).join(' · '))}</summary>
                        <div class="mt-2">${past.report ? reportHtml(past.report, past.summary) : ''}</div>
                    </details>
                    <div class="jch-optimization-run__past-run-delete flex-shrink-0"></div>
                </div>
            `).join('')}
        `;

        container.querySelectorAll('.jch-optimization-run__past-run').forEach((row) => {
            this.renderDeleteRun(row.querySelector('.jch-optimization-run__past-run-delete'), row.dataset.runId, container);
        });

        // The last run ended below the target without the Advanced Features: its retry is offered here too, for an
        // owner who comes back later. It carries on from that run; the start form above starts over.
        const last = runs[0];
        const advised = last.report && Array.isArray(last.report.findings) && last.report.findings.some((f) => f && f.kind === 'advanced_features_not_allowed');

        if (advised && last.run_id && last.page_url) {
            const offer = document.createElement('div');
            offer.className = 'jch-optimization-run__continue-offer alert alert-info py-2';
            offer.innerHTML = `<p class="mb-2">${escapeHtml(t('continueAdvancedOffer', 'Your last run of %s ended below the target without the Advanced Features. You can continue it with them allowed: the run carries on from Reduce Unused CSS on the settings your site has now, without starting over. They can break interactive elements (menus, forms) that a visual check won’t catch, so test those afterwards.').replace('%s', last.page_url))}</p>`;
            offer.append(this.continueAdvancedButton(last.page_url, last.run_id));
            container.prepend(offer);
        }
    }

    /**
     * Used both for first-time setup and for changing an existing provider/key. When changing, only
     * the provider *name* is pre-filled: the saved key is never sent back to the browser (it is a
     * BYOK credential - see the analysis service's AGENTS.md), so the admin re-enters it. The key
     * field is autocomplete="new-password" on purpose: a plain password field invites the browser
     * to autofill the admin's own login password into it.
     */
    renderAiForm() {
        const changing = this.status.ai_configured === true;
        const provider = this.status.ai_provider || 'anthropic';
        const pagespeedOwn = this.status.pagespeed_configured === true;
        // The service requires the site's own key (production): no shared key to fall back on, or to go back to
        const required = this.pagespeedRequired === true;

        this.root.innerHTML = `
            <p>${changing
                ? t('changeAiProvider', 'Change the AI provider or AI API key used for optimization runs.')
                : t('needsAiProvider', 'Enter your AI provider and AI API key to enable optimization runs.')}</p>
            ${changing ? `<p class="form-text text-muted">${t('aiKeyNotShown', 'For security the saved key is never shown - enter it again, or a new one, to save.')}</p>` : ''}
            <div class="jch-optimization-run__form-error"></div>
            <div class="mb-3">
                <label class="form-label" for="jch-optimization-run__provider">${t('aiProvider', 'AI provider')}</label>
                <select id="jch-optimization-run__provider" class="jch-optimization-run__provider form-select" style="box-sizing:border-box;max-width:100%;">
                    ${aiProviders(this.status).map((option) => `<option value="${escapeHtml(option.value)}"${option.value === provider ? ' selected' : ''}>${escapeHtml(option.label)}</option>`).join('')}
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label">${t('aiApiKey', 'AI API key')}</label>
                <input type="password" class="jch-optimization-run__apikey form-control" style="box-sizing:border-box;max-width:100%;" autocomplete="new-password">
            </div>
            <div class="mb-3">
                <label class="form-label" for="jch-optimization-run__pagespeed-key">${required ? t('pagespeedKeyRequired', 'PageSpeed Insights API key') : t('pagespeedKey', 'PageSpeed Insights API key (recommended)')}</label>
                <input type="password" id="jch-optimization-run__pagespeed-key" class="jch-optimization-run__pagespeed-key form-control" style="box-sizing:border-box;max-width:100%;" autocomplete="new-password" placeholder="${pagespeedOwn ? escapeHtml(t('pagespeedKeySaved', 'A key is saved - leave empty to keep it')) : 'AIza…'}">
                <p class="form-text text-muted mb-1">${required
                    ? t('pagespeedKeyRequiredHint', 'Free from Google Cloud. Runs measure your pages on it, so a run needs one.')
                    : t('pagespeedKeyHint', 'Free from Google Cloud. Without it, runs measure your pages on our shared key, whose daily limit every site shares.')}${pagespeedHowTo(this.status)}</p>
                ${pagespeedOwn && !required ? `<div class="form-check">
                    <input type="checkbox" class="jch-optimization-run__pagespeed-remove form-check-input" id="jch-optimization-run__pagespeed-remove">
                    <label class="form-check-label" for="jch-optimization-run__pagespeed-remove">${t('pagespeedRemove', 'Remove my PageSpeed key and use the shared one')}</label>
                </div>` : ''}
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="jch-optimization-run__save-config btn btn-primary button button-primary">${t('save', 'Save')}</button>
                ${changing ? `<button type="button" class="jch-optimization-run__cancel-config btn btn-outline-secondary button">${t('cancel', 'Cancel')}</button>` : ''}
            </div>
        `;

        this.root.querySelector('.jch-optimization-run__save-config').addEventListener('click', () => {
            const provider = this.root.querySelector('.jch-optimization-run__provider').value.trim();
            const apiKey = this.root.querySelector('.jch-optimization-run__apikey').value.trim();
            const pagespeedKey = this.root.querySelector('.jch-optimization-run__pagespeed-key').value.trim();
            const remove = this.root.querySelector('.jch-optimization-run__pagespeed-remove');

            // Checked here so a missing value keeps the form (and whatever was typed) instead of
            // the server's refusal replacing the whole panel with an error.
            if (provider === '' || apiKey === '') {
                const error = this.root.querySelector('.jch-optimization-run__form-error');
                error.className = 'jch-optimization-run__form-error alert alert-warning';
                error.textContent = t('aiBothRequired', 'Both an AI provider and an AI API key are required.');

                return;
            }

            // Required by the service (production) and none saved yet: asked for here rather than refused at the start
            if (pagespeedKey === '' && this.pagespeedRequired === true && !pagespeedOwn) {
                const error = this.root.querySelector('.jch-optimization-run__form-error');
                error.className = 'jch-optimization-run__form-error alert alert-warning';
                error.textContent = t('pagespeedKeyNeededToRun', 'Enter your PageSpeed Insights API key too: a run measures your pages on it.');

                return;
            }

            // The plugin's own check too (the service's format), so a mistyped key keeps the form
            if (pagespeedKey !== '' && !/^[A-Za-z0-9_-]{20,128}$/.test(pagespeedKey)) {
                const error = this.root.querySelector('.jch-optimization-run__form-error');
                error.className = 'jch-optimization-run__form-error alert alert-warning';
                error.textContent = t('pagespeedKeyInvalid', 'That PageSpeed Insights key doesn’t look like a Google API key. Copy it again from the Google Cloud console.');

                return;
            }

            this.saveConfiguration(provider, apiKey, pagespeedKey, Boolean(remove && remove.checked));
        });

        const cancel = this.root.querySelector('.jch-optimization-run__cancel-config');

        if (cancel) {
            cancel.addEventListener('click', () => {
                this.editingAi = false;

                // Back to the run that stopped, with its failure and its way on
                if (this.liveRun()) {
                    const stepError = this.stepError;
                    this.renderRun();

                    if (stepError) {
                        this.appendErrorNotice(stepError);
                    }

                    return;
                }

                this.renderIdle();
            });
        }
    }

    renderRun() {
        const run = this.run;
        const progress = run.progress || {};
        const finished = TERMINAL_ACTIONS.includes(run.next_action);
        const paused = run.next_action === 'wait_for_site_fix';
        // Paused on its PageSpeed key: whose key it is says what the owner can do (pagespeedPauseHtml()).
        const pagespeedPaused = run.next_action === 'fix_pagespeed_key';
        const pausedFor = run.paused_for || {};
        const resumedNotice = this.resumedNotice;
        this.resumedNotice = false;
        const endedUnseenNotice = this.endedUnseenNotice === true;
        this.endedUnseenNotice = false;
        // Kept until Continue, since nothing drives the run before then (showLatestFinished())
        const waitingNotice = this.waitingNotice === true && this.stopped && !finished && !paused && !pagespeedPaused;
        this.failed = false;

        if (finished) {
            // The run's settings are on the site now, or back as they were: the dashboard behind the window follows.
            this.refreshDashboard();
        }

        const actions = [];

        if (waitingNotice) {
            actions.push(button(t('continueRun', 'Continue'), 'jch-optimization-run__continue btn btn-primary button button-primary', () => this.continueRun()));
        }

        if (paused) {
            // Paused because the page's previews aren't the page visitors get (`preview_differs`): there is nothing to
            // fix before going on, only the owner's choice to go on or to cancel.
            const label = pausedFor.kind === 'preview_differs'
                ? t('continueAnyway', 'Continue anyway')
                : t('resumeFixed', 'I fixed it - resume the run');
            actions.push(button(label, 'jch-optimization-run__resume btn btn-primary button button-primary', () => this.resume()));
        }

        if (pagespeedPaused) {
            const shared = pausedFor.key !== 'site';
            const resume = (requireKey) => {
                const key = this.pausedPagespeedKey();

                if (key === null || (requireKey && key === '')) {
                    if (key === '') {
                        this.root.querySelector('.jch-optimization-run__paused-pagespeed-error').textContent = t('pagespeedKeyNeeded', 'Enter your PageSpeed Insights key first.');
                    }

                    return;
                }

                this.resume(key);
            };

            actions.push(button(shared ? t('resumeWithOwnKey', 'Save my key and resume the run') : t('resumePagespeed', 'Resume the run'), 'jch-optimization-run__resume btn btn-primary button button-primary', () => resume(shared)));

            if (shared) {
                // Google's limits renew, so the shared key may answer again later; the owner's own key is the way on now.
                actions.push(button(t('resumeShared', 'Try the shared key again'), 'jch-optimization-run__resume-shared btn btn-outline-secondary button', () => resume(false)));
            }
        }

        // Below the target without the Advanced Features: the retry carries on from this run, it isn't a do-over.
        const continuable = finished && run.result && run.result.try_advanced_features === true && run.report && run.report.page_url;

        if (continuable) {
            actions.push(this.continueAdvancedButton(run.report.page_url, run.run_id));
        }

        if (finished) {
            // The modal outlives the run, so it offers the start form again instead of a reload.
            actions.push(button(t('newRun', 'Start a new run'), `jch-optimization-run__new-run btn ${continuable ? 'btn-outline-secondary button' : 'btn-primary button button-primary'}`, () => {
                this.run = null;
                this.renderIdle();
            }));
        } else if (!(pagespeedPaused && pausedFor.resume === 'verify')) {
            // Not once the run's settings are on the site, waiting to check the live site again: the service refuses it.
            actions.push(button(t('cancelRun', 'Cancel run'), 'jch-optimization-run__cancel btn btn-danger button', () => this.cancel()));
        }

        this.setActions(actions);

        // Where the run is stays in view at the top of the modal (sticky), however long the feed below it grows. It
        // reaches over the body's padding (the `p-3` on .modal-body, 1rem) on three sides, so nothing scrolling under it
        // shows at its edges, and its shadow covers a sub-pixel gap above it, which WordPress's centred modal can leave.
        this.root.innerHTML = `
            <div class="jch-optimization-run__header border-bottom mb-2" style="position:sticky;top:-1rem;margin:-1rem -1rem 0;padding:1rem 1rem 0;z-index:2;background:var(--bs-modal-bg, var(--bs-body-bg, #fff));box-shadow:0 -2px 0 var(--bs-modal-bg, var(--bs-body-bg, #fff));">
                ${resumedNotice ? `<div class="jch-optimization-run__notice alert alert-info">${t('resumedRun', 'This site already had a run in progress - resuming it.')}</div>` : ''}
                ${endedUnseenNotice ? `<div class="jch-optimization-run__notice alert alert-info">${t('endedUnseen', 'Your last run ended while this window was closed.')}</div>` : ''}
                ${waitingNotice ? `<div class="jch-optimization-run__notice alert alert-info">${t('runWaiting', 'This run is waiting where it stopped. Continue picks it up from there.')}</div>` : ''}
                ${targetHtml(run)}
                ${finished ? finishedHtml(run) + summaryStepHtml(run) : `
                    <p class="jch-optimization-run__state mb-1">${t('state', 'State')}: <strong>${escapeHtml(run.state)}</strong></p>
                    ${progress.stages_total ? `<p class="jch-optimization-run__stage mb-1">${stageHtml(progress)}</p>` : ''}
                `}
                ${run.status_message && !pagespeedPaused ? `<p class="jch-optimization-run__message text-muted mb-1">${escapeHtml(run.status_message)}</p>` : ''}
                ${pagespeedPaused ? pagespeedPauseHtml(run, this.status) : ''}
                ${progressHtml(progress, finished)}
                ${run.result && run.result.outcome ? `<p class="mb-1">${t('outcome', 'Outcome')}: <strong>${escapeHtml(outcomeLabel(run.result.outcome))}</strong></p>` : ''}
            </div>
            ${run.report ? reportHtml(run.report, run.summary, this.summaryLostFor === run.run_id) : siteIssuesHtml(run)}
            ${conversionPagesHtml(run)}
            ${imagesHtml(run)}
        `;

        const retry = this.root.querySelector('.jch-optimization-run__summary-retry');

        if (retry) {
            retry.addEventListener('click', () => this.summarize(run.run_id));
        }

        const feed = this.startFeed(run);

        // The feed starts open; once the run has ended it folds away under the report, once (the admin may open it
        // again, and later renders leave it as they set it).
        if (finished && this.feedFoldedFor !== run.run_id) {
            this.feedFoldedFor = run.run_id;
            feed.open = false;
        }

        this.root.append(feed);

        // The modal follows the feed at the bottom while the run goes on, but the outcome and the report are at the
        // top: brought into view once when the run ends, and again when its summary is written (or fails), since the
        // admin wouldn't know to scroll up for it.
        const shown = `${run.run_id}:${run.summary ? run.summary.state : ''}`;

        if (finished && this.reportShownFor !== shown) {
            this.reportShownFor = shown;
            this.followBottom = false;
            this.body.scrollTop = 0;
        }
    }

    /**
     * The run's progress feed: each event's heading as the service's trace shows it (when, what, and the state and
     * attempt it happened in), streamed below the header while the run goes on, so the admin sees it working even
     * while a step waits minutes on the AI. Asked for on a timer of its own (`events`, a read), apart from the steps.
     * The element is the run's for its lifetime: renders re-attach it rather than rebuild it. Returns it.
     */
    startFeed(run) {
        if (this.feedRunId !== run.run_id || !this.feed) {
            this.stopFeed();
            this.feedRunId = run.run_id;
            this.feedAfter = 0;
            this.feed = document.createElement('details');
            this.feed.className = 'jch-optimization-run__feed small';
            this.feed.open = true;
            this.feed.innerHTML = `<summary class="fw-bold mb-1">${t('activity', 'Activity')} (<span class="jch-optimization-run__feed-count">0</span>)</summary><ol class="jch-optimization-run__feed-list list-unstyled mb-0"></ol>`;
        }

        if (this.feedTimer === null) {
            this.pollFeed(run.run_id);
        }

        return this.feed;
    }

    stopFeed() {
        if (this.feedTimer !== null) {
            window.clearTimeout(this.feedTimer);
            this.feedTimer = null;
        }
    }

    async pollFeed(runId) {
        // Marks the feed as running until the next poll is scheduled, so startFeed() doesn't start a second one.
        this.feedTimer = 0;
        let finished = false;
        let more = false;

        try {
            const result = await callStep('events', { run_id: runId, after: String(this.feedAfter) });

            if (this.feedRunId !== runId) {
                return;
            }

            const list = this.feed.querySelector('.jch-optimization-run__feed-list');

            for (const event of result.events || []) {
                list.append(feedLine(event));
            }

            this.feed.querySelector('.jch-optimization-run__feed-count').textContent = String(list.children.length);

            this.feedAfter = result.last_id || this.feedAfter;
            finished = result.finished === true;
            more = result.more === true;
        } catch (e) {
            // The feed is a courtesy: a failed poll is tried again on the next tick, and never stops the run.
        }

        if (this.feedRunId !== runId) {
            return;
        }

        // A run that ended has nothing more to say once its last events are in.
        this.feedTimer = finished && !more ? null : window.setTimeout(() => this.pollFeed(runId), more ? 0 : FEED_POLL_MS);
    }
}

/**
 * The AI providers the site can choose, as the `status` step lists them (core's AiProvider); the first two are the
 * fallback for a plugin whose PHP side predates the list.
 */
function aiProviders(status) {
    const listed = Array.isArray(status && status.ai_providers) ? status.ai_providers : [];
    const valid = listed.filter((option) => option && typeof option.value === 'string' && typeof option.label === 'string');

    return valid.length ? valid : [
        { value: 'anthropic', label: 'Anthropic (Claude)' },
        { value: 'openai', label: 'OpenAI' },
    ];
}

/**
 * One line of the progress feed: when (since the run started), what (the event's type) and its detail, and the state
 * and correction attempt it happened in, as the trace's event headings show them. Every value is the service's own label, and is
 * escaped all the same.
 */
function feedLine(event) {
    const detail = event.detail || {};

    if (event.type === 'finish' || event.type === 'summary') {
        return closingFeedLine(event, detail);
    }

    const parts = [];

    if (detail.from !== undefined || detail.to !== undefined) {
        parts.push(`${detail.from ?? '-'} → ${detail.to ?? '-'}`);
    }

    for (const key of ['action', 'mode', 'what', 'kind', 'strategy', 'side', 'viewport', 'tool', 'source', 'outcome', 'provider', 'model']) {
        if (detail[key] !== undefined) {
            parts.push(String(detail[key]));
        }
    }

    if (detail.passed !== undefined) {
        parts.push(detail.passed ? t('feedPassed', 'passed') : t('feedFailed', 'failed'));
    }

    const seconds = Math.max(0, Number(event.elapsed_seconds) || 0);
    const hours = Math.floor(seconds / 3600);
    const minutes = String(Math.floor((seconds % 3600) / 60)).padStart(hours ? 2 : 1, '0');
    const elapsed = `+${hours ? hours + ':' : ''}${minutes}:${String(seconds % 60).padStart(2, '0')}`;
    const step = Number.isInteger(event.step) ? ` · ${t('feedStep', 'step')} ${event.step + 1}` : '';

    const line = document.createElement('li');
    line.className = 'jch-optimization-run__feed-event py-1 border-bottom';
    line.innerHTML = `
        <span class="text-muted font-monospace">${escapeHtml(elapsed)}</span>
        <span class="badge bg-secondary">${escapeHtml(String(event.type))}</span>
        ${parts.length ? `<span>${escapeHtml(parts.join(' · '))}</span>` : ''}
        <span class="d-block text-muted">${escapeHtml(String(event.state ?? ''))}${escapeHtml(step)} · ${t('feedCorrectionAttempt', 'correction_attempt')} ${escapeHtml(String(event.attempt ?? 0))}</span>
    `;

    return line;
}

/**
 * What the run is doing and what its AI calls have used, from the service's own labels: the phase, the investigation's
 * round and the tools its last round used (never the AI's text), and the calls and tokens against the run's budgets.
 */
function progressHtml(progress, finished) {
    const phases = {
        measuring_baseline: t('phaseBaseline', 'Measuring the page as it is now (browser checks and PageSpeed).'),
        measuring: t('phaseMeasuring', 'Measuring the page.'),
        planning: t('phasePlanning', 'The AI planner is working out the next step.'),
        investigating: t('phaseInvestigating', 'Running the AI planner’s checks on the page.'),
        evaluating: t('phaseEvaluating', 'Checking the change on the page (browser checks and PageSpeed).'),
        verifying: t('phaseVerifying', 'Verifying the applied settings on the live site.'),
        optimizing_images: t('phaseImages', 'Optimizing the page’s images.'),
    };
    const tools = {
        list_scripts: t('toolListScripts', 'listing the page’s scripts'),
        search_code: t('toolSearchCode', 'searching the page’s code'),
        read_code: t('toolReadCode', 'reading code'),
        list_actions: t('toolListActions', 'listing what the page’s code responds to'),
        run_actions: t('toolRunActions', 'trying the page’s menus and buttons'),
        try_scripts: t('toolTryScripts', 'testing a script fix'),
        submit_proposal: t('toolSubmit', 'proposing a change'),
    };
    const lines = [];

    if (!finished && progress.phase && phases[progress.phase]) {
        lines.push(escapeHtml(phases[progress.phase]));
    }

    const investigation = progress.investigation;

    if (!finished && investigation) {
        const used = (Array.isArray(investigation.tools) ? investigation.tools : []).map((name) => tools[name]).filter(Boolean);
        lines.push(escapeHtml(t('investigationRound', 'Investigation: round %r of up to %m.').replace('%r', String(investigation.round)).replace('%m', String(investigation.rounds_max)))
            + (used.length ? ' ' + escapeHtml(t('investigationLastRound', 'Last round: %s.').replace('%s', used.join(', '))) : '')
            + (investigation.final ? ' ' + escapeHtml(t('investigationFinal', 'No rounds left: the AI must now propose.')) : ''));
    }

    const usage = progress.usage;

    if (usage && usage.ai_calls > 0) {
        lines.push(escapeHtml(t('aiUsage', 'AI use on your key: %c of %cm calls, %t of %tm tokens (%r more read from the cache).')
            .replace('%cm', String(usage.ai_calls_max)).replace('%c', String(usage.ai_calls))
            .replace('%tm', formatTokens(usage.tokens_max)).replace('%t', formatTokens(usage.tokens))
            .replace('%r', formatTokens(usage.cache_read_tokens))));
    }

    return lines.length ? `<div class="jch-optimization-run__progress text-muted small mb-2">${lines.map((line) => `<p class="mb-1">${line}</p>`).join('')}</div>` : '';
}

function formatTokens(count) {
    const n = Number(count) || 0;

    return n >= 1000000 ? `${(n / 1000000).toFixed(1)}M` : (n >= 1000 ? `${Math.round(n / 1000)}k` : String(n));
}

/** The CMS's debug modes the `status` step found on: their labels, as the platform wrote them (DebugModeInterface). */
function debugOutput(status) {
    return debugLabels(status && status.debug_output);
}

/** `debug_output` is code => label; PHP sends an empty one as a list. */
function debugLabels(output) {
    return output && typeof output === 'object' ? Object.values(output).filter((label) => typeof label === 'string') : [];
}

/** The AI provider refused the site's key, or its account has no credit (core's AiKeyCheck): ai_key_rejected etc. */
function isAiKeyRefusal(error) {
    return typeof error === 'object' && error !== null && typeof error.code === 'string' && error.code.startsWith('ai_');
}

/**
 * What a refusal means for the admin, by its stable reason (see the analysis service's AGENTS.md and PaddleSubs'
 * ActivationRefusal); the service's own message for anything else.
 */
function refusalMessage(error) {
    if (typeof error !== 'object' || error === null) {
        return String(error);
    }

    const details = error.details || {};
    const nextChange = details.next_change_at ? formatDate(details.next_change_at) : null;
    const messages = {
        no_license: t('refusalNoLicense', 'Your account has no active AI Optimization license for this platform. Buy one, or renew an expired one, to enroll this site.'),
        all_seats_bound: t('refusalAllSeatsBound', 'Every site your AI Optimization license covers is already in use. Release one of them from your account to use the license here, change the license to a plan with more sites, or buy another license for this site.'),
        identifier_bound_elsewhere: t('refusalBoundElsewhere', 'This site’s domain is already licensed to another account.'),
        change_limit_reached: nextChange
            ? t('refusalChangeLimitUntil', 'Your license has been moved to another site as often as it can be for now. The next move is possible on %s, or you can ask for one from your account.').replace('%s', nextChange)
            : t('refusalChangeLimit', 'Your license has been moved to another site as often as it can be for now. You can ask for another move from your account.'),
        identifier_not_allowed: t('refusalNotAllowed', 'Local and development sites can’t use an AI Optimization license. Enroll the site from its public address.'),
        invalid_identifier: t('refusalInvalidIdentifier', 'This site’s address isn’t a public domain a license can be used on.'),
        domain_unverified: t('refusalDomainUnverified', 'The site couldn’t be verified as yours: it must be publicly reachable and answer the verification request itself.') + (error.message ? ' ' + error.message : ''),
        licensing_unavailable: t('refusalLicensingUnavailable', 'Your license couldn’t be checked just now. Please try again in a few minutes.'),
        license_required: t('refusalLicenseRequired', 'This site needs to be enrolled again to link it to your AI Optimization license.'),
        license_released: t('refusalLicenseReleased', 'This site was released from your AI Optimization license. Enroll it again, or use the license where it is now.'),
        license_expired: t('refusalLicenseExpired', 'The AI Optimization license for this site has expired. Renew it to continue.'),
        license_inactive: t('refusalLicenseInactive', 'The AI Optimization license for this site is no longer active.'),
        license_suspended: t('refusalLicenseSuspended', 'Your license now covers fewer sites than are linked to it. Release a site from your account to continue on this one.'),
        license_not_found: t('refusalLicenseNotFound', 'The license this site was linked to no longer exists. Enroll the site again.'),
        site_auth_failed: t('refusalSiteAuthFailed', 'The optimization service doesn’t recognise this site’s enrollment. This happens when the site was enrolled with another JCH Optimize service, such as a test server. Enroll the site again to continue.'),
        site_debug_enabled: [t('refusalDebugOn', 'Turn off your site’s debug output before starting a run.'), ...debugLabels(details.debug_output)].join(' '),
        site_in_development_mode: t('refusalDevelopmentMode', 'Switch JCH Optimize to Production mode before starting a run.'),
        keep_settings_needs_full_run: t('refusalKeepSettingsNeedsFullRun', 'Run the home page from scratch first: keeping your settings and fine-tuning them is for a site an optimization run has already set up. Start the run again without “Keep my current settings”.'),
        pagespeed_key_required: t('refusalPagespeedKeyRequired', 'A run needs your own PageSpeed Insights API key: it measures your pages on it. Add the key, then start the run again.'),
        core_update_required: coreUpdateMessage(),
    };

    return (error.code && messages[error.code]) || error.message || t('unknownError', 'Something went wrong.');
}

/** Why a run can't start or go on with this version of JCH Optimize (the service's `core_update_required`) */
function coreUpdateMessage() {
    return t('refusalCoreUpdateRequired', 'This version of JCH Optimize is too old for the optimization service. Update JCH Optimize to its latest version, then start the run again (a paused run can be continued after the update).');
}

/**
 * What the run found wrong on the site itself (on the page as it was before the run's changes): the site's own bugs,
 * which the run doesn't fix. The ones a paused run waits for come first and are marked. All text is escaped: it comes
 * from the site, through the service.
 */
function siteIssuesHtml(run) {
    const issues = (Array.isArray(run.site_issues) ? run.site_issues : []).filter((issue) => issue && !issue.resolved);
    if (!issues.length) {
        return '';
    }

    const blocking = new Set((run.paused_for && Array.isArray(run.paused_for.issues)) ? run.paused_for.issues : []);
    const describe = (issue) => {
        switch (issue.kind) {
            case 'script_error':
                return t('issueScriptError', 'A JavaScript error on the page: %s').replace('%s', issue.message || '');
            case 'missing_file':
                return t('issueMissingFile', 'A file the page loads is missing (%s).').replace('%s', issue.path || '');
            case 'action_error':
                return t('issueActionError', 'Using %s raises a JavaScript error: %e').replace('%s', `${issue.action || ''} ${issue.label || issue.element || ''}`.trim()).replace('%e', ((issue.errors || [])[0] || {}).message || '');
            case 'wider_than_viewport':
                return t('issueWide', 'The page is wider than the screen (%s reaches past its edge).').replace('%s', issue.element || '');
            default:
                return issue.about || '';
        }
    };
    const sorted = issues.slice().sort((a, b) => Number(blocking.has(b.id)) - Number(blocking.has(a.id)));

    return `
        <div class="jch-optimization-run__site-issues">
            <p class="mb-1"><strong>${t('siteIssues', 'Issues on your site')}</strong> <span class="text-muted">${t('siteIssuesHelp', '(already there before this run changed anything; the run doesn’t fix them)')}</span></p>
            <ul>${sorted.map((issue) => `<li>${blocking.has(issue.id) ? `<strong>${t('issueBlocking', 'Blocking the run:')}</strong> ` : ''}${escapeHtml(describe(issue))}</li>`).join('')}</ul>
        </div>
    `;
}

/**
 * What the run's image step did with the page's images, and the image settings it changed. The error, if any, comes
 * from the image service through the analysis service: escaped.
 */
function imagesHtml(run) {
    const images = run.images;
    if (!images || !images.counts) {
        return '';
    }

    const counts = images.counts;
    const changed = Object.keys(images.changed || {});

    return `
        <p class="jch-optimization-run__images">${escapeHtml(t('imagesDone', 'Images on this page: %o optimized, %a already optimized, %f failed.')
            .replace('%o', String(counts.optimized || 0)).replace('%a', String(counts.already_optimized || 0)).replace('%f', String(counts.failed || 0)))}
            ${changed.length ? ` <span class="text-muted">${escapeHtml(t('imagesChanged', 'Image settings changed: %s.').replace('%s', changed.join(', ')))}</span>` : ''}
            ${images.limited ? ` <span class="text-muted">${escapeHtml(t('imagesLimited', 'Your plan’s image credits ran out before all of them were optimized; the run went on, and the rest can be optimized later on the Optimize Images page.'))}</span>` : ''}
            ${images.error ? ` <span class="text-danger">${escapeHtml(images.error)}</span>` : ''}</p>
    `;
}

/**
 * The site's conversion pages the run leaves out of optimization (checkout, signup, a form on a page of its own), with
 * why, and the pages it wasn't sure about, which are left out too. All text is escaped: URLs and reasons come from the
 * site and the AI, through the service.
 */
function conversionPagesHtml(run) {
    const pages = (Array.isArray(run.conversion_pages) ? run.conversion_pages : [])
        .filter((page) => page && (page.verdict === 'conversion' || page.verdict === 'unsure'));
    const crawlFailed = run.crawl && run.crawl.state === 'failed';

    if (!pages.length && !crawlFailed) {
        return '';
    }

    const item = (page) => `<li>${escapeHtml(page.url)}${page.verdict === 'unsure' ? ` <em>${t('conversionUnsure', '(not sure - left out to be safe)')}</em>` : ''}${page.reason ? ` - ${escapeHtml(page.reason)}` : ''}${page.excluded_by ? ` <span class="text-muted">${escapeHtml(t('conversionExcludedBy', 'excluded by "%s"').replace('%s', page.excluded_by))}</span>` : ''}</li>`;

    return `
        <div class="jch-optimization-run__conversion-pages">
            <p class="mb-1"><strong>${t('conversionPages', 'Pages left out of optimization')}</strong> <span class="text-muted">${t('conversionPagesHelp', '(conversion pages such as checkout and sign-up: breaking one would cost you, and optimizing them gains little)')}</span></p>
            ${crawlFailed ? `<p class="text-muted">${escapeHtml(run.crawl.note || t('crawlFailed', 'Your site couldn’t be crawled to find its conversion pages.'))}</p>` : ''}
            ${pages.length ? `<ul>${pages.map(item).join('')}</ul>` : ''}
        </div>
    `;
}

/** The language the admin reads, for the run's summary: the admin page's own (Joomla's and WordPress's set it). */
function adminLanguage() {
    return String(document.documentElement.lang || '').toLowerCase();
}

/** An outcome code in words, for the few the history lists most; any other is shown as it is. */
function outcomeLabel(outcome) {
    const labels = {
        improved: t('outcomeImproved', 'Improved, target reached'),
        improved_below_target: t('outcomeImprovedBelowTarget', 'Improved, below the target'),
        unchanged_below_target: t('outcomeUnchanged', 'Applied, no measurable change'),
        already_optimal: t('outcomeAlreadyOptimal', 'Already at the target'),
        not_improved: t('outcomeNotImproved', 'No improvement found'),
        verification_failed: t('outcomeVerificationFailed', 'Undone after the live check'),
        rolled_back: t('outcomeRolledBack', 'Undone after the live check'),
        kept_in_development: t('outcomeKeptInDevelopment', 'Settings kept, in Development mode'),
        abandoned: t('outcomeAbandoned', 'Stopped: the site stopped responding'),
        internal_error: t('outcomeInternalError', 'Stopped by an error'),
        cancelled: t('outcomeCancelled', 'Cancelled'),
        completed: t('stateCompleted', 'Finished'),
        needs_review: t('stateNeedsReview', 'Finished, needs review'),
        needs_owner_action: t('stateNeedsOwnerAction', 'Finished, something for you to change'),
    };

    if (labels[outcome]) {
        return labels[outcome];
    }

    // Any other code, readable: "baseline_failed" -> "Baseline failed"
    const words = String(outcome || '').replace(/_/g, ' ');

    return words.charAt(0).toUpperCase() + words.slice(1);
}

/**
 * A run paused on its PageSpeed key (`fix_pagespeed_key`): what happened, what the owner can do, and a field for a key
 * of the site's own, saved with the resume. On our shared key the way on is the owner's own key; on the site's own,
 * the key's quota, or another key.
 */
function pagespeedPauseHtml(run, status) {
    const pausedFor = run.paused_for || {};
    const shared = pausedFor.key !== 'site';
    const applied = pausedFor.resume === 'verify';
    const item = (text) => `<li>${text}</li>`;
    const options = shared
        ? [
            item(t('pagespeedPauseOwnKey', 'Add your own PageSpeed Insights key below. It is free from Google Cloud, and its quota is your site’s alone.')),
            item(t('pagespeedPauseSharedLater', 'Or try the shared key again later: Google’s daily limits renew at midnight Pacific Time.')),
        ]
        : [
            item(t('pagespeedPauseWait', 'Wait for the key’s quota to renew, then resume: Google’s daily quotas renew at midnight Pacific Time, and a limit on requests per minute within a minute.')),
            item(t('pagespeedPauseRaise', 'Raise the key’s quota in the Google Cloud console: on the PageSpeed Insights API’s Quotas page, ask for a higher limit, then resume.')),
            item(t('pagespeedPauseOtherUse', 'Check that nothing else uses this key, such as another site or a monitoring tool: they share its quota.')),
            item(t('pagespeedPauseOtherKey', 'Or enter a key from another Google Cloud project below: each project has a quota of its own.')),
        ];

    return `<div class="jch-optimization-run__pagespeed-pause alert alert-warning mt-2 mb-1">
        <p class="mb-1"><strong>${shared
            ? t('pagespeedPausedShared', 'Google stopped answering PageSpeed Insights requests on our shared key, which every site’s runs share.')
            : t('pagespeedPausedOwn', 'Google stopped answering PageSpeed Insights requests on your key: its quota is used up for now, or it was sent more requests at once than Google takes.')}</strong></p>
        <p class="mb-1">${applied
            ? t('pagespeedPausedApplied', 'The run’s settings are on your site. Resuming checks the live site with PageSpeed, then the run ends as it would have.')
            : t('pagespeedPausedNothingApplied', 'Nothing was applied. Resuming carries on from where the run stopped: nothing it has done so far is lost.')}</p>
        <ul class="mb-2">${options.join('')}</ul>
        <label class="form-label" for="jch-optimization-run__paused-pagespeed-key">${shared ? t('pagespeedKey', 'PageSpeed Insights API key (recommended)') : t('pagespeedOtherKey', 'Another PageSpeed Insights API key (optional)')}</label>
        <input type="password" id="jch-optimization-run__paused-pagespeed-key" class="jch-optimization-run__paused-pagespeed-key form-control" style="box-sizing:border-box;max-width:100%;" autocomplete="new-password">
        <p class="form-text text-muted mb-0">${t('pagespeedPauseSaved', 'Saved in your settings as your PageSpeed key, for this run and the next.')}${pagespeedHowTo(status)}</p>
        <p class="jch-optimization-run__paused-pagespeed-error text-danger mb-0" role="alert"></p>
    </div>`;
}

/** The link to the documentation's page on getting a PageSpeed Insights key, from the `status` step. */
function pagespeedHowTo(status) {
    const docs = status && status.docs && typeof status.docs.pagespeed_key === 'string' ? status.docs.pagespeed_key : '';

    return docs ? ` <a href="${escapeHtml(docs)}" target="_blank" rel="noopener">${t('pagespeedHowTo', 'How to get a PageSpeed key')}</a>` : '';
}

/**
 * "What to expect" before a run starts: typical values (medians, with the middle half's range) from recent successful
 * runs on every site, as the service's RunExpectations reports them. The AI cost is an estimate at list prices, shown for the
 * site's own provider when there is one.
 */
function expectationsHtml(e, status) {
    const number = (value) => {
        try {
            return new Intl.NumberFormat(adminLanguage() || undefined).format(value);
        } catch {
            return String(value);
        }
    };
    const money = (value) => {
        try {
            return new Intl.NumberFormat(adminLanguage() || undefined, { style: 'currency', currency: 'USD' }).format(value);
        } catch {
            return '$' + String(value);
        }
    };
    const spread = (s, format) => s && typeof s.median === 'number'
        ? (s.low !== s.high
            ? t('expectAboutRange', 'about %m (most %l–%h)').replace('%m', format(s.median)).replace('%l', format(s.low)).replace('%h', format(s.high))
            : t('expectAbout', 'about %m').replace('%m', format(s.median)))
        : '';
    const signed = (value) => (value > 0 ? '+' : '') + number(value);
    const ai = e.ai || {};
    const provider = status && typeof status.ai_provider === 'string' ? status.ai_provider : '';
    const providerLabel = (aiProviders(status).find((option) => option.value === provider) || {}).label || '';
    const cost = provider && ai.cost && ai.cost[provider] ? ai.cost[provider] : null;
    const change = e.score_change || {};
    // Each item is a label and its text, both escaped here; an item may carry a list of its own
    const item = (label, text, sub = []) => `<li><strong>${escapeHtml(label)}:</strong> ${escapeHtml(text)}${
        sub.length ? `<ul>${sub.map(([l, v]) => `<li>${escapeHtml(l)}: ${escapeHtml(v)}</li>`).join('')}</ul>` : ''
    }</li>`;
    const aiLines = [
        [t('expectAiRequests', 'Requests'), spread(ai.requests, number)],
        [t('expectAiRead', 'Tokens read'), t('expectAiReadMostlyCached', '%s, mostly cached').replace('%s', spread(ai.input_tokens, number))],
        [t('expectAiWritten', 'Tokens written'), spread(ai.output_tokens, number)],
    ];

    if (cost) {
        aiLines.push([
            t('expectAiCost', 'Estimated cost'),
            t('expectAiCostValue', '%s per run on %m, at list prices').replace('%s', spread(cost.usd, money)).replace('%m', cost.model),
        ]);
    }

    const items = [
        item(t('expectTime', 'Time'), t('expectTimeValue', '%s minutes. Keep this page open while it runs.').replace('%s', spread(e.duration_minutes, number))),
        item(providerLabel ? t('expectAiNamed', 'Your AI provider (%p)').replace('%p', providerLabel) : t('expectAi', 'Your AI provider'), '', aiLines),
        item(t('expectPagespeed', 'PageSpeed Insights'), t('expectPagespeedValue', '%s requests, on %k').replace('%s', spread(e.pagespeed_requests, number))
            .replace('%k', status && status.pagespeed_configured ? t('expectYourKey', 'your own key') : t('expectSharedKey', 'our shared key'))),
    ];

    if (change.mobile || change.desktop) {
        items.push(item(t('expectScores', 'PageSpeed score change'), t('expectScoresValue', '%m on mobile, %d on desktop')
            .replace('%m', change.mobile ? spread(change.mobile, signed) : '–')
            .replace('%d', change.desktop ? spread(change.desktop, signed) : '–')));
    }

    return `
        <div class="jch-optimization-run__expect alert alert-info py-2">
            <p class="fw-bold mb-1">${t('expectTitle', 'What to expect')}</p>
            <p class="small mb-1">${escapeHtml(t('expectBasis', 'Typical of successful runs on JCH Optimize sites over the last %d days. Every site is different.').replace('%d', number(e.window_days)))}</p>
            <ul class="small mb-0">${items.join('')}</ul>
        </div>
    `;
}

/**
 * The run has ended: said in plain words at the top of the panel, from the run's state and its report (whether its
 * settings were kept), with the service's message below it.
 */
function finishedHtml(run) {
    const report = run.report || {};
    const outcome = (run.result && run.result.outcome) || report.outcome || '';
    let kind = 'warning';
    let text;

    if (run.state === 'cancelled') {
        kind = 'secondary';
        text = t('finishedCancelled', 'The run was cancelled. Nothing was applied.');
    } else if (outcome === 'rolled_back' || outcome === 'verification_failed') {
        text = t('finishedRolledBack', 'The run’s settings didn’t hold up on your live site and were undone, so nothing was kept. The run needs review.');
    } else if (outcome === 'kept_in_development') {
        text = t('finishedKeptInDevelopment', 'The run’s settings weren’t put in use: something broke on your live site with them, or your PageSpeed score dropped. They are still saved, and JCH Optimize was put in Development mode, so your visitors get your pages without optimization until the settings have been reviewed. Switch back to Production mode to use them.');
    } else if (run.result && run.result.settings_may_be_persisted) {
        text = t('finishedMayBePersisted', 'The run stopped hearing from your site after its settings were ready to apply. Check whether they were saved.');
    } else if (report.applied && run.state === 'completed') {
        kind = 'success';
        text = t('finishedApplied', 'The run is finished. Its settings are live on your site and PageSpeed reached the target.');
    } else if (run.state === 'needs_owner_action' && run.result && run.result.try_advanced_features && !run.result.held_back_by) {
        // Below the target in a run that wasn't allowed the Advanced Features: the owner's to run again with them
        // allowed, and nothing for JCH Optimize's staff to review. Such a run may have applied nothing.
        text = report.applied
            ? t('finishedAppliedTryAdvanced', 'The run is finished. Its settings are live on your site, but PageSpeed is still below the target. This run wasn’t allowed to use the Advanced Features, which usually gain the most. Continue with Advanced Features carries on from Reduce Unused CSS on these settings, without starting over. They can break interactive elements (menus, forms) that a visual check won’t catch, so test those afterwards.')
            : t('finishedNothingAppliedTryAdvanced', 'The run is finished. Nothing was applied: no change was found that improves PageSpeed without the Advanced Features, which usually gain the most. Continue with Advanced Features carries on from Reduce Unused CSS on your settings, without starting over. They can break interactive elements (menus, forms) that a visual check won’t catch, so test those afterwards.');
    } else if (report.applied && run.state === 'needs_owner_action') {
        // Short of the target for a reason only the owner can change (the theme lazy-loads the LCP image itself): the
        // service's message, shown below, says what to change. Nothing for JCH Optimize's staff to review.
        text = t('finishedAppliedOwnerAction', 'The run is finished. Its settings are live on your site, but PageSpeed is still below the target because of something on your site that only you can change. What to change is below.');
    } else if (report.applied) {
        text = t('finishedAppliedBelowTarget', 'The run is finished. Its settings are live on your site, but PageSpeed is still below the target, so the run needs review.');
    } else if (run.state === 'completed') {
        kind = 'success';
        text = t('finishedNothingNeeded', 'The run is finished. PageSpeed was already at the target, so nothing needed changing.');
    } else if (run.state === 'needs_owner_action') {
        text = t('finishedNothingAppliedOwnerAction', 'The run is finished. Nothing was applied. What you can do about it is below.');
    } else {
        text = t('finishedNothingApplied', 'The run is finished. Nothing was applied, and the run needs review.');
    }

    return `
        <div class="jch-optimization-run__finished alert alert-${kind} py-2 mb-2" role="status">
            <p class="fw-bold mb-1">${t('runFinished', 'Run finished')}</p>
            <p class="mb-0">${escapeHtml(text)}</p>
        </div>
    `;
}

/**
 * A stage's name, from the service's code for it (OptimizationStage's value, or "summary"): the names the user
 * documentation's table of stages gives them. Empty for a stage this version of the panel doesn't know.
 */
function stageName(stage) {
    const names = {
        0: t('stageConversionPages', 'Conversion pages'),
        1: t('stagePreConfiguration', 'Pre-configuration'),
        2: t('stageImages', 'The page’s images'),
        3: t('stageFiles', 'Optimize CSS/JS files'),
        4: t('stageImageFeatures', 'Image features'),
        5: t('stageCssDelivery', 'Optimize CSS Delivery'),
        6: t('stageFonts', 'Optimize Fonts'),
        7: t('stageReduceUnusedCss', 'Reduce Unused CSS'),
        8: t('stageReduceUnusedJs', 'Reduce Unused JavaScript'),
        9: t('stageReduceDom', 'Reduce DOM'),
        10: t('stageFineTuning', 'Fine tuning'),
        11: t('stagePageCaching', 'Page caching'),
        // An inner page's run checks the site's own settings on the page, against the page with its settings reset.
        12: t('stageSiteSettings', 'Your site’s settings on this page'),
        summary: t('stageSummary', 'Summary'),
    };
    const key = String(stage ?? '');

    return Object.hasOwn(names, key) ? names[key] : '';
}

/**
 * The page the run optimizes, and whether as the home page or an inner page, from the service's answer ("target_url",
 * "mode"), at the top of the header (developer's request, 2026-12-01: which page a run was on wasn't shown until its
 * report, and a run started on the wrong page looked like any other). Nothing when the answer has no page.
 */
function targetHtml(run) {
    const url = typeof run.target_url === 'string' ? run.target_url : '';

    if (url === '') {
        return '';
    }

    const kind = run.mode === 'full' ? t('homePageRun', 'home page') : (run.mode === 'page' ? t('innerPageRun', 'inner page') : '');

    // As text, not a link: escapeHtml() leaves quotes as they are, which an attribute can't take.
    return `<p class="jch-optimization-run__target mb-1">${escapeHtml(t('optimizingPage', 'Optimizing'))}: <strong>${escapeHtml(url)}</strong>`
        + (kind ? ` (${escapeHtml(kind)})` : '') + '</p>';
}

/**
 * "Stage 10 / 11: Fine tuning": where the run is among its stages, and that stage by name (the service numbers
 * Reduce DOM 9, fine tuning 10 and page caching 11 since 2026-11-16; before that fine tuning was 9). The position counts the
 * stages this run has (it may have no stage 0, and the summary is its last), so it isn't the stage's own number, which
 * the panel showed in brackets until 2026-11-16 ("Stage 10 / 11 (9)") and which told a site owner nothing.
 */
function stageHtml(progress, stage = progress.stage) {
    const name = stageName(stage);

    return `${escapeHtml(t('stage', 'Stage'))} ${escapeHtml(String(progress.stage_position))} / ${escapeHtml(String(progress.stages_total))}`
        + (name ? `: <strong>${escapeHtml(name)}</strong>` : '');
}

/**
 * Brings the parts of the dashboard that show the site's settings up to date without reloading the page, which would
 * close the panel: the page is asked for again, and each part the platform names (`dashboardRefresh`, CSS selectors)
 * takes the attributes and content of the same part of the fresh page. The elements themselves stay, with whatever is
 * bound to them (a Bootstrap dropdown, the admin bar's hover), and the platform's script is told which were redrawn
 * (DASHBOARD_REFRESHED_EVENT) so it can set up what is inside them again. The dashboard has no endpoint that reports
 * its state, only ones that toggle a setting and answer for that one; the page itself is the one place that draws
 * every switch, the mode and the notifications from the saved settings, so nothing here repeats how each is drawn.
 * A part the fresh page doesn't have the same number of (a login page, after the session ended) is left alone. Asking
 * for the page's own address again does what a reload would: both platforms redirect after a task, so it carries none.
 */
async function refreshDashboard() {
    const selectors = config().dashboardRefresh;

    if (!Array.isArray(selectors) || !selectors.length) {
        return;
    }

    const response = await fetch(window.location.href, { credentials: 'same-origin', cache: 'no-store' });

    if (!response.ok) {
        throw new Error(`The dashboard answered ${response.status}`);
    }

    const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
    const elements = [];

    for (const selector of selectors) {
        const current = Array.from(document.querySelectorAll(selector));
        const next = Array.from(fresh.querySelectorAll(selector));

        if (!current.length || current.length !== next.length) {
            continue;
        }

        current.forEach((element, i) => {
            // Inside a part already redrawn, so no longer in the page.
            if (!element.isConnected) {
                return;
            }

            for (const name of element.getAttributeNames()) {
                if (!next[i].hasAttribute(name)) {
                    element.removeAttribute(name);
                }
            }

            for (const name of next[i].getAttributeNames()) {
                element.setAttribute(name, next[i].getAttribute(name));
            }

            // Imported from a parsed document, a script doesn't run: the platform's script does what it would have.
            element.replaceChildren(...Array.from(next[i].childNodes, (node) => document.importNode(node, true)));
            elements.push(element);
        });
    }

    if (elements.length) {
        document.dispatchEvent(new CustomEvent(DASHBOARD_REFRESHED_EVENT, { detail: { elements } }));
    }
}

/** Whether an ended run's write-up is still to be written: the summary is the run's last step (see summaryStepHtml()). */
function summaryPending(run) {
    return Boolean(run.summary && run.summary.state === 'pending');
}

/**
 * The summary as a step of its own under the "Run finished" banner, while it is still to be written: the service counts
 * it as the run's last stage, so the panel doesn't look done while a step is left.
 */
function summaryStepHtml(run) {
    const progress = run.progress || {};

    if (!summaryPending(run) || !progress.stages_total) {
        return '';
    }

    return `
        <p class="jch-optimization-run__summary-step mb-1">${stageHtml(progress, 'summary')}</p>
        <p class="text-muted mb-1">${t('summaryStepNext', 'Last step: the run’s summary is written with your AI provider.')}</p>
    `;
}

/** The feed's last lines: the run's end, and its summary, in words rather than codes. */
function closingFeedLine(event, detail) {
    const seconds = Math.max(0, Number(event.elapsed_seconds) || 0);
    const hours = Math.floor(seconds / 3600);
    const minutes = String(Math.floor((seconds % 3600) / 60)).padStart(hours ? 2 : 1, '0');
    const elapsed = `+${hours ? hours + ':' : ''}${minutes}:${String(seconds % 60).padStart(2, '0')}`;
    let badge;
    let text;
    let kind;

    if (event.type === 'finish') {
        badge = t('feedFinished', 'run finished');
        kind = detail.to === 'completed' ? 'success' : (detail.to === 'cancelled' ? 'secondary' : 'warning');
        text = outcomeLabel(detail.outcome || detail.to);
    } else {
        const written = detail.outcome === 'written';
        badge = t('feedSummary', 'summary');
        kind = written ? 'success' : 'warning';
        text = written ? t('feedSummaryWritten', 'Summary written') : t('feedSummaryNotWritten', 'The summary couldn’t be written');
    }

    const line = document.createElement('li');
    line.className = 'jch-optimization-run__feed-event jch-optimization-run__feed-event--closing py-1 border-bottom';
    line.innerHTML = `
        <span class="text-muted font-monospace">${escapeHtml(elapsed)}</span>
        <span class="badge bg-${kind}">${escapeHtml(badge)}</span>
        <strong>${escapeHtml(text)}</strong>
    `;

    return line;
}

/**
 * A score as a whole number, as PageSpeed shows it, rounded down so it never overstates what the run judged: the
 * median of an even number of runs can be 89.5, which rounded to nearest showed as 90 on zmagazine (run 00456e92),
 * against a target of 90 that the run said it had missed.
 */
function formatScore(value) {
    return typeof value === 'number' && Number.isFinite(value) ? String(Math.floor(value + 1e-9)) : '–';
}

/** "Mobile 60 → 75", or "Mobile 60" when nothing was applied. */
function scoreLine(strategy, score) {
    if (!score || typeof score.before !== 'number') {
        return '';
    }

    const label = strategy === 'mobile' ? t('mobile', 'Mobile') : t('desktop', 'Desktop');

    return typeof score.after === 'number'
        ? `${label} ${formatScore(score.before)} → ${formatScore(score.after)}`
        : `${label} ${formatScore(score.before)}`;
}

/** Why a change wasn't kept, in words, from the service's outcome code. */
function notKeptReason(entry) {
    const reasons = {
        regressed: t('notKeptRegressed', 'it changed how the page looks or works'),
        worse: t('notKeptWorse', 'PageSpeed got worse'),
        measurement_failed: t('notKeptUnmeasured', 'it couldn’t be measured'),
        metric_worse_without_gain: t('notKeptMetricWorse', 'a measurement got worse and the score didn’t rise'),
        judged_not_worth_keeping: t('notKeptJudged', 'the AI judged it not worth keeping from what was measured'),
        cannot_correct: t('notKeptUncorrectable', 'its problem couldn’t be fixed'),
        critical_css_incomplete: t('notKeptCriticalCss', 'its critical CSS was incomplete'),
        home_regressed: t('notKeptHome', 'it broke the home page'),
        fix_not_on_page: t('notKeptNoEffect', 'it didn’t take effect on the page'),
    };
    const reason = reasons[entry.reason] || String(entry.reason || '');
    const classes = Array.isArray(entry.regressions) && entry.regressions.length ? ` (${entry.regressions.join(', ')})` : '';

    return reason + classes;
}

/**
 * One change the run didn't keep: its settings with the values it tried, why, and, when a later attempt in the same
 * step was kept (`kept_later`), that this was the step's first attempt, so a setting here that is also among the
 * settings changed doesn't read as both kept and dropped. Returns escaped HTML.
 */
function notKeptHtml(entry) {
    const changes = Array.isArray(entry.changes) ? entry.changes : [];
    const settings = changes.length
        ? changes.map((c) => `<code>${escapeHtml(c.key)}</code> → ${escapeHtml(c.to === '' ? '–' : c.to)}`).join(', ')
        : (entry.settings || []).map((key) => `<code>${escapeHtml(key)}</code>`).join(', ');
    const later = entry.kept_later ? ` <span class="text-muted">${escapeHtml(t('notKeptKeptLater', '(an earlier attempt: a corrected one in this step was kept)'))}</span>` : '';

    return `<li>${entry.step_label ? `${escapeHtml(entry.step_label)}: ` : ''}${settings} - ${escapeHtml(notKeptReason(entry))}${later}</li>`;
}

/** "1 h 5 min", "12 min" or "40 s", from seconds. */
function formatDuration(seconds) {
    const h = Math.floor(seconds / 3600);
    const m = Math.round((seconds % 3600) / 60);

    if (h > 0) {
        return t('durationHours', '%h h %m min').replace('%h', String(h)).replace('%m', String(m));
    }

    return seconds >= 60 ? t('durationMinutes', '%m min').replace('%m', String(m)) : t('durationSeconds', '%s s').replace('%s', String(seconds));
}

/** The run's time and what it asked of the AI provider, with the cost estimate when the model has a list price. */
function runCostHtml(report) {
    const ai = report.ai_usage || {};
    const parts = [];
    const number = (value) => {
        try {
            return new Intl.NumberFormat(adminLanguage() || undefined).format(value);
        } catch {
            return String(value);
        }
    };

    if (typeof report.duration_seconds === 'number') {
        parts.push(t('reportDuration', 'Run time: %s').replace('%s', formatDuration(report.duration_seconds)));
    }

    if (typeof ai.calls === 'number' && ai.calls > 0) {
        const read = (ai.input_tokens || 0) + (ai.cache_read_tokens || 0) + (ai.cache_write_tokens || 0);
        parts.push(t('reportAiUsage', 'AI requests: %c (%r tokens read, %w written)')
            .replace('%c', number(ai.calls)).replace('%r', number(read)).replace('%w', number(ai.output_tokens || 0)));

        if (typeof ai.estimated_usd === 'number') {
            let money;

            try {
                money = new Intl.NumberFormat(adminLanguage() || undefined, { style: 'currency', currency: 'USD' }).format(ai.estimated_usd);
            } catch {
                money = '$' + ai.estimated_usd.toFixed(2);
            }

            parts.push(t('reportAiCost', 'Estimated AI cost: %s on %m, at list prices, before the summary').replace('%s', money).replace('%m', ai.model || ''));
        }
    }

    return parts.length ? `<p class="form-text text-muted mt-0">${parts.map(escapeHtml).join(' · ')}</p>` : '';
}

/**
 * A finished run's report (assembled by the service's code) with the AI's write-up of it: the scores before and after,
 * the overview, what is left for the owner to fix, the settings changed and what was tried and not kept. Every value is
 * escaped: the report's texts partly come from the site's pages, and the write-up is the AI's.
 */
function reportHtml(report, summary, lost = false) {
    const written = summary && summary.state === 'written' ? summary : null;
    const failed = summary && summary.state === 'failed';
    const pending = summary && summary.state === 'pending' && !lost;
    const pendingLost = summary && summary.state === 'pending' && lost;
    const aiText = {};

    (written && Array.isArray(written.findings) ? written.findings : []).forEach((finding) => {
        if (finding && typeof finding.id === 'string') {
            aiText[finding.id] = finding.text;
        }
    });

    const scores = report.scores || {};
    const target = typeof report.target_score === 'number' ? report.target_score : null;
    const row = (strategy, label) => {
        const score = scores[strategy] || {};

        return `<tr><th scope="row">${label}</th><td>${formatScore(score.before)}</td><td>${report.applied ? formatScore(score.after) : '–'}</td></tr>`;
    };
    const paragraphs = (text) => String(text || '').split(/\n{2,}/).filter((p) => p.trim() !== '').map((p) => `<p class="mb-2">${escapeHtml(p)}</p>`).join('');
    const findings = Array.isArray(report.findings) ? report.findings : [];
    const settings = Array.isArray(report.settings) ? report.settings : [];
    const notKept = Array.isArray(report.not_kept) ? report.not_kept : [];

    return `
        <div class="jch-optimization-run__report mb-3">
            <p class="fw-bold mb-1">${t('reportTitle', 'What the run did')}</p>
            <table class="table table-sm mb-2" style="max-width:24rem;">
                <thead><tr><th scope="col">${t('pageSpeed', 'PageSpeed')}</th><th scope="col">${t('before', 'Before')}</th><th scope="col">${t('after', 'After')}</th></tr></thead>
                <tbody>${row('mobile', t('mobile', 'Mobile'))}${row('desktop', t('desktop', 'Desktop'))}</tbody>
            </table>
            ${target !== null ? `<p class="form-text text-muted mt-0">${escapeHtml(t('targetScore', 'The target is %s on both.').replace('%s', formatScore(target)))}${report.applied ? '' : ' ' + escapeHtml(t('nothingApplied', 'Nothing was applied, so there is no “after”.'))}</p>` : ''}
            ${runCostHtml(report)}
            ${written ? `<div class="jch-optimization-run__overview">${paragraphs(written.overview)}</div>` : ''}
            ${pending ? `<p class="text-muted">${t('summaryPending', 'The summary will be written by your AI provider.')}</p>` : ''}
            ${pendingLost ? `<div class="alert alert-warning py-2"><p class="mb-2">${escapeHtml(t('summaryLost', 'The connection to your site was cut off while the summary was being written, and it hasn’t arrived since.'))}</p><button type="button" class="jch-optimization-run__summary-retry btn btn-outline-secondary button btn-sm">${t('summaryRetry', 'Write the summary again')}</button></div>` : ''}
            ${failed ? `<div class="alert alert-warning py-2"><p class="mb-2">${escapeHtml(t('reportSummaryFailed', 'The summary couldn’t be written: %s').replace('%s', summary.message || ''))}</p><button type="button" class="jch-optimization-run__summary-retry btn btn-outline-secondary button btn-sm">${t('summaryRetry', 'Write the summary again')}</button></div>` : ''}
            ${findings.length ? `
                <p class="fw-bold mb-1">${t('forYou', 'For you to look at')}</p>
                <ul class="jch-optimization-run__findings">${findings.map((finding) => `<li class="mb-1">${
                    aiText[finding.id]
                        ? `${escapeHtml(aiText[finding.id])}<br><span class="small text-muted">${escapeHtml(finding.text)}</span>`
                        : escapeHtml(finding.text)
                }</li>`).join('')}</ul>` : ''}
            ${settings.length ? `
                <details class="mb-2"><summary>${escapeHtml(t('settingsChanged', 'Settings changed (%n)').replace('%n', String(settings.length)))}</summary>
                    <ul class="small mt-1">${settings.map((s) => `<li>${s.step_label ? `${escapeHtml(s.step_label)}: ` : ''}<code>${escapeHtml(s.key)}</code> ${escapeHtml(s.from === '' ? '–' : s.from)} → ${escapeHtml(s.to)}</li>`).join('')}</ul>
                </details>` : ''}
            ${notKept.length ? `
                <details class="mb-2"><summary>${escapeHtml(t('notKept', 'Tried and not kept (%n)').replace('%n', String(notKept.length)))}</summary>
                    <ul class="small mt-1">${notKept.map(notKeptHtml).join('')}</ul>
                </details>` : ''}
        </div>
    `;
}

/** Only an http(s) URL is ever turned into a link: the value comes from the service, not from this page. */
function safeUrl(value) {
    if (typeof value !== 'string' || value === '') {
        return null;
    }

    try {
        const url = new URL(value);
        return url.protocol === 'https:' || url.protocol === 'http:' ? url.href : null;
    } catch {
        return null;
    }
}

function formatDate(value) {
    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? null : date.toLocaleDateString();
}

function button(label, className, onClick) {
    const element = document.createElement('button');
    element.type = 'button';
    element.className = className;
    element.textContent = label;
    element.addEventListener('click', onClick);

    return element;
}

function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = String(value ?? '');
    return div.innerHTML;
}

/**
 * The panel's own styles, scoped to its modal: the lists it means to show as lists. Each platform's admin CSS treats
 * lists its own way (WordPress's takes away their bullets and indent), and Bootstrap leaves them to it.
 */
const PANEL_STYLES = `
.jch-optimization-run__content ul:not(.list-unstyled) { list-style: disc outside; padding-left: 1.25rem; margin-left: 0; }
.jch-optimization-run__content ul:not(.list-unstyled) ul { list-style-type: circle; margin: .125rem 0 0; }
.jch-optimization-run__content ul:not(.list-unstyled) li { display: list-item; margin-bottom: .125rem; }
.jch-optimization-run__feed { overflow-wrap: anywhere; }
`;

function addStyles() {
    if (document.getElementById('jch-optimization-run__styles')) {
        return;
    }

    const style = document.createElement('style');
    style.id = 'jch-optimization-run__styles';
    style.textContent = PANEL_STYLES;
    document.head.appendChild(style);
}

/**
 * Bootstrap leaves a modal where it is in the document, so it goes in the configured parent or the body rather than
 * the card: inside a dashboard column, the column's own layout could clip it or stack it under the backdrop. The
 * content's fixed height keeps the modal from resizing as the run goes; its body scrolls instead. The body's padding is a
 * utility class because Joomla's admin template zeroes `.modal-body`'s own.
 */
function createModal() {
    const cfg = config();
    addStyles();
    const modal = document.createElement('div');
    modal.className = 'jch-optimization-run__modal modal fade';
    modal.tabIndex = -1;
    modal.setAttribute('aria-labelledby', 'jch-optimization-run__modal-title');
    modal.innerHTML = `
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content" style="height:min(85vh, 860px);">
                <div class="modal-header">
                    <h5 class="modal-title" id="jch-optimization-run__modal-title">${escapeHtml(t('title', 'AI-Assisted Optimization'))}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="${escapeHtml(t('close', 'Close'))}"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="jch-optimization-run__content"></div>
                </div>
                <div class="modal-footer d-none"></div>
            </div>
        </div>
    `;
    (document.getElementById(cfg.modalParentId) || document.body).appendChild(modal);

    return modal;
}

function boot() {
    const cfg = config();
    const card = document.getElementById(cfg.mountId || 'jch-optimization-run');

    if (!card) {
        return;
    }

    new OptimizationRunPanel(card, createModal()).init();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}
