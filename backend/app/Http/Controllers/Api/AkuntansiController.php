<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Akun;
use App\Models\Jurnal;
use App\Models\JurnalBaris;
use App\Models\Sparepart;
use App\Services\JurnalService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Laporan buku besar (khusus owner): jurnal, neraca saldo, laba rugi, neraca, dan jurnal manual. */
class AkuntansiController extends Controller
{
    public function akun()
    {
        return response()->json(['data' => Akun::orderBy('kode')->get(['id', 'kode', 'nama', 'tipe'])]);
    }

    public function jurnal(Request $r)
    {
        $d = $r->validate(['dari' => 'nullable|date', 'sampai' => 'nullable|date']);
        $p = Jurnal::with(['baris.akun:id,kode,nama', 'user:id,nama'])
            ->when($d['dari'] ?? null, fn ($q, $v) => $q->whereDate('tanggal', '>=', $v))
            ->when($d['sampai'] ?? null, fn ($q, $v) => $q->whereDate('tanggal', '<=', $v))
            ->orderByDesc('tanggal')->orderByDesc('id')->paginate(min(max((int) $r->query('per_page', 20), 1), 100));

        return response()->json($p);
    }

    public function neracaSaldo(Request $r)
    {
        $sampai = $this->tanggal($r, 'sampai') ?? today()->toDateString();
        $rows = $this->saldoAkun(null, $sampai)->map(fn ($a) => $a + ['debit_saldo' => max($a['saldo_debit'], 0), 'kredit_saldo' => max(-$a['saldo_debit'], 0)])->values();

        return response()->json(['data' => [
            'sampai' => $sampai, 'akun' => $rows,
            'total_debit' => (int) $rows->sum('debit_saldo'), 'total_kredit' => (int) $rows->sum('kredit_saldo'),
        ]]);
    }

    public function labaRugi(Request $r)
    {
        $dari = $this->tanggal($r, 'dari') ?? today()->startOfMonth()->toDateString();
        $sampai = $this->tanggal($r, 'sampai') ?? today()->toDateString();
        $akun = $this->saldoAkun($dari, $sampai);
        $pendapatan = $akun->where('tipe', 'pendapatan')->map(fn ($a) => $a + ['nilai' => -$a['saldo_debit']])->values();
        $beban = $akun->where('tipe', 'beban')->map(fn ($a) => $a + ['nilai' => $a['saldo_debit']])->values();
        $hpp = (int) $beban->firstWhere('kode', '5101')['nilai'];

        return response()->json(['data' => [
            'dari' => $dari, 'sampai' => $sampai, 'pendapatan' => $pendapatan, 'beban' => $beban,
            'total_pendapatan' => (int) $pendapatan->sum('nilai'), 'total_beban' => (int) $beban->sum('nilai'),
            'laba_kotor' => (int) $pendapatan->sum('nilai') - $hpp,
            'laba_bersih' => (int) $pendapatan->sum('nilai') - (int) $beban->sum('nilai'),
        ]]);
    }

    public function neraca(Request $r)
    {
        $sampai = $this->tanggal($r, 'sampai') ?? today()->toDateString();
        $akun = $this->saldoAkun(null, $sampai);
        $aset = $akun->where('tipe', 'aset')->map(fn ($a) => $a + ['nilai' => $a['saldo_debit']])->values();
        $kewajiban = $akun->where('tipe', 'kewajiban')->map(fn ($a) => $a + ['nilai' => -$a['saldo_debit']])->values();
        $ekuitas = $akun->where('tipe', 'ekuitas')->map(fn ($a) => $a + ['nilai' => -$a['saldo_debit']])->values();
        // Laba berjalan = semua pendapatan − beban sampai tanggal itu (belum ada tutup buku).
        $laba = -(int) $akun->whereIn('tipe', ['pendapatan', 'beban'])->sum('saldo_debit');

        $persediaan = (int) $aset->firstWhere('kode', '1201')['nilai'];
        $stokHpp = (int) round(Sparepart::withTrashed()->where('stok', '>', 0)->get(['stok', 'hpp'])->sum(fn ($s) => $s->stok * $s->hpp));

        return response()->json(['data' => [
            'sampai' => $sampai, 'aset' => $aset, 'kewajiban' => $kewajiban, 'ekuitas' => $ekuitas, 'laba_berjalan' => $laba,
            'total_aset' => (int) $aset->sum('nilai'), 'total_kewajiban' => (int) $kewajiban->sum('nilai'),
            'total_ekuitas' => (int) $ekuitas->sum('nilai') + $laba,
            // Pemeriksaan silang: nilai persediaan di buku besar harus mendekati stok × HPP di master (selisih = pembulatan/riwayat sebelum buku besar).
            'cek_persediaan' => ['buku_besar' => $persediaan, 'stok_x_hpp' => $stokHpp, 'selisih' => $persediaan - $stokHpp],
        ]]);
    }

