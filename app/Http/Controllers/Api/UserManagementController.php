<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserManagementController extends Controller
{
    /**
     * Tampilkan daftar user dengan pencarian, filter role & status, dan paginasi.
     *
     * GET /api/users
     */
    public function index(Request $request)
    {
        $query = User::query();

        // 1. Pencarian (Nama, NIK, Username)
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('nik', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%");
            });
        }

        // 2. Filter Role (admin / operator)
        if ($role = trim((string) $request->query('role', ''))) {
            if (in_array(strtolower($role), ['admin', 'operator'], true)) {
                $query->where('role', strtolower($role));
            }
        }

        // 3. Filter Status Aktif (active / inactive)
        $status = $request->query('status');
        if ($status !== null && $status !== '') {
            $statusStr = strtolower(trim((string) $status));
            if ($statusStr === 'active' || $statusStr === '1') {
                $query->where('is_active', true);
            } elseif ($statusStr === 'inactive' || $statusStr === '0') {
                $query->where('is_active', false);
            }
        }

        // Urutkan admin di atas, lalu berdasarkan ID descending
        $query->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
              ->orderBy('id', 'desc');

        $perPage = max(5, min(100, (int) $request->query('per_page', 15)));
        $users = $query->paginate($perPage);

        $stats = [
            'total'     => User::count(),
            'operators' => User::where('role', 'operator')->where('is_active', true)->count(),
            'admins'    => User::where('role', 'admin')->where('is_active', true)->count(),
            'inactive'  => User::where('is_active', false)->count(),
        ];

        return response()->json([
            'success' => true,
            'data'    => $users->items(),
            'meta'    => [
                'current_page' => $users->currentPage(),
                'last_page'    => $users->lastPage(),
                'per_page'     => $users->perPage(),
                'total'        => $users->total(),
            ],
            'stats'   => $stats,
        ]);
    }

    /**
     * Tambah user baru (Admin atau Operator QC).
     *
     * POST /api/users
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'      => ['required', 'string', 'max:100'],
            'nik'       => ['required', 'string', 'size:9', 'regex:/^[0-9]{9}$/', 'unique:users,nik'],
            'role'      => ['required', 'string', 'in:admin,operator'],
            'is_active' => ['nullable', 'boolean'],
            'username'  => ['nullable', 'string', 'max:50', 'unique:users,username'],
            'email'     => ['nullable', 'email', 'max:100', 'unique:users,email'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'nik.required'  => 'NIK karyawan wajib diisi.',
            'nik.size'      => 'NIK karyawan harus tepat 9 digit angka.',
            'nik.regex'     => 'NIK hanya boleh berupa angka (0-9).',
            'nik.unique'    => 'NIK ini sudah terdaftar pada user lain.',
            'role.in'       => 'Role harus berupa admin atau operator.',
        ]);

        $nik = $validated['nik'];
        $baseUsername = !empty($validated['username'])
            ? Str::slug($validated['username'], '_')
            : 'qc_' . $nik;

        // Pastikan username unik
        $username = $baseUsername;
        $counter = 1;
        while (User::where('username', $username)->exists()) {
            $username = $baseUsername . '_' . $counter;
            $counter++;
        }

        $email = !empty($validated['email'])
            ? $validated['email']
            : $username . '@labelinspection.test';

        $user = User::create([
            'name'      => trim($validated['name']),
            'nik'       => $nik,
            'role'      => strtolower($validated['role']),
            'is_active' => $request->has('is_active') ? (bool) $request->input('is_active') : true,
            'username'  => $username,
            'email'     => $email,
            'password'  => Hash::make(Str::random(32)),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'User baru berhasil ditambahkan.',
            'data'    => $user,
        ], 201);
    }

    /**
     * Update data user.
     *
     * PUT/PATCH /api/users/{id}
     */
    public function update(Request $request, $id)
    {
        $user = User::find($id);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan.',
            ], 404);
        }

        $currentUser = $request->user();
        $isSelf = ($currentUser && $currentUser->id === $user->id);

        $validated = $request->validate([
            'name'      => ['required', 'string', 'max:100'],
            'nik'       => ['required', 'string', 'size:9', 'regex:/^[0-9]{9}$/', Rule::unique('users', 'nik')->ignore($user->id)],
            'role'      => ['required', 'string', 'in:admin,operator'],
            'is_active' => ['required', 'boolean'],
            'username'  => ['nullable', 'string', 'max:50', Rule::unique('users', 'username')->ignore($user->id)],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'nik.required'  => 'NIK karyawan wajib diisi.',
            'nik.size'      => 'NIK karyawan harus tepat 9 digit angka.',
            'nik.regex'     => 'NIK hanya boleh berupa angka (0-9).',
            'nik.unique'    => 'NIK ini sudah terdaftar pada user lain.',
            'role.in'       => 'Role harus berupa admin atau operator.',
        ]);

        // Proteksi: Admin tidak boleh menonaktifkan atau menurunkan role akunnya sendiri
        if ($isSelf) {
            if (strtolower($validated['role']) !== 'admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak dapat mengubah role akun Anda sendiri menjadi Operator.',
                    'error'   => 'cannot_change_own_role',
                ], 422);
            }
            if (!(bool) $validated['is_active']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak dapat menonaktifkan akun Anda sendiri yang sedang digunakan.',
                    'error'   => 'cannot_deactivate_self',
                ], 422);
            }
        }

        $wasActive = (bool) $user->is_active;
        $willBeActive = (bool) $validated['is_active'];

        $user->name = trim($validated['name']);
        $user->nik = $validated['nik'];
        $user->role = strtolower($validated['role']);
        $user->is_active = $willBeActive;

        if (!empty($validated['username'])) {
            $user->username = trim($validated['username']);
        }
        $user->save();

        // Jika user dinonaktifkan, cabut semua token aktifnya seketika
        if ($wasActive && !$willBeActive) {
            $user->tokens()->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Data user berhasil diperbarui.',
            'data'    => $user,
        ]);
    }

    /**
     * Toggle cepat status aktif / nonaktif user.
     *
     * PATCH /api/users/{id}/toggle-active
     */
    public function toggleActive(Request $request, $id)
    {
        $user = User::find($id);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan.',
            ], 404);
        }

        $currentUser = $request->user();
        if ($currentUser && $currentUser->id === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.',
                'error'   => 'cannot_deactivate_self',
            ], 422);
        }

        $user->is_active = !$user->is_active;
        $user->save();

        // Jika dinonaktifkan, cabut token aktif seketika
        if (!$user->is_active) {
            $user->tokens()->delete();
        }

        $statusLabel = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return response()->json([
            'success'   => true,
            'message'   => "User {$user->name} berhasil {$statusLabel}.",
            'is_active' => (bool) $user->is_active,
            'data'      => $user,
        ]);
    }

    /**
     * Hapus user.
     *
     * DELETE /api/users/{id}
     */
    public function destroy(Request $request, $id)
    {
        $user = User::find($id);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan.',
            ], 404);
        }

        $currentUser = $request->user();
        if ($currentUser && $currentUser->id === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak dapat menghapus akun Anda sendiri yang sedang aktif.',
                'error'   => 'cannot_delete_self',
            ], 422);
        }

        $userName = $user->name;

        // Cabut token
        $user->tokens()->delete();

        // Hapus user
        $user->delete();

        return response()->json([
            'success' => true,
            'message' => "User {$userName} berhasil dihapus.",
        ]);
    }
}
