<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cabang;
use App\Models\Shift;
use App\Services\KasService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Shift kasir: satu yang terbuka per cabang, boleh beberapa kali sehari. */
class ShiftController extends Controller
{
    public function __construct(private KasService $kas)
    {
    }

    public function index(Request $r)
    {
        $aktif = Shift::terbuka()?->load('dibukaOleh:id,nama');

        return response()->json(['data' => [
            'aktif' => $aktif ? $aktif->toArray() + ['boleh_tutup' => $this->bolehTutup($aktif, $r), 'kas' => $this->kas->shift($aktif, now())] : null,
        ]]);
    }

    /** Shift dalam rentang tanggal buka (yang lewat tengah malam masuk ke tanggal bukanya). */
    public function riwayat(Request $r)
    {
        $d = $r->validate(['dari' => ['required', 'date'], 'sampai' => ['required', 'date', 'after_or_equal:dari', 'before_or_equal:today']]);
        $dari = Carbon::parse($d['dari'])->startOfDay();
        $sampai = Carbon::parse($d['sampai'])->endOfDay();
        abort_if($dari->diffInDays($sampai) > 366, 422, 'Rentang riwayat maksimal 1 tahun.');

        $daftar = $this->terlihat($r)->whereBetween('dibuka_at', [$dari, $sampai])->orderByDesc('dibuka_at')->orderByDesc('id')->get();
        // shift yang masih berjalan belum punya rincian tersimpan: hitung saat ini
        foreach ($daftar->whereNull('ditutup_at') as $s) {
            $s->rincian = Arr::except($this->kas->shift($s, now()), 'seharusnya');
        }

        return response()->json(['data' => $daftar]);
    }

    /** Data struk penutupan shift. */
    public function show(Request $r, int $id)
    {
        return response()->json(['data' => $this->terlihat($r)->whereNotNull('ditutup_at')->findOrFail($id)]);
    }

    public function buka(Request $r)
    {
        $d = $r->validate(['modal_awal' => ['required', 'integer', 'min:0', 'max:1000000000']], ['modal_awal.required' => 'Isi uang awal di laci (boleh 0).']);

        $sudahAda = fn () => ValidationException::withMessages(['modal_awal' => 'Masih ada shift yang terbuka di cabang ini. Tutup dulu shift itu.']);
        if (Shift::terbuka()) {
            throw $sudahAda();
        }
        $cabang = Cabang::aktifId();
        try {
            Shift::create($d + ['cabang_id' => $cabang, 'buka_cabang_id' => $cabang, 'dibuka_user_id' => $r->user()->id, 'dibuka_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            throw $sudahAda();
        }

        return response()->json(['message' => 'Shift dibuka.'], 201);
    }

    public function tutup(Request $r, int $id)
    {
        $d = $r->validate([
            'uang_fisik' => ['required', 'integer', 'min:0', 'max:10000000000'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ], ['uang_fisik.required' => 'Hitung uang di laci lalu isi jumlahnya.']);

        DB::transaction(function () use ($r, $id, $d) {
            $s = Shift::lockForUpdate()->findOrFail($id);
            if ($s->ditutup_at) {
                throw ValidationException::withMessages(['uang_fisik' => 'Shift ini sudah ditutup.']);
            }
            abort_unless($this->bolehTutup($s, $r), 403, 'Shift hanya bisa ditutup oleh yang membukanya atau owner.');
            $waktu = now();
            $kas = $this->kas->shift($s, $waktu);
            $s->update($d + [
                'buka_cabang_id' => null, 'ditutup_user_id' => $r->user()->id, 'ditutup_at' => $waktu,
                'seharusnya' => $kas['seharusnya'], 'rincian' => Arr::except($kas, 'seharusnya'),
            ]);
        });

        return response()->json(['message' => 'Shift ditutup.']);
    }

    /** Owner melihat semua shift; kasir hanya yang ia buka atau tutup. */
    private function terlihat(Request $r): Builder
    {
        $id = $r->user()->id;

        return Shift::with(['dibukaOleh:id,nama', 'ditutupOleh:id,nama'])
            ->when(! $r->user()->isOwner(), fn ($q) => $q->where(fn ($w) => $w->where('dibuka_user_id', $id)->orWhere('ditutup_user_id', $id)));
    }

    private function bolehTutup(Shift $s, Request $r): bool
    {
        return $r->user()->isOwner() || $s->dibuka_user_id === $r->user()->id;
    }
}
