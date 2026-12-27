<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\ModulePermission;
use App\Models\User;
use App\Services\HybridMediaService;
use App\Services\SecurityCryptoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SdmController extends Controller
{
    public function index(Request $request)
    {
        $perPage = in_array((int) $request->query('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->query('per_page', 10) : 10;
        $q = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $query = Employee::with(['user', 'dayOffs' => fn ($q) => $q->where('is_active', true)]);
        if ($q !== '') {
            $hash = app(SecurityCryptoService::class)->hash($q);
            $query->where(function ($sub) use ($q, $hash) {
                $sub->where('nama_lengkap', 'like', "%{$q}%")
                    ->orWhere('no_pegawai', 'like', "%{$q}%")
                    ->orWhere('jabatan', 'like', "%{$q}%")
                    ->orWhere('nik_hash', $hash);
            });
        }
        if ($jabatan = $request->query('jabatan')) {
            $query->where('jabatan', $jabatan);
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->query('is_active') === '1');
        }

        if (in_array($sort, ['no_pegawai', 'nama_lengkap', 'jabatan', 'tanggal_mulai_kerja', 'is_active'], true)) {
            $query->orderBy($sort, $dir);
        } else {
            $query->orderBy('no_pegawai');
        }

        $employees = $query->paginate($perPage)->withQueryString();
        $nextNoPegawai = kdkmp_setting('prefix_pegawai', 'KDKMP-').str_pad((string) (Employee::count() + 1), 3, '0', STR_PAD_LEFT);
        $modules = ModulePermission::MODULES;

        $userOverrides = ModulePermission::where('scope_type', 'user')->get()->groupBy('scope_value');

        return view('sdm.index', compact('employees', 'nextNoPegawai', 'modules', 'userOverrides'));
    }

    public function store(Request $request, SecurityCryptoService $crypto, HybridMediaService $media)
    {
        $data = $this->validateEmployee($request);

        DB::transaction(function () use ($request, $data, $crypto, $media) {
            $userId = null;
            if ($request->boolean('create_account') && ! empty($data['account_email']) && ! empty($data['account_password'])) {
                $user = User::create([
                    'name' => $data['nama_lengkap'],
                    'username' => $data['account_username'],
                    'email' => $data['account_email'],
                    'password' => Hash::make($data['account_password']),
                    'role_jabatan' => $data['jabatan'],
                    'is_active' => $request->boolean('is_active', true),
                ]);
                $userId = $user->id;
                $this->syncUserOverrides($user, $request->input('overrides', []));
            }

            $emp = new Employee();
            $emp->user_id = $userId;
            $this->fillAndSaveEmployee($emp, $data, $request, $crypto, $media);
        });

        return redirect()->route('sdm.index')->with('success', 'Data pegawai baru berhasil disimpan.');
    }

    public function update(Request $request, Employee $employee, SecurityCryptoService $crypto, HybridMediaService $media)
    {
        $data = $this->validateEmployee($request, $employee);

        DB::transaction(function () use ($request, $data, $employee, $crypto, $media) {
            if ($employee->user) {
                $userUpdates = [
                    'name' => $data['nama_lengkap'],
                    'role_jabatan' => $data['jabatan'],
                    'is_active' => $request->boolean('is_active', true),
                ];
                if (! empty($data['account_username'])) {
                    $userUpdates['username'] = $data['account_username'];
                }
                if (! empty($data['account_email'])) {
                    $userUpdates['email'] = $data['account_email'];
                }
                $passwordChanged = ! empty($data['account_password']);
                $deactivated = ! $userUpdates['is_active'];
                if ($passwordChanged) {
                    $userUpdates['password'] = Hash::make($data['account_password']);
                }
                $employee->user->update($userUpdates);
                if ($passwordChanged || $deactivated) {
                    $employee->user->setRememberToken(Str::random(60));
                    $employee->user->save();
                }
                $this->syncUserOverrides($employee->user, $request->input('overrides', []));
            } elseif ($request->boolean('create_account') && ! empty($data['account_email']) && ! empty($data['account_password'])) {
                $user = User::create([
                    'name' => $data['nama_lengkap'],
                    'username' => $data['account_username'],
                    'email' => $data['account_email'],
                    'password' => Hash::make($data['account_password']),
                    'role_jabatan' => $data['jabatan'],
                    'is_active' => $request->boolean('is_active', true),
                ]);
                $employee->user_id = $user->id;
                $this->syncUserOverrides($user, $request->input('overrides', []));
            }

            $this->fillAndSaveEmployee($employee, $data, $request, $crypto, $media);
        });

        return redirect()->route('sdm.index')->with('success', "Data pegawai {$employee->nama_lengkap} berhasil diperbarui.");
    }

    public function destroy(Employee $employee)
    {
        if ($employee->user_id === auth()->id()) {
            return back()->with('error', 'Tidak dapat menghapus profil Anda sendiri yang sedang login.');
        }

        if ($employee->user) {
            $employee->user->delete();
        }
        $employee->delete();

        return back()->with('success', 'Data pegawai berhasil dihapus.');
    }

    public function revealNik(Request $request, Employee $employee, SecurityCryptoService $crypto)
    {
        if (! $request->user()->isManager()) {
            abort(403, 'Hanya Manajer yang berwenang membuka NIK terenkripsi.');
        }

        $nik = $crypto->decrypt($employee->nik_encrypted);
        $crypto->logReveal($request->user(), 'Employee', $employee->id, 'NIK', $request);

        return response()->json(['ok' => true, 'nik' => $nik ?: '-']);
    }

    public function proxyWilayah(Request $request)
    {
        $endpoint = trim((string) $request->query('endpoint', 'provinsi'), '/');
        if (! preg_match('/^[a-z0-9\/._-]+$/i', $endpoint)) {
            return response()->json(['data' => []]);
        }

        try {
            $resp = Http::timeout(8)->get("https://api.kodewilayah.web.id/{$endpoint}");
            if ($resp->successful()) {
                return response()->json($resp->json());
            }
        } catch (\Throwable) {
        }

        return response()->json(['data' => []]);
    }

    private function validateEmployee(Request $request, ?Employee $employee = null): array
    {
        $userId = $employee?->user_id;

        return $request->validate([
            'no_pegawai' => 'required|string|max:50|unique:employees,no_pegawai,'.($employee?->id ?? 'NULL'),
            'jabatan' => 'required|in:'.implode(',', User::JABATAN_LIST),
            'tanggal_mulai_kerja' => 'nullable|date',
            'nik' => ($employee ? 'nullable' : 'required').'|digits:16',
            'nama_lengkap' => 'required|string|max:150',
            'jenis_kelamin' => 'required|in:Laki-laki,Perempuan',
            'agama' => 'required|in:Islam,Kristen,Katolik,Hindu,Buddha,Khonghucu',
            'no_whatsapp' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:120',
            'tempat_lahir_kode' => 'nullable|string|max:30',
            'tempat_lahir_nama' => 'nullable|string|max:150',
            'tanggal_lahir' => 'nullable|date',
            'ktp_provinsi_kode' => 'nullable|string|max:30',
            'ktp_provinsi_nama' => 'nullable|string|max:150',
            'ktp_kabupaten_kode' => 'nullable|string|max:30',
            'ktp_kabupaten_nama' => 'nullable|string|max:150',
            'ktp_kecamatan_kode' => 'nullable|string|max:30',
            'ktp_kecamatan_nama' => 'nullable|string|max:150',
            'ktp_kelurahan_kode' => 'nullable|string|max:30',
            'ktp_kelurahan_nama' => 'nullable|string|max:150',
            'ktp_alamat_detail' => 'nullable|string|max:300',
            'domisili_provinsi_kode' => 'nullable|string|max:30',
            'domisili_provinsi_nama' => 'nullable|string|max:150',
            'domisili_kabupaten_kode' => 'nullable|string|max:30',
            'domisili_kabupaten_nama' => 'nullable|string|max:150',
            'domisili_kecamatan_kode' => 'nullable|string|max:30',
            'domisili_kecamatan_nama' => 'nullable|string|max:150',
            'domisili_kelurahan_kode' => 'nullable|string|max:30',
            'domisili_kelurahan_nama' => 'nullable|string|max:150',
            'domisili_alamat_detail' => 'nullable|string|max:300',
            'foto_ktp' => 'nullable|array|max:1',
            'pas_foto' => 'nullable|array|max:1',
            'account_username' => 'nullable|string|alpha_dash|max:60|unique:users,username,'.($userId ?? 'NULL'),
            'account_email' => 'nullable|email|max:120|unique:users,email,'.($userId ?? 'NULL'),
            'account_password' => 'nullable|string|min:8',
        ]);
    }

    private function fillAndSaveEmployee(Employee $emp, array $data, Request $request, SecurityCryptoService $crypto, HybridMediaService $media): void
    {
        if (! empty($data['nik'])) {
            $emp->nik_encrypted = $crypto->encrypt($data['nik']);
            $emp->nik_hash = $crypto->hash($data['nik']);
            $emp->nik_masked = $crypto->mask($data['nik']);
        }

        $samaKtp = $request->boolean('domisili_sama_ktp');
        $fotoKtpArr = $media->processUploaderItems($emp->foto_ktp ? [$emp->foto_ktp] : [], $request->input('foto_ktp', []), 'sdm-ktp', "KTP {$data['nama_lengkap']}", 1);
        $pasFotoArr = $media->processUploaderItems($emp->pas_foto ? [$emp->pas_foto] : [], $request->input('pas_foto', []), 'sdm-foto', "Pas Foto {$data['nama_lengkap']}", 1);

        $emp->fill([
            'no_pegawai' => strtoupper($data['no_pegawai']),
            'jabatan' => $data['jabatan'],
            'is_active' => $request->boolean('is_active', true),
            'show_on_public_portal' => $request->boolean('show_on_public_portal', false),
            'tanggal_mulai_kerja' => $data['tanggal_mulai_kerja'] ?? null,
            'nama_lengkap' => $data['nama_lengkap'],
            'jenis_kelamin' => $data['jenis_kelamin'],
            'agama' => $data['agama'],
            'no_whatsapp' => $data['no_whatsapp'] ?? null,
            'email' => $data['email'] ?? null,
            'tempat_lahir_kode' => $data['tempat_lahir_kode'] ?? null,
            'tempat_lahir_nama' => $data['tempat_lahir_nama'] ?? null,
            'tanggal_lahir' => $data['tanggal_lahir'] ?? null,
            'ktp_provinsi_kode' => $data['ktp_provinsi_kode'] ?? null,
            'ktp_provinsi_nama' => $data['ktp_provinsi_nama'] ?? null,
            'ktp_kabupaten_kode' => $data['ktp_kabupaten_kode'] ?? null,
            'ktp_kabupaten_nama' => $data['ktp_kabupaten_nama'] ?? null,
            'ktp_kecamatan_kode' => $data['ktp_kecamatan_kode'] ?? null,
            'ktp_kecamatan_nama' => $data['ktp_kecamatan_nama'] ?? null,
            'ktp_kelurahan_kode' => $data['ktp_kelurahan_kode'] ?? null,
            'ktp_kelurahan_nama' => $data['ktp_kelurahan_nama'] ?? null,
            'ktp_alamat_detail' => $data['ktp_alamat_detail'] ?? null,
            'domisili_sama_ktp' => $samaKtp,
            'domisili_provinsi_kode' => $samaKtp ? ($data['ktp_provinsi_kode'] ?? null) : ($data['domisili_provinsi_kode'] ?? null),
            'domisili_provinsi_nama' => $samaKtp ? ($data['ktp_provinsi_nama'] ?? null) : ($data['domisili_provinsi_nama'] ?? null),
            'domisili_kabupaten_kode' => $samaKtp ? ($data['ktp_kabupaten_kode'] ?? null) : ($data['domisili_kabupaten_kode'] ?? null),
            'domisili_kabupaten_nama' => $samaKtp ? ($data['ktp_kabupaten_nama'] ?? null) : ($data['domisili_kabupaten_nama'] ?? null),
            'domisili_kecamatan_kode' => $samaKtp ? ($data['ktp_kecamatan_kode'] ?? null) : ($data['domisili_kecamatan_kode'] ?? null),
            'domisili_kecamatan_nama' => $samaKtp ? ($data['ktp_kecamatan_nama'] ?? null) : ($data['domisili_kecamatan_nama'] ?? null),
            'domisili_kelurahan_kode' => $samaKtp ? ($data['ktp_kelurahan_kode'] ?? null) : ($data['domisili_kelurahan_kode'] ?? null),
            'domisili_kelurahan_nama' => $samaKtp ? ($data['ktp_kelurahan_nama'] ?? null) : ($data['domisili_kelurahan_nama'] ?? null),
            'domisili_alamat_detail' => $samaKtp ? ($data['ktp_alamat_detail'] ?? null) : ($data['domisili_alamat_detail'] ?? null),
            'foto_ktp' => $fotoKtpArr[0] ?? null,
            'pas_foto' => $pasFotoArr[0] ?? null,
        ])->save();
    }

    private function syncUserOverrides(User $user, array $overrides): void
    {
        if (! auth()->user()?->isManager() || empty($overrides)) {
            return;
        }

        foreach (array_keys(ModulePermission::MODULES) as $modKey) {
            if (! isset($overrides[$modKey])) {
                continue;
            }
            $row = $overrides[$modKey];
            ModulePermission::updateOrCreate(
                [
                    'scope_type' => 'user',
                    'scope_value' => (string) $user->id,
                    'module_key' => $modKey,
                ],
                [
                    'can_view' => ! empty($row['can_view']),
                    'can_create' => ! empty($row['can_create']),
                    'can_edit' => ! empty($row['can_edit']),
                    'can_delete' => ! empty($row['can_delete']),
                    'can_export' => ! empty($row['can_export']),
                ]
            );
        }
    }
}