    public function jurnalManual(Request $r, JurnalService $svc)
    {
        $d = $r->validate([
            'tanggal' => 'required|date|before_or_equal:today', 'keterangan' => 'required|string|min:3|max:200',
            'baris' => 'required|array|min:2|max:20', 'baris.*.kode' => ['required', Rule::exists('akuns', 'kode')],
            'baris.*.debit' => 'nullable|integer|min:0|max:999999999999', 'baris.*.kredit' => 'nullable|integer|min:0|max:999999999999',
        ]);

        $j = $svc->manual($d['tanggal'], $d['keterangan'], $d['baris'], $r->user());

        return response()->json(['data' => $j->load('baris.akun:id,kode,nama'), 'message' => 'Jurnal manual tercatat.'], 201);
    }

    public function prive(Request $r, JurnalService $svc)
    {
        $d = $r->validate([
            'jumlah' => 'required|integer|min:1|max:999999999999', 'sumber' => ['required', Rule::in(['laci', 'luar'])],
            'tanggal' => 'required|date|before_or_equal:today', 'keterangan' => 'nullable|string|max:200',
        ], ['jumlah.required' => 'Isi jumlah yang diambil.', 'jumlah.min' => 'Jumlah harus lebih dari nol.']);

        $svc->prive((int) $d['jumlah'], $d['sumber'], $d['keterangan'] ?: 'Prive pemilik', $r->user(), $d['tanggal']);

        return response()->json(['message' => 'Prive tercatat.'], 201);
    }

    public function saldoAwal(Request $r, JurnalService $svc)
    {
        $d = $r->validate([
            'tanggal' => 'required|date|before_or_equal:today',
            'kas_laci' => 'required|integer|min:0|max:999999999999', 'bank' => 'required|integer|min:0|max:999999999999',
            'piutang_kasbon' => 'required|integer|min:0|max:999999999999', 'utang_usaha' => 'required|integer|min:0|max:999999999999',
        ]);

        $svc->saldoAwal($d, $r->user());

        return response()->json(['message' => 'Saldo awal tercatat. Selisihnya masuk ke Modal Pemilik.'], 201);
    }

    /** @return \Illuminate\Support\Collection<int, array> semua akun dengan mutasi dan saldo_debit (debit − kredit) pada rentang tanggal. */
    private function saldoAkun(?string $dari, string $sampai)
    {
        $tot = JurnalBaris::query()->join('jurnals', 'jurnals.id', '=', 'jurnal_baris.jurnal_id')
            ->where('jurnals.cabang_id', \App\Models\Cabang::aktifId())->whereDate('jurnals.tanggal', '<=', $sampai)->when($dari, fn ($q) => $q->whereDate('jurnals.tanggal', '>=', $dari))
            ->selectRaw('jurnal_baris.akun_id, sum(debit) as d, sum(kredit) as k')->groupBy('jurnal_baris.akun_id')->get()->keyBy('akun_id');

        return Akun::orderBy('kode')->get()->map(function ($a) use ($tot) {
            $d = (int) ($tot[$a->id]->d ?? 0);
            $k = (int) ($tot[$a->id]->k ?? 0);

            return ['id' => $a->id, 'kode' => $a->kode, 'nama' => $a->nama, 'tipe' => $a->tipe, 'debit' => $d, 'kredit' => $k, 'saldo_debit' => $d - $k];
        });
    }

    private function tanggal(Request $r, string $kunci): ?string
    {
        return $r->validate([$kunci => 'nullable|date'])[$kunci] ?? null;
    }
}
