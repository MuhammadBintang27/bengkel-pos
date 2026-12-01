<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cabang;
use App\Models\Pemilik;
use App\Models\Pengaturan;
use App\Models\Sparepart;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CabangController extends Controller
{
    /** Daftar cabang untuk semua pengguna (dipakai memilih tujuan transfer). */
    public function index()
    {
        return response()->json(['data' => Cabang::with('pemilik:id,nama')->orderBy('id')->get()]);
    }

    public function store(Request $r)
    {
        $this->pastikanAdmin($r);
        $d = $this->validasi($r, null);
        $akun = $r->validate([
            'owner.nama' => ['required', 'string', 'max:100'],
            'owner.username' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:users,username'],
            'owner.password' => ['required', 'string', 'min:6'],
        ], ['owner.username.unique' => 'Username ini sudah dipakai.'])['owner'];

        $cabang = DB::transaction(function () use ($d, $akun) {
            $this->pastikanMasihAdaJatah();
            if (Cabang::count() === 1) {
                $this->lengkapiCabangPertama();
            }
            $c = Cabang::create($this->denganPemilik($d, true))->refresh();
            User::create($akun + ['role' => 'owner', 'cabang_id' => $c->id, 'harus_ganti_password' => true]);

            return $c;
        });

        return response()->json(['data' => $cabang->load('pemilik:id,nama'), 'message' => "Cabang {$cabang->nama} dibuat."], 201);
    }

    public function update(Request $r, int $id)
    {
        $this->pastikanAdmin($r);
        $c = Cabang::findOrFail($id);
        $d = $this->validasi($r, $c);

        DB::transaction(function () use ($c, $d) {
            if (! $c->aktif && ($d['aktif'] ?? false)) {
                $this->pastikanMasihAdaJatah();
            }
            if ($c->id === Cabang::utamaId() && (array_key_exists('aktif', $d) && ! $d['aktif'] || isset($d['pemilik_nama']) || (isset($d['pemilik_id']) && (int) $d['pemilik_id'] !== $c->pemilik_id))) {
                throw ValidationException::withMessages(['aktif' => 'Cabang pertama tidak bisa dinonaktifkan atau dipindah pemiliknya.']);
            }
            // nomor dokumen yang sudah terbit memakai kode ini
            if (isset($d['kode']) && $d['kode'] !== $c->kode && Transaksi::withoutGlobalScope('cabang')->where('cabang_id', $c->id)->exists()) {
                throw ValidationException::withMessages(['kode' => 'Kode tidak bisa diubah setelah cabang punya transaksi.']);
            }
            $c->update($this->denganPemilik($d, false));
        });

        return response()->json(['data' => $c->load('pemilik:id,nama'), 'message' => 'Perubahan berhasil disimpan.']);
    }

    /** Laporan per cabang sepemilik dan gabungannya. */
    public function ringkasan(Request $r)
    {
        $this->pastikanAdmin($r);
        $d = $r->validate(['dari' => ['required', 'date'], 'sampai' => ['required', 'date', 'after_or_equal:dari']]);
        $baris = Cabang::whereIn('id', Cabang::sepemilik())->orderBy('id')->get()->map(fn (Cabang $c) => Cabang::pakai($c->id, function () use ($c, $d) {
            $t = Transaksi::where('status', 'lunas')->whereDate('lunas_at', '>=', $d['dari'])->whereDate('lunas_at', '<=', $d['sampai'])
                ->selectRaw('count(*) as jumlah, coalesce(sum(total),0) as omzet, coalesce(sum(total_hpp),0) as hpp, coalesce(sum(total_komisi),0) as komisi')->first();

            return [
                'id' => $c->id, 'kode' => $c->kode, 'nama' => $c->nama, 'aktif' => $c->aktif,
                'transaksi' => (int) $t->jumlah, 'omzet' => (int) $t->omzet, 'hpp' => (int) $t->hpp, 'komisi' => (int) $t->komisi,
                'laba_kotor' => (int) ($t->omzet - $t->hpp - $t->komisi),
                'nilai_stok' => (int) round(Sparepart::where('stok', '>', 0)->get()->sum(fn ($s) => $s->stok * $s->hpp)),
            ];
        }));
        $total = collect(['transaksi', 'omzet', 'hpp', 'komisi', 'laba_kotor', 'nilai_stok'])->mapWithKeys(fn ($k) => [$k => $baris->sum($k)]);

        return response()->json(['data' => ['cabang' => $baris, 'total' => $total]]);
    }

    /** Stok satu barang di semua cabang aktif. Tanpa modal: boleh dilihat kasir. */
    public function stok(Request $r)
    {
        $d = $r->validate(['sparepart_id' => ['required', 'exists:spareparts,id']]);
        $aktif = Cabang::aktifId();

        return response()->json(['data' => Cabang::where('aktif', true)->orderBy('id')->get()->map(fn (Cabang $c) => [
            'cabang_id' => $c->id, 'nama' => $c->nama, 'saya' => $c->id === $aktif,
            'stok' => Cabang::pakai($c->id, fn () => Sparepart::findOrFail($d['sparepart_id'])->stok),
        ])]);
    }

    private function pastikanAdmin(Request $r): void
    {
        abort_unless($r->user()->isAdminJaringan(), 403, 'Hanya pusat atau owner cabang pertama yang mengelola cabang.');
    }

    private function pastikanMasihAdaJatah(): void
    {
        $maks = (int) config('app.maks_cabang');
        if (Cabang::where('aktif', true)->lockForUpdate()->count() >= $maks) {
            throw ValidationException::withMessages(['nama' => "Paket Anda untuk $maks cabang. Hubungi penjual untuk menambah."]);
        }
    }

    /** Sebelum cabang kedua dibuat, data bengkel yang selama ini di Pengaturan disalin ke cabang pertama. */
    private function lengkapiCabangPertama(): void
    {
        $p = Pengaturan::semua();
        $c = Cabang::findOrFail(Cabang::utamaId());
        $c->update(['alamat' => $c->alamat ?: $p['alamat'], 'telepon' => $c->telepon ?: $p['telepon'], 'jenis' => $p['jenis_bengkel']]);
    }

    private function validasi(Request $r, ?Cabang $c): array
    {
        $wajib = $c ? 'sometimes' : 'required';
        $r->merge($r->has('kode') ? ['kode' => strtoupper(trim((string) $r->input('kode')))] : []);

        return $r->validate([
            // maksimal 3 huruf: nomor dokumen "INV-XXX-20261201-001" pas 20 karakter
            'kode' => [$wajib, 'string', 'regex:/^[A-Z0-9]{2,3}$/', Rule::unique('cabangs', 'kode')->ignore($c?->id)],
            'nama' => [$wajib, 'string', 'max:80'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'telepon' => ['nullable', 'string', 'max:30'],
            'jenis' => [$wajib, Rule::in(Pengaturan::JENIS)],
            'pemilik_id' => ['nullable', 'exists:pemiliks,id'],
            'pemilik_nama' => ['nullable', 'string', 'max:100'],
            'aktif' => ['sometimes', 'boolean'],
        ], ['kode.regex' => 'Kode cabang 2 atau 3 huruf/angka, mis. BKS.', 'kode.unique' => 'Kode ini sudah dipakai.']);
    }

    /** pemilik_nama = pemilik baru; tanpa keduanya, cabang baru milik pemilik cabang pertama dan cabang lama tidak berubah. */
    private function denganPemilik(array $d, bool $baru): array
    {
        if (! empty($d['pemilik_nama'])) {
            $d['pemilik_id'] = Pemilik::firstOrCreate(['nama' => trim($d['pemilik_nama'])])->id;
        }
        unset($d['pemilik_nama']);
        if (empty($d['pemilik_id'])) {
            unset($d['pemilik_id']);
            if ($baru) {
                $d['pemilik_id'] = Cabang::findOrFail(Cabang::utamaId())->pemilik_id;
            }
        }

        return $d;
    }
}
