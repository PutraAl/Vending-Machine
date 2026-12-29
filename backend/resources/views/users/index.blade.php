@extends('layouts.dashboard')

@section('title', 'Users')

@section('content')
    @php
        $roleBadge = [
            'admin' => 'bg-violet-400/10 text-violet-300 ring-violet-400/20',
            'owner' => 'bg-amber-400/10 text-amber-300 ring-amber-400/20',
            'operator' => 'bg-cyan-400/10 text-cyan-300 ring-cyan-400/20',
            'technician' => 'bg-emerald-400/10 text-emerald-300 ring-emerald-400/20',
        ];

        $oldMode = old('_mode');
        $oldUserId = old('_user_id');
    @endphp

    <div x-data="userManager()" x-cloak class="space-y-6">
        {{-- Header --}}
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-white">
                    Users
                </h1>

                <p class="mt-1 text-sm text-slate-400">
                    Kelola akun dan role pengguna dashboard.
                </p>
            </div>

            <button type="button" @click="openCreate()"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-cyan-400 px-4 py-2.5 text-sm font-semibold text-slate-950 transition hover:bg-cyan-300">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                    class="h-4 w-4" stroke-width="2">
                    <path stroke-linecap="round" d="M12 5v14M5 12h14" />
                </svg>
                Add User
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

        {{-- Filter --}}
        <div class="rounded-2xl border border-white/[0.06] bg-[#0b111c] p-4">
            <form method="GET" action="{{ route('users.index') }}" class="flex flex-col gap-3 sm:flex-row">
                <label for="users-search" class="sr-only">Cari nama atau email</label>
                <input id="users-search" type="text" name="search" value="{{ $search }}" placeholder="Cari nama atau email..."
                    class="min-w-0 flex-1 rounded-xl border border-white/[0.08] bg-white/[0.03] px-4 py-3 text-base sm:text-sm text-white placeholder:text-slate-400 outline-none focus:border-cyan-400/40">

                <label for="users-role" class="sr-only">Filter role</label>
                <select id="users-role" name="role"
                    class="rounded-xl border border-white/[0.08] bg-[#0e1520] px-4 py-3 text-base sm:text-base sm:text-sm text-white focus:border-cyan-400/40">
                    <option value="">Semua role</option>
                    @foreach ($roles as $value => $label)
                        <option value="{{ $value }}" @selected($role === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <button type="submit"
                    class="min-h-[44px] rounded-xl bg-cyan-400 px-5 py-3 text-sm font-semibold text-slate-950 hover:bg-cyan-300">
                    Filter
                </button>

                <a href="{{ route('users.index') }}"
                    class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-white/[0.08] px-5 py-3 text-center text-sm text-slate-300 hover:bg-white/[0.04]">
                    Reset
                </a>
            </form>
        </div>

        {{-- Table --}}
        <div class="overflow-hidden rounded-2xl border border-white/[0.06] bg-[#0b111c]">
            <div class="flex items-center justify-between border-b border-white/[0.06] px-5 py-4">
                <h2 class="text-sm font-semibold text-white">Daftar User</h2>
                <span class="text-xs text-slate-400">{{ $users->total() }} user</span>
            </div>

            <p class="border-b border-white/[0.05] px-4 py-2 text-xs text-slate-400 md:hidden">Geser tabel ke samping untuk melihat semua kolom.</p>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="border-b border-white/[0.06] bg-white/[0.02]">
                        <tr class="text-left text-xs uppercase tracking-[0.12em] text-slate-400">
                            <th class="px-6 py-4">User</th>
                            <th class="px-6 py-4">Role</th>
                            <th class="px-6 py-4">Dibuat</th>
                            <th class="px-6 py-4 text-right">Action</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-white/[0.05]">
                        @forelse ($users as $user)
                            @php
                                $isSelf = $user->is(auth()->user());
                                $payload = [
                                    'id' => $user->id,
                                    'name' => $user->name,
                                    'email' => $user->email,
                                    'role' => $user->role,
                                ];
                            @endphp
                            <tr class="transition hover:bg-white/[0.02]">
                                <td class="px-6 py-4">
                                    <div class="font-medium text-white">
                                        {{ $user->name }}
                                        @if ($isSelf)
                                            <span class="ml-2 rounded-md bg-white/[0.06] px-1.5 py-0.5 text-[10px] font-medium text-slate-400">Anda</span>
                                        @endif
                                    </div>
                                    <div class="mt-1 text-xs text-slate-400">{{ $user->email }}</div>
                                </td>

                                <td class="px-6 py-4">
                                    <span
                                        class="inline-flex rounded-lg px-2.5 py-1 text-xs font-medium ring-1 {{ $roleBadge[$user->role] ?? 'bg-white/[0.04] text-slate-300 ring-white/10' }}">
                                        {{ $user->roleLabel() }}
                                    </span>
                                </td>

                                <td class="px-6 py-4 text-slate-400">
                                    {{ $user->created_at?->formatLocal('d M Y') ?? '-' }}
                                </td>

                                <td class="px-6 py-4">
                                    <div class="flex justify-end gap-2">
                                        <button type="button"
                                            @click='openEdit(@json($payload, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_TAG))'
                                            class="rounded-lg px-3 py-2 text-xs font-medium text-slate-300 transition hover:bg-white/[0.05] hover:text-white">
                                            Edit
                                        </button>

                                        @unless ($isSelf)
                                            <button type="button"
                                                @click='openDelete(@json($payload, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_TAG))'
                                                class="rounded-lg px-3 py-2 text-xs font-medium text-rose-400 transition hover:bg-rose-400/[0.08]">
                                                Delete
                                            </button>
                                        @endunless
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-16 text-center">
                                    <div class="text-sm font-medium text-slate-400">Tidak ada user ditemukan.</div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($users->hasPages())
                <div class="border-t border-white/[0.06] px-5 py-4">
                    {{ $users->links() }}
                </div>
            @endif
        </div>

        {{-- Slide-over --}}
        <div x-show="drawerOpen" role="dialog" aria-modal="true" aria-label="Form user" class="fixed inset-0 z-[70]" @keydown.escape.window="closeDrawer()">
            <div class="absolute inset-0 bg-black/60" @click="closeDrawer()"></div>

            <aside x-show="drawerOpen" x-transition:enter="transform transition ease-out duration-300"
                x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
                x-transition:leave="transform transition ease-in duration-200" x-transition:leave-start="translate-x-0"
                x-transition:leave-end="translate-x-full"
                class="absolute right-0 top-0 flex h-full w-full max-w-md flex-col border-l border-white/[0.06] bg-[#080d17] shadow-2xl">
                <div class="flex h-[73px] shrink-0 items-center justify-between border-b border-white/[0.06] px-6">
                    <div>
                        <div class="text-sm font-semibold text-white" x-text="drawerTitle"></div>
                        <div class="mt-1 text-xs text-slate-400">Kelola akun pengguna</div>
                    </div>

                    <button type="button" @click="closeDrawer()" aria-label="Tutup panel user"
                        class="flex h-11 w-11 items-center justify-center rounded-lg text-slate-400 transition hover:bg-white/[0.05] hover:text-white">
                        <span aria-hidden="true">✕</span>
                    </button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto px-6 py-6">
                    <form method="POST" :action="formAction" class="space-y-5" autocomplete="off">
                        @csrf
                        <input type="hidden" name="_method" :value="formMethod">
                        <input type="hidden" name="_mode" :value="mode">
                        <input type="hidden" name="_user_id" :value="form.id">

                        <div>
                            <label class="mb-2 block text-xs font-medium uppercase tracking-[0.12em] text-slate-400">Nama</label>
                            <input type="text" name="name" x-model="form.name" required
                                class="w-full rounded-xl border border-white/[0.08] bg-white/[0.03] px-4 py-3 text-base sm:text-sm text-white placeholder:text-slate-400 focus:border-cyan-400/40 focus:ring-2 focus:ring-cyan-400/10"
                                placeholder="Nama lengkap">
                        </div>

                        <div>
                            <label class="mb-2 block text-xs font-medium uppercase tracking-[0.12em] text-slate-400">Email</label>
                            <input type="email" name="email" x-model="form.email" required
                                class="w-full rounded-xl border border-white/[0.08] bg-white/[0.03] px-4 py-3 text-base sm:text-sm text-white placeholder:text-slate-400 focus:border-cyan-400/40 focus:ring-2 focus:ring-cyan-400/10"
                                placeholder="nama@contoh.com">
                        </div>

                        <div>
                            <label class="mb-2 block text-xs font-medium uppercase tracking-[0.12em] text-slate-400">Role</label>
                            <select name="role" x-model="form.role" required
                                class="w-full rounded-xl border border-white/[0.08] bg-[#0e1520] px-4 py-3 text-base sm:text-sm text-white focus:border-cyan-400/40">
                                @foreach ($roles as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-2 block text-xs font-medium uppercase tracking-[0.12em] text-slate-400">
                                Password
                                <span x-show="mode === 'edit'" class="normal-case tracking-normal text-slate-400">
                                    (kosongkan jika tidak diubah)
                                </span>
                            </label>
                            <input type="password" name="password" :required="mode === 'create'" minlength="8"
                                autocomplete="new-password"
                                class="w-full rounded-xl border border-white/[0.08] bg-white/[0.03] px-4 py-3 text-base sm:text-sm text-white placeholder:text-slate-400 focus:border-cyan-400/40 focus:ring-2 focus:ring-cyan-400/10"
                                placeholder="Minimal 8 karakter">
                        </div>

                        <div>
                            <label class="mb-2 block text-xs font-medium uppercase tracking-[0.12em] text-slate-400">Konfirmasi Password</label>
                            <input type="password" name="password_confirmation" :required="mode === 'create'"
                                autocomplete="new-password"
                                class="w-full rounded-xl border border-white/[0.08] bg-white/[0.03] px-4 py-3 text-base sm:text-sm text-white placeholder:text-slate-400 focus:border-cyan-400/40 focus:ring-2 focus:ring-cyan-400/10"
                                placeholder="Ulangi password">
                        </div>

                        @if ($errors->any())
                            <div class="rounded-xl border border-rose-400/15 bg-rose-400/[0.06] p-4">
                                <div class="text-xs font-semibold uppercase tracking-[0.12em] text-rose-300">
                                    Please check the form
                                </div>
                                <div class="mt-2 space-y-1 text-xs text-rose-300/80">
                                    @foreach ($errors->all() as $error)
                                        <div>{{ $error }}</div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div class="flex gap-3 border-t border-white/[0.06] pt-6">
                            <button type="button" @click="closeDrawer()"
                                class="flex-1 rounded-xl border border-white/[0.08] px-4 py-3 text-sm font-medium text-slate-300 transition hover:bg-white/[0.04] hover:text-white">
                                Cancel
                            </button>

                            <button type="submit"
                                class="flex-1 rounded-xl bg-cyan-400 px-4 py-3 text-sm font-semibold text-slate-950 transition hover:bg-cyan-300">
                                <span x-text="submitLabel"></span>
                            </button>
                        </div>
                    </form>
                </div>
            </aside>
        </div>

        {{-- Delete confirmation --}}
        <div x-show="deleteOpen" role="dialog" aria-modal="true" aria-label="Konfirmasi hapus user" class="fixed inset-0 z-[80] flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/70" @click="deleteOpen = false"></div>

            <div class="relative w-full max-w-md rounded-2xl border border-white/[0.08] bg-[#0b111c] p-6 shadow-2xl">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-rose-400/[0.08] text-rose-400">!</div>

                <h3 class="mt-4 text-lg font-semibold text-white">Delete User?</h3>

                <p class="mt-2 text-sm leading-6 text-slate-400">
                    Akun
                    <span class="font-medium text-slate-300" x-text="deleteName"></span>
                    akan dihapus dan tidak dapat login lagi.
                </p>

                <form method="POST" :action="deleteAction" class="mt-6 flex gap-3">
                    @csrf
                    @method('DELETE')

                    <button type="button" @click="deleteOpen = false"
                        class="flex-1 rounded-xl border border-white/[0.08] px-4 py-3 text-sm font-medium text-slate-300 hover:bg-white/[0.04]">
                        Cancel
                    </button>

                    <button type="submit"
                        class="flex-1 rounded-xl bg-rose-500 px-4 py-3 text-sm font-semibold text-white hover:bg-rose-400">
                        Delete
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('userManager', () => ({
                drawerOpen: false,
                deleteOpen: false,

                mode: 'create',
                drawerTitle: 'Add User',
                submitLabel: 'Save User',
                formAction: @json(route('users.store')),
                formMethod: 'POST',

                deleteAction: '',
                deleteName: '',

                form: { id: '', name: '', email: '', role: 'operator' },

                init() {
                    // Buka kembali drawer dengan input sebelumnya bila validasi gagal.
                    @if ($errors->any() && $oldMode)
                        this.form = {
                            id: @json($oldUserId ?? ''),
                            name: @json(old('name', '')),
                            email: @json(old('email', '')),
                            role: @json(old('role', 'operator')),
                        };

                        @if ($oldMode === 'edit' && $oldUserId)
                            this.mode = 'edit';
                            this.drawerTitle = 'Edit User';
                            this.submitLabel = 'Update User';
                            this.formAction = @json(url('/users')) + '/' + @json($oldUserId);
                            this.formMethod = 'PUT';
                        @endif

                        this.drawerOpen = true;
                    @endif
                },

                openCreate() {
                    this.mode = 'create';
                    this.drawerTitle = 'Add User';
                    this.submitLabel = 'Save User';
                    this.formAction = @json(route('users.store'));
                    this.formMethod = 'POST';
                    this.form = { id: '', name: '', email: '', role: 'operator' };
                    this.drawerOpen = true;
                },

                openEdit(user) {
                    this.mode = 'edit';
                    this.drawerTitle = 'Edit User';
                    this.submitLabel = 'Update User';
                    this.formAction = @json(url('/users')) + '/' + user.id;
                    this.formMethod = 'PUT';
                    this.form = {
                        id: user.id,
                        name: user.name ?? '',
                        email: user.email ?? '',
                        role: user.role ?? 'operator',
                    };
                    this.drawerOpen = true;
                },

                openDelete(user) {
                    this.deleteName = user.name;
                    this.deleteAction = @json(url('/users')) + '/' + user.id;
                    this.deleteOpen = true;
                },

                closeDrawer() {
                    this.drawerOpen = false;
                },
            }));
        });
    </script>
@endsection