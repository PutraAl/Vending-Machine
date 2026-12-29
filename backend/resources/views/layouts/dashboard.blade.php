<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('title', 'Dashboard') · VENDINGPANAS</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        [x-cloak] {
            display: none !important;
        }

        html {
            background: #060a12;
        }

        body {
            background: #060a12;
        }

        .glass {
            background: rgba(7, 11, 20, 0.96);
        }

        .panel {
            border: 1px solid rgba(148, 163, 184, 0.10);
            background: #0d1422;
        }

        .panel-hover {
            transition:
                border-color 180ms ease,
                background 180ms ease;
        }

        .panel-hover:hover {
            border-color: rgba(148, 163, 184, 0.16);
            background: #0f172a;
        }

        .nav-item {
            transition:
                background 160ms ease,
                color 160ms ease,
                border-color 160ms ease;
        }

        .nav-item:hover {
            color: white;
            background: rgba(255, 255, 255, 0.035);
        }

        .nav-active {
            color: rgb(103 232 249);
            background: rgba(34, 211, 238, 0.08);
            border: 1px solid rgba(34, 211, 238, 0.10);
        }

        .status-pulse {
            animation: none;
        }

        @media (prefers-reduced-motion: no-preference) {
            .status-pulse {
                animation: pulse-dot 1.5s ease-in-out 2;
            }
        }

        @keyframes pulse-dot {

            0%,
            100% {
                opacity: 1;
                transform: scale(1);
            }

            50% {
                opacity: .45;
                transform: scale(.82);
            }
        }
    </style>
</head>

