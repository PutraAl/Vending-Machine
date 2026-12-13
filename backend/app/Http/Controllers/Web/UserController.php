<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $role = (string) $request->query('role', '');

        $users = User::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when(
                array_key_exists($role, User::ROLES),
                fn ($query) => $query->where('role', $role)
            )
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $roles = User::ROLES;

        return view('users.index', compact('users', 'roles', 'search', 'role'));
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        // Password otomatis di-hash oleh casts() di model User.
        User::create($request->validated());

        return redirect()
            ->route('users.index')
            ->with('success', 'User berhasil ditambahkan.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();

        // Password kosong = pertahankan password lama.
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        // Jangan biarkan admin terakhir diturunkan rolenya.
        if ($user->isAdmin() && $data['role'] !== User::ROLE_ADMIN) {
            if ($error = $this->adminGuardError($user, 'mengubah role')) {
                return $this->backWithError($error);
            }
        }

        $user->update($data);

        return redirect()
            ->route('users.index')
            ->with('success', 'User berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return $this->backWithError('Anda tidak dapat menghapus akun Anda sendiri.');
        }

        if ($user->isAdmin() && ($error = $this->adminGuardError($user, 'menghapus'))) {
            return $this->backWithError($error);
        }

        // Cabut semua token API milik user sebelum dihapus.
        $user->tokens()->delete();
        $user->delete();

        return redirect()
            ->route('users.index')
            ->with('success', 'User berhasil dihapus.');
    }

    /**
     * Pastikan selalu ada minimal satu admin yang tersisa.
     */
    private function adminGuardError(User $user, string $action): ?string
    {
        $otherAdmins = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->whereKeyNot($user->getKey())
            ->count();

        return $otherAdmins === 0
            ? "Tidak dapat {$action} admin terakhir. Harus ada minimal satu admin."
            : null;
    }

    private function backWithError(string $message): RedirectResponse
    {
        return redirect()
            ->route('users.index')
            ->with('error', $message);
    }
}