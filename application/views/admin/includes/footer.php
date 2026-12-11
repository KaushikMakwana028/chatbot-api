<?php
defined('BASEPATH') or exit('No direct script access allowed');

$active_page = $active_page ?? 'home';
$admin_base  = rtrim($admin_base ?? (rtrim(base_url(), '/') . '/admin'), '/');
$isMoreActive = in_array($active_page, ['announcements', 'call_logs', 'change_password'], true);
?>
            </div><!-- /#admPageContent -->

            <footer class="adm-footer">
                <span>&copy; <?= date('Y') ?> <strong>ChatApp Admin Panel</strong></span>
                <span>College Project · Moderation &amp; Analytics</span>
            </footer>
        </main><!-- /#main -->
    </div><!-- /.app -->

    <!-- Mobile Bottom Navigation Dock (< 992px · FilterBook/AXIS Mobile Dock) -->
    <nav class="fb-bottom-bar" id="fbBottomBar" aria-label="Mobile Navigation">
        <div class="fb-bot-nav-inner">
            <a href="<?= $admin_base ?>/home" class="fb-bot-nav-item <?= $active_page === 'home' ? 'active' : '' ?>">
                <span class="fb-bot-nav-pill">
                    <i class="bi bi-grid-1x2-fill"></i>
                    <span>Home</span>
                </span>
            </a>
            <a href="<?= $admin_base ?>/users" class="fb-bot-nav-item <?= $active_page === 'users' ? 'active' : '' ?>">
                <span class="fb-bot-nav-pill">
                    <i class="bi bi-people-fill"></i>
                    <span>Users</span>
                </span>
            </a>
            <a href="<?= $admin_base ?>/groups" class="fb-bot-nav-item <?= $active_page === 'groups' ? 'active' : '' ?>">
                <span class="fb-bot-nav-pill">
                    <i class="bi bi-collection-fill"></i>
                    <span>Groups</span>
                </span>
            </a>
            <a href="<?= $admin_base ?>/reports" class="fb-bot-nav-item <?= $active_page === 'reports' ? 'active' : '' ?>">
                <span class="fb-bot-nav-pill">
                    <i class="bi bi-flag-fill"></i>
                    <span>Reports</span>
                </span>
            </a>
            <button type="button" class="fb-bot-nav-item <?= $isMoreActive ? 'active' : '' ?>" id="fbBotNavMoreBtn" aria-label="More options" aria-controls="side" aria-expanded="false">
                <span class="fb-bot-nav-pill">
                    <i class="bi bi-list"></i>
                    <span>More</span>
                </span>
            </button>
        </div>
    </nav>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <script>
    (function () {
        const $ = (s, r = document) => r.querySelector(s);
        const $$ = (s, r = document) => [...r.querySelectorAll(s)];

        // Light / True Black Dark Mode Toggle
        function applyTheme(theme) {
            document.documentElement.setAttribute('data-theme', theme);
            document.documentElement.dataset.theme = theme;
            try { localStorage.setItem('ca-admin-theme', theme); } catch (e) {}
            const themeBtn = $('#theme');
            if (themeBtn) {
                const ic = themeBtn.querySelector('i');
                if (ic) ic.className = theme === 'dark' ? 'bi bi-sun' : 'bi bi-moon';
            }
            window.dispatchEvent(new CustomEvent('ca-theme-change', { detail: { theme } }));
        }
        applyTheme(document.documentElement.dataset.theme || 'light');

        const themeBtn = $('#theme');
        if (themeBtn) {
            themeBtn.addEventListener('click', function () {
                const cur = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
                applyTheme(cur === 'dark' ? 'light' : 'dark');
            });
        }

        // Mobile Slide-Out Sidebar Drawer
        const side = $('#side');
        const ov = $('#ov');
        const menuBtn = $('#menu');
        const closeBtn = $('#close');
        const moreBtn = $('#fbBotNavMoreBtn');

        function toggleSidebar(open) {
            if (!side || !ov) return;
            side.classList.toggle('open', open);
            ov.classList.toggle('on', open);
            if (menuBtn) menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (moreBtn) moreBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        if (menuBtn) menuBtn.addEventListener('click', () => toggleSidebar(true));
        if (closeBtn) closeBtn.addEventListener('click', () => toggleSidebar(false));
        if (ov) ov.addEventListener('click', () => toggleSidebar(false));
        if (moreBtn) moreBtn.addEventListener('click', (e) => { e.preventDefault(); toggleSidebar(true); });

        // Sidebar Bottom Admin Profile Dropdown
        const trigger = $('#userProfileTrigger');
        const pane = $('#userDropdownPane');
        if (trigger && pane) {
            trigger.addEventListener('click', function (e) {
                if (e.target.closest('#userDropdownPane')) return;
                e.stopPropagation();
                pane.classList.toggle('show');
            });
            document.addEventListener('click', function (e) {
                if (!pane.contains(e.target)) pane.classList.remove('show');
            });
        }

        window.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                toggleSidebar(false);
                if (pane) pane.classList.remove('show');
            }
        });

        // SweetAlert2 Toast Helper (Replaces all normal alerts)
        window.caToast = function (icon, title) {
            if (typeof Swal === 'undefined') return;
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: icon,
                title: title,
                showConfirmButton: false,
                timer: 2400,
                timerProgressBar: true
            });
        };

        window.caAlert = function (icon, title, text) {
            if (typeof Swal === 'undefined') return;
            return Swal.fire({
                icon: icon || 'info',
                title: title || '',
                text: text || '',
                confirmButtonText: 'OK'
            });
        };

        // Fire flash messages from server via SweetAlert2
        function showInitialFlash() {
            const c = $('#admPageContent');
            if (!c) return;
            const s = (c.dataset.flashSuccess || '').trim();
            const err = (c.dataset.flashError || '').trim();
            if (s) window.caToast('success', s);
            if (err) window.caAlert('error', 'Notice', err);
            c.dataset.flashSuccess = '';
            c.dataset.flashError = '';
        }

        // FilterBook Count-Up + Sparkline Animations
        window.initAdminAnimations = function () {
            $$('[data-to]').forEach(function (el) {
                const to = Number(el.dataset.to);
                if (isNaN(to)) return;
                const t0 = performance.now();
                (function tick(t) {
                    const p = Math.min((t - t0) / 800, 1);
                    const val = Math.round(to * (1 - Math.pow(1 - p, 3)));
                    el.textContent = val.toLocaleString('en-IN');
                    if (p < 1) requestAnimationFrame(tick);
                })(t0);
            });
            $$('.kpi').forEach((k, i) => {
                k.classList.remove('ready');
                setTimeout(() => k.classList.add('ready'), 70 + i * 60);
            });
        };
        document.addEventListener('DOMContentLoaded', function () {
            showInitialFlash();
            window.initAdminAnimations();
        });

        // Zero-Lag SPA-style AJAX Navigation & Panel Engine
        let navAbort = null;
        let searchTimer = null;

        function extractAdminRoute(urlStr) {
            const u = new URL(urlStr, window.location.origin);
            if (u.search && u.search.startsWith('?/admin')) {
                return u.search.slice(1).split('?')[0].replace(/\/+$/, '');
            }
            const idx = u.pathname.indexOf('/admin');
            return idx >= 0 ? u.pathname.slice(idx).replace(/\/+$/, '') : u.pathname.replace(/\/+$/, '');
        }

        function buildAdminFilterUrl(action, formEl) {
            const params = new URLSearchParams();
            for (const [k, v] of new FormData(formEl).entries()) {
                const val = String(v).trim();
                if (val !== '') params.set(k, val);
            }
            const qs = params.toString();
            const qIdx = action.indexOf('index.php?/');
            if (qIdx !== -1) {
                const basePart = action.split('?')[0];
                const routePart = action.slice(qIdx + 'index.php?'.length).split('?')[0];
                return qs ? `${basePart}?${routePart}?${qs}` : `${basePart}?${routePart}`;
            }
            const url = new URL(action, window.location.origin);
            url.search = qs;
            return url.toString();
        }

        async function navigateAdminAjax(url, pushHistory, opts) {
            opts = opts || {};
            const container = $('#admPageContent');
            if (!container) {
                window.location.href = url;
                return;
            }
            if (navAbort) navAbort.abort();
            navAbort = new AbortController();

            const activeEl = document.activeElement;
            const keepSearch = opts.preserveFocus && activeEl && activeEl.id;
            const focusedId = keepSearch ? activeEl.id : null;
            const selStart = keepSearch ? activeEl.selectionStart : null;
            const selEnd = keepSearch ? activeEl.selectionEnd : null;

            const panel = opts.panelSelector ? $(opts.panelSelector) : null;
            (panel || container).style.opacity = '0.58';

            try {
                const res = await fetch(url, {
                    signal: navAbort.signal,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (!res.ok) {
                    (panel || container).style.opacity = '1';
                    if (res.status === 404) {
                        window.caToast('info', 'This feature will be built in an upcoming step.');
                        return;
                    }
                    window.location.href = url;
                    return;
                }
                if (res.redirected && res.url.includes('/admin/login')) {
                    window.location.href = res.url;
                    return;
                }

                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');

                if (panel && doc.querySelector(opts.panelSelector)) {
                    const nextPanel = doc.querySelector(opts.panelSelector);
                    panel.innerHTML = nextPanel.innerHTML;
                    const nextHead = doc.querySelector('.ax-head-title h1');
                    const curHead = $('.ax-head-title h1');
                    if (curHead && nextHead) curHead.textContent = nextHead.textContent;
                    panel.style.opacity = '1';
                } else {
                    const nextContent = doc.getElementById('admPageContent');
                    if (!nextContent) {
                        window.location.href = url;
                        return;
                    }
                    container.innerHTML = nextContent.innerHTML;
                    document.title = doc.title || document.title;

                    const curCrumb = $('.crumb b');
                    const nextCrumb = doc.querySelector('.crumb b');
                    if (curCrumb && nextCrumb) curCrumb.textContent = nextCrumb.textContent;

                    const cleanTarget = extractAdminRoute(url);
                    $$('.menu a').forEach((a) => {
                        const p = extractAdminRoute(a.href);
                        if (cleanTarget === p || (p !== '/admin/home' && cleanTarget.startsWith(p + '/'))) {
                            a.setAttribute('aria-current', 'page');
                        } else {
                            a.removeAttribute('aria-current');
                        }
                    });
                    $$('.fb-bot-nav-item[href]').forEach((a) => {
                        const p = extractAdminRoute(a.href);
                        a.classList.toggle('active', cleanTarget === p || cleanTarget.startsWith(p + '/'));
                    });

                    container.querySelectorAll('script').forEach((oldScript) => {
                        const newScript = document.createElement('script');
                        if (oldScript.src) newScript.src = oldScript.src;
                        else newScript.textContent = oldScript.textContent;
                        oldScript.parentNode.replaceChild(newScript, oldScript);
                    });
                    container.style.opacity = '1';
                    window.initAdminAnimations();
                    if (!opts.preserveScroll) window.scrollTo({ top: 0, behavior: 'smooth' });
                }

                // Sync sidebar badges after mutations
                $$('.menu a').forEach((a) => {
                    const nextLink = doc.querySelector(`.menu a[href="${a.getAttribute('href')}"]`);
                    if (nextLink) {
                        const curBd = a.querySelector('.bd');
                        const nxtBd = nextLink.querySelector('.bd');
                        if (curBd && nxtBd) curBd.textContent = nxtBd.textContent;
                        else if (curBd && !nxtBd) curBd.remove();
                    }
                });

                if (pushHistory) {
                    window.history.pushState({ adminUrl: url }, '', url);
                }

                if (focusedId) {
                    const restored = document.getElementById(focusedId);
                    if (restored) {
                        restored.focus();
                        if (typeof restored.setSelectionRange === 'function' && selStart !== null) {
                            restored.setSelectionRange(selStart, selEnd);
                        }
                    }
                }

                if (window.innerWidth <= 991 && !opts.panelSelector) toggleSidebar(false);
                if (pane) pane.classList.remove('show');
            } catch (err) {
                if (err.name === 'AbortError') return;
                (panel || container).style.opacity = '1';
                window.location.href = url;
            }
        }

        window.caLoadPage = function (url, opts) {
            return navigateAdminAjax(url, true, opts);
        };

        window.caRefreshCurrent = function (opts) {
            return navigateAdminAjax(window.location.href, false, Object.assign({ preserveScroll: true }, opts || {}));
        };

        // AJAX Search & Filter binding
        document.addEventListener('input', function (e) {
            const inp = e.target.closest('input[data-ajax-search]');
            if (!inp || !inp.form) return;
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                const targetUrl = buildAdminFilterUrl(inp.form.action, inp.form);
                navigateAdminAjax(targetUrl, true, {
                    panelSelector: inp.dataset.ajaxPanel || '[data-ax-ajax-panel]',
                    preserveFocus: true,
                    preserveScroll: true
                });
            }, 260);
        });

        document.addEventListener('change', function (e) {
            const sel = e.target.closest('select[data-ajax-filter]');
            if (!sel || !sel.form) return;
            const targetUrl = buildAdminFilterUrl(sel.form.action, sel.form);
            navigateAdminAjax(targetUrl, true, {
                panelSelector: sel.dataset.ajaxPanel || '[data-ax-ajax-panel]',
                preserveScroll: true
            });
        });

        document.addEventListener('submit', function (e) {
            const form = e.target.closest('form[data-ajax-search-form]');
            if (!form) return;
            e.preventDefault();
            const targetUrl = buildAdminFilterUrl(form.action, form);
            navigateAdminAjax(targetUrl, true, {
                panelSelector: form.dataset.ajaxPanel || '[data-ax-ajax-panel]',
                preserveScroll: true
            });
        });

        document.addEventListener('click', function (e) {
            const link = e.target.closest('a[href]');
            if (!link) return;
            if (link.hasAttribute('data-no-ajax') || link.target === '_blank') return;
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            const href = link.getAttribute('href') || '';
            if (!href || href.startsWith('#') || href.includes('/login/logout')) return;
            const parsed = new URL(link.href, window.location.origin);
            if (parsed.origin !== window.location.origin) return;
            if (!parsed.pathname.includes('/admin') && !parsed.search.includes('/admin')) return;
            e.preventDefault();
            const panelSel = link.closest('[data-ax-ajax-panel]') && link.classList.contains('page-link')
                ? '[data-ax-ajax-panel]'
                : null;
            navigateAdminAjax(link.href, true, { panelSelector: panelSel, preserveScroll: !!panelSel });
        });

        window.addEventListener('popstate', function () {
            navigateAdminAjax(window.location.href, false);
        });
    })();

    /**
     * Submit an admin POST action cleanly via AJAX + SweetAlert2 confirmation
     */
    async function submitAdminAjaxForm(formEl, extraData) {
        const fd = new FormData(formEl);
        if (extraData && typeof extraData === 'object') {
            Object.entries(extraData).forEach(([k, v]) => fd.set(k, v));
        }
        try {
            const res = await fetch(formEl.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            });
            const data = await res.json();
            if (data && data.status) {
                if (window.caToast) window.caToast('success', data.message || 'Done');
                if (data.redirect) {
                    window.caLoadPage(data.redirect);
                } else if (window.caRefreshCurrent) {
                    window.caRefreshCurrent();
                }
            } else {
                Swal.fire({ icon: 'error', title: 'Action Failed', text: (data && data.message) || 'Something went wrong.' });
            }
        } catch (err) {
            formEl.submit();
        }
    }

    function confirmAdminAction(formEl, title, text, confirmText) {
        Swal.fire({
            title: title,
            text: text,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: confirmText || 'Yes, proceed',
            cancelButtonText: 'Cancel',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                submitAdminAjaxForm(formEl);
            }
        });
        return false;
    }

    function confirmBlockUser(formEl, userName, isCurrentlyBlocked) {
        if (isCurrentlyBlocked) {
            return confirmAdminAction(
                formEl,
                'Unblock ' + userName + '?',
                'This user will immediately regain access to log in and use ChatApp.',
                'Yes, Unblock'
            );
        }
        Swal.fire({
            title: 'Block ' + userName + '?',
            text: 'Blocked users cannot log in or use any API endpoints.',
            input: 'text',
            inputPlaceholder: 'Optional reason (e.g. Policy violation)',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, Block User',
            cancelButtonText: 'Cancel',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                submitAdminAjaxForm(formEl, { block_reason: (result.value || '').trim() });
            }
        });
        return false;
    }
    </script>
</body>
</html>
