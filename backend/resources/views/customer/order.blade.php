<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Order Produk · Vending Machine System</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        [x-cloak] {
            display: none !important;
        }

        html {
            background: #060a12;
        }

        body {
            background:
                radial-gradient(circle at 82% 8%, rgba(34, 211, 238, 0.08), transparent 30%),
                radial-gradient(circle at 12% 82%, rgba(59, 130, 246, 0.05), transparent 28%),
                #060a12;
        }

        .grid-bg {
            background-image:
                linear-gradient(rgba(148, 163, 184, 0.025) 1px, transparent 1px),
                linear-gradient(90deg, rgba(148, 163, 184, 0.025) 1px, transparent 1px);
            background-size: 32px 32px;
        }

        .status-pulse {
            animation: pulse-dot 1.8s infinite;
        }

        @keyframes pulse-dot {
            0%, 100% {
                opacity: 1;
                transform: scale(1);
            }
            50% {
                opacity: .4;
                transform: scale(.82);
            }
        }
    </style>
</head>

<body class="min-h-screen text-slate-100 antialiased">
    @php
        $orderConfig = [
            'initialCatalog' => $initialCatalog,
            'urls' => [
                'catalog' => route('customer.order.catalog'),
                'store' => route('customer.order.store'),
                'paySimulateTemplate' => route('customer.order.pay-simulate', ['orderCode' => '__ORDER_CODE__']),
                'dispenseTemplate' => route('customer.order.dispense', ['orderCode' => '__ORDER_CODE__']),
                'statusTemplate' => route('customer.order.status', ['orderCode' => '__ORDER_CODE__']),
            ],
        ];
    @endphp

    <div
        x-data="customerOrderApp(@js($orderConfig))"
        x-init="init()"
        class="grid-bg min-h-screen"
    >
        {{-- ================= HEADER BAR ================= --}}
        <header class="sticky top-0 z-30 border-b border-white/[0.06] bg-[#070b14]/90 backdrop-blur-xl">
            <div class="mx-auto flex max-w-[1440px] flex-col gap-3 px-4 py-3.5 sm:px-6 lg:flex-row lg:items-center lg:justify-between lg:px-8">
                {{-- Brand --}}
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-cyan-400/10 ring-1 ring-cyan-400/20">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                class="h-5 w-5 text-cyan-300" stroke-width="1.8">
                                <rect x="5" y="3" width="14" height="18" rx="2" />
                                <path stroke-linecap="round" d="M8 7h8M8 11h8M8 15h4" />
                            </svg>
                        </div>
                        <div>
                            <div class="text-sm font-bold tracking-[0.18em] text-white">
                                VENDING<span class="text-cyan-400">PANAS</span>
                            </div>
                            <p class="text-[11px] uppercase tracking-[0.16em] text-slate-500">
                                Customer Self-Service Order
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 lg:hidden">
                        <button
                            type="button"
                            @click="refreshCatalog()"
                            :disabled="loadingCatalog"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-white/[0.08] bg-white/[0.03] px-3 py-2 text-xs font-medium text-slate-200 transition hover:bg-white/[0.06] disabled:opacity-50"
                        >
                            Refresh
                        </button>
                        <button
                            type="button"
                            @click="openTrackModal()"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-cyan-400/25 bg-cyan-400/10 px-3 py-2 text-xs font-medium text-cyan-300 transition hover:bg-cyan-400/15"
                        >
                            Lacak
                        </button>
                    </div>
                </div>

                {{-- Machine selector + status + actions --}}
                <div class="flex flex-wrap items-center gap-2.5">
                    <template x-if="machines.length > 0">
                        <div class="flex min-w-[200px] flex-1 items-center gap-2 sm:flex-none">
                            <label for="machine-select" class="sr-only">Pilih Mesin</label>
                            <select
                                id="machine-select"
                                x-model.number="selectedMachineId"
                                @change="onMachineChange()"
                                class="w-full rounded-xl border border-white/[0.09] bg-[#0e1520] px-3.5 py-2 text-sm text-white outline-none transition focus:border-cyan-400/50 sm:w-auto sm:min-w-[220px]"
                            >
                                <template x-for="machine in machines" :key="machine.id">
                                    <option
                                        :value="machine.id"
                                        x-text="`${machine.machine_code} — ${machine.name}`"
                                    ></option>
                                </template>
                            </select>
                        </div>
                    </template>

                    {{-- Machine Online/Offline Pill --}}
                    <template x-if="selectedMachine">
                        <span
                            class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-semibold uppercase tracking-wide"
                            :class="isMachineOnline
                                ? 'border-emerald-400/25 bg-emerald-400/10 text-emerald-300'
                                : 'border-rose-400/25 bg-rose-400/10 text-rose-300'"
                        >
                            <span
                                class="h-2 w-2 rounded-full"
                                :class="isMachineOnline ? 'bg-emerald-400 status-pulse' : 'bg-rose-400'"
                            ></span>
                            <span x-text="selectedMachine.status"></span>
                        </span>
                    </template>

                    {{-- Temperature Pill --}}
                    <template x-if="selectedMachine">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-medium"
                            :class="selectedMachine.is_temperature_safe
                                ? 'border-cyan-400/20 bg-cyan-400/[0.08] text-cyan-200'
                                : 'border-amber-400/25 bg-amber-400/10 text-amber-300'"
                            :title="temperatureTooltip(selectedMachine)"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                class="h-3.5 w-3.5" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 14.76V5a2 2 0 1 0-4 0v9.76a4 4 0 1 0 4 0Z" />
                            </svg>
                            <span x-text="formatTemperatureLabel(selectedMachine)"></span>
                        </span>
                    </template>

                    {{-- Live WIB Clock --}}
                    <span
                        class="hidden items-center gap-1.5 rounded-full border border-white/[0.08] bg-white/[0.03] px-3 py-1.5 text-xs font-medium tabular-nums text-slate-300 xl:inline-flex"
                        title="Waktu lokal tersinkronisasi (WIB / Asia/Jakarta)"
                        x-text="currentClockLabel"
                    ></span>

                    <div class="hidden items-center gap-2 lg:flex">
                        <button
                            type="button"
                            @click="refreshCatalog()"
                            :disabled="loadingCatalog"
                            class="inline-flex items-center gap-2 rounded-xl border border-white/[0.08] bg-white/[0.03] px-3.5 py-2 text-xs font-semibold text-slate-200 transition hover:bg-white/[0.07] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                class="h-3.5 w-3.5" :class="loadingCatalog ? 'animate-spin' : ''" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h5M20 20v-5h-5" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20.49 9A9 9 0 0 0 5.64 5.64L4 9m16 6-1.64 3.36A9 9 0 0 1 3.51 15" />
                            </svg>
                            Refresh Stok
                        </button>
                        <button
                            type="button"
                            @click="openTrackModal()"
                            class="inline-flex items-center gap-2 rounded-xl border border-cyan-400/25 bg-cyan-400/10 px-3.5 py-2 text-xs font-semibold text-cyan-300 transition hover:bg-cyan-400/15"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                class="h-3.5 w-3.5" stroke-width="2">
                                <circle cx="11" cy="11" r="7" />
                                <path stroke-linecap="round" d="m20 20-3.5-3.5" />
                            </svg>
                            Lacak Pesanan
                        </button>
                    </div>
                </div>
            </div>
        </header>

        {{-- ================= MAIN CONTENT ================= --}}
        <main class="mx-auto max-w-[1440px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            {{-- Global notification / error banner --}}
            <div x-show="alertMessage" x-cloak class="mb-6">
                <div
                    class="flex items-start justify-between gap-4 rounded-2xl border px-4 py-3.5 text-sm"
                    :class="alertType === 'error'
                        ? 'border-rose-400/25 bg-rose-400/[0.08] text-rose-200'
                        : 'border-emerald-400/25 bg-emerald-400/[0.08] text-emerald-200'"
                >
                    <p x-text="alertMessage" class="leading-relaxed"></p>
                    <button
                        type="button"
                        @click="clearAlert()"
                        class="shrink-0 rounded-lg px-2 py-1 text-xs font-semibold opacity-80 transition hover:bg-white/10 hover:opacity-100"
                    >
                        Tutup
                    </button>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-12">
                {{-- ================= LEFT: PRODUCT CATALOG ================= --}}
                <section class="space-y-5 lg:col-span-8">
                    {{-- Heading & Location --}}
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-cyan-400">
                                Katalog Tersedia
                            </p>
                            <h1 class="mt-1.5 text-2xl font-semibold tracking-tight text-white">
                                Pilih Makanan Panas
                            </h1>
                            <p class="mt-1 text-sm text-slate-400">
                                <template x-if="selectedMachine">
                                    <span>
                                        Mesin <span class="font-medium text-slate-200" x-text="selectedMachine.name"></span>
                                        <template x-if="selectedMachine.location">
                                            <span> · <span x-text="selectedMachine.location"></span></span>
                                        </template>
                                    </span>
                                </template>
                                <template x-if="!selectedMachine">
                                    <span>Belum ada mesin vending yang tersedia.</span>
                                </template>
                            </p>
                        </div>

                        <p class="text-xs text-slate-500">
                            <span x-text="filteredSlots.length"></span> slot ditampilkan
                        </p>
                    </div>

                    {{-- Offline Warning --}}
                    <div
                        x-show="selectedMachine && !isMachineOnline"
                        x-cloak
                        class="rounded-2xl border border-rose-400/25 bg-rose-400/[0.08] px-4 py-3.5 text-sm text-rose-200"
                    >
                        Mesin sedang <strong class="font-semibold">OFFLINE</strong>. Pemesanan sementara tidak tersedia hingga mesin kembali online.
                    </div>

                    {{-- Search & Category Filter --}}
                    <div class="rounded-2xl border border-white/[0.06] bg-[#0b111c]/90 p-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <div class="relative flex-1">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                    class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" stroke-width="1.8">
                                    <circle cx="11" cy="11" r="7" />
                                    <path stroke-linecap="round" d="m20 20-3.5-3.5" />
                                </svg>
                                <input
                                    type="text"
                                    x-model="searchQuery"
                                    placeholder="Cari nama produk atau kode slot (mis. A01)..."
                                    class="w-full rounded-xl border border-white/[0.08] bg-white/[0.03] py-2.5 pl-10 pr-4 text-sm text-white placeholder:text-slate-500 outline-none transition focus:border-cyan-400/40"
                                >
                            </div>
                        </div>

                        <div x-show="categories.length > 0" class="mt-3 flex flex-wrap gap-2">
                            <button
                                type="button"
                                @click="selectedCategoryId = null"
                                class="rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
                                :class="selectedCategoryId === null
                                    ? 'bg-cyan-400 text-slate-950'
                                    : 'border border-white/[0.08] bg-white/[0.02] text-slate-300 hover:bg-white/[0.06]'"
                            >
                                Semua
                            </button>
                            <template x-for="category in categories" :key="category.id">
                                <button
                                    type="button"
                                    @click="selectedCategoryId = category.id"
                                    class="rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
                                    :class="selectedCategoryId === category.id
                                        ? 'bg-cyan-400 text-slate-950'
                                        : 'border border-white/[0.08] bg-white/[0.02] text-slate-300 hover:bg-white/[0.06]'"
                                    x-text="category.name"
                                ></button>
                            </template>
                        </div>
                    </div>

                    {{-- Empty States --}}
                    <template x-if="machines.length === 0">
                        <div class="rounded-2xl border border-white/[0.06] bg-[#0b111c] px-6 py-16 text-center">
                            <p class="text-base font-medium text-slate-200">Belum ada mesin terdaftar</p>
                            <p class="mt-1.5 text-sm text-slate-500">Hubungi operator untuk menambahkan mesin vending terlebih dahulu.</p>
                        </div>
                    </template>

                    <template x-if="machines.length > 0 && slots.length === 0">
                        <div class="rounded-2xl border border-white/[0.06] bg-[#0b111c] px-6 py-16 text-center">
                            <p class="text-base font-medium text-slate-200">Belum ada produk aktif di mesin ini</p>
                            <p class="mt-1.5 text-sm text-slate-500">Coba pilih mesin lain atau klik Refresh Stok.</p>
                        </div>
                    </template>

                    <template x-if="slots.length > 0 && filteredSlots.length === 0">
                        <div class="rounded-2xl border border-white/[0.06] bg-[#0b111c] px-6 py-16 text-center">
                            <p class="text-base font-medium text-slate-200">Produk tidak ditemukan</p>
                            <p class="mt-1.5 text-sm text-slate-500">Ubah kata kunci pencarian atau filter kategori.</p>
                            <button
                                type="button"
                                @click="searchQuery = ''; selectedCategoryId = null"
                                class="mt-4 rounded-xl border border-white/[0.1] px-4 py-2 text-xs font-semibold text-slate-200 transition hover:bg-white/[0.05]"
                            >
                                Reset Filter
                            </button>
                        </div>
                    </template>

                    {{-- Product Card Grid --}}
                    <div
                        x-show="filteredSlots.length > 0"
                        class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                    >
                        <template x-for="slot in filteredSlots" :key="slot.slot_id">
                            <button
                                type="button"
                                @click="selectSlot(slot)"
                                :disabled="!canSelectSlot(slot)"
                                class="group flex flex-col overflow-hidden rounded-2xl border text-left transition"
                                :class="{
                                    'border-cyan-400/60 bg-cyan-400/[0.06] ring-1 ring-cyan-400/30': selectedSlotId === slot.slot_id && !activeOrder,
                                    'border-white/[0.07] bg-[#0b111c] hover:border-cyan-400/30 hover:bg-[#0f172a]': selectedSlotId !== slot.slot_id && canSelectSlot(slot),
                                    'cursor-not-allowed border-white/[0.05] bg-[#0b111c]/60 opacity-55': !canSelectSlot(slot),
                                }"
                            >
                                {{-- Image --}}
                                <div class="relative aspect-[16/10] w-full overflow-hidden bg-slate-900/80">
                                    <template x-if="slot.product.image">
                                        <img
                                            :src="slot.product.image"
                                            :alt="slot.product.name"
                                            class="h-full w-full object-cover transition duration-300 group-hover:scale-[1.03]"
                                            loading="lazy"
                                        >
                                    </template>
                                    <template x-if="!slot.product.image">
                                        <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-slate-800/80 to-slate-950 text-cyan-400/50">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                                class="h-10 w-10" stroke-width="1.4">
                                                <rect x="4" y="4" width="16" height="16" rx="3" />
                                                <path stroke-linecap="round" d="M8 15l2.5-3 2 2 2-2.5L17 15" />
                                            </svg>
                                        </div>
                                    </template>

                                    {{-- Slot badge --}}
                                    <span
                                        class="absolute left-3 top-3 rounded-lg border border-white/15 bg-slate-950/80 px-2.5 py-1 text-[11px] font-bold tracking-wider text-cyan-300 backdrop-blur"
                                        x-text="`Slot ${slot.slot_code}`"
                                    ></span>

                                    {{-- Stock badge --}}
                                    <span
                                        class="absolute right-3 top-3 rounded-full px-2.5 py-1 text-[11px] font-semibold backdrop-blur"
                                        :class="slot.available_qty > 0
                                            ? 'bg-emerald-500/20 text-emerald-200 ring-1 ring-emerald-400/30'
                                            : (slot.is_expired
                                                ? 'bg-amber-500/25 text-amber-200 ring-1 ring-amber-400/35'
                                                : 'bg-rose-500/25 text-rose-200 ring-1 ring-rose-400/35')"
                                        x-text="slot.available_qty > 0 ? `Tersedia: ${slot.available_qty}` : (slot.is_expired ? 'Kedaluwarsa' : 'Habis')"
                                    ></span>
                                </div>

                                {{-- Details --}}
                                <div class="flex flex-1 flex-col p-4">
                                    <p class="text-[11px] font-medium uppercase tracking-[0.14em] text-slate-500" x-text="slot.product.category_name"></p>
                                    <h3 class="mt-1 text-base font-semibold text-white" x-text="slot.product.name"></h3>
                                    <p
                                        x-show="slot.product.description"
                                        class="mt-1.5 line-clamp-2 text-xs leading-relaxed text-slate-400"
                                        x-text="slot.product.description"
                                    ></p>

                                    <div class="mt-auto flex items-end justify-between pt-4">
                                        <div>
                                            <p class="text-[11px] text-slate-500">Harga</p>
                                            <p class="text-base font-bold text-cyan-300" x-text="formatRupiah(slot.product.price)"></p>
                                        </div>
                                        <span
                                            class="rounded-lg px-2.5 py-1 text-[11px] font-semibold transition"
                                            :class="selectedSlotId === slot.slot_id && !activeOrder
                                                ? 'bg-cyan-400 text-slate-950'
                                                : (canSelectSlot(slot) ? 'bg-white/[0.06] text-slate-200 group-hover:bg-cyan-400/20 group-hover:text-cyan-200' : 'bg-white/[0.03] text-slate-500')"
                                            x-text="selectedSlotId === slot.slot_id && !activeOrder ? 'Dipilih' : (canSelectSlot(slot) ? 'Pilih' : (slot.is_expired ? 'Lewat masa simpan' : 'Tidak tersedia'))"
                                        ></span>
                                    </div>
                                </div>
                            </button>
                        </template>
                    </div>
                </section>

                {{-- ================= RIGHT: ORDER & DISPENSE PANEL ================= --}}
                <aside class="lg:col-span-4">
                    <div class="sticky top-24 rounded-2xl border border-white/[0.07] bg-[#0b111c]/95 p-5 shadow-2xl shadow-black/30">
                        {{-- -------- MODE A: NO ACTIVE ORDER -------- --}}
                        <div x-show="!activeOrder" class="space-y-5">
                            <div class="flex items-center justify-between border-b border-white/[0.06] pb-4">
                                <div>
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-cyan-400">
                                        Ringkasan Pesanan
                                    </p>
                                    <h2 class="mt-1 text-lg font-semibold text-white">Checkout Customer</h2>
                                </div>
                                <span class="rounded-full bg-white/[0.05] px-2.5 py-1 text-[11px] font-medium text-slate-400">
                                    1 slot / order
                                </span>
                            </div>

                            <template x-if="!selectedSlot">
                                <div class="rounded-xl border border-dashed border-white/[0.1] bg-white/[0.015] px-4 py-10 text-center">
                                    <p class="text-sm font-medium text-slate-300">Belum ada produk dipilih</p>
                                    <p class="mt-1 text-xs text-slate-500">Klik salah satu produk yang tersedia di katalog untuk mulai memesan.</p>
                                </div>
                            </template>

                            <template x-if="selectedSlot">
                                <div class="space-y-5">
                                    {{-- Selected Item Card --}}
                                    <div class="flex gap-3 rounded-xl border border-white/[0.06] bg-white/[0.025] p-3">
                                        <div class="h-16 w-16 shrink-0 overflow-hidden rounded-lg bg-slate-900">
                                            <template x-if="selectedSlot.product.image">
                                                <img :src="selectedSlot.product.image" :alt="selectedSlot.product.name" class="h-full w-full object-cover">
                                            </template>
                                            <template x-if="!selectedSlot.product.image">
                                                <div class="flex h-full w-full items-center justify-center text-cyan-400/50">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" class="h-6 w-6" stroke-width="1.6">
                                                        <rect x="4" y="4" width="16" height="16" rx="2" />
                                                        <path stroke-linecap="round" d="M8 15l2.5-3 2 2 2-2.5L17 15" />
                                                    </svg>
                                                </div>
                                            </template>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-sm font-semibold text-white" x-text="selectedSlot.product.name"></p>
                                            <p class="mt-0.5 text-xs text-slate-400">
                                                Slot <span class="font-semibold text-cyan-300" x-text="selectedSlot.slot_code"></span>
                                                · Tersedia <span x-text="selectedSlot.available_qty"></span>
                                            </p>
                                            <p class="mt-1 text-sm font-semibold text-slate-200" x-text="formatRupiah(selectedSlot.product.price)"></p>
                                        </div>
                                    </div>

                                    {{-- Quantity Stepper --}}
                                    <div class="flex items-center justify-between">
                                        <div>
                                            <p class="text-sm font-medium text-slate-200">Jumlah</p>
                                            <p class="text-xs text-slate-500">Maksimal <span x-text="selectedSlot.available_qty"></span> unit</p>
                                        </div>
                                        <div class="flex items-center gap-2 rounded-xl border border-white/[0.08] bg-slate-950/70 p-1">
                                            <button
                                                type="button"
                                                @click="decrementQty()"
                                                :disabled="quantity <= 1"
                                                class="flex h-8 w-8 items-center justify-center rounded-lg text-lg font-bold text-slate-200 transition hover:bg-white/[0.08] disabled:cursor-not-allowed disabled:opacity-35"
                                                aria-label="Kurangi jumlah"
                                            >
                                                −
                                            </button>
                                            <span class="min-w-[2.25rem] text-center text-sm font-semibold text-white" x-text="quantity"></span>
                                            <button
                                                type="button"
                                                @click="incrementQty()"
                                                :disabled="quantity >= selectedSlot.available_qty"
                                                class="flex h-8 w-8 items-center justify-center rounded-lg text-lg font-bold text-slate-200 transition hover:bg-white/[0.08] disabled:cursor-not-allowed disabled:opacity-35"
                                                aria-label="Tambah jumlah"
                                            >
                                                +
                                            </button>
                                        </div>
                                    </div>

                                    {{-- Total Preview --}}
                                    <div class="space-y-2 border-t border-white/[0.06] pt-4 text-sm">
                                        <div class="flex items-center justify-between text-slate-400">
                                            <span>Harga satuan</span>
                                            <span x-text="formatRupiah(selectedSlot.product.price)"></span>
                                        </div>
                                        <div class="flex items-center justify-between text-slate-400">
                                            <span>Jumlah</span>
                                            <span x-text="`${quantity} unit`"></span>
                                        </div>
                                        <div class="flex items-center justify-between pt-2 text-base font-bold text-white">
                                            <span>Total</span>
                                            <span class="text-cyan-300" x-text="formatRupiah(selectedSlot.product.price * quantity)"></span>
                                        </div>
                                    </div>

                                    <p class="rounded-xl border border-white/[0.06] bg-white/[0.02] px-3 py-2 text-[11px] leading-relaxed text-slate-400">
                                        Catatan: vending machine memproses 1 slot produk per pesanan. Stok akan direservasi saat pesanan dibuat.
                                    </p>

                                    <button
                                        type="button"
                                        @click="createOrder()"
                                        :disabled="!canCreateOrder"
                                        class="flex w-full items-center justify-center gap-2 rounded-xl bg-cyan-400 px-4 py-3 text-sm font-bold text-slate-950 transition hover:bg-cyan-300 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        <svg x-show="submitting" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"></path>
                                        </svg>
                                        <span x-text="submitting ? 'Membuat Pesanan...' : 'Buat Pesanan'"></span>
                                    </button>
                                </div>
                            </template>
                        </div>

                        {{-- -------- MODE B: ACTIVE ORDER -------- --}}
                        <div x-show="activeOrder" x-cloak class="space-y-5">
                            <template x-if="activeOrder">
                                <div class="space-y-5">
                                    {{-- Order Code & Status --}}
                                    <div class="border-b border-white/[0.06] pb-4">
                                        <div class="flex items-start justify-between gap-3">
                                            <div class="min-w-0">
                                                <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-cyan-400">
                                                    Status Pesanan
                                                </p>
                                                <div class="mt-1 flex items-center gap-2">
                                                    <h2 class="truncate font-mono text-sm font-bold text-white" x-text="activeOrder.order_code"></h2>
                                                    <button
                                                        type="button"
                                                        @click="copyOrderCode()"
                                                        class="shrink-0 rounded-md border border-white/[0.1] bg-white/[0.04] px-2 py-0.5 text-[10px] font-semibold text-slate-300 transition hover:bg-white/[0.1]"
                                                        x-text="copied ? 'Disalin' : 'Salin'"
                                                    ></button>
                                                </div>
                                            </div>
                                            <span
                                                class="shrink-0 rounded-full px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide"
                                                :class="orderBadgeClass(activeOrder.status)"
                                                x-text="activeOrder.status"
                                            ></span>
                                        </div>
                                    </div>

                                    {{-- 4-Step Progress Bar --}}
                                    <ol class="space-y-2.5">
                                        <template x-for="(step, idx) in orderSteps" :key="step.key">
                                            <li class="flex items-start gap-3">
                                                <span
                                                    class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[11px] font-bold"
                                                    :class="stepCircleClass(idx)"
                                                    x-text="stepSymbol(idx)"
                                                ></span>
                                                <div class="min-w-0">
                                                    <p
                                                        class="text-xs font-semibold"
                                                        :class="stepTextClass(idx)"
                                                        x-text="step.title"
                                                    ></p>
                                                    <p class="text-[11px] text-slate-500" x-text="step.desc"></p>
                                                </div>
                                            </li>
                                        </template>
                                    </ol>

                                    {{-- Order Summary --}}
                                    <div class="rounded-xl border border-white/[0.06] bg-white/[0.025] p-3.5 text-xs">
                                        <div class="flex items-center justify-between text-slate-400">
                                            <span>Mesin</span>
                                            <span class="font-medium text-slate-200" x-text="activeOrder.machine ? `${activeOrder.machine.machine_code} · ${activeOrder.machine.name}` : '—'"></span>
                                        </div>
                                        <template x-for="item in activeOrder.items" :key="`${item.slot_id}-${item.product_id}`">
                                            <div class="mt-2 border-t border-white/[0.05] pt-2">
                                                <div class="flex items-center justify-between">
                                                    <span class="font-medium text-white" x-text="item.product_name"></span>
                                                    <span class="text-slate-300" x-text="`${item.quantity}x`"></span>
                                                </div>
                                                <p class="mt-0.5 text-[11px] text-slate-500">
                                                    Slot <span class="text-cyan-300" x-text="item.slot_code"></span>
                                                    · <span x-text="formatRupiah(item.price)"></span> / unit
                                                </p>
                                            </div>
                                        </template>
                                        <div class="mt-3 flex items-center justify-between border-t border-white/[0.06] pt-2.5 text-sm font-bold text-white">
                                            <span>Total</span>
                                            <span class="text-cyan-300" x-text="formatRupiah(activeOrder.total_amount)"></span>
                                        </div>
                                        <p x-show="activeOrder.created_at" class="mt-2 text-[11px] text-slate-500">
                                            Dibuat: <span x-text="formatLocalDateTime(activeOrder.created_at)"></span>
                                        </p>
                                    </div>

                                    {{-- Contextual Action: PENDING -> Simulate Payment --}}
                                    <div x-show="activeOrder.status === 'PENDING'" class="space-y-3">
                                        <div class="rounded-xl border border-amber-400/20 bg-amber-400/[0.07] p-3 text-xs text-amber-200">
                                            <p class="font-semibold">Simulasi Pembayaran (Dev/Demo)</p>
                                            <p class="mt-1 text-amber-200/80">
                                                Pembayaran sungguhan diproses oleh sistem eksternal. Untuk pengujian alur, gunakan tombol simulasi di bawah.
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="simulatePayment()"
                                            :disabled="submitting"
                                            class="flex w-full items-center justify-center gap-2 rounded-xl bg-amber-400 px-4 py-3 text-sm font-bold text-slate-950 transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-50"
                                        >
                                            <svg x-show="submitting" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"></path>
                                            </svg>
                                            <span x-text="submitting ? 'Memproses Pembayaran...' : 'Simulasi Bayar Sekarang'"></span>
                                        </button>
                                    </div>

                                    {{-- Contextual Action: READY_TO_DISPENSE -> Start Dispense --}}
                                    <div x-show="activeOrder.status === 'READY_TO_DISPENSE'" class="space-y-3">
                                        <div
                                            class="rounded-xl border p-3 text-xs"
                                            :class="activeOrder.machine && activeOrder.machine.is_temperature_safe
                                                ? 'border-emerald-400/20 bg-emerald-400/[0.07] text-emerald-200'
                                                : 'border-amber-400/25 bg-amber-400/[0.08] text-amber-200'"
                                        >
                                            <p class="font-semibold" x-text="activeOrder.machine && activeOrder.machine.is_temperature_safe ? 'Suhu mesin aman untuk dispense' : 'Periksa kondisi suhu mesin'"></p>
                                            <p class="mt-1 opacity-85" x-text="activeOrder.machine ? temperatureTooltip(activeOrder.machine) : 'Data suhu mesin belum tersedia.'"></p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="startDispense()"
                                            :disabled="submitting"
                                            class="flex w-full items-center justify-center gap-2 rounded-xl bg-cyan-400 px-4 py-3 text-sm font-bold text-slate-950 transition hover:bg-cyan-300 disabled:cursor-not-allowed disabled:opacity-50"
                                        >
                                            <svg x-show="submitting" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"></path>
                                            </svg>
                                            <span x-text="submitting ? 'Mengirim Perintah...' : 'Mulai Dispense'"></span>
                                        </button>
                                    </div>

                                    {{-- Contextual Action: DISPENSING -> Live Polling --}}
                                    <div x-show="activeOrder.status === 'DISPENSING'" class="space-y-3">
                                        <div class="rounded-xl border border-cyan-400/25 bg-cyan-400/[0.08] p-4 text-center">
                                            <div class="mx-auto flex h-10 w-10 items-center justify-center rounded-full bg-cyan-400/15">
                                                <span class="h-3.5 w-3.5 rounded-full bg-cyan-300 status-pulse"></span>
                                            </div>
                                            <p class="mt-3 text-sm font-semibold text-cyan-200">Mesin sedang mengeluarkan produk...</p>
                                            <p class="mt-1 text-xs text-slate-400">Status diperbarui otomatis setiap 2 detik.</p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="pollOrderStatus()"
                                            class="w-full rounded-xl border border-white/[0.1] bg-white/[0.03] px-4 py-2.5 text-xs font-semibold text-slate-200 transition hover:bg-white/[0.07]"
                                        >
                                            Cek Status Sekarang
                                        </button>
                                    </div>

                                    {{-- Contextual Action: COMPLETED --}}
                                    <div x-show="activeOrder.status === 'COMPLETED'" class="space-y-3">
                                        <div class="rounded-xl border border-emerald-400/25 bg-emerald-400/[0.08] p-4 text-center">
                                            <p class="text-sm font-semibold text-emerald-200">Produk berhasil dikeluarkan!</p>
                                            <p class="mt-1 text-xs text-emerald-200/75">Silakan ambil pesanan Anda pada tray pengambilan.</p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="resetOrderAndRefresh()"
                                            class="w-full rounded-xl bg-emerald-400 px-4 py-3 text-sm font-bold text-slate-950 transition hover:bg-emerald-300"
                                        >
                                            Pesan Lagi
                                        </button>
                                    </div>

                                    {{-- Contextual Action: FAILED --}}
                                    <div x-show="activeOrder.status === 'FAILED'" class="space-y-3">
                                        <div class="rounded-xl border border-rose-400/25 bg-rose-400/[0.08] p-4">
                                            <p class="text-sm font-semibold text-rose-200">Dispense gagal</p>
                                            <p class="mt-1 text-xs leading-relaxed text-rose-200/80">
                                                Terjadi kendala saat mengeluarkan produk. Silakan simpan kode order ini untuk pemeriksaan rekonsiliasi atau pengembalian dana oleh operator.
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="resetOrderAndRefresh()"
                                            class="w-full rounded-xl bg-cyan-400 px-4 py-3 text-sm font-bold text-slate-950 transition hover:bg-cyan-300"
                                        >
                                            Buat Pesanan Baru
                                        </button>
                                    </div>

                                    <div class="border-t border-white/[0.06] pt-3">
                                        <button
                                            type="button"
                                            @click="resetOrderAndRefresh()"
                                            class="w-full rounded-xl border border-white/[0.08] px-4 py-2 text-xs font-medium text-slate-400 transition hover:bg-white/[0.04] hover:text-slate-200"
                                        >
                                            Pesanan Baru / Tutup
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </aside>
            </div>
        </main>

        {{-- ================= TRACK ORDER MODAL ================= --}}
        <div
            x-show="showTrackModal"
            x-cloak
            @keydown.escape.window="closeTrackModal()"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm"
        >
            <div
                @click.outside="closeTrackModal()"
                class="w-full max-w-md rounded-2xl border border-white/[0.08] bg-[#0b111c] p-6 shadow-2xl"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-cyan-400">
                            Lacak Pesanan
                        </p>
                        <h2 class="mt-1 text-lg font-semibold text-white">Masukkan Kode Order</h2>
                    </div>
                    <button
                        type="button"
                        @click="closeTrackModal()"
                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-white/[0.06] hover:text-white"
                        aria-label="Tutup modal"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" class="h-5 w-5" stroke-width="1.8">
                            <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18" />
                        </svg>
                    </button>
                </div>

                <form @submit.prevent="trackOrderByCode()" class="mt-5 space-y-4">
                    <div>
                        <label for="track-order-code" class="mb-1.5 block text-xs font-medium text-slate-300">Kode Order</label>
                        <input
                            id="track-order-code"
                            type="text"
                            x-model="trackOrderCode"
                            placeholder="Contoh: ORD-01J..."
                            required
                            class="w-full rounded-xl border border-white/[0.1] bg-slate-950 px-4 py-3 text-sm text-white placeholder:text-slate-600 outline-none focus:border-cyan-400/50"
                        >
                        <p x-show="trackError" class="mt-2 text-xs text-rose-300" x-text="trackError"></p>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            @click="closeTrackModal()"
                            class="rounded-xl border border-white/[0.1] px-4 py-2.5 text-xs font-semibold text-slate-300 transition hover:bg-white/[0.05]"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="tracking"
                            class="rounded-xl bg-cyan-400 px-4 py-2.5 text-xs font-bold text-slate-950 transition hover:bg-cyan-300 disabled:opacity-50"
                            x-text="tracking ? 'Mencari...' : 'Cari Pesanan'"
                        ></button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function customerOrderApp(config) {
            const STORAGE_ORDER_KEY = 'vending_customer_active_order_code';
            const STORAGE_PAY_KEY_PREFIX = 'vending_customer_pay_key_';

            return {
                machines: config.initialCatalog.machines || [],
                selectedMachineId: config.initialCatalog.selected_machine_id || null,
                slots: config.initialCatalog.slots || [],
                categories: config.initialCatalog.categories || [],

                searchQuery: '',
                selectedCategoryId: null,
                selectedSlotId: null,
                quantity: 1,

                activeOrder: null,
                paymentIdempotencyKey: null,
                pollTimer: null,
                catalogTimer: null,
                clockTimer: null,
                currentClockLabel: '',

                loadingCatalog: false,
                submitting: false,
                alertMessage: '',
                alertType: 'error',
                copied: false,

                showTrackModal: false,
                trackOrderCode: '',
                trackError: '',
                tracking: false,

                get selectedMachine() {
                    return this.machines.find(m => Number(m.id) === Number(this.selectedMachineId)) || null;
                },

                get isMachineOnline() {
                    return this.selectedMachine && String(this.selectedMachine.status).toUpperCase() === 'ONLINE';
                },

                get filteredSlots() {
                    const q = this.searchQuery.trim().toLowerCase();

                    return this.slots.filter(slot => {
                        if (this.selectedCategoryId !== null && Number(slot.product.category_id) !== Number(this.selectedCategoryId)) {
                            return false;
                        }

                        if (!q) {
                            return true;
                        }

                        const name = (slot.product.name || '').toLowerCase();
                        const desc = (slot.product.description || '').toLowerCase();
                        const code = (slot.slot_code || '').toLowerCase();

                        return name.includes(q) || desc.includes(q) || code.includes(q);
                    });
                },

                get selectedSlot() {
                    return this.slots.find(s => Number(s.slot_id) === Number(this.selectedSlotId)) || null;
                },

                get canCreateOrder() {
                    return Boolean(
                        this.selectedMachine
                        && this.isMachineOnline
                        && this.selectedSlot
                        && this.selectedSlot.available_qty >= this.quantity
                        && this.quantity >= 1
                        && !this.submitting
                    );
                },

                get orderSteps() {
                    const isFailed = this.activeOrder && this.activeOrder.status === 'FAILED';
                    return [
                        { key: 'PENDING', title: 'Pesanan Dibuat', desc: 'Stok berhasil direservasi' },
                        { key: 'READY_TO_DISPENSE', title: 'Pembayaran Terkonfirmasi', desc: 'Siap diproses mesin' },
                        { key: 'DISPENSING', title: 'Mengeluarkan Produk', desc: 'Menunggu konfirmasi mesin' },
                        {
                            key: 'FINAL',
                            title: isFailed ? 'Dispense Gagal' : 'Selesai',
                            desc: isFailed ? 'Perlu pemeriksaan operator' : 'Silakan ambil pesanan Anda',
                        },
                    ];
                },

                async init() {
                    this.updateClock();
                    this.clockTimer = setInterval(() => {
                        this.updateClock();
                    }, 1000);

                    const savedOrderCode = sessionStorage.getItem(STORAGE_ORDER_KEY);
                    if (savedOrderCode) {
                        await this.loadOrderStatus(savedOrderCode, true);
                    }

                    this.catalogTimer = setInterval(() => {
                        if (document.hidden || this.pollTimer || this.loadingCatalog || this.submitting) {
                            return;
                        }
                        this.refreshCatalog(true);
                    }, 10000);
                },

                csrfToken() {
                    const meta = document.querySelector('meta[name="csrf-token"]');
                    return meta ? meta.getAttribute('content') : '';
                },

                buildUrl(template, orderCode) {
                    return template.replace('__ORDER_CODE__', encodeURIComponent(orderCode));
                },

                async apiRequest(url, options = {}) {
                    const headers = {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(options.headers || {}),
                    };

                    if (options.method && options.method.toUpperCase() !== 'GET') {
                        headers['Content-Type'] = 'application/json';
                        headers['X-CSRF-TOKEN'] = this.csrfToken();
                    }

                    const response = await fetch(url, {
                        ...options,
                        headers,
                    });

                    let payload = {};
                    try {
                        payload = await response.json();
                    } catch (_) {
                        payload = {};
                    }

                    return { ok: response.ok, status: response.status, payload };
                },

                extractErrorMessage(payload, fallback) {
                    if (payload && payload.errors && typeof payload.errors === 'object') {
                        const messages = Object.values(payload.errors)
                            .flat()
                            .filter(Boolean);
                        if (messages.length > 0) {
                            return messages.join(' ');
                        }
                    }

                    if (payload && payload.message) {
                        return payload.message;
                    }

                    return fallback;
                },

                showAlert(message, type = 'error') {
                    this.alertMessage = message;
                    this.alertType = type;
                },

                clearAlert() {
                    this.alertMessage = '';
                },

                formatRupiah(value) {
                    const number = Number(value || 0);
                    return 'Rp ' + number.toLocaleString('id-ID', { maximumFractionDigits: 0 });
                },

                updateClock() {
                    this.currentClockLabel = this.formatLocalDateTime(new Date().toISOString());
                },

                formatLocalDateTime(isoString) {
                    if (!isoString) return '—';
                    const date = new Date(isoString);
                    if (Number.isNaN(date.getTime())) return '—';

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

                    return fmt.format(date).replace(/\./g, ':') + ' WIB';
                },

                formatTemperatureLabel(machine) {
                    if (machine.temperature === null || machine.temperature === undefined) {
                        return `Suhu N/A / batas ${Number(machine.temperature_threshold).toFixed(0)}°C`;
                    }

                    const temp = Number(machine.temperature).toFixed(1);
                    const threshold = Number(machine.temperature_threshold).toFixed(0);
                    const suffix = machine.is_temperature_fresh ? '' : ' (stale)';

                    return `${temp}°C / batas ${threshold}°C${suffix}`;
                },

                temperatureTooltip(machine) {
                    if (machine.temperature === null || machine.temperature === undefined) {
                        return 'Telemetry suhu belum tersedia dari mesin.';
                    }

                    const temp = Number(machine.temperature).toFixed(1);
                    const threshold = Number(machine.temperature_threshold).toFixed(1);

                    if (!machine.is_temperature_fresh) {
                        const maxAge = machine.temperature_stale_seconds || 30;
                        return `Suhu terakhir ${temp}°C sudah melewati batas kesegaran ${maxAge} detik. Tunggu telemetry terbaru dari mesin.`;
                    }

                    if (Number(machine.temperature) > Number(machine.temperature_threshold)) {
                        return `Suhu mesin (${temp}°C) melebihi batas aman (${threshold}°C).`;
                    }

                    return `Suhu mesin ${temp}°C (batas aman ${threshold}°C) dan data masih segar.`;
                },

                canSelectSlot(slot) {
                    return Boolean(this.isMachineOnline && Number(slot.available_qty) > 0);
                },

                selectSlot(slot) {
                    if (!this.canSelectSlot(slot)) {
                        return;
                    }

                    if (this.activeOrder) {
                        this.stopPolling();
                        this.activeOrder = null;
                        this.paymentIdempotencyKey = null;
                        sessionStorage.removeItem(STORAGE_ORDER_KEY);
                    }

                    this.selectedSlotId = slot.slot_id;
                    this.quantity = 1;
                    this.clearAlert();
                },

                incrementQty() {
                    if (!this.selectedSlot) return;
                    if (this.quantity < this.selectedSlot.available_qty) {
                        this.quantity += 1;
                    }
                },

                decrementQty() {
                    if (this.quantity > 1) {
                        this.quantity -= 1;
                    }
                },

                async onMachineChange() {
                    this.selectedSlotId = null;
                    this.selectedCategoryId = null;
                    this.quantity = 1;
                    await this.refreshCatalog();
                },

                async refreshCatalog(silent = false) {
                    if (!silent) {
                        this.loadingCatalog = true;
                    }
                    try {
                        const params = new URLSearchParams();
                        if (this.selectedMachineId) {
                            params.set('machine_id', this.selectedMachineId);
                        }

                        const url = params.toString()
                            ? `${config.urls.catalog}?${params.toString()}`
                            : config.urls.catalog;

                        const { ok, payload } = await this.apiRequest(url, { method: 'GET' });
                        if (!ok || !payload.data) {
                            if (!silent) {
                                this.showAlert(this.extractErrorMessage(payload, 'Gagal memuat katalog terbaru.'), 'error');
                            }
                            return;
                        }

                        this.machines = payload.data.machines || [];
                        this.selectedMachineId = payload.data.selected_machine_id || null;
                        this.slots = payload.data.slots || [];
                        this.categories = payload.data.categories || [];

                        if (this.selectedSlotId) {
                            const updatedSlot = this.slots.find(s => Number(s.slot_id) === Number(this.selectedSlotId));
                            if (!updatedSlot || updatedSlot.available_qty <= 0) {
                                this.selectedSlotId = null;
                                this.quantity = 1;
                            } else if (this.quantity > updatedSlot.available_qty) {
                                this.quantity = updatedSlot.available_qty;
                            }
                        }
                    } catch (_) {
                        if (!silent) {
                            this.showAlert('Tidak dapat menghubungi server saat memperbarui stok.', 'error');
                        }
                    } finally {
                        if (!silent) {
                            this.loadingCatalog = false;
                        }
                    }
                },

                getOrCreateIdempotencyKey(orderCode) {
                    const storageKey = STORAGE_PAY_KEY_PREFIX + orderCode;
                    let key = sessionStorage.getItem(storageKey);
                    if (!key) {
                        const rand = Math.random().toString(36).slice(2, 10).toUpperCase();
                        key = `SIM-PAY-${orderCode}-${rand}`;
                        sessionStorage.setItem(storageKey, key);
                    }
                    return key;
                },

                setActiveOrder(order) {
                    this.activeOrder = order;
                    sessionStorage.setItem(STORAGE_ORDER_KEY, order.order_code);

                    if (order.status === 'PENDING') {
                        this.paymentIdempotencyKey = this.getOrCreateIdempotencyKey(order.order_code);
                    }

                    if (order.status === 'DISPENSING') {
                        this.startPolling();
                    } else {
                        this.stopPolling();
                    }
                },

                async createOrder() {
                    if (!this.canCreateOrder) return;

                    this.submitting = true;
                    this.clearAlert();

                    try {
                        const { ok, payload } = await this.apiRequest(config.urls.store, {
                            method: 'POST',
                            body: JSON.stringify({
                                machine_id: this.selectedMachineId,
                                items: [
                                    {
                                        product_id: this.selectedSlot.product.id,
                                        slot_id: this.selectedSlot.slot_id,
                                        quantity: this.quantity,
                                    },
                                ],
                            }),
                        });

                        if (!ok || !payload.data) {
                            this.showAlert(this.extractErrorMessage(payload, 'Gagal membuat pesanan.'), 'error');
                            await this.refreshCatalog();
                            return;
                        }

                        this.setActiveOrder(payload.data);
                        this.showAlert(payload.message || 'Pesanan berhasil dibuat.', 'success');
                        await this.refreshCatalog();
                    } catch (_) {
                        this.showAlert('Terjadi gangguan jaringan saat membuat pesanan.', 'error');
                    } finally {
                        this.submitting = false;
                    }
                },

                async simulatePayment() {
                    if (!this.activeOrder || this.submitting) return;

                    this.submitting = true;
                    this.clearAlert();

                    const orderCode = this.activeOrder.order_code;
                    const idempotencyKey = this.paymentIdempotencyKey || this.getOrCreateIdempotencyKey(orderCode);
                    this.paymentIdempotencyKey = idempotencyKey;

                    try {
                        const url = this.buildUrl(config.urls.paySimulateTemplate, orderCode);
                        const { ok, payload } = await this.apiRequest(url, {
                            method: 'POST',
                            body: JSON.stringify({
                                idempotency_key: idempotencyKey,
                            }),
                        });

                        if (!ok || !payload.data) {
                            this.showAlert(this.extractErrorMessage(payload, 'Simulasi pembayaran gagal.'), 'error');
                            await this.loadOrderStatus(orderCode, true);
                            return;
                        }

                        this.setActiveOrder(payload.data);
                        this.showAlert(payload.message || 'Pembayaran simulasi berhasil dikonfirmasi.', 'success');
                    } catch (_) {
                        this.showAlert('Terjadi gangguan jaringan saat konfirmasi pembayaran.', 'error');
                    } finally {
                        this.submitting = false;
                    }
                },

                async startDispense() {
                    if (!this.activeOrder || this.submitting) return;

                    this.submitting = true;
                    this.clearAlert();

                    const orderCode = this.activeOrder.order_code;

                    try {
                        const url = this.buildUrl(config.urls.dispenseTemplate, orderCode);
                        const { ok, payload } = await this.apiRequest(url, {
                            method: 'POST',
                        });

                        if (payload && payload.data) {
                            this.setActiveOrder(payload.data);
                        }

                        if (!ok) {
                            this.showAlert(this.extractErrorMessage(payload, 'Gagal memulai dispense.'), 'error');
                            return;
                        }

                        this.showAlert(payload.message || 'Perintah dispense dikirim ke mesin.', 'success');
                    } catch (_) {
                        this.showAlert('Terjadi gangguan jaringan saat mengirim perintah dispense.', 'error');
                    } finally {
                        this.submitting = false;
                    }
                },

                startPolling() {
                    this.stopPolling();
                    this.pollTimer = setInterval(() => {
                        this.pollOrderStatus();
                    }, 2000);
                },

                stopPolling() {
                    if (this.pollTimer) {
                        clearInterval(this.pollTimer);
                        this.pollTimer = null;
                    }
                },

                async pollOrderStatus() {
                    if (!this.activeOrder) {
                        this.stopPolling();
                        return;
                    }

                    const previousStatus = this.activeOrder.status;
                    await this.loadOrderStatus(this.activeOrder.order_code, true);

                    if (
                        this.activeOrder
                        && previousStatus === 'DISPENSING'
                        && (this.activeOrder.status === 'COMPLETED' || this.activeOrder.status === 'FAILED')
                    ) {
                        await this.refreshCatalog();
                    }
                },

                async loadOrderStatus(orderCode, silent = false) {
                    try {
                        const url = this.buildUrl(config.urls.statusTemplate, orderCode);
                        const { ok, payload } = await this.apiRequest(url, { method: 'GET' });

                        if (!ok || !payload.data) {
                            if (silent && payload.status === undefined) {
                                return { ok: false, payload };
                            }
                            return { ok: false, payload };
                        }

                        this.setActiveOrder(payload.data);
                        return { ok: true, payload };
                    } catch (_) {
                        if (!silent) {
                            this.showAlert('Gagal mengecek status pesanan.', 'error');
                        }
                        return { ok: false, payload: null };
                    }
                },

                async resetOrderAndRefresh() {
                    this.stopPolling();
                    if (this.activeOrder) {
                        sessionStorage.removeItem(STORAGE_PAY_KEY_PREFIX + this.activeOrder.order_code);
                    }
                    sessionStorage.removeItem(STORAGE_ORDER_KEY);
                    this.activeOrder = null;
                    this.paymentIdempotencyKey = null;
                    this.selectedSlotId = null;
                    this.quantity = 1;
                    this.clearAlert();
                    await this.refreshCatalog();
                },

                async copyOrderCode() {
                    if (!this.activeOrder) return;
                    const text = this.activeOrder.order_code;
                    let copied = false;

                    if (navigator.clipboard && window.isSecureContext) {
                        try {
                            await navigator.clipboard.writeText(text);
                            copied = true;
                        } catch (_) {
                            copied = false;
                        }
                    }

                    if (!copied) {
                        const textarea = document.createElement('textarea');
                        textarea.value = text;
                        textarea.setAttribute('readonly', '');
                        textarea.style.position = 'fixed';
                        textarea.style.top = '-9999px';
                        textarea.style.left = '-9999px';
                        textarea.style.opacity = '0';
                        document.body.appendChild(textarea);
                        textarea.focus();
                        textarea.select();
                        textarea.setSelectionRange(0, textarea.value.length);

                        try {
                            copied = document.execCommand('copy');
                        } catch (_) {
                            copied = false;
                        } finally {
                            document.body.removeChild(textarea);
                        }
                    }

                    if (!copied) {
                        window.prompt('Salin kode order berikut (Ctrl+C):', text);
                        return;
                    }

                    this.copied = true;
                    setTimeout(() => {
                        this.copied = false;
                    }, 2000);
                },

                openTrackModal() {
                    this.trackError = '';
                    this.trackOrderCode = '';
                    this.showTrackModal = true;
                },

                closeTrackModal() {
                    this.showTrackModal = false;
                    this.trackError = '';
                },

                async trackOrderByCode() {
                    const code = this.trackOrderCode.trim();
                    if (!code) return;

                    this.tracking = true;
                    this.trackError = '';

                    const { ok, payload } = await this.loadOrderStatus(code, true);
                    this.tracking = false;

                    if (!ok) {
                        this.trackError = this.extractErrorMessage(payload, 'Pesanan dengan kode tersebut tidak ditemukan.');
                        return;
                    }

                    this.closeTrackModal();
                    this.clearAlert();
                },

                orderBadgeClass(status) {
                    const s = String(status || '').toUpperCase();
                    if (s === 'COMPLETED') return 'bg-emerald-400/15 text-emerald-300';
                    if (s === 'FAILED' || s === 'CANCELLED') return 'bg-rose-400/15 text-rose-300';
                    if (s === 'DISPENSING') return 'bg-cyan-400/15 text-cyan-300';
                    if (s === 'READY_TO_DISPENSE') return 'bg-sky-400/15 text-sky-300';
                    return 'bg-amber-400/15 text-amber-300';
                },

                stepIndexForStatus(status) {
                    const map = {
                        PENDING: 0,
                        READY_TO_DISPENSE: 1,
                        DISPENSING: 2,
                        COMPLETED: 3,
                        FAILED: 3,
                    };
                    return map[String(status || '').toUpperCase()] ?? 0;
                },

                stepCircleClass(idx) {
                    if (!this.activeOrder) return 'bg-white/[0.06] text-slate-500';
                    const current = this.stepIndexForStatus(this.activeOrder.status);
                    const isFailed = this.activeOrder.status === 'FAILED';

                    if (isFailed && idx === 3) return 'bg-rose-400 text-slate-950';
                    if (idx < current || (idx === 3 && this.activeOrder.status === 'COMPLETED')) {
                        return 'bg-emerald-400 text-slate-950';
                    }
                    if (idx === current) return 'bg-cyan-400 text-slate-950';
                    return 'bg-white/[0.06] text-slate-500';
                },

                stepSymbol(idx) {
                    if (!this.activeOrder) return idx + 1;
                    const current = this.stepIndexForStatus(this.activeOrder.status);
                    const isFailed = this.activeOrder.status === 'FAILED';

                    if (isFailed && idx === 3) return '!';
                    if (idx < current || (idx === 3 && this.activeOrder.status === 'COMPLETED')) return '✓';
                    return idx + 1;
                },

                stepTextClass(idx) {
                    if (!this.activeOrder) return 'text-slate-500';
                    const current = this.stepIndexForStatus(this.activeOrder.status);
                    const isFailed = this.activeOrder.status === 'FAILED';

                    if (isFailed && idx === 3) return 'text-rose-300';
                    if (idx <= current) return 'text-white';
                    return 'text-slate-500';
                },
            };
        }
    </script>
</body>

</html>
