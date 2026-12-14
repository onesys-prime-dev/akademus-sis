/**
 * Progressive enhancement for a native <select>: wraps it in a styled,
 * animated floating listbox (same look as the account-menu/notifications
 * dropdowns) instead of the OS-rendered popup a native select can't be
 * styled or animated in any browser.
 *
 * The original <select> is kept in the DOM (display:none via .cs-select__native)
 * as the real value holder — reading/writing .value and listening for
 * 'change' on it keeps working exactly as before, so existing page logic
 * doesn't need to change. A MutationObserver re-syncs the visible label
 * whenever the select's options or selection change from outside this
 * module (e.g. a page rebuilding the option list after a fetch).
 *
 * Usage: window.enhanceSelect(document.getElementById('mySelect'))
 */
window.enhanceSelect = function (select) {
    if (!select || select.dataset.csEnhanced) return null;
    select.dataset.csEnhanced = '1';

    var wrap = document.createElement('div');
    wrap.className = 'cs-select';
    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(select);
    select.classList.add('cs-select__native');
    select.setAttribute('tabindex', '-1');
    select.setAttribute('aria-hidden', 'true');

    var triggerId = (select.id || 'csSelect') + 'Trigger';
    var trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'cs-select__trigger';
    trigger.id = triggerId;
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    if (select.hasAttribute('aria-describedby')) trigger.setAttribute('aria-describedby', select.getAttribute('aria-describedby'));

    var label = document.createElement('span');
    label.className = 'cs-select__label';
    var chevron = document.createElement('span');
    chevron.className = 'material-symbols-outlined cs-select__chevron';
    chevron.setAttribute('aria-hidden', 'true');
    chevron.textContent = 'expand_more';
    trigger.appendChild(label);
    trigger.appendChild(chevron);
    wrap.appendChild(trigger);

    var panel = document.createElement('div');
    panel.className = 'cs-select__panel';
    panel.setAttribute('role', 'listbox');
    panel.tabIndex = -1;
    // A native popover renders in the browser's top layer — completely
    // immune to any ancestor's `overflow: auto/hidden` (e.g. a scrollable
    // modal body), which position:absolute/fixed alone can never escape.
    // This is the only way the panel can float freely over a dialog's own
    // edges instead of being clipped at them.
    if ('showPopover' in panel) panel.setAttribute('popover', 'manual');
    wrap.appendChild(panel);

    // A <label for="..."> pointing at the native select should still
    // activate this trigger, and screen readers announce it the same way.
    document.querySelectorAll('label[for="' + select.id + '"]').forEach(function (l) {
        l.setAttribute('for', triggerId);
    });

    function syncLabel() {
        var opt = select.options[select.selectedIndex];
        label.textContent = opt ? opt.textContent : '';
    }

    // The native select is hidden, so a page toggling `select.disabled`
    // (e.g. while an autosave is in flight) would otherwise do nothing
    // visible — mirror it onto the real, clickable trigger.
    function syncDisabled() {
        trigger.disabled = select.disabled;
    }

    function activeOptions() {
        return Array.prototype.slice.call(panel.querySelectorAll('.cs-select__option'));
    }

    function moveActive(delta) {
        var items = activeOptions();
        if (!items.length) return;
        var current = items.findIndex(function (i) { return i.classList.contains('is-active'); });
        var next = Math.max(0, Math.min(items.length - 1, (current < 0 ? 0 : current) + delta));
        items.forEach(function (i) { i.classList.remove('is-active'); });
        items[next].classList.add('is-active');
        items[next].scrollIntoView({ block: 'nearest' });
    }

    function choose(item, opt) {
        select.value = opt.value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
        syncLabel();
        close();
        trigger.focus();
    }

    function buildPanel() {
        panel.innerHTML = '';
        Array.prototype.forEach.call(select.options, function (opt, i) {
            var item = document.createElement('div');
            item.className = 'cs-select__option' + (i === select.selectedIndex ? ' is-selected is-active' : '');
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', String(i === select.selectedIndex));
            item.textContent = opt.textContent;
            item.addEventListener('click', function () { choose(item, opt); });
            panel.appendChild(item);
        });
    }

    function onOutside(event) { if (!wrap.contains(event.target)) close(); }

    function onKeydown(event) {
        if (event.key === 'Escape') { close(); trigger.focus(); return; }
        if (event.key === 'ArrowDown') { event.preventDefault(); moveActive(1); return; }
        if (event.key === 'ArrowUp') { event.preventDefault(); moveActive(-1); return; }
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            var active = panel.querySelector('.cs-select__option.is-active');
            if (active) {
                var index = activeOptions().indexOf(active);
                choose(active, select.options[index]);
            }
        }
    }

    // The panel is right-anchored to the trigger (CSS: right:0) and sizes
    // itself to its longest option, which can be wider than the trigger
    // (e.g. "AY 2026 - 2027 · 1st Semester"). That's fine when the trigger
    // sits away from the screen edge, but on a narrow/mobile viewport with
    // the trigger near the left edge, growing leftward from the right
    // pushes the panel's left edge past x=0 — clipped by the viewport.
    // Re-anchor to the trigger's left edge instead whenever that would
    // happen, measured fresh each open() since content/viewport can change.
    var usePopover = panel.hasAttribute('popover');

    // Popover elements render in the top layer, entirely out of normal
    // document flow — they don't inherit position from a `position:relative`
    // ancestor the way the old position:absolute version did, so every
    // coordinate (including width, which the trigger no longer constrains)
    // is computed fresh from the trigger's live viewport position.
    function positionPanel() {
        if (!usePopover) {
            panel.style.left = '';
            panel.style.right = '0';
            var margin2 = 8;
            var wrapRect2 = wrap.getBoundingClientRect();
            var panelWidth2 = panel.getBoundingClientRect().width;
            if (wrapRect2.right - panelWidth2 < margin2) {
                panel.style.right = 'auto';
                panel.style.left = (margin2 - wrapRect2.left) + 'px';
            }
            return;
        }

        var margin = 8;
        var triggerRect = trigger.getBoundingClientRect();
        // On a panel's very first open there's no leftover inline min-width
        // from a previous open, so its natural content box can be narrower
        // than the trigger. Rather than writing min-width to the DOM and
        // then reading layout again (that extra write-then-read forces a
        // second synchronous reflow in the middle of the open transition,
        // which was resolving the opacity/transform transition instantly
        // instead of animating it — confirmed via computed-style sampling),
        // just take the max of the two widths in JS and use that for the
        // position math up front. All three style writes below then happen
        // together with no further layout read in between, exactly like
        // the single read this function already did before.
        var panelWidth = Math.max(panel.getBoundingClientRect().width, triggerRect.width);
        var left = triggerRect.right - panelWidth;
        if (left < margin) left = margin;
        if (left + panelWidth > window.innerWidth - margin) left = window.innerWidth - margin - panelWidth;
        panel.style.left = left + 'px';
        panel.style.top = (triggerRect.bottom + 6) + 'px';
        panel.style.minWidth = triggerRect.width + 'px';
    }

    function open() {
        if (!select.options.length) return;
        buildPanel();
        wrap.classList.add('is-open');
        trigger.setAttribute('aria-expanded', 'true');
        if (usePopover) panel.showPopover();
        positionPanel();
        document.addEventListener('click', onOutside, true);
        document.addEventListener('keydown', onKeydown, true);
        window.addEventListener('resize', positionPanel);
        window.addEventListener('scroll', positionPanel, true);
    }

    function close() {
        wrap.classList.remove('is-open');
        trigger.setAttribute('aria-expanded', 'false');
        if (usePopover && panel.matches(':popover-open')) panel.hidePopover();
        document.removeEventListener('click', onOutside, true);
        document.removeEventListener('keydown', onKeydown, true);
        window.removeEventListener('resize', positionPanel);
        window.removeEventListener('scroll', positionPanel, true);
    }

    trigger.addEventListener('click', function () {
        if (wrap.classList.contains('is-open')) close(); else open();
    });

    // Catches option lists rebuilt (replaceChildren/innerHTML) or the
    // selection changed from outside this module.
    new MutationObserver(function () { syncLabel(); syncDisabled(); })
        .observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['selected', 'disabled'] });
    select.addEventListener('change', syncLabel);

    // Setting `select.value = ...` from a page's own script (e.g. filling
    // in an edit modal's fields) is a property write, not a native 'change'
    // event or an attribute mutation — neither listener above fires, so the
    // trigger keeps showing whatever label it had when the modal opened.
    // A page can dispatch this custom event after such an assignment to
    // force a resync without also triggering the select's own 'change'
    // handlers (which dispatching a real 'change' event would).
    select.addEventListener('cs:sync', syncLabel);

    syncLabel();
    syncDisabled();
    return { sync: syncLabel, close: close, trigger: trigger };
};

/**
 * Auto-enhancement: every matching <select> on the page gets wrapped
 * automatically, so a page doesn't have to remember to call enhanceSelect()
 * itself just to get the standard styled dropdown. A page that needs finer
 * control (e.g. keeping a reference returned by enhanceSelect()) can still
 * call it manually before this runs — the dataset.csEnhanced guard inside
 * enhanceSelect makes a repeat call a no-op.
 *
 * `.ac-input` covers the vast majority of the app's selects; `.ac-owner-select`
 * and `.filter-select` are two more select classes found still rendering as
 * plain, unstyled native dropdowns (admin/subjects owner picker, Teaching
 * Loads' year/section/swap-target filters) with no dedicated styling or
 * enhancement of their own — added here rather than touching each of those
 * view files individually.
 *
 * Excluded: `[multiple]` (no floating-listbox equivalent here) and
 * `.chair-picker__native` (already hidden/driven by its own bespoke
 * search-picker in chair-assignment.js — wrapping it too would stack a
 * second, redundant trigger button next to that picker's UI).
 */
(function () {
    var SELECTOR = 'select.ac-input:not([multiple]):not(.chair-picker__native), '
        + 'select.ac-owner-select:not([multiple]), '
        + 'select.filter-select:not([multiple])';
    var autoId = 0;

    function enhanceAll(root) {
        root.querySelectorAll(SELECTOR).forEach(function (sel) {
            // enhanceSelect() derives the trigger's id from select.id (falling
            // back to the same literal 'csSelect' for every id-less select),
            // which only stayed unique before because each page hand-picked
            // which selects to enhance and gave them ids. Auto-enhancing every
            // match means several id-less selects can now land on one page
            // (e.g. a form with 3+ untitled filter selects), so give each one
            // a distinct generated id first rather than let them collide.
            if (!sel.id) sel.id = 'csAuto' + (++autoId);
            window.enhanceSelect(sel);
        });
    }

    function boot() { enhanceAll(document); }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    // Pages that build their own <select class="ac-input"> rows after load
    // (a bulk-fees table, a dynamically added form row, a modal filled in
    // by JS) get them enhanced the moment they're attached, with no extra
    // call required from that page's own script.
    new MutationObserver(function (mutations) {
        mutations.forEach(function (m) {
            m.addedNodes.forEach(function (node) {
                if (node.nodeType !== 1) return;
                if (node.matches && node.matches(SELECTOR)) window.enhanceSelect(node);
                if (node.querySelectorAll) enhanceAll(node);
            });
        });
    }).observe(document.documentElement, { childList: true, subtree: true });
})();
