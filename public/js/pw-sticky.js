/**
 * PharWeb GLPI plugins: the buttons that save a long form stay visible.
 *
 * Same file in every PharWeb GLPI plugin. It acts only on the pages of the
 * plugin that loads it (address /plugins/<key>/...). On these pages, for a
 * form sent by POST that is higher than the window, the block of its last
 * buttons (the end of the form, with no field after it) sticks to the bottom
 * of the window while the form is scrolled; it goes back to its place at the
 * end of the form. Short forms, forms in a dialog and search forms are left
 * as they are.
 */
(function () {
    'use strict';

    var me = document.currentScript && document.currentScript.src ? document.currentScript.src : '';
    var m = me.match(/\/plugins\/([a-z0-9_]+)\//);
    if (!m || window.location.pathname.indexOf('/plugins/' + m[1] + '/') < 0) {
        return;
    }

    var FIELDS = 'input:not([type=hidden]):not([type=submit]):not([type=button]):not([type=reset]):not([type=image]), select, textarea';

    function visible(el) {
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

    function fieldCount(el) {
        var n = 0;
        el.querySelectorAll(FIELDS).forEach(function (f) {
            if (visible(f)) {
                n++;
            }
        });
        return n;
    }

    function style() {
        if (document.getElementById('pw-sticky-actions-css')) {
            return;
        }
        var css = document.createElement('style');
        css.id = 'pw-sticky-actions-css';
        css.textContent = '.pw-sticky-actions{position:sticky;bottom:0;z-index:20;background:var(--tblr-bg-surface,#fff);}'
            + '.pw-sticky-actions.pw-stuck{box-shadow:0 -6px 12px -6px rgba(0,0,0,.18);}'
            + '@media print{.pw-sticky-actions{position:static;box-shadow:none;}}';
        document.head.appendChild(css);
    }

    function blockOf(form) {
        var buttons = Array.prototype.filter.call(
            form.querySelectorAll('button[type=submit], input[type=submit], button:not([type])'),
            visible
        );
        if (!buttons.length) {
            return null;
        }
        var last = buttons[buttons.length - 1];
        // No field after the last button: it is the end of the form.
        var after = Array.prototype.some.call(form.querySelectorAll(FIELDS), function (f) {
            return visible(f) && (last.compareDocumentPosition(f) & Node.DOCUMENT_POSITION_FOLLOWING) && !last.contains(f);
        });
        if (after) {
            return null;
        }
        var block = last.parentElement;
        if (!block || block === form) {
            return null;
        }
        var limit = window.innerHeight * 0.4;
        while (block.parentElement && block.parentElement !== form
            && fieldCount(block.parentElement) === fieldCount(block)
            && block.parentElement.offsetHeight < limit) {
            block = block.parentElement;
        }
        return block.offsetHeight < limit ? block : null;
    }

    function apply() {
        style();
        document.querySelectorAll('form').forEach(function (form) {
            if (form.dataset.pwSticky || (form.getAttribute('method') || 'get').toLowerCase() !== 'post'
                || form.closest('.modal, .dropdown-menu, [role=dialog], table')) {
                return;
            }
            if (form.offsetHeight <= window.innerHeight) {
                return;
            }
            var block = blockOf(form);
            if (!block) {
                return;
            }
            form.dataset.pwSticky = '1';
            block.classList.add('pw-sticky-actions');
            // Shadow only while the block is stuck (its place is below the window).
            if ('IntersectionObserver' in window) {
                var mark = document.createElement('div');
                mark.setAttribute('aria-hidden', 'true');
                mark.style.height = '1px';
                block.parentNode.insertBefore(mark, block.nextSibling);
                new IntersectionObserver(function (entries) {
                    block.classList.toggle('pw-stuck', !entries[0].isIntersecting && entries[0].boundingClientRect.top > 0);
                }).observe(mark);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', apply);
    } else {
        apply();
    }
    window.addEventListener('load', apply);
})();
