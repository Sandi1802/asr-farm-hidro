<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\KonvenLahanV2;
use App\Models\KonvenBedenganV2;
use App\Models\KonvenLubangTanamV2;
use App\Models\KonvenPerawatanV2;
use App\Models\KonvenTanamLogV2;
use App\Models\KonvenTanaman;
use App\Models\Lahan;
use App\Models\Bedengan;
use App\Models\TitikTanam;
use App\Models\BibitKonvensional;

class KonvensionalController extends Controller
{
    public function dashboard()
    {
        // 1. Kapasitas & Aset (V2)
        $totalLahan = KonvenLahanV2::count();
        $totalBedengan = KonvenBedenganV2::count();
        $totalTitik = KonvenLubangTanamV2::count();
        $idleHolesCount = KonvenLubangTanamV2::where('status', 'kosong')
            ->where('updated_at', '<=', now()->subDays(5))
            ->count();

        $titikKosong = KonvenLubangTanamV2::where('status', 'kosong')->count();

        // 2. Status Produksi (V2 + Master Tanaman konven_tanaman)
        $titikTerisi = KonvenLubangTanamV2::where('status', 'ditanam')->count();

        $totalJenisBibit = KonvenTanaman::count();
        $rataPanenBibit = KonvenTanaman::avg('lama_hari_ke_panen') ?? 0;

        $siapPanen = KonvenLubangTanamV2::where('status', 'ditanam')
            ->whereNotNull('estimated_harvest_at')
            ->whereDate('estimated_harvest_at', '<=', now())
            ->count();

        $panenBulanIni = KonvenTanamLogV2::where('action_type', 'panen')
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->count();
        if ($panenBulanIni === 0) {
            $panenBulanIni = KonvenLubangTanamV2::where('status', 'panen')
                ->whereMonth('harvested_at', now()->month)
                ->whereYear('harvested_at', now()->year)
                ->count();
        }

        // 3. Perawatan & Kendala (V2 konven_perawatans)
        $gagalPanen = KonvenLubangTanamV2::where('status', 'rusak')->count();

        $pemupukanBulanIni = KonvenPerawatanV2::where('jenis', 'pemupukan')
            ->whereMonth('tanggal', now()->month)
            ->whereYear('tanggal', now()->year)
            ->count();

        $penyemprotanBulanIni = KonvenPerawatanV2::where('jenis', 'penyemprotan')
            ->whereMonth('tanggal', now()->month)
            ->whereYear('tanggal', now()->year)
            ->count();

        // Chart Keterisian (V2)
        $chartKeterisian = ['labels' => [], 'terisi' => [], 'kosong' => []];
        $lahans = KonvenLahanV2::orderBy('nama')->get();

        foreach ($lahans as $lahan) {
            $chartKeterisian['labels'][] = $lahan->nama;

            $stats = DB::table('konven_lubang_tanams')
                ->join('konven_bedengans', 'konven_lubang_tanams.bedengan_id', '=', 'konven_bedengans.id')
                ->join('konven_zonas', 'konven_bedengans.zona_id', '=', 'konven_zonas.id')
                ->join('konven_kodes', 'konven_zonas.kode_id', '=', 'konven_kodes.id')
                ->leftJoin('konven_posisis', 'konven_kodes.posisi_id', '=', 'konven_posisis.id')
                ->where(function ($q) use ($lahan) {
                    $q->where('konven_kodes.lahan_id', $lahan->id)
                      ->orWhere('konven_posisis.lahan_id', $lahan->id);
                })
                ->selectRaw("
                    SUM(CASE WHEN konven_lubang_tanams.status = 'ditanam' THEN 1 ELSE 0 END) as terisi,
                    SUM(CASE WHEN konven_lubang_tanams.status = 'kosong' THEN 1 ELSE 0 END) as kosong
                ")
                ->first();

            $chartKeterisian['terisi'][] = (int) ($stats->terisi ?? 0);
            $chartKeterisian['kosong'][] = (int) ($stats->kosong ?? 0);
        }

        // Chart Perawatan (V2 konven_perawatans)
        $chartPerawatan = ['labels' => [], 'pemupukan' => [], 'penyemprotan' => []];
        for ($i = 3; $i >= 0; $i--) {
            $startDate = now()->subWeeks($i)->startOfWeek();
            $endDate = now()->subWeeks($i)->endOfWeek();
            $label = $startDate->format('d M') . ' - ' . $endDate->format('d M');

            $chartPerawatan['labels'][] = $label;
            $chartPerawatan['pemupukan'][] = KonvenPerawatanV2::where('jenis', 'pemupukan')->whereBetween('tanggal', [$startDate->toDateString(), $endDate->toDateString()])->count();
            $chartPerawatan['penyemprotan'][] = KonvenPerawatanV2::where('jenis', 'penyemprotan')->whereBetween('tanggal', [$startDate->toDateString(), $endDate->toDateString()])->count();
        }

        // Top Tanam & Top Panen (V2 Tumpang Sari Support)
        $allTanam = DB::table('konven_lubang_tanams')
            ->where('status', 'ditanam')
            ->whereNotNull('plant_name')
            ->where('plant_name', '!=', '')
            ->get();

        $tanamCounts = [];
        foreach ($allTanam as $row) {
            $plants = array_unique(array_filter(array_map('trim', explode(',', $row->plant_name))));
            foreach ($plants as $p) {
                $tanamCounts[$p] = ($tanamCounts[$p] ?? 0) + 1;
            }
        }

        $panenCounts = [];
        $allPanenLogs = DB::table('konven_tanam_logs')
            ->where('action_type', 'panen')
            ->whereNotNull('plant_name')
            ->where('plant_name', '!=', '')
            ->get();
        foreach ($allPanenLogs as $row) {
            $plants = array_unique(array_filter(array_map('trim', explode(',', $row->plant_name))));
            foreach ($plants as $p) {
                $panenCounts[$p] = ($panenCounts[$p] ?? 0) + 1;
            }
        }

        arsort($tanamCounts);
        $topTanamList = array_slice($tanamCounts, 0, 8);
        $chartTopTanam = [
            'labels' => array_keys($topTanamList),
            'data' => array_values($topTanamList)
        ];

        arsort($panenCounts);
        $topPanenList = array_slice($panenCounts, 0, 8);
        $chartTopPanen = [
            'labels' => array_keys($topPanenList),
            'data' => array_values($topPanenList)
        ];

        // Kalender (V2)
        $calendarData = [];

        // Penanaman
        $tanamGroups = DB::table('konven_lubang_tanams')
            ->where('status', 'ditanam')
            ->whereNotNull('planted_at')
            ->select(DB::raw('DATE(planted_at) as date'), 'plant_name', DB::raw('COUNT(*) as count'))
            ->groupBy(DB::raw('DATE(planted_at)'), 'plant_name')
            ->get();

        foreach ($tanamGroups as $g) {
            $date = $g->date;
            if (!isset($calendarData[$date])) $calendarData[$date] = [];
            $calendarData[$date][] = [
                'type' => 'tanam',
                'gh_name' => 'Penanaman ' . ($g->plant_name ?: 'Tanaman'),
                'hole_count' => $g->count
            ];
        }

        // Estimasi Panen
        $panenGroups = DB::table('konven_lubang_tanams')
            ->where('status', 'ditanam')
            ->whereNotNull('estimated_harvest_at')
            ->select(DB::raw('DATE(estimated_harvest_at) as date'), 'plant_name', DB::raw('COUNT(*) as count'))
            ->groupBy(DB::raw('DATE(estimated_harvest_at)'), 'plant_name')
            ->get();

        foreach ($panenGroups as $g) {
            $date = $g->date;
            if (!isset($calendarData[$date])) $calendarData[$date] = [];
            $calendarData[$date][] = [
                'type' => 'harvest',
                'gh_name' => 'Estimasi Panen ' . ($g->plant_name ?: 'Tanaman'),
                'hole_count' => $g->count
            ];
        }

        // Perawatan V2 (Pemupukan & Penyemprotan)
        $perawatans = KonvenPerawatanV2::with(['bedengan.zona.kode.lahan'])
            ->whereNotNull('tanggal')
            ->get();
        foreach ($perawatans as $p) {
            $date = \Carbon\Carbon::parse($p->tanggal)->format('Y-m-d');
            if (!isset($calendarData[$date])) $calendarData[$date] = [];
            $lokasi = optional(optional(optional(optional($p->bedengan)->zona)->kode)->lahan)->nama;
            $labelJenis = $p->jenis === 'pemupukan' ? 'Pemupukan ' : 'Penyemprotan ';
            $calendarData[$date][] = [
                'type' => 'custom',
                'gh_name' => $labelJenis . ($p->nama_bahan ?: '') . ($lokasi ? " ({$lokasi})" : ''),
                'hole_count' => 0
            ];
        }

        $calendarJson = json_encode($calendarData);

        return view('konvensional.dashboard', compact(
            'totalLahan', 'totalBedengan', 'totalTitik', 'titikKosong', 'idleHolesCount',
            'titikTerisi', 'totalJenisBibit', 'rataPanenBibit', 'siapPanen', 'panenBulanIni',
            'gagalPanen', 'pemupukanBulanIni', 'penyemprotanBulanIni',
            'chartKeterisian', 'chartPerawatan', 'calendarJson', 'chartTopTanam', 'chartTopPanen'
        ));
    }

    public function getDashboardPeriodStats(Request $request)
    {
        $period = $request->query('period', 'month');
        $now = \Carbon\Carbon::now();

        switch ($period) {
            case 'year':
                $start = $now->copy()->startOfYear();
                $end = $now->copy()->endOfYear();
                $periodLabel = 'Tahun ' . $now->year;
                break;
            case 'week':
                $start = $now->copy()->startOfWeek();
                $end = $now->copy()->endOfWeek();
                $periodLabel = 'Minggu Ini';
                break;
            case 'today':
                $start = $now->copy()->startOfDay();
                $end = $now->copy()->endOfDay();
                $periodLabel = 'Hari Ini (' . $now->translatedFormat('d M Y') . ')';
                break;
            default:
                $start = $now->copy()->startOfMonth();
                $end = $now->copy()->endOfMonth();
                $periodLabel = $now->translatedFormat('F Y');
                break;
        }

        $panenBulanIni = KonvenTanamLogV2::where('action_type', 'panen')->whereBetween('created_at', [$start, $end])->count();
        $gagalPanen = KonvenTanamLogV2::where('action_type', 'rusak')->whereBetween('created_at', [$start, $end])->count();
        $pemupukanCount = KonvenPerawatanV2::where('jenis', 'pemupukan')->whereBetween('tanggal', [$start->toDateString(), $end->toDateString()])->count();
        $penyemprotanCount = KonvenPerawatanV2::where('jenis', 'penyemprotan')->whereBetween('tanggal', [$start->toDateString(), $end->toDateString()])->count();
        $titikDitanam = KonvenLubangTanamV2::where('status', 'ditanam')->whereBetween('planted_at', [$start->toDateString(), $end->toDateString()])->count();

        return response()->json([
            'period_label' => $periodLabel,
            'panen' => $panenBulanIni,
            'gagal' => $gagalPanen,
            'pemupukan' => $pemupukanCount,
            'penyemprotan' => $penyemprotanCount,
            'ditanam' => $titikDitanam,
        ]);
    }
public function lahanIndex()
    {
        $lahans = Lahan::withCount('bedengan')->get();
        return view('konvensional.lahan', compact('lahans'));
    }

    public function lahanStore(Request $request)
    {
        $request->validate(['nama_lahan' => 'required']);
        Lahan::create($request->all());
        return back()->with('success', 'Lahan berhasil ditambahkan');
    }

    public function lahanUpdate(Request $request, $id)
    {
        $lahan = Lahan::findOrFail($id);
        $lahan->update($request->all());
        return back()->with('success', 'Lahan berhasil diupdate');
    }

    public function lahanDestroy($id)
    {
        Lahan::destroy($id);
        return back()->with('success', 'Lahan berhasil dihapus');
    }

    public function bedenganIndex($lahan_id)
    {
        $lahan = Lahan::with('bedengan.titik_tanam')->findOrFail($lahan_id);
        return view('konvensional.bedengan', compact('lahan'));
    }

    public function bedenganStore(Request $request, $lahan_id)
    {
        $request->validate(['nama_bedengan' => 'required']);
        
        $data = $request->all();
        $data['lahan_id'] = $lahan_id;
        $data['pakai_mulsa'] = $request->has('pakai_mulsa');
        
        Bedengan::create($data);
        return back()->with('success', 'Bedengan berhasil ditambahkan');
    }

    public function bedenganUpdate(Request $request, $id)
    {
        $bedengan = Bedengan::findOrFail($id);
        
        $data = $request->all();
        $data['pakai_mulsa'] = $request->has('pakai_mulsa');
        
        $bedengan->update($data);
        return back()->with('success', 'Bedengan berhasil diupdate');
    }

    public function bedenganDestroy($id)
    {
        Bedengan::destroy($id);
        return back()->with('success', 'Bedengan berhasil dihapus');
    }

    public function titikTanamShow($bedengan_id)
    {
        $bedengan = Bedengan::with('titik_tanam')->findOrFail($bedengan_id);
        $bibits = BibitKonvensional::all();
        return view('konvensional.titik_tanam', compact('bedengan', 'bibits'));
    }

    public function titikTanamStore(Request $request, $bedengan_id)
    {
        $request->validate(['jumlah_titik' => 'required|integer|min:1']);
        $jumlah = $request->jumlah_titik;
        
        $lastTitik = TitikTanam::where('bedengan_id', $bedengan_id)->count();
        
        for ($i = 1; $i <= $jumlah; $i++) {
            $nomor = $lastTitik + $i;
            TitikTanam::create([
                'bedengan_id' => $bedengan_id,
                'nama_titik' => 'Titik ' . $nomor,
            ]);
        }
        
        return back()->with('success', $jumlah . ' Titik Tanam berhasil ditambahkan');
    }


    public function titikTanamMassal(Request $request)
    {
        $request->validate([
            'bedengan_ids' => 'required|array',
            'nama_tanaman' => 'required|string',
            'tanaman_sekunder' => 'nullable|string'
        ]);

        $bedenganIds = $request->bedengan_ids;
        $updated = \App\Models\TitikTanam::whereIn('bedengan_id', $bedenganIds)
            ->where('status', 'kosong')
            ->update([
                'status' => 'ditanam',
                'nama_tanaman' => $request->nama_tanaman,
                'tanaman_sekunder' => $request->tanaman_sekunder,
                'tanggal_tanam' => now(),
                'kosong_sejak' => null
            ]);

        return back()->with('success', $updated . ' Titik Tanam berhasil ditanami massal!');
    }

    public function titikTanamUpdate(Request $request, $id)
    {
        $titik = TitikTanam::findOrFail($id);
        
        if ($request->status == 'panen') {
            $jenisPanen = $request->input('jenis_panen', 'cabut');
            
            // Simpan riwayat panen
            \App\Models\RiwayatPanenKonvensional::create([
                'titik_tanam_id' => $titik->id,
                'jenis_panen' => $jenisPanen,
                'jumlah_kg' => $request->input('jumlah_kg'),
                'catatan' => 'Panen ' . $titik->nama_tanaman
            ]);

            if ($jenisPanen == 'cabut') {
                $titik->update([
                    'status' => 'kosong',
                    'nama_tanaman' => null,
                    'tanaman_sekunder' => null,
                    'tanggal_tanam' => null,
                    'tanggal_panen' => null,
                    'kosong_sejak' => now()
                ]);
            } else {
                // Panen Petik -> Status tetap ditanam
                $titik->update([
                    'status' => 'ditanam'
                ]);
            }
        } else {
            // Update biasa
            $data = $request->except(['jenis_panen', 'jumlah_kg']);
            
            if ($request->status == 'ditanam' && $titik->status != 'ditanam') {
                $data['kosong_sejak'] = null; // Menghapus status kosong
                if (!$titik->tanggal_tanam) {
                    $data['tanggal_tanam'] = now();
                }
            }
            if ($request->status == 'kosong' && $titik->status != 'kosong') {
                $data['kosong_sejak'] = now();
            }
            
            $titik->update($data);
        }

        return back()->with('success', 'Titik Tanam berhasil diupdate');
    }
    
    public function titikTanamDestroy($id)
    {
        TitikTanam::destroy($id);
        return back()->with('success', 'Titik Tanam berhasil dihapus');
    }

    public function bibitIndex()
    {
        $bibits = BibitKonvensional::all();
        return view('konvensional.bibit', compact('bibits'));
    }
    
    public function bibitStore(Request $request)
    {
        $request->validate([
            'nama_bibit' => 'required',
            'estimasi_panen_hari' => 'required|integer'
        ]);
        BibitKonvensional::create($request->all());
        return back()->with('success', 'Bibit berhasil ditambahkan');
    }
    
    public function bibitUpdate(Request $request, $id)
    {
        $bibit = BibitKonvensional::findOrFail($id);
        $bibit->update($request->all());
        return back()->with('success', 'Bibit berhasil diupdate');
    }
    
    public function bibitDestroy($id)
    {
        BibitKonvensional::destroy($id);
        return back()->with('success', 'Bibit berhasil dihapus');
    }
    
    private function getV2LahansWithBedengan()
    {
        $lahans = KonvenLahanV2::with([
            'kodes.zonas.bedengans' => fn($q) => $q->orderBy('nomor'),
            'posisis.kodes.zonas.bedengans' => fn($q) => $q->orderBy('nomor'),
        ])->orderBy('nama')->get();

        return $lahans->map(function ($lahan) {
            $bedengans = [];
            $seenIds = [];

            foreach ($lahan->kodes as $kode) {
                foreach ($kode->zonas as $zona) {
                    foreach ($zona->bedengans as $b) {
                        if (isset($seenIds[$b->id])) continue;
                        $seenIds[$b->id] = true;
                        $bedengans[] = [
                            'id' => $b->id,
                            'label' => "{$kode->kode} - {$zona->nama} - Bedengan #{$b->nomor}" . ($b->nama_display ? " ({$b->nama_display})" : ''),
                        ];
                    }
                }
            }
            foreach ($lahan->posisis as $pos) {
                foreach ($pos->kodes as $kode) {
                    foreach ($kode->zonas as $zona) {
                        foreach ($zona->bedengans as $b) {
                            if (isset($seenIds[$b->id])) continue;
                            $seenIds[$b->id] = true;
                            $bedengans[] = [
                                'id' => $b->id,
                                'label' => "{$kode->kode} - {$zona->nama} - Bedengan #{$b->nomor}" . ($b->nama_display ? " ({$b->nama_display})" : ''),
                            ];
                        }
                    }
                }
            }

            return [
                'id' => $lahan->id,
                'nama' => $lahan->nama,
                'bedengans' => $bedengans,
            ];
        })->values();
    }

    private function storePerawatanV2(Request $request, string $jenis)
    {
        $namaBahan = $request->input('nama_bahan') ?: $request->input('nama_pupuk') ?: $request->input('nama_obat');
        $request->merge(['nama_bahan' => $namaBahan]);

        $request->validate([
            'lahan_id'     => 'required|exists:konven_lahans,id',
            'bedengan_id'  => 'nullable|exists:konven_bedengans,id',
            'nama_bahan'   => 'required|string|max:150',
            'dosis'        => 'required|string|max:150',
            'tanggal'      => 'required|date',
            'keterangan'   => 'nullable|string|max:255',
            'alasan'       => 'nullable|string|max:255',
            'nama_pekerja' => 'nullable|string|max:100',
        ]);

        $ketParts = array_filter([
            $request->input('alasan'),
            $request->input('keterangan'),
            $request->filled('nama_pekerja') ? 'Pekerja: ' . $request->input('nama_pekerja') : null,
        ]);
        $keterangan = !empty($ketParts) ? implode(' | ', $ketParts) : null;

        if ($request->filled('bedengan_id')) {
            $bedenganIds = [(int) $request->bedengan_id];
        } else {
            $bedenganIds = DB::table('konven_bedengans')
                ->join('konven_zonas', 'konven_bedengans.zona_id', '=', 'konven_zonas.id')
                ->join('konven_kodes', 'konven_zonas.kode_id', '=', 'konven_kodes.id')
                ->leftJoin('konven_posisis', 'konven_kodes.posisi_id', '=', 'konven_posisis.id')
                ->where(function ($q) use ($request) {
                    $q->where('konven_kodes.lahan_id', $request->lahan_id)
                      ->orWhere('konven_posisis.lahan_id', $request->lahan_id);
                })
                ->pluck('konven_bedengans.id')
                ->toArray();
        }

        if (empty($bedenganIds)) {
            return back()->with('error', 'Lahan yang dipilih belum memiliki bedengan. Tambahkan bedengan terlebih dahulu di Manajemen Lahan.');
        }

        DB::transaction(function () use ($bedenganIds, $jenis, $request, $keterangan) {
            foreach ($bedenganIds as $bid) {
                KonvenPerawatanV2::create([
                    'bedengan_id' => $bid,
                    'jenis'       => $jenis,
                    'nama_bahan'  => $request->nama_bahan,
                    'dosis'       => $request->dosis,
                    'tanggal'     => $request->tanggal,
                    'keterangan'  => $keterangan,
                    'created_by'  => Auth::id(),
                ]);
            }
        });

        $label = $jenis === 'pemupukan' ? 'Pemupukan' : 'Penyemprotan';
        return back()->with('success', "Catatan {$label} berhasil disimpan (" . count($bedenganIds) . ' bedengan).');
    }

    public function pemupukanIndex()
    {
        $pemupukan = KonvenPerawatanV2::with(['bedengan.zona.kode.lahan', 'bedengan.zona.kode.posisi.lahan', 'creator'])
            ->where('jenis', 'pemupukan')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get();
        $lahans = $this->getV2LahansWithBedengan();
        return view('konvensional.pemupukan', compact('pemupukan', 'lahans'));
    }

    public function pemupukanStore(Request $request)
    {
        return $this->storePerawatanV2($request, 'pemupukan');
    }

    public function pemupukanDestroy($id)
    {
        KonvenPerawatanV2::where('jenis', 'pemupukan')->findOrFail($id)->delete();
        return back()->with('success', 'Catatan Pemupukan dihapus');
    }

    public function penyemprotanIndex()
    {
        $penyemprotan = KonvenPerawatanV2::with(['bedengan.zona.kode.lahan', 'bedengan.zona.kode.posisi.lahan', 'creator'])
            ->where('jenis', 'penyemprotan')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get();
        $lahans = $this->getV2LahansWithBedengan();
        return view('konvensional.penyemprotan', compact('penyemprotan', 'lahans'));
    }

    public function penyemprotanStore(Request $request)
    {
        return $this->storePerawatanV2($request, 'penyemprotan');
    }

    public function penyemprotanDestroy($id)
    {
        KonvenPerawatanV2::where('jenis', 'penyemprotan')->findOrFail($id)->delete();
        return back()->with('success', 'Catatan Penyemprotan dihapus');
    }
}
