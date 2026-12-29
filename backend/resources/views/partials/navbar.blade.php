<header class="glass sticky top-0 z-30 border-b border-white/[0.06]">

    <div class="flex min-h-[73px] items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">

        {{-- Left --}}
        <div class="flex min-w-0 items-center gap-3">

            {{-- Mobile menu --}}
            <button id="open-mobile-sidebar" type="button" aria-label="Buka navigasi" class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl
           border border-white/[0.06]
           bg-white/[0.025]
           text-slate-400
           transition
           hover:border-white/[0.1]
           hover:text-white
           lg:hidden">
                <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                    class="h-5 w-5" stroke-width="1.8">
                    <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>

            <div class="min-w-0">

                <h1 class="truncate text-base font-semibold tracking-tight text-white sm:text-lg">
                    @yield('title', 'Dashboard')
                </h1>

            </div>

        </div>


        {{-- Right --}}
        <div class="flex shrink-0 items-center gap-2">

            {{-- Live WIB Clock --}}
            <div
                x-data="{
                    label: @js(now()->formatLocal('d M Y, H:i:s') . ' WIB'),
                    init() {
                        const fmt = new Intl.DateTimeFormat('id-ID', {
                            timeZone: @js(config('app.display_timezone', 'Asia/Jakarta')),
                            day: '2-digit',
                            month: 'short',
                            year: 'numeric',
                            hour: '2-digit',
                            minute: '2-digit',
                            second: '2-digit',
                            hour12: false,
                        });
                        const tick = () => {
                            this.label = fmt.format(new Date()).replace(/\./g, ':') + ' WIB';
                        };
                        tick();
                        setInterval(tick, 1000);
                    }
                }"
                class="hidden items-center gap-2 rounded-xl border border-white/[0.06] bg-white/[0.025] px-3 py-2 text-[11px] font-medium tabular-nums text-slate-300 xl:flex"
                title="Waktu lokal tersinkronisasi (WIB / Asia/Jakarta)"
            >
                <span x-text="label"></span>
            </div>

            {{-- Connection (live status dari hasil fetch background) --}}
            <div
                x-data="{ state: 'checking' }"
                @vending:backend-status.window="state = $event.detail && $event.detail.connected ? 'connected' : 'disconnected'"
                class="hidden items-center gap-2 rounded-xl border px-3 py-2 md:flex"
                :class="state === 'connected'
                    ? 'border-emerald-400/20 bg-emerald-400/[0.05]'
                    : (state === 'disconnected'
                        ? 'border-rose-400/25 bg-rose-400/[0.08]'
                        : 'border-white/[0.08] bg-white/[0.025]')"
                role="status"
                aria-live="polite"
            >
                <span
                    class="h-1.5 w-1.5 rounded-full"
                    :class="state === 'connected'
                        ? 'bg-emerald-400'
                        : (state === 'disconnected' ? 'bg-rose-400' : 'bg-amber-400')"
                ></span>

                <span
                    class="text-[11px] font-medium"
                    :class="state === 'connected'
                        ? 'text-emerald-300'
                        : (state === 'disconnected' ? 'text-rose-200' : 'text-slate-300')"
                    x-text="state === 'connected' ? 'Backend terhubung' : (state === 'disconnected' ? 'Koneksi terputus' : 'Memeriksa...')"
                >
                    Memeriksa...
                </span>
            </div>


            {{-- Notification --}}
            <div
                x-data="{
                    open: false,
                    loading: true,
                    error: false,
                    filter: 'all',
                    items: [],
                    generatedAt: '-',
                    readKeys: [],
                    feedUrl: @js(route('notifications.feed')),
                    storageKey: @js('vending_notif_read_v1_u' . auth()->id()),
                    timer: null,

                    init() {
                        this.loadReadKeys();
                        this.fetchFeed();

                        this.timer = window.setInterval(() => {
                            if (!document.hidden) {
                                this.fetchFeed();
                            }
                        }, 5000);

                        document.addEventListener('visibilitychange', () => {
                            if (!document.hidden) {
                                this.fetchFeed();
                            }
                        });

                        window.addEventListener('pagehide', () => {
                            if (this.timer) {
                                window.clearInterval(this.timer);
                            }
                        });
                    },

                    loadReadKeys() {
                        try {
                            const raw = window.localStorage.getItem(this.storageKey);
                            const parsed = raw ? JSON.parse(raw) : [];
                            this.readKeys = Array.isArray(parsed) ? parsed : [];
                        } catch (_) {
                            this.readKeys = [];
                        }
                    },

                    saveReadKeys() {
                        try {
                            const trimmed = this.readKeys.slice(-200);
                            this.readKeys = trimmed;
                            window.localStorage.setItem(this.storageKey, JSON.stringify(trimmed));
                        } catch (_) {
                            // Abaikan jika storage tidak tersedia.
                        }
                    },

                    pruneReadKeys() {
                        const activeSet = new Set(this.items.map((item) => item.key));
                        const next = this.readKeys.filter((key) => activeSet.has(key));
                        if (next.length !== this.readKeys.length) {
                            this.readKeys = next;
                            this.saveReadKeys();
                        }
                    },

                    isRead(key) {
                        return this.readKeys.includes(key);
                    },

                    markRead(key) {
                        if (!this.isRead(key)) {
                            this.readKeys = [...this.readKeys, key];
                            this.saveReadKeys();
                        }
                    },

                    markAllRead() {
                        const merged = new Set([...this.readKeys, ...this.items.map((item) => item.key)]);
                        this.readKeys = Array.from(merged);
                        this.saveReadKeys();
                    },

                    toggle() {
                        this.open = !this.open;
                        if (this.open) {
                            this.fetchFeed();
                        }
                    },

                    get unreadItems() {
                        return this.items.filter((item) => !this.isRead(item.key));
                    },

                    get unreadCount() {
                        return this.unreadItems.length;
                    },

                    get criticalCount() {
                        return this.items.filter((item) => item.severity === 'critical').length;
                    },

                    get badgeClass() {
                        const hasUnreadCritical = this.unreadItems.some((item) => item.severity === 'critical');
                        if (hasUnreadCritical) {
                            return 'bg-rose-500 text-white';
                        }
                        const hasUnreadWarning = this.unreadItems.some((item) => item.severity === 'warning');
                        if (hasUnreadWarning) {
                            return 'bg-amber-400 text-slate-950';
                        }
                        return 'bg-cyan-400 text-slate-950';
                    },

                    get filteredItems() {
                        if (this.filter === 'unread') {
                            return this.unreadItems;
                        }
                        if (this.filter === 'critical') {
                            return this.items.filter((item) => item.severity === 'critical');
                        }
                        return this.items;
                    },

                    async fetchFeed() {
                        try {
                            const response = await fetch(this.feedUrl, {
                                method: 'GET',
                                credentials: 'same-origin',
                                cache: 'no-store',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                },
                            });

                            if (response.status === 401 || response.status === 419) {
                                if (this.timer) {
                                    window.clearInterval(this.timer);
                                }
                                return;
                            }

                            if (!response.ok) {
                                this.error = true;
                                window.dispatchEvent(new CustomEvent('vending:backend-status', { detail: { connected: false } }));
                                return;
                            }

                            const payload = await response.json();
                            const data = payload && payload.data ? payload.data : {};

                            this.items = Array.isArray(data.items) ? data.items : [];
                            this.generatedAt = data.generated_at || '-';
                            this.error = false;
                            this.pruneReadKeys();
                            window.dispatchEvent(new CustomEvent('vending:backend-status', { detail: { connected: true } }));
                        } catch (_) {
                            this.error = true;
                            window.dispatchEvent(new CustomEvent('vending:backend-status', { detail: { connected: false } }));
                        } finally {
                            this.loading = false;
                        }
                    },
                }"
                @click.outside="open = false"
                @keydown.escape.window="open = false"
                class="relative"
            >
                <button
                    type="button"
                    @click="toggle()"
                    aria-label="Notifikasi"
                    :aria-expanded="open.toString()"
                    class="relative flex h-11 w-11 cursor-pointer items-center justify-center rounded-xl border transition"
                    :class="open
                        ? 'border-cyan-400/30 bg-cyan-400/10 text-cyan-300'
                        : 'border-white/[0.06] bg-white/[0.025] text-slate-400 hover:border-white/[0.12] hover:text-white'"
                >
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                        class="h-4 w-4" stroke-width="1.8">
                        <path stroke-linecap="round" d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                        <path stroke-linecap="round" d="M10 21h4" />
                    </svg>

                    <span
                        x-show="unreadCount > 0"
                        x-cloak
                        x-text="unreadCount > 9 ? '9+' : unreadCount"
                        class="absolute -right-1 -top-1 flex h-[18px] min-w-[18px] items-center justify-center rounded-full px-1 text-[10px] font-bold leading-none shadow-lg ring-2 ring-[#070b14]"
                        :class="badgeClass"
                    ></span>
                </button>

                {{-- Dropdown panel --}}
                <div
                    x-show="open"
                    x-cloak
                    data-live-pause-modal
                    role="dialog"
                    aria-modal="false"
                    aria-label="Daftar notifikasi"
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-100"
                    x-transition:leave-start="opacity-100 translate-y-0"
                    x-transition:leave-end="opacity-0 translate-y-1"
                    class="fixed inset-x-3 top-[76px] z-50 overflow-hidden rounded-2xl border border-white/[0.08] bg-[#0b111c] shadow-2xl shadow-black/50 sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-[390px]"
                >
                    {{-- Header --}}
                    <div class="flex items-center justify-between gap-3 border-b border-white/[0.06] px-4 py-3.5">
                        <div class="flex items-center gap-2">
                            <h2 class="text-sm font-semibold text-white">Notifikasi</h2>
                            <span
                                x-show="unreadCount > 0"
                                class="rounded-full bg-white/[0.07] px-2 py-0.5 text-[10px] font-semibold text-slate-200"
                                x-text="unreadCount + ' baru'"
                            ></span>
                        </div>

                        <button
                            type="button"
                            x-show="unreadCount > 0"
                            @click="markAllRead()"
                            class="cursor-pointer text-[11px] font-medium text-cyan-300 transition hover:text-cyan-200"
                        >
                            Tandai semua dibaca
                        </button>
                    </div>

                    {{-- Filter Tabs --}}
                    <div class="flex items-center gap-1.5 border-b border-white/[0.06] px-4 py-2.5">
                        <button
                            type="button"
                            @click="filter = 'all'"
                            class="cursor-pointer rounded-lg px-2.5 py-1 text-[11px] font-medium transition"
                            :class="filter === 'all' ? 'bg-cyan-400/15 text-cyan-200' : 'text-slate-400 hover:bg-white/[0.04] hover:text-white'"
                        >
                            Semua (<span x-text="items.length"></span>)
                        </button>
                        <button
                            type="button"
                            @click="filter = 'unread'"
                            class="cursor-pointer rounded-lg px-2.5 py-1 text-[11px] font-medium transition"
                            :class="filter === 'unread' ? 'bg-cyan-400/15 text-cyan-200' : 'text-slate-400 hover:bg-white/[0.04] hover:text-white'"
                        >
                            Belum dibaca (<span x-text="unreadCount"></span>)
                        </button>
                        <button
                            type="button"
                            @click="filter = 'critical'"
                            class="cursor-pointer rounded-lg px-2.5 py-1 text-[11px] font-medium transition"
                            :class="filter === 'critical' ? 'bg-rose-400/15 text-rose-200' : 'text-slate-400 hover:bg-white/[0.04] hover:text-white'"
                        >
                            Kritis (<span x-text="criticalCount"></span>)
                        </button>
                    </div>

                    {{-- Body --}}
                    <div class="max-h-[400px] overflow-y-auto divide-y divide-white/[0.05]">
                        <template x-if="loading">
                            <div class="px-4 py-10 text-center text-xs text-slate-400">
                                Memuat notifikasi...
                            </div>
                        </template>

                        <template x-if="!loading && error && items.length === 0">
                            <div class="px-4 py-10 text-center text-xs text-rose-300">
                                Gagal memuat notifikasi. Sistem akan mencoba lagi otomatis.
                            </div>
                        </template>

                        <template x-if="!loading && !error && filteredItems.length === 0">
                            <div class="px-4 py-10 text-center">
                                <div class="mx-auto flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-400/10 text-emerald-300">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                        class="h-5 w-5" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                                    </svg>
                                </div>
                                <p class="mt-3 text-xs font-medium text-slate-200"
                                    x-text="filter === 'all' ? 'Semua sistem terpantau normal' : 'Tidak ada notifikasi pada filter ini'">
                                </p>
                                <p class="mt-1 text-[11px] text-slate-400">
                                    Diperbarui otomatis setiap 5 detik.
                                </p>
                            </div>
                        </template>

                        <template x-for="item in filteredItems" :key="item.key">
                            <a
                                :href="item.url"
                                @click="markRead(item.key)"
                                class="flex items-start gap-3 px-4 py-3.5 transition hover:bg-white/[0.03]"
                                :class="isRead(item.key) ? 'opacity-70' : 'bg-white/[0.02]'"
                            >
                                <div
                                    class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg"
                                    :class="item.severity === 'critical'
                                        ? 'bg-rose-400/15 text-rose-300'
                                        : (item.severity === 'warning'
                                            ? 'bg-amber-400/15 text-amber-300'
                                            : 'bg-cyan-400/15 text-cyan-300')"
                                >
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                        class="h-4 w-4" stroke-width="1.9">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M12 9v3.5m0 3.5h.01M10.3 4.8 2.9 17.5a2 2 0 0 0 1.73 3h14.74a2 2 0 0 0 1.73-3L13.7 4.8a2 2 0 0 0-3.4 0Z" />
                                    </svg>
                                </div>

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-2">
                                        <p class="truncate text-xs font-semibold text-white" x-text="item.title"></p>
                                        <span
                                            x-show="!isRead(item.key)"
                                            class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full"
                                            :class="item.severity === 'critical' ? 'bg-rose-400' : (item.severity === 'warning' ? 'bg-amber-400' : 'bg-cyan-400')"
                                        ></span>
                                    </div>
                                    <p class="mt-1 line-clamp-2 text-[11px] leading-relaxed text-slate-400" x-text="item.message"></p>
                                    <p
                                        class="mt-1.5 text-[10px] text-slate-400"
                                        :title="item.time_exact"
                                        x-text="item.time_label"
                                    ></p>
                                </div>
                            </a>
                        </template>
                    </div>

                    {{-- Footer --}}
                    <div class="flex items-center justify-between border-t border-white/[0.06] bg-white/[0.015] px-4 py-2.5 text-[11px]">
                        <span class="text-slate-400" x-text="'Diperbarui ' + generatedAt"></span>
                        <a
                            href="{{ route('machine-errors.index') }}"
                            class="font-medium text-cyan-300 transition hover:text-cyan-200"
                        >
                            Lihat Error Mesin →
                        </a>
                    </div>
                </div>
            </div>

        </div>

    </div>

</header>