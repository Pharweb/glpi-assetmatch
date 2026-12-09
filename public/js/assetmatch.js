/**
 * AssetMatch 0.6.0: filters applied while typing or choosing, without the
 * button; long lists of choices with a search box.
 *
 * A filter form marked data-am-live sends itself: at once for a list, 450 ms
 * after the last key for a search field. The results (#am-results) are
 * replaced in place and the address is updated, so the back button and a
 * reload give the same list. Without JavaScript, the Filter button stays.
 */
(function () {
    'use strict';

    if (window.location.pathname.indexOf('/plugins/assetmatch/') < 0) {
        return;
    }

    var pending = null;
    var timer = null;

    function urlOf(form) {
        var params = new URLSearchParams();
        new FormData(form).forEach(function (v, k) {
            if (v !== '') {
                params.append(k, v);
            }
        });
        var q = params.toString();
        return form.getAttribute('action') + (q ? '?' + q : '');
    }

    function load(form) {
        var url = urlOf(form);
        var target = document.getElementById('am-results');
        if (!target || !window.fetch || !window.DOMParser) {
            window.location.assign(url);
            return;
        }
        if (pending) {
            pending.abort();
        }
        pending = new AbortController();
        target.setAttribute('aria-busy', 'true');
        target.classList.add('am-loading');
        fetch(url, {credentials: 'same-origin', signal: pending.signal})
            .then(function (r) { return r.text(); })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var fresh = doc.getElementById('am-results');
                if (!fresh) {
                    window.location.assign(url);
                    return;
                }
                target.innerHTML = fresh.innerHTML;
                target.removeAttribute('aria-busy');
                target.classList.remove('am-loading');
                window.history.replaceState(null, '', url);
            })
            .catch(function (e) {
                if (e && e.name !== 'AbortError') {
                    window.location.assign(url);
                }
            });
    }

    function init() {
        document.querySelectorAll('form[data-am-live]').forEach(function (form) {
            form.classList.add('am-live-on');
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                load(form);
            });
            form.addEventListener('input', function (e) {
                if (e.target.matches('input[type=search], input[type=text]')) {
                    clearTimeout(timer);
                    timer = setTimeout(function () { load(form); }, 450);
                }
            });
            // jQuery as well: the lists turned into search boxes (select2) send their change through it.
            var onChange = function (e) {
                if (e.target.tagName === 'SELECT' || e.target.type === 'checkbox') {
                    load(form);
                }
            };
            if (window.jQuery) {
                window.jQuery(form).on('change', onChange);
            } else {
                form.addEventListener('change', onChange);
            }
        });
        if (window.jQuery && window.jQuery.fn && window.jQuery.fn.select2) {
            document.querySelectorAll('select[data-am-search]').forEach(function (s) {
                window.jQuery(s).select2({width: '100%', dropdownAutoWidth: true});
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
