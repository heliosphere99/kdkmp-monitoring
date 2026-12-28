<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class ProfileController extends Controller
{
    public const AVATAR_DIR = 'avatars';

    public function index(Request $request)
    {
        $user = $request->user()->load('employee');

        return view('profil.index', [
            'user' => $user,
            'employee' => $user->employee,
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user()->load('employee');

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['nullable', 'string', 'alpha_dash', 'max:60', Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'avatar' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_avatar' => ['nullable', 'boolean'],
        ];

        if ($user->employee) {
            $rules['no_whatsapp'] = ['nullable', 'string', 'max:30'];
        }

        $validated = $request->validate($rules, [
            'name.required' => 'Nama lengkap wajib diisi.',
            'username.alpha_dash' => 'Username hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
            'username.unique' => 'Username sudah digunakan oleh akun lain.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah digunakan oleh akun lain.',
            'avatar.image' => 'Foto profil harus berupa file gambar.',
            'avatar.mimes' => 'Format foto profil harus JPG, JPEG, PNG, atau WEBP.',
            'avatar.max' => 'Ukuran foto profil maksimal 2 MB (2048 KB).',
        ]);

        $newAvatarPath = null;
        $oldAvatarPath = $user->avatar_path;
        $shouldDeleteOld = false;

        if ($request->hasFile('avatar')) {
            $newAvatarPath = $this->storeAvatarFile($request->file('avatar'));
            $shouldDeleteOld = ! empty($oldAvatarPath);
        } elseif ($request->boolean('remove_avatar')) {
            $shouldDeleteOld = ! empty($oldAvatarPath);
        }

        DB::transaction(function () use ($user, $validated, $newAvatarPath, $request) {
            // Hanya perbarui field profil yang diizinkan (role_jabatan, is_active, jabatan, no_pegawai wajib read-only)
            $user->forceFill([
                'name' => trim($validated['name']),
                'username' => isset($validated['username']) && trim((string) $validated['username']) !== ''
                    ? trim((string) $validated['username'])
                    : null,
                'email' => trim($validated['email']),
                'avatar_path' => $newAvatarPath !== null
                    ? $newAvatarPath
                    : ($request->boolean('remove_avatar') ? null : $user->avatar_path),
            ])->save();

            if ($user->employee) {
                $empUpdates = [
                    'nama_lengkap' => $user->name,
                    'email' => $user->email,
                ];
                if (array_key_exists('no_whatsapp', $validated)) {
                    $wa = trim((string) ($validated['no_whatsapp'] ?? ''));
                    $empUpdates['no_whatsapp'] = $wa !== '' ? $wa : null;
                }
                $user->employee->update($empUpdates);
            }
        });

        if ($shouldDeleteOld) {
            $this->deletePhysicalAvatar($oldAvatarPath);
        }

        ActivityLogger::log('UPDATE_PROFIL', 'Profil', "Memperbarui profil akun {$user->name}", $user, $request);

        return redirect()->route('profil.index')->with('success', 'Profil akun berhasil diperbarui.');
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.required' => 'Password lama wajib diisi.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
            'password.different' => 'Password baru harus berbeda dari password lama.',
        ]);

        if (! Hash::check($validated['current_password'], (string) $user->password)) {
            return back()
                ->withErrors(['current_password' => 'Password lama tidak sesuai.'])
                ->with('error', 'Password lama tidak sesuai.');
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();

        ActivityLogger::log('GANTI_PASSWORD_PROFIL', 'Profil', "Mengubah password akun {$user->name} (remember_token dirotasi)", $user, $request);

        return redirect()->route('profil.index')->with('success', 'Password berhasil diperbarui. Sesi "Ingat saya" di perangkat lain telah direset.');
    }

    public function deleteAvatar(Request $request)
    {
        $user = $request->user();
        $oldPath = $user->avatar_path;

        if (! $oldPath) {
            return redirect()->route('profil.index')->with('info', 'Belum ada foto profil untuk dihapus.');
        }

        $user->forceFill(['avatar_path' => null])->save();
        $this->deletePhysicalAvatar($oldPath);

        ActivityLogger::log('HAPUS_AVATAR', 'Profil', "Menghapus foto profil akun {$user->name}", $user, $request);

        return redirect()->route('profil.index')->with('success', 'Foto profil berhasil dihapus.');
    }

    public function showAvatar(string $filename)
    {
        $safeName = basename($filename);
        if ($safeName !== $filename || ! preg_match('/^[A-Za-z0-9_-]+\.(jpg|jpeg|png|webp)$/i', $safeName)) {
            abort(404);
        }

        $relativePath = self::AVATAR_DIR.'/'.$safeName;
        $disk = Storage::disk('public');
        if (! $disk->exists($relativePath)) {
            abort(404);
        }

        $absPath = $disk->path($relativePath);
        $ext = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return response()->file($absPath, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    private function storeAvatarFile(UploadedFile $file): string
    {
        // Baca metadata SEBELUM file temp (/tmp/php...) dipindahkan agar aman dari InvalidArgumentException
        $originalName = (string) ($file->getClientOriginalName() ?: 'avatar.jpg');
        $rawExt = strtolower((string) ($file->getClientOriginalExtension() ?: pathinfo($originalName, PATHINFO_EXTENSION) ?: ''));

        $mime = '';
        try {
            $mime = strtolower(trim((string) ($file->getMimeType() ?: '')));
        } catch (Throwable) {
            $mime = '';
        }
        if ($mime === '') {
            try {
                $mime = strtolower(trim((string) ($file->getClientMimeType() ?: '')));
            } catch (Throwable) {
                $mime = '';
            }
        }

        $ext = match (true) {
            $mime === 'image/png' || $rawExt === 'png' => 'png',
            $mime === 'image/webp' || $rawExt === 'webp' => 'webp',
            default => 'jpg',
        };

        $filename = Str::uuid()->toString().'.'.$ext;
        $relativePath = self::AVATAR_DIR.'/'.$filename;

        $disk = Storage::disk('public');
        $absDir = $disk->path(self::AVATAR_DIR);
        if (! is_dir($absDir)) {
            @mkdir($absDir, 0775, true);
        }

        $file->move($absDir, $filename);

        return $relativePath;
    }

    private function deletePhysicalAvatar(?string $avatarPath): void
    {
        if (! $avatarPath) {
            return;
        }

        $safeName = basename(str_replace('\\', '/', $avatarPath));
        if ($safeName === '' || ! preg_match('/^[A-Za-z0-9_-]+\.(jpg|jpeg|png|webp)$/i', $safeName)) {
            return;
        }

        $relativePath = self::AVATAR_DIR.'/'.$safeName;
        $disk = Storage::disk('public');
        if ($disk->exists($relativePath)) {
            $disk->delete($relativePath);
        }
    }
}
