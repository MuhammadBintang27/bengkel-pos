<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cabang;
use App\Models\Sparepart;
use App\Models\Transfer;
use App\Services\TransferService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TransferController extends Controller
{
    private const LOAD = ['dari:id,nama,kode', 'ke:id,nama,kode', 'items.sparepart.satuanDasar:id,nama'];

    public function __construct(private TransferService $svc)
    {
    }

    public function index(Request $r)
    {
        $q = Transfer::terlihat(Cabang::aktifId())->with(self::LOAD)->orderByDesc('id');
        if ($s = $r->query('status')) {
            $s === 'terbuka' ? $q->whereIn('status', ['diminta', 'menunggu_harga', 'disetujui', 'dikirim']) : $q->where('status', $s);
        }
        $p = $q->paginate(min(max((int) $r->query('per_page', 15), 1), 100));
        $p->setCollection($p->getCollection()->map(fn ($t) => $this->bentuk($t, $r)));

        return response()->json($p);
    }

    public function show(Request $r, int $id)
    {
        return response()->json(['data' => $this->bentuk($this->cari($id)->load(self::LOAD), $r)]);
    }

    /** Cari barang untuk transfer: stok di cabang ini dan di cabang lawan, tanpa modal. */
    public function barang(Request $r)
    {
        $d = $r->validate(['cabang_id' => ['required', 'exists:cabangs,id'], 'q' => ['nullable', 'string', 'max:100']]);
        $q = Sparepart::query()->with('satuanDasar:id,nama');
        if (($t = trim($d['q'] ?? '')) !== '') {
            $like = '%'.addcslashes($t, '%_\\').'%';
            $q->where(fn ($w) => $w->where('nama', 'like', $like)->orWhere('kode', 'like', $like)->orWhere('part_number', 'like', $like)
                ->orWhereHas('satuans', fn ($s) => $s->where('barcode', $t)));
        }
        $rows = $q->orderBy('nama')->limit(20)->get();
        $lawan = Cabang::pakai((int) $d['cabang_id'], fn () => Sparepart::whereIn('id', $rows->pluck('id'))->get()->pluck('stok', 'id'));

        return response()->json(['data' => $rows->map(fn ($s) => [
            'id' => $s->id, 'kode' => $s->kode, 'nama' => $s->nama, 'satuan' => $s->satuanDasar?->nama,
            'stok' => $s->stok, 'stok_lawan' => $lawan[$s->id] ?? 0,
        ])]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'cabang_id' => ['required', 'integer'],
            'arah' => ['required', Rule::in(['minta', 'kirim'])],
            'catatan' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.sparepart_id' => ['required', 'distinct', Rule::exists('spareparts', 'id')->whereNull('deleted_at')],
            'items.*.qty' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'items.*.harga' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ], ['items.required' => 'Tambahkan minimal satu barang.', 'items.*.qty.gt' => 'Jumlah harus lebih dari 0.', 'items.*.sparepart_id.distinct' => 'Barang yang sama dimasukkan dua kali.']);
        $t = $this->svc->buat((int) $d['cabang_id'], $d['arah'], $d['items'], $d['catatan'] ?? null, $r->user());

        return response()->json(['data' => $this->bentuk($t->load(self::LOAD), $r), 'message' => "Transfer {$t->nomor} dibuat."], 201);
    }

    public function aksi(Request $r, int $id, string $aksi)
    {
        $t = $this->cari($id);
        $u = $r->user();
        $baris = [
            'items' => ['required', 'array'],
            'items.*.id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'numeric', 'min:0', 'max:999999'],
            'items.*.harga' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
        $alasan = fn () => $r->validate(['alasan' => ['required', 'string', 'min:3', 'max:255']], ['alasan.required' => 'Tulis alasannya.'])['alasan'];

        $t = match ($aksi) {
            'setujui' => $this->svc->setujui($t, $r->validate($baris)['items'], $u),
            'setuju-harga' => $this->svc->setujuHarga($t, $u),
            'tolak' => $this->svc->tolak($t, $alasan(), $u),
            'batal' => $this->svc->batal($t, $alasan(), $u),
            'kirim' => $this->svc->kirim($t, $u),
            'terima' => $this->svc->terima($t, $r->validate($baris)['items'], $r->validate(['selisih' => ['nullable', Rule::in(['kembali', 'hilang'])]])['selisih'] ?? null, $u),
            'bayar' => $this->svc->bayar($t, $r->validate(['metode_bayar' => ['required', Rule::in(['tunai', 'transfer'])]])['metode_bayar'], $u),
        };

        return response()->json(['data' => $this->bentuk($t->load(self::LOAD), $r), 'message' => 'Transfer diperbarui.']);
    }

    private function cari(int $id): Transfer
    {
        return Transfer::terlihat(Cabang::aktifId())->findOrFail($id);
    }

    /** Modal pengirim hanya untuk owner, dan di transfer beda pemilik hanya untuk sisi pengirim. */
    private function bentuk(Transfer $t, Request $r): array
    {
        $kirim = $t->dari_cabang_id === Cabang::aktifId();
        $bolehModal = $r->user()->isOwner() && ($kirim || ! $t->beda_pemilik);
        $data = $t->toArray();
        $data['items'] = $t->items->map(fn ($i) => [
            'id' => $i->id, 'sparepart_id' => $i->sparepart_id, 'nama' => $i->sparepart?->nama, 'kode' => $i->sparepart?->kode,
            'satuan' => $i->sparepart?->satuanDasar?->nama,
            'qty_diminta' => $i->qty_diminta, 'qty_dikirim' => $i->qty_dikirim, 'qty_diterima' => $i->qty_diterima,
            'harga' => $t->beda_pemilik ? $i->harga : null,
        ] + ($bolehModal ? ['hpp' => $i->hpp ?? Cabang::pakai($t->dari_cabang_id, fn () => Sparepart::withTrashed()->find($i->sparepart_id)?->hpp)] : []))->values();

        return $data + ['peran' => $kirim ? 'pengirim' : 'penerima', 'aksi' => $this->svc->aksi($t, $r->user())];
    }
}