<body class="min-h-screen overflow-x-hidden text-slate-100 antialiased">

    <a href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-lg focus:bg-cyan-400 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-slate-950">
        Lewati ke konten utama
    </a>

    {{-- Mobile overlay --}}
    <div id="sidebar-overlay"
        class="fixed inset-0 z-40 bg-black/60 backdrop-blur-[2px] transition-opacity duration-200 lg:hidden"></div>

    <div class="min-h-screen lg:flex">

        @include('partials.sidebar')

        <div class="min-w-0 flex-1">

            @include('partials.navbar')

            <main id="main-content" tabindex="-1" class="min-h-[calc(100vh-73px)] px-4 py-5 sm:px-6 sm:py-6 lg:px-8 lg:py-8">
                <div class="mx-auto w-full max-w-[1600px]">
                    @yield('content')
                </div>
            </main>

        </div>

    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const sidebar = document.getElementById('mobile-sidebar');
            const overlay = document.getElementById('sidebar-overlay');
            const openButton = document.getElementById('open-mobile-sidebar');
            const closeButton = document.getElementById('close-mobile-sidebar');

            if (!sidebar || !overlay || !openButton || !closeButton) {
                return;
            }

            let sidebarOpen = false;

            function openSidebar() {
                sidebarOpen = true;
                sidebar.classList.remove('-translate-x-full');
                sidebar.classList.add('translate-x-0');

                overlay.classList.remove('opacity-0', 'pointer-events-none');
                overlay.classList.add('opacity-100', 'pointer-events-auto');

                document.body.classList.add('overflow-hidden');
                closeButton.focus();
            }

            function closeSidebar() {
                const wasOpen = sidebarOpen;
                sidebarOpen = false;
                sidebar.classList.remove('translate-x-0');
                sidebar.classList.add('-translate-x-full');

                overlay.classList.remove('opacity-100', 'pointer-events-auto');
                overlay.classList.add('opacity-0', 'pointer-events-none');

                document.body.classList.remove('overflow-hidden');

                if (wasOpen && openButton.isConnected) {
                    openButton.focus();
                }
            }

            openButton.addEventListener('click', openSidebar);
            closeButton.addEventListener('click', closeSidebar);
            overlay.addEventListener('click', closeSidebar);

            sidebar.querySelectorAll('a').forEach(function (link) {
                link.addEventListener('click', function () {
                    if (window.innerWidth < 1024) {
                        closeSidebar();
                    }
                });
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && window.innerWidth < 1024) {
                    closeSidebar();
                }
            });

            window.addEventListener('resize', function () {
                if (window.innerWidth >= 1024) {
                    closeSidebar();
                }
            });

            // IMPORTANT: pastikan kondisi awal benar-benar tertutup
            sidebar.classList.add('-translate-x-full');
            sidebar.classList.remove('translate-x-0');

            overlay.classList.add('opacity-0', 'pointer-events-none');
            overlay.classList.remove('opacity-100', 'pointer-events-auto');

            document.body.classList.remove('overflow-hidden');

            // Focus trap & restore untuk seluruh dialog/modal/drawer dengan role="dialog"
            const dialogState = new WeakMap();
            const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

            function isElementVisible(el) {
                if (!el || !el.isConnected) {
                    return false;
                }
                const style = window.getComputedStyle(el);
                return style.display !== 'none' && style.visibility !== 'hidden';
            }

            function syncDialogFocus(dialog) {
                const visible = isElementVisible(dialog);
                const state = dialogState.get(dialog) || { visible: false, previousActive: null };

                if (visible && !state.visible) {
                    state.visible = true;
                    state.previousActive = document.activeElement instanceof HTMLElement ? document.activeElement : null;
                    dialogState.set(dialog, state);

                    window.requestAnimationFrame(function () {
                        const first = dialog.querySelector(focusableSelector);
                        if (first instanceof HTMLElement && !dialog.contains(document.activeElement)) {
                            first.focus();
                        }
                    });
                } else if (!visible && state.visible) {
                    state.visible = false;
                    const previous = state.previousActive;
                    state.previousActive = null;
                    dialogState.set(dialog, state);

                    if (previous && previous.isConnected) {
                        previous.focus();
                    }
                }
            }

            const dialogs = Array.from(document.querySelectorAll('[role="dialog"]'));
            if (dialogs.length > 0) {
                dialogs.forEach(function (dialog) {
                    const observer = new MutationObserver(function () {
                        syncDialogFocus(dialog);
                    });
                    observer.observe(dialog, { attributes: true, attributeFilter: ['style', 'class', 'hidden'] });
                    syncDialogFocus(dialog);
                });

                document.addEventListener('keydown', function (event) {
                    if (event.key !== 'Tab') {
                        return;
                    }

                    const activeDialog = dialogs.find(isElementVisible);
                    if (!activeDialog) {
                        return;
                    }

                    const focusables = Array.from(activeDialog.querySelectorAll(focusableSelector))
                        .filter(isElementVisible);
                    if (focusables.length === 0) {
                        return;
                    }

                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];

                    if (event.shiftKey && (!activeDialog.contains(document.activeElement) || document.activeElement === first)) {
                        event.preventDefault();
                        last.focus();
                    } else if (!event.shiftKey && (!activeDialog.contains(document.activeElement) || document.activeElement === last)) {
                        event.preventDefault();
                        first.focus();
                    }
                });
            }
        });
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const liveRoot = document.querySelector('[data-live-refresh]');

            if (!liveRoot) {
                return;
            }

            const intervalMs = Math.max(2000, Number(liveRoot.getAttribute('data-live-refresh')) || 5000);
            const lastServerHtml = new Map();

            let inFlight = false;
            let isPointerDown = false;
            let stopped = false;
            let lastRefreshAt = Date.now();

            document.addEventListener('pointerdown', function () {
                isPointerDown = true;
            }, true);

            document.addEventListener('pointerup', function () {
                isPointerDown = false;
            }, true);

            document.addEventListener('pointercancel', function () {
                isPointerDown = false;
            }, true);

            function escapeSelectorValue(value) {
                if (window.CSS && typeof window.CSS.escape === 'function') {
                    return window.CSS.escape(value);
                }

                return String(value).replace(/["\\]/g, '\\$&');
            }

            function hasOpenModal() {
                const modals = document.querySelectorAll('[data-live-pause-modal]');

                for (let i = 0; i < modals.length; i += 1) {
                    if (window.getComputedStyle(modals[i]).display !== 'none') {
                        return true;
                    }
                }

                return false;
            }

            function isUserInteractingWithRegion() {
                if (isPointerDown) {
                    return true;
                }

                if (window.getSelection && window.getSelection().toString().trim().length > 0) {
                    return true;
                }

                const active = document.activeElement;

                if (
                    active
                    && ['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName)
                    && active.closest('[data-live-region]')
                ) {
                    return true;
                }

                return false;
            }

            function shouldPauseForDomWrite() {
                return stopped || document.hidden || hasOpenModal() || isUserInteractingWithRegion();
            }

            function captureScrollPositions(region) {
                const positions = [];

                if (region.classList.contains('overflow-x-auto')) {
                    positions.push({ index: -1, left: region.scrollLeft });
                }

                region.querySelectorAll('.overflow-x-auto').forEach(function (el, index) {
                    if (el.scrollLeft > 0) {
                        positions.push({ index: index, left: el.scrollLeft });
                    }
                });

                return positions;
            }

            function restoreScrollPositions(region, positions) {
                if (!positions.length) {
                    return;
                }

                const scrollers = region.querySelectorAll('.overflow-x-auto');

                positions.forEach(function (item) {
                    if (item.index === -1) {
                        region.scrollLeft = item.left;
                    } else if (scrollers[item.index]) {
                        scrollers[item.index].scrollLeft = item.left;
                    }
                });
            }

            async function refreshNow() {
                if (inFlight || shouldPauseForDomWrite()) {
                    return;
                }

                inFlight = true;

                try {
                    const response = await fetch(window.location.href, {
                        method: 'GET',
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-Live-Refresh': '1',
                            'Accept': 'text/html',
                        },
                    });

                    if (
                        response.status === 401
                        || response.status === 419
                        || (response.redirected && new URL(response.url, window.location.origin).pathname === '/login')
                    ) {
                        stopped = true;
                        window.clearInterval(timer);
                        return;
                    }

                    if (!response.ok) {
                        window.dispatchEvent(new CustomEvent('vending:backend-status', { detail: { connected: false } }));
                        return;
                    }

                    window.dispatchEvent(new CustomEvent('vending:backend-status', { detail: { connected: true } }));
                    const html = await response.text();

                    if (shouldPauseForDomWrite()) {
                        return;
                    }

                    const nextDoc = new DOMParser().parseFromString(html, 'text/html');

                    document.querySelectorAll('[data-live-region]').forEach(function (currentEl) {
                        const key = currentEl.getAttribute('data-live-region');

                        if (!key) {
                            return;
                        }

                        const nextEl = nextDoc.querySelector('[data-live-region="' + escapeSelectorValue(key) + '"]');

                        if (!nextEl) {
                            return;
                        }

                        const nextHtml = nextEl.innerHTML;

                        if (lastServerHtml.get(key) === nextHtml) {
                            return;
                        }

                        const scrollPositions = captureScrollPositions(currentEl);
                        currentEl.innerHTML = nextHtml;
                        lastServerHtml.set(key, nextHtml);
                        restoreScrollPositions(currentEl, scrollPositions);
                    });
                } catch (_) {
                    window.dispatchEvent(new CustomEvent('vending:backend-status', { detail: { connected: false } }));
                } finally {
                    inFlight = false;
                    lastRefreshAt = Date.now();
                }
            }

            const timer = window.setInterval(refreshNow, intervalMs);

            document.addEventListener('visibilitychange', function () {
                if (!document.hidden && !stopped && (Date.now() - lastRefreshAt) >= 2000) {
                    refreshNow();
                }
            });

            window.addEventListener('pagehide', function () {
                window.clearInterval(timer);
            });
        });
    </script>

</body>

</html>