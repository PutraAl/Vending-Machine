@extends('layouts.dashboard')

@section('title', 'Machines')

@section('content')

<div
    x-data="machineManager()"
    x-cloak
    data-live-refresh="5000"
    class="space-y-6"
>

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">

        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-white">
                Machines
            </h1>

            <p class="mt-1 text-sm text-slate-400">
                Kelola mesin vending yang terhubung dengan sistem.
            </p>
        </div>

        <button
            type="button"
            @click="openCreate()"
            class="inline-flex items-center justify-center gap-2 rounded-xl
                   bg-cyan-400 px-4 py-2.5 text-sm font-semibold text-slate-950
                   transition hover:bg-cyan-300"
        >
            <svg
                xmlns="http://www.w3.org/2000/svg"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                class="h-4 w-4"
                stroke-width="2"
            >
                <path stroke-linecap="round" d="M12 5v14M5 12h14"/>
            </svg>

            Add Machine
        </button>

    </div>


    {{-- Flash --}}
    @if (session('success'))
        <div class="rounded-xl border border-emerald-400/15 bg-emerald-400/[0.06] px-4 py-3 text-sm text-emerald-300">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="rounded-xl border border-rose-400/15 bg-rose-400/[0.06] px-4 py-3 text-sm text-rose-300">
            {{ session('error') }}
        </div>
    @endif


    {{-- Table --}}
    <div data-live-region="machines-table" class="overflow-hidden rounded-2xl border border-white/[0.06] bg-[#0b111c]">

        <p class="border-b border-white/[0.05] px-4 py-2 text-xs text-slate-400 md:hidden">Geser tabel ke samping untuk melihat semua kolom.</p>

        <div class="overflow-x-auto">

            <table class="min-w-full text-sm">

                <thead class="border-b border-white/[0.06] bg-white/[0.02]">

                    <tr class="text-left text-xs uppercase tracking-[0.12em] text-slate-400">

                        <th class="px-6 py-4">
                            Machine
                        </th>

                        <th class="px-6 py-4">
                            Device Identity
                        </th>

                        <th class="px-6 py-4">
                            Location
                        </th>

                        <th class="px-6 py-4">
                            Status
                        </th>

                        <th class="px-6 py-4">
                            Temp Threshold
                        </th>

                        <th class="px-6 py-4">
                            Slots
                        </th>

                        <th class="px-6 py-4 text-right">
                            Action
                        </th>

                    </tr>

                </thead>


                <tbody class="divide-y divide-white/[0.05]">

                    @forelse ($machines as $machine)

                        @php
                            $status = strtoupper($machine->status ?? 'OFFLINE');

                            $statusClass = match ($status) {
                                'ONLINE' => 'bg-emerald-400/10 text-emerald-300 ring-emerald-400/15',
                                'OFFLINE' => 'bg-rose-400/10 text-rose-300 ring-rose-400/15',
                                default => 'bg-amber-400/10 text-amber-300 ring-amber-400/15',
                            };
                        @endphp

                        <tr class="transition hover:bg-white/[0.02]">

                            {{-- Machine --}}
                            <td class="px-6 py-4">

                                <div class="flex items-center gap-3">

                                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl
                                                bg-cyan-400/[0.08] text-cyan-300 ring-1 ring-cyan-400/10">

                                        <svg
                                            xmlns="http://www.w3.org/2000/svg"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke="currentColor"
                                            class="h-5 w-5"
                                            stroke-width="1.6"
                                        >
                                            <rect x="5" y="3" width="14" height="18" rx="2"/>
                                            <path stroke-linecap="round" d="M8 8h8M8 12h8M8 16h4"/>
                                        </svg>

                                    </div>

                                    <div class="min-w-0">

                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-semibold text-white">
                                                {{ $machine->machine_code }}
                                            </span>
                                            @if ($machine->isAlwaysOnlineSimulator())
                                                <span class="rounded-md border border-cyan-400/25 bg-cyan-400/10 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-cyan-300">
                                                    SIMULATOR
                                                </span>
                                            @endif
                                        </div>

                                        <div class="mt-1 text-xs text-slate-400">
                                            {{ $machine->name }}
                                        </div>

                                    </div>

                                </div>

                            </td>


                            {{-- Device Identity --}}
                            <td class="px-6 py-4">
                                <div class="space-y-1.5">
                                    <div class="flex items-center gap-2">
                                        <span class="inline-flex rounded-lg border border-cyan-400/15 bg-cyan-400/[0.06] px-2 py-1 font-mono text-[11px] font-medium text-cyan-200">
                                            {{ $machine->device_uid }}
                                        </span>
                                        <span class="text-[11px] text-slate-400">
                                            #{{ $machine->id }}
                                        </span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button
                                            type="button"
                                            @click='copyText(@json($machine->device_uid), "uid-{{ $machine->id }}")'
                                            class="min-h-[44px] sm:min-h-0 cursor-pointer rounded-md border px-2.5 py-1 text-[10px] font-medium transition"
                                            :class='copiedKey === "uid-{{ $machine->id }}" ? "border-emerald-400/40 bg-emerald-400/15 text-emerald-200" : "border-white/[0.08] bg-white/[0.03] text-slate-300 hover:bg-white/[0.08] hover:text-white"'
                                            title="Salin Device UID unik mesin ini (mis. DEV-01M...)"
                                            x-text='copiedKey === "uid-{{ $machine->id }}" ? "✓ UID Disalin" : "Copy UID"'
                                        >
                                            Copy UID
                                        </button>
                                        <button
                                            type="button"
                                            @click='copyEnv(@json($machine->device_uid), {{ (int) $machine->id }}, "env-{{ $machine->id }}")'
                                            class="min-h-[44px] sm:min-h-0 cursor-pointer rounded-md border px-2.5 py-1 text-[10px] font-medium transition"
                                            :class='copiedKey === "env-{{ $machine->id }}" ? "border-emerald-400/40 bg-emerald-400/15 text-emerald-200" : "border-white/[0.08] bg-white/[0.03] text-slate-300 hover:bg-white/[0.08] hover:text-white"'
                                            title="Salin konfigurasi MQTT_DEVICE_UID & MQTT_MACHINE_ID untuk file simulator/.env"
                                            x-text='copiedKey === "env-{{ $machine->id }}" ? "✓ .env Disalin" : "Copy .env"'
                                        >
                                            Copy .env
                                        </button>
                                        <a
                                            href="{{ route('customer.order.index', ['machine' => $machine->machine_code]) }}"
                                            target="_blank"
                                            class="inline-flex min-h-[44px] sm:min-h-0 items-center rounded-md border border-cyan-400/20 bg-cyan-400/[0.06] px-2.5 py-1 text-[10px] font-medium text-cyan-300 transition hover:bg-cyan-400/[0.12]"
                                            title="Buka halaman order customer untuk mesin ini"
                                        >
                                            Link Order
                                        </a>
                                    </div>
                                </div>
                            </td>


                            {{-- Location --}}
                            <td class="px-6 py-4 text-slate-400">
                                {{ $machine->location ?: '-' }}
                            </td>


                            {{-- Status --}}
                            <td class="px-6 py-4">

                                <div class="space-y-1.5">
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full
                                               px-2.5 py-1 text-[11px] font-semibold uppercase
                                               tracking-[0.08em] ring-1 {{ $statusClass }}"
                                    >

                                        <span class="h-1.5 w-1.5 rounded-full bg-current"></span>

                                        {{ $status }}

                                    </span>

                                    <div class="text-[11px] text-slate-400">
                                        @if ($machine->isAlwaysOnlineSimulator())
                                            Always online (mode simulator)
                                        @elseif ($machine->last_seen_at)
                                            <span title="{{ $machine->last_seen_at->formatLocal('d M Y H:i:s') }} WIB">
                                                Terakhir aktif {{ $machine->last_seen_at->diffForHumans() }} ({{ $machine->last_seen_at->formatLocal('H:i:s') }} WIB)
                                            </span>
                                        @else
                                            Belum ada sinyal MQTT
                                        @endif
                                    </div>
                                </div>

                            </td>


                            {{-- Temperature --}}
                            <td class="px-6 py-4">

                                <span class="font-medium text-slate-300">
                                    {{ number_format((float) $machine->temperature_threshold, 1) }} °C
                                </span>

                            </td>


                            {{-- Slots --}}
                            <td class="px-6 py-4">

                                <span class="inline-flex rounded-lg bg-white/[0.04] px-2.5 py-1 text-xs text-slate-300">
                                    {{ $machine->slots_count }}
                                </span>

                            </td>


                            {{-- Actions --}}
                            <td class="px-6 py-4">

                                <div class="flex justify-end gap-2">

                                    <button
                                        type="button"
                                        @click='openEdit(@json($machine))'
                                        class="min-h-[44px] sm:min-h-0 rounded-lg px-3 py-2 text-xs font-medium text-slate-300
                                               transition hover:bg-white/[0.05] hover:text-white"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        type="button"
                                        @click='openDelete(@json($machine))'
                                        class="min-h-[44px] sm:min-h-0 rounded-lg px-3 py-2 text-xs font-medium text-rose-400
                                               transition hover:bg-rose-400/[0.08]"
                                    >
                                        Delete
                                    </button>

                                </div>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="7" class="px-6 py-16 text-center">

                                <div class="text-sm font-medium text-slate-400">
                                    Belum ada machine.
                                </div>

                                <div class="mt-1 text-xs text-slate-400">
                                    Tambahkan machine pertama untuk mulai mengatur vending machine.
                                </div>

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

    </div>


    {{-- =========================================================
        MACHINE DRAWER
    ========================================================== --}}
    <div
        x-show="drawerOpen"
        data-live-pause-modal
        role="dialog"
        aria-modal="true"
        aria-label="Form mesin"
        class="fixed inset-0 z-[70]"
        @keydown.escape.window="closeDrawer()"
    >

        <div
            class="absolute inset-0 bg-black/60"
            @click="closeDrawer()"
        ></div>


        <aside
            x-show="drawerOpen"
            x-transition:enter="transform transition ease-out duration-300"
            x-transition:enter-start="translate-x-full"
            x-transition:enter-end="translate-x-0"
            x-transition:leave="transform transition ease-in duration-200"
            x-transition:leave-start="translate-x-0"
            x-transition:leave-end="translate-x-full"
            class="absolute right-0 top-0 flex h-full w-full max-w-md flex-col
                   border-l border-white/[0.06] bg-[#080d17] shadow-2xl"
        >

            {{-- Header --}}
            <div class="flex h-[73px] shrink-0 items-center justify-between border-b border-white/[0.06] px-6">

                <div>

                    <div
                        class="text-sm font-semibold text-white"
                        x-text="drawerTitle"
                    ></div>

                    <div class="mt-1 text-xs text-slate-400">
                        Kelola data machine
                    </div>

                </div>

                <button
                    type="button"
                    @click="closeDrawer()"
                    aria-label="Tutup panel mesin"
                    class="flex h-11 w-11 items-center justify-center rounded-lg
                           text-slate-400 transition hover:bg-white/[0.05] hover:text-white"
                >
                    <span aria-hidden="true">✕</span>
                </button>

            </div>


            {{-- Body --}}
            <div class="min-h-0 flex-1 overflow-y-auto px-6 py-6">

                <form
                    method="POST"
                    :action="formAction"
                    class="space-y-5"
                >

                    @csrf

                    <input
                        type="hidden"
                        name="_method"
                        :value="formMethod"
                    >


                    {{-- Machine Code --}}
                    <div>

                        <label class="mb-2 block text-xs font-medium uppercase tracking-[0.12em] text-slate-400">
                            Machine Code
                        </label>

                        <input
                            type="text"
                            name="machine_code"
                            x-model="form.machine_code"
                            required
                            class="w-full rounded-xl border border-white/[0.08] bg-white/[0.03]
                                   px-4 py-3 text-base sm:text-sm uppercase text-white outline-none
                                   placeholder:text-slate-400
                                   focus:border-cyan-400/40 focus:ring-2 focus:ring-cyan-400/10"
                            placeholder="VM-001"
                        >

                        <p class="mt-1.5 text-[11px] text-slate-400">
                            Kode unik yang mudah dibaca admin/customer. Default disarankan otomatis, tetap bisa diubah.
                        </p>

                    </div>


                    {{-- Device UID (Read-only on Edit / Info on Create) --}}
                    <div x-show="formMethod === 'PUT'" class="rounded-xl border border-cyan-400/15 bg-cyan-400/[0.04] p-4">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium uppercase tracking-[0.12em] text-cyan-300">
                                Device UID (Permanen)
                            </span>
                            <button
                                type="button"
                                @click="copyText(form.device_uid, 'drawer-uid')"
                                class="cursor-pointer rounded-md border px-2.5 py-1 text-[10px] font-semibold transition"
                                :class="copiedKey === 'drawer-uid' ? 'border-emerald-400/40 bg-emerald-400/15 text-emerald-200' : 'border-cyan-400/25 bg-cyan-400/10 text-cyan-200 hover:bg-cyan-400/20'"
                                title="Salin Device UID unik mesin ini"
                                x-text="copiedKey === 'drawer-uid' ? '✓ Disalin' : 'Copy UID'"
                            >
                                Copy UID
                            </button>
                        </div>
                        <p class="mt-2 break-all font-mono text-xs text-white" x-text="form.device_uid || '-'"></p>
                        <p class="mt-1.5 text-[11px] text-slate-400">
                            Gunakan sebagai <span class="font-mono text-slate-300">MQTT_DEVICE_UID</span> di simulator/perangkat IoT. ID DB internal: <span class="font-mono text-slate-300" x-text="'#' + (form.id || '-')"></span>.
                        </p>
                    </div>

                    <div x-show="formMethod === 'POST'" class="rounded-xl border border-white/[0.06] bg-white/[0.02] p-3.5 text-[11px] leading-relaxed text-slate-400">
                        <span class="font-medium text-slate-300">Device UID</span> (<span class="font-mono">DEV-...</span>) akan dibuat otomatis dan unik saat mesin disimpan untuk digunakan oleh perangkat IoT/MQTT.
                    </div>


                    {{-- Name --}}
                    <div>

                        <label class="mb-2 block text-xs font-medium uppercase tracking-[0.12em] text-slate-400">
                            Machine Name
                        </label>

                        <input
                            type="text"
                            name="name"
                            x-model="form.name"
                            required
                            class="w-full rounded-xl border border-white/[0.08] bg-white/[0.03]
                                   px-4 py-3 text-base sm:text-sm text-white outline-none
                                   placeholder:text-slate-400
                                   focus:border-cyan-400/40 focus:ring-2 focus:ring-cyan-400/10"
                            placeholder="Vending Machine 01"
                        >

                    </div>


                    {{-- Location --}}
                    <div>

                        <label class="mb-2 block text-xs font-medium uppercase tracking-[0.12em] text-slate-400">
                            Location
                        </label>

                        <input
                            type="text"
                            name="location"
                            x-model="form.location"
                            class="w-full rounded-xl border border-white/[0.08] bg-white/[0.03]
                                   px-4 py-3 text-base sm:text-sm text-white outline-none
                                   placeholder:text-slate-400
                                   focus:border-cyan-400/40 focus:ring-2 focus:ring-cyan-400/10"
                            placeholder="Gedung A - Lantai 2"
                        >

                    </div>


                    {{-- Status (Otomatis dari MQTT / Heartbeat) --}}
                    <div class="rounded-xl border border-white/[0.06] bg-white/[0.02] p-4">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-medium uppercase tracking-[0.12em] text-slate-400">
                                Status Koneksi
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[10px] font-semibold uppercase ring-1"
                                :class="form.status === 'ONLINE'
                                    ? 'bg-emerald-400/10 text-emerald-300 ring-emerald-400/15'
                                    : 'bg-rose-400/10 text-rose-300 ring-rose-400/15'"
                            >
                                <span class="h-1.5 w-1.5 rounded-full bg-current"></span>
                                <span x-text="form.status || 'OFFLINE'"></span>
                            </span>
                        </div>
                        <p class="mt-2 text-[11px] leading-relaxed text-slate-400">
                            Status diatur otomatis oleh sinyal MQTT dari mesin/simulator. Mesin otomatis berubah ke <span class="font-semibold text-slate-300">OFFLINE</span> jika tidak mengirim pesan selama {{ $offlineTimeoutSeconds }} detik.
                        </p>
                    </div>


                    {{-- Temperature Threshold --}}
                    <div>

                        <label class="mb-2 block text-xs font-medium uppercase tracking-[0.12em] text-slate-400">
                            Temperature Threshold
                        </label>

                        <div class="relative">

                            <input
                                type="number"
                                name="temperature_threshold"
                                x-model="form.temperature_threshold"
                                required
                                min="0"
                                step="0.1"
                                class="w-full rounded-xl border border-white/[0.08] bg-white/[0.03]
                                       px-4 py-3 pr-14 text-sm text-white outline-none
                                       focus:border-cyan-400/40 focus:ring-2 focus:ring-cyan-400/10"
                                placeholder="80"
                            >

                            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-sm text-slate-400">
                                °C
                            </span>

                        </div>

                        <p class="mt-1.5 text-[11px] text-slate-400">
                            Batas suhu yang digunakan untuk mendeteksi kondisi abnormal mesin.
                        </p>

                    </div>


                    {{-- Actions --}}
                    <div class="flex gap-3 border-t border-white/[0.06] pt-6">

                        <button
                            type="button"
                            @click="closeDrawer()"
                            class="flex-1 rounded-xl border border-white/[0.08] px-4 py-3
                                   text-sm font-medium text-slate-300
                                   transition hover:bg-white/[0.04] hover:text-white"
                        >
                            Cancel
                        </button>

                        <button
                            type="submit"
                            class="flex-1 rounded-xl bg-cyan-400 px-4 py-3
                                   text-sm font-semibold text-slate-950
                                   transition hover:bg-cyan-300"
                        >
                            <span x-text="submitLabel"></span>
                        </button>

                    </div>

                </form>

            </div>

        </aside>

    </div>


    {{-- =========================================================
        DELETE CONFIRMATION
    ========================================================== --}}
    <div
        x-show="deleteOpen"
        data-live-pause-modal
        role="dialog"
        aria-modal="true"
        aria-label="Konfirmasi hapus mesin"
        class="fixed inset-0 z-[80] flex items-center justify-center p-4"
    >

        <div
            class="absolute inset-0 bg-black/70"
            @click="deleteOpen = false"
        ></div>


        <div class="relative w-full max-w-md rounded-2xl border border-white/[0.08] bg-[#0b111c] p-6 shadow-2xl">

            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-rose-400/[0.08] text-rose-400">
                !
            </div>

            <h3 class="mt-4 text-lg font-semibold text-white">
                Delete Machine?
            </h3>

            <p class="mt-2 text-sm leading-6 text-slate-400">
                Machine
                <span
                    class="font-medium text-slate-300"
                    x-text="deleteMachineCode"
                ></span>
                akan dihapus.
            </p>

            <form
                method="POST"
                :action="deleteAction"
                class="mt-6 flex gap-3"
            >

                @csrf
                @method('DELETE')

                <button
                    type="button"
                    @click="deleteOpen = false"
                    class="flex-1 rounded-xl border border-white/[0.08] px-4 py-3
                           text-sm font-medium text-slate-300
                           hover:bg-white/[0.04]"
                >
                    Cancel
                </button>

                <button
                    type="submit"
                    class="flex-1 rounded-xl bg-rose-500 px-4 py-3
                           text-sm font-semibold text-white hover:bg-rose-400"
                >
                    Delete
                </button>

            </form>

        </div>

    </div>

</div>


<script>
document.addEventListener('alpine:init', () => {

    Alpine.data('machineManager', () => ({

        drawerOpen: false,
        deleteOpen: false,

        drawerTitle: 'Add Machine',
        submitLabel: 'Save Machine',

        formAction: '{{ route('machines.store') }}',
        formMethod: 'POST',

        deleteAction: '',
        deleteMachineCode: '',
        copiedKey: null,

        form: {
            id: null,
            device_uid: '',
            machine_code: '',
            name: '',
            location: '',
            status: 'OFFLINE',
            temperature_threshold: '',
        },

        copyEnv(uid, id, key) {
            const snippet = `MQTT_DEVICE_UID=${uid}\nMQTT_MACHINE_ID=${id}`;
            this.copyText(snippet, key);
        },

        async copyText(text, key) {
            if (!text) return;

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
                window.prompt('Salin teks berikut (Ctrl+C):', text);
                return;
            }

            this.copiedKey = key;
            setTimeout(() => {
                if (this.copiedKey === key) {
                    this.copiedKey = null;
                }
            }, 2000);
        },

        openCreate() {

            this.drawerTitle = 'Add Machine';
            this.submitLabel = 'Save Machine';

            this.formAction = '{{ route('machines.store') }}';
            this.formMethod = 'POST';

            this.form = {
                id: null,
                device_uid: '',
                machine_code: @json($nextMachineCode),
                name: '',
                location: '',
                status: 'OFFLINE',
                temperature_threshold: '',
            };

            this.drawerOpen = true;
        },

        openEdit(machine) {

            this.drawerTitle = 'Edit Machine';
            this.submitLabel = 'Update Machine';

            this.formAction = `/machines/${machine.id}`;
            this.formMethod = 'PUT';

            this.form = {
                id: machine.id ?? null,
                device_uid: machine.device_uid ?? '',
                machine_code: machine.machine_code ?? '',
                name: machine.name ?? '',
                location: machine.location ?? '',
                status: machine.status ?? 'OFFLINE',
                temperature_threshold: machine.temperature_threshold ?? '',
            };

            this.drawerOpen = true;
        },

        openDelete(machine) {

            this.deleteMachineCode = machine.machine_code;
            this.deleteAction = `/machines/${machine.id}`;

            this.deleteOpen = true;
        },

        closeDrawer() {

            this.drawerOpen = false;

        },

    }));

});
</script>

@endsection