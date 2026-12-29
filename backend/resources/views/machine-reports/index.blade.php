@extends('layouts.dashboard')

@section('title', 'Machine Reports')

@section('content')
@php
    $tabLabels = [
        'alerts' => 'Alert History',
        'restocks' => 'Restock History',
        'shelf-life' => 'Shelf Life',
    ];

    $fmtRemaining = function (?int $seconds): string {
        if ($seconds === null) {
            return '-';
        }

        $abs = abs($seconds);
        $d = intdiv($abs, 86400);
        $h = intdiv($abs % 86400, 3600);
        $m = intdiv($abs % 3600, 60);

        $text = trim(($d ? "{$d}h " : '') . ($h ? "{$h}j " : '') . "{$m}m");

        return $seconds < 0 ? "Lewat {$text}" : $text;
    };
@endphp

<div data-live-refresh="5000" class="space-y-6">
    <div>
        <h1 class="text-2xl font-semibold text-white">Machine Reports</h1>
        <p class="mt-1 text-sm text-slate-400">
            Riwayat alert, riwayat restok, dan masa simpan produk per mesin.
        </p>
    </div>

    @if ($machine === null)
        <div class="panel rounded-2xl p-10 text-center text-sm text-slate-400">
            Belum ada mesin terdaftar.
        </div>
    @else
        {{-- Pilih mesin --}}
        <div class="panel rounded-2xl p-4">
            <form method="GET" action="{{ route('machine-reports.index') }}"
                class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <input type="hidden" name="tab" value="{{ $tab }}">

                <label for="reports-machine" class="sr-only">Pilih mesin</label>
                <select id="reports-machine" name="machine_id" onchange="this.form.submit()"
                    class="rounded-xl border border-white/[0.08] bg-[#0e1520] px-4 py-3 text-base sm:text-sm text-white outline-none focus:border-cyan-400/40">
                    @foreach ($machines as $m)
                        <option value="{{ $m->id }}" @selected($m->id === $machine->id)>
                            #{{ $m->id }} · {{ $m->machine_code }} ({{ $m->name }})
                        </option>
                    @endforeach
                </select>

                @if ($tab === 'alerts')
                    <label for="reports-alert-status" class="sr-only">Filter status alert</label>
                    <select id="reports-alert-status" name="status"
                        class="rounded-xl border border-white/[0.08] bg-[#0e1520] px-4 py-3 text-base sm:text-sm text-white outline-none focus:border-cyan-400/40">
                        <option value="">Semua status</option>
                        <option value="unresolved" @selected($status === 'unresolved')>Unresolved</option>
                        <option value="resolved" @selected($status === 'resolved')>Resolved</option>
                    </select>
                @else
                    <label for="reports-slot" class="sr-only">Filter slot</label>
                    <select id="reports-slot" name="slot_id"
                        class="rounded-xl border border-white/[0.08] bg-[#0e1520] px-4 py-3 text-base sm:text-sm text-white outline-none focus:border-cyan-400/40">
                        <option value="">Semua slot</option>
                        @foreach ($slots as $slot)
                            <option value="{{ $slot->id }}" @selected((int) $slotId === $slot->id)>
                                {{ $slot->slot_code }}
                            </option>
                        @endforeach
                    </select>
                @endif

                @if ($tab === 'shelf-life')
                    <label for="reports-shelf-status" class="sr-only">Filter status masa simpan</label>
                    <select id="reports-shelf-status" name="status"
                        class="rounded-xl border border-white/[0.08] bg-[#0e1520] px-4 py-3 text-base sm:text-sm text-white outline-none focus:border-cyan-400/40">
                        <option value="">Semua status</option>
                        <option value="safe" @selected($status === 'safe')>Aman</option>
                        <option value="near_expiry" @selected($status === 'near_expiry')>Mendekati batas</option>
                        <option value="expired" @selected($status === 'expired')>Lewat batas</option>
                        <option value="unknown" @selected($status === 'unknown')>Tidak diketahui</option>
                    </select>
                @else
                    <div></div>
                @endif

                <div class="flex gap-2">
                    <button type="submit"
                        class="min-h-[44px] flex-1 rounded-xl bg-cyan-400 px-4 py-3 text-sm font-semibold text-slate-950 hover:bg-cyan-300">
                        Filter
                    </button>
                    <a href="{{ route('machine-reports.index', ['machine_id' => $machine->id, 'tab' => $tab]) }}"
                        class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-white/[0.08] px-4 py-3 text-sm text-slate-300 hover:bg-white/[0.04]">
                        Reset
                    </a>
                </div>
            </form>
        </div>

        {{-- Tabs --}}
        <div class="flex gap-2 overflow-x-auto">
            @foreach ($tabs as $t)
                <a href="{{ route('machine-reports.index', ['machine_id' => $machine->id, 'tab' => $t]) }}"
                    class="inline-flex min-h-[44px] items-center whitespace-nowrap rounded-xl px-4 py-2.5 text-sm transition
                        {{ $t === $tab
                            ? 'bg-cyan-400/[0.08] text-cyan-300 ring-1 ring-cyan-400/15'
                            : 'text-slate-400 hover:bg-white/[0.03] hover:text-white' }}">
                    {{ $tabLabels[$t] }}
                </a>
            @endforeach
        </div>

        <div data-live-region="machine-reports-table" class="panel overflow-hidden rounded-2xl">
            <p class="border-b border-white/[0.05] px-4 py-2 text-xs text-slate-400 md:hidden">Geser tabel ke samping untuk melihat semua kolom.</p>
            <div class="overflow-x-auto">
                {{-- ================= ALERTS ================= --}}
                @if ($tab === 'alerts')
                    <table class="min-w-full text-left text-sm">
                        <thead class="border-b border-white/[0.06] bg-white/[0.02]">
                            <tr class="text-[10px] uppercase tracking-wider text-slate-400">
                                <th class="px-5 py-4">Tipe</th>
                                <th class="px-5 py-4">Pesan</th>
                                <th class="px-5 py-4">Severity</th>
                                <th class="px-5 py-4">Terjadi</th>
                                <th class="px-5 py-4">Resolved</th>
                                <th class="px-5 py-4">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/[0.05]">
                            @forelse ($alerts as $alert)
                                <tr class="align-top hover:bg-white/[0.02]">
                                    <td class="px-5 py-4 font-semibold text-white">{{ $alert->error_code }}</td>
                                    <td class="max-w-sm break-words px-5 py-4 text-xs text-slate-400">{{ $alert->message }}</td>
                                    <td class="px-5 py-4 text-xs text-slate-300">{{ strtoupper($alert->severity) }}</td>
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-300">
                                        {{ $alert->created_at ? $alert->created_at->formatLocal('d M Y H:i:s') . ' WIB' : '-' }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-300">
                                        {{ $alert->resolved_at ? $alert->resolved_at->formatLocal('d M Y H:i:s') . ' WIB' : '-' }}
                                    </td>
                                    <td class="px-5 py-4">
                                        @if ($alert->resolved_at)
                                            <span class="inline-flex rounded-full bg-emerald-400/10 px-2.5 py-1 text-[10px] font-semibold text-emerald-300">Resolved</span>
                                        @else
                                            <span class="inline-flex rounded-full bg-rose-400/10 px-2.5 py-1 text-[10px] font-semibold text-rose-300">Unresolved</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-5 py-14 text-center text-sm text-slate-400">Belum ada alert untuk mesin ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>

                {{-- ================= RESTOCKS ================= --}}
                @elseif ($tab === 'restocks')
                    <table class="min-w-full text-left text-sm">
                        <thead class="border-b border-white/[0.06] bg-white/[0.02]">
                            <tr class="text-[10px] uppercase tracking-wider text-slate-400">
                                <th class="px-5 py-4">Produk</th>
                                <th class="px-5 py-4">Slot</th>
                                <th class="px-5 py-4">Jumlah</th>
                                <th class="px-5 py-4">Waktu Restok</th>
                                <th class="px-5 py-4">Oleh</th>
                                <th class="px-5 py-4">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/[0.05]">
                            @forelse ($restocks as $restock)
                                <tr class="hover:bg-white/[0.02]">
                                    <td class="px-5 py-4 font-semibold text-white">{{ $restock->product?->name ?? '-' }}</td>
                                    <td class="px-5 py-4 text-slate-300">
                                        {{ $restock->slot?->slot_code ?? '-' }}
                                        <span class="text-xs text-slate-400">(id {{ $restock->slot_id }})</span>
                                    </td>
                                    <td class="px-5 py-4 text-slate-300">{{ number_format($restock->quantity_added) }}</td>
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-300">
                                        {{ $restock->filled_at ? $restock->filled_at->formatLocal('d M Y H:i:s') . ' WIB' : '-' }}
                                    </td>
                                    <td class="px-5 py-4 text-xs text-slate-400">{{ $restock->performer?->name ?? '-' }}</td>
                                    <td class="px-5 py-4">
                                        <span class="inline-flex rounded-full bg-emerald-400/10 px-2.5 py-1 text-[10px] font-semibold text-emerald-300">
                                            {{ strtoupper($restock->restock_status) }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-5 py-14 text-center text-sm text-slate-400">Belum ada riwayat restok untuk mesin ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>

                {{-- ================= SHELF LIFE ================= --}}
                @else
                    <table class="min-w-full text-left text-sm">
                        <thead class="border-b border-white/[0.06] bg-white/[0.02]">
                            <tr class="text-[10px] uppercase tracking-wider text-slate-400">
                                <th class="px-5 py-4">Slot / Produk</th>
                                <th class="px-5 py-4">Sisa Stok</th>
                                <th class="px-5 py-4">Diisi</th>
                                <th class="px-5 py-4">Masa Simpan</th>
                                <th class="px-5 py-4">Kedaluwarsa</th>
                                <th class="px-5 py-4">Sisa Waktu</th>
                                <th class="px-5 py-4">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/[0.05]">
                            @forelse ($shelfLife as $batch)
                                @php
                                    [$label, $class] = match ($batch->shelf_status) {
                                        'safe' => ['Aman', 'bg-emerald-400/10 text-emerald-300'],
                                        'near_expiry' => ['Mendekati batas', 'bg-amber-400/10 text-amber-300'],
                                        'expired' => ['Lewat batas', 'bg-rose-400/10 text-rose-300'],
                                        default => ['Tidak diketahui', 'bg-slate-400/10 text-slate-300'],
                                    };
                                @endphp
                                <tr class="hover:bg-white/[0.02]">
                                    <td class="px-5 py-4">
                                        <p class="font-semibold text-white">{{ $batch->slot?->slot_code ?? '-' }}</p>
                                        <p class="mt-1 text-xs text-slate-400">{{ $batch->product?->name ?? '-' }}</p>
                                    </td>
                                    <td class="px-5 py-4 text-slate-300">{{ number_format($batch->quantity_remaining) }}</td>
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-300">
                                        {{ $batch->filled_at ? $batch->filled_at->formatLocal('d M Y H:i') . ' WIB' : '-' }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-300">
                                        {{ $batch->shelf_life_minutes ? $batch->shelf_life_minutes . ' menit' : '-' }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-300">
                                        {{ $batch->expires_at ? $batch->expires_at->formatLocal('d M Y H:i') . ' WIB' : '-' }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-slate-300">
                                        {{ $fmtRemaining($batch->remaining_seconds) }}
                                    </td>
                                    <td class="px-5 py-4">
                                        <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-semibold {{ $class }}">
                                            {{ $label }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-5 py-14 text-center text-sm text-slate-400">Tidak ada batch produk dengan stok tersisa.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                @endif
            </div>

            @if ($tab === 'alerts' && $alerts)
                <div class="border-t border-white/[0.06] px-5 py-4">{{ $alerts->links() }}</div>
            @elseif ($tab === 'restocks' && $restocks)
                <div class="border-t border-white/[0.06] px-5 py-4">{{ $restocks->links() }}</div>
            @endif
        </div>
    @endif
</div>
@endsection
