<?php

namespace App\Http\Controllers;

use App\Models\PaprikaBaris;
use App\Models\PaprikaFertilization;
use App\Models\PaprikaGh;
use App\Models\PaprikaLog;
use App\Models\PaprikaPot;
use App\Models\PaprikaSpraying;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PaprikaV2Controller extends Controller
{
    public function index()
    {
        $ghs = PaprikaGh::with(['baris' => function ($q) {
            $q->orderBy('id')->withCount([
                'pots as total_pots',
                'pots as planted_pots' => fn ($p) => $p->where('status', 'ditanam'),
                'pots as ready_pots' => fn ($p) => $p->where('status', 'ditanam')->whereNotNull('estimated_harvest_at')->whereDate('estimated_harvest_at', '<=', now()->toDateString()),
                'pots as harvest_pots' => fn ($p) => $p->where('status', 'panen'),
                'pots as damaged_pots' => fn ($p) => $p->where('status', 'rusak'),
                'pots as empty_pots' => fn ($p) => $p->where('status', 'kosong'),
            ]);
        }])->orderBy('id')->get();

        return view('paprika.v2.index', compact('ghs'));
    }

    public function storeGh(Request $request)
    {
        $request->validate(['nama_gh' => 'required|string|max:255']);
        PaprikaGh::create($request->only('nama_gh', 'keterangan'));
        return redirect()->route('paprika.v2.index')->with('success', 'Green House berhasil ditambahkan');
    }

    public function updateGh(Request $request, $id)
    {
        $request->validate(['nama_gh' => 'required|string|max:255']);
        $gh = PaprikaGh::findOrFail($id);
        $gh->update($request->only('nama_gh', 'keterangan'));
        return redirect()->route('paprika.v2.index')->with('success', 'Green House berhasil diperbarui');
    }

    public function baris($gh_id)
    {
        $gh = PaprikaGh::with(['baris' => function ($q) {
            $q->orderBy('id')->withCount([
                'pots as total_pots',
                'pots as planted_pots' => fn ($p) => $p->where('status', 'ditanam'),
                'pots as ready_pots' => fn ($p) => $p->where('status', 'ditanam')->whereNotNull('estimated_harvest_at')->whereDate('estimated_harvest_at', '<=', now()->toDateString()),
                'pots as harvest_pots' => fn ($p) => $p->where('status', 'panen'),
                'pots as damaged_pots' => fn ($p) => $p->where('status', 'rusak'),
                'pots as empty_pots' => fn ($p) => $p->where('status', 'kosong'),
            ]);
        }])->findOrFail($gh_id);

        return view('paprika.v2.baris', compact('gh'));
    }

    public function storeBaris(Request $request, $gh_id)
    {
        $request->validate([
            'nama_baris' => 'required|string|max:255',
            'jumlah_pot' => 'required|integer|min:1|max:5000',
        ]);

        DB::transaction(function () use ($request, $gh_id) {
            $baris = PaprikaBaris::create([
                'gh_id' => $gh_id,
                'nama_baris' => $request->nama_baris,
            ]);

            $now = now();
            $rows = [];
            for ($i = 1; $i <= (int) $request->jumlah_pot; $i++) {
                $rows[] = [
                    'baris_id' => $baris->id,
                    'nomor_pot' => $i,
                    'status' => 'kosong',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                PaprikaPot::insert($chunk);
            }
        });

        return redirect()->route('paprika.v2.baris', $gh_id)->with('success', 'Baris & ' . $request->jumlah_pot . ' pot berhasil dibuat');
    }

    public function updateBaris(Request $request, $id)
    {
        $request->validate(['nama_baris' => 'required|string|max:255']);
        $baris = PaprikaBaris::findOrFail($id);
        $baris->update(['nama_baris' => $request->nama_baris]);
        return redirect()->route('paprika.v2.baris', $baris->gh_id)->with('success', 'Nama baris berhasil diperbarui');
    }

    public function pot($baris_id)
    {
        $baris = PaprikaBaris::with(['gh', 'pots' => fn ($q) => $q->orderBy('nomor_pot')])->findOrFail($baris_id);

        $stats = [
            'total' => $baris->pots->count(),
            'kosong' => $baris->pots->where('status', 'kosong')->count(),
            'ditanam' => $baris->pots->where('status', 'ditanam')->count(),
            'panen' => $baris->pots->where('status', 'panen')->count(),
            'rusak' => $baris->pots->where('status', 'rusak')->count(),
            'siap_panen' => $baris->pots->filter(function ($p) {
                return $p->status === 'ditanam'
                    && $p->estimated_harvest_at
                    && Carbon::parse($p->estimated_harvest_at)->lte(Carbon::today());
            })->count(),
        ];

        $recentLogs = PaprikaLog::whereHas('pot', fn ($q) => $q->where('baris_id', $baris_id))
            ->with('pot')
            ->latest('id')
            ->take(15)
            ->get();

        return view('paprika.v2.pot', compact('baris', 'stats', 'recentLogs'));
    }

    public function tanamMassal(Request $request, $baris_id)
    {
        $request->validate([
            'plant_name' => 'required|string|max:255',
            'planted_at' => 'nullable|date',
            'estimated_harvest_at' => 'required|date',
        ]);

        $plantedAt = $request->filled('planted_at')
            ? Carbon::parse($request->planted_at)->toDateString()
            : Carbon::today()->toDateString();
        $estimasi = Carbon::parse($request->estimated_harvest_at)->toDateString();

        $count = DB::transaction(function () use ($baris_id, $request, $plantedAt, $estimasi) {
            $pots = PaprikaPot::where('baris_id', $baris_id)
                ->where('status', '!=', 'ditanam')
                ->lockForUpdate()
                ->get();

            if ($pots->isEmpty()) {
                return 0;
            }

            $ids = $pots->pluck('id')->all();
            PaprikaPot::whereIn('id', $ids)->update([
                'status' => 'ditanam',
                'plant_name' => $request->plant_name,
                'planted_at' => $plantedAt,
                'estimated_harvest_at' => $estimasi,
                'updated_at' => now(),
            ]);

            $now = now();
            $logRows = [];
            foreach ($ids as $id) {
                $logRows[] = [
                    'pot_id' => $id,
                    'action_type' => 'tanam',
                    'details' => 'Tanam massal ' . $request->plant_name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($logRows, 500) as $chunk) {
                PaprikaLog::insert($chunk);
            }

            return count($ids);
        });

        if ($count === 0) {
            return redirect()->route('paprika.v2.pot', $baris_id)->with('info', 'Semua pot di baris ini sedang berstatus ditanam.');
        }

        return redirect()->route('paprika.v2.pot', $baris_id)->with('success', "Tanam massal berhasil untuk {$count} pot");
    }

    public function panenMassalBaris(Request $request, $baris_id)
    {
        $request->validate([
            'notes' => 'nullable|string|max:500',
        ]);

        $count = DB::transaction(function () use ($baris_id, $request) {
            $pots = PaprikaPot::where('baris_id', $baris_id)
                ->where('status', 'ditanam')
                ->lockForUpdate()
                ->get();

            if ($pots->isEmpty()) {
                return 0;
            }

            $ids = $pots->pluck('id')->all();
            PaprikaPot::whereIn('id', $ids)->update([
                'status' => 'panen',
                'updated_at' => now(),
            ]);

            $now = now();
            $note = $request->filled('notes') ? ' (' . $request->notes . ')' : '';
            $logRows = [];
            foreach ($pots as $pot) {
                $logRows[] = [
                    'pot_id' => $pot->id,
                    'action_type' => 'panen',
                    'details' => 'Panen massal ' . ($pot->plant_name ?? 'Paprika') . $note,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($logRows, 500) as $chunk) {
                PaprikaLog::insert($chunk);
            }

            return count($ids);
        });

        if ($count === 0) {
            return back()->with('error', 'Tidak ada pot berstatus ditanam untuk dipanen.');
        }

        return redirect()->route('paprika.v2.pot', $baris_id)->with('success', "Panen massal dicatat untuk {$count} pot.");
    }

    public function laporRusakBaris(Request $request, $baris_id)
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $count = DB::transaction(function () use ($baris_id, $request) {
            $pots = PaprikaPot::where('baris_id', $baris_id)
                ->where('status', 'ditanam')
                ->lockForUpdate()
                ->get();

            if ($pots->isEmpty()) {
                return 0;
            }

            $ids = $pots->pluck('id')->all();
            PaprikaPot::whereIn('id', $ids)->update([
                'status' => 'rusak',
                'updated_at' => now(),
            ]);

            $now = now();
            $logRows = [];
            foreach ($ids as $id) {
                $logRows[] = [
                    'pot_id' => $id,
                    'action_type' => 'rusak',
                    'details' => 'Rusak massal: ' . $request->reason,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($logRows, 500) as $chunk) {
                PaprikaLog::insert($chunk);
            }

            return count($ids);
        });

        if ($count === 0) {
            return back()->with('error', 'Tidak ada pot aktif (ditanam) untuk dilaporkan rusak.');
        }

        return redirect()->route('paprika.v2.pot', $baris_id)->with('success', "{$count} pot ditandai rusak.");
    }

    public function resetKosongBaris(Request $request, $baris_id)
    {
        $count = DB::transaction(function () use ($baris_id) {
            $pots = PaprikaPot::where('baris_id', $baris_id)
                ->whereIn('status', ['panen', 'rusak', 'ditanam'])
                ->lockForUpdate()
                ->get();

            if ($pots->isEmpty()) {
                return 0;
            }

            $ids = $pots->pluck('id')->all();
            PaprikaPot::whereIn('id', $ids)->update([
                'status' => 'kosong',
                'plant_name' => null,
                'planted_at' => null,
                'estimated_harvest_at' => null,
                'updated_at' => now(),
            ]);

            $now = now();
            $logRows = [];
            foreach ($ids as $id) {
                $logRows[] = [
                    'pot_id' => $id,
                    'action_type' => 'kosong',
                    'details' => 'Reset kosong massal (siap tanam ulang)',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($logRows, 500) as $chunk) {
                PaprikaLog::insert($chunk);
            }

            return count($ids);
        });

        return redirect()->route('paprika.v2.pot', $baris_id)->with('success', "{$count} pot berhasil dikosongkan dan siap tanam ulang.");
    }

    public function perawatanBaris(Request $request, $baris_id)
    {
        $validated = $request->validate([
            'action_type' => 'required|in:pupuk,semprot,pemupukan,penyemprotan',
            'material_name' => 'required|string|max:255',
            'dose' => 'nullable|string|max:255',
            'date' => 'nullable|date',
            'worker_name' => 'nullable|string|max:255',
            'details' => 'nullable|string|max:500',
        ]);

        $baris = PaprikaBaris::with('gh')->findOrFail($baris_id);
        $isPupuk = in_array($validated['action_type'], ['pupuk', 'pemupukan']);
        $date = $validated['date'] ?? Carbon::today()->toDateString();
        $dose = $validated['dose'] ?: '-';
        $worker = $validated['worker_name'] ?: (Auth::user()->name ?? 'Petugas');

        DB::transaction(function () use ($baris, $isPupuk, $validated, $dose, $date, $worker) {
            if ($isPupuk) {
                PaprikaFertilization::create([
                    'paprika_gh_id' => $baris->gh_id,
                    'paprika_baris_id' => $baris->id,
                    'fertilizer_name' => $validated['material_name'],
                    'dose' => $dose,
                    'date' => $date,
                    'worker_name' => $worker,
                ]);
            } else {
                PaprikaSpraying::create([
                    'paprika_gh_id' => $baris->gh_id,
                    'paprika_baris_id' => $baris->id,
                    'pesticide_name' => $validated['material_name'],
                    'dose' => $dose,
                    'date' => $date,
                    'worker_name' => $worker,
                ]);
            }

            $firstPot = PaprikaPot::where('baris_id', $baris->id)->orderBy('nomor_pot')->first();
            if ($firstPot) {
                $note = !empty($validated['details']) ? ' - ' . $validated['details'] : '';
                PaprikaLog::create([
                    'pot_id' => $firstPot->id,
                    'action_type' => $isPupuk ? 'pupuk' : 'semprot',
                    'details' => "[Baris {$baris->nama_baris}] {$validated['material_name']} ({$dose}) oleh {$worker}{$note}",
                ]);
            }
        });

        return redirect()->route('paprika.v2.pot', $baris_id)->with('success', 'Perawatan baris berhasil dicatat.');
    }

    public function destroyGh($id)
    {
        PaprikaGh::findOrFail($id)->delete();
        return back()->with('success', 'GH berhasil dihapus');
    }

    public function destroyBaris($id)
    {
        PaprikaBaris::findOrFail($id)->delete();
        return back()->with('success', 'Baris berhasil dihapus');
    }

    public function destroyPot($id)
    {
        PaprikaPot::findOrFail($id)->delete();
        return back()->with('success', 'Pot berhasil dihapus');
    }

    public function actionPot(Request $request, $pot_id)
    {
        $request->validate([
            'action_type' => 'required|in:tanam,pupuk,semprot,panen,rusak,kosong',
            'plant_name' => 'nullable|string|max:255',
            'planted_at' => 'nullable|date',
            'estimated_harvest_at' => 'nullable|date',
            'details' => 'nullable|string|max:500',
        ]);

        $pot = PaprikaPot::with('baris')->findOrFail($pot_id);
        $action = $request->action_type;
        $logDetails = $request->details;

        if ($action === 'tanam') {
            $plantName = $request->filled('plant_name') ? $request->plant_name : 'Paprika';
            $plantedAt = $request->filled('planted_at') ? Carbon::parse($request->planted_at)->toDateString() : Carbon::today()->toDateString();
            $estimasi = $request->filled('estimated_harvest_at')
                ? Carbon::parse($request->estimated_harvest_at)->toDateString()
                : Carbon::parse($plantedAt)->addDays(75)->toDateString();

            $pot->update([
                'status' => 'ditanam',
                'plant_name' => $plantName,
                'planted_at' => $plantedAt,
                'estimated_harvest_at' => $estimasi,
            ]);
            $logDetails = $logDetails ?: ('Tanam ' . $plantName . ' (Est. Panen ' . $estimasi . ')');
        } elseif ($action === 'panen') {
            $pot->update(['status' => 'panen']);
            $logDetails = $logDetails ?: ('Panen ' . ($pot->plant_name ?? 'Pot #' . $pot->nomor_pot));
        } elseif ($action === 'rusak') {
            $pot->update(['status' => 'rusak']);
            $logDetails = $logDetails ?: 'Pot dilaporkan rusak';
        } elseif ($action === 'kosong') {
            $pot->update([
                'status' => 'kosong',
                'plant_name' => null,
                'planted_at' => null,
                'estimated_harvest_at' => null,
            ]);
            $logDetails = $logDetails ?: 'Reset pot menjadi kosong';
        } else {
            $logDetails = $logDetails ?: ucfirst($action);
        }

        PaprikaLog::create([
            'pot_id' => $pot->id,
            'action_type' => $action,
            'details' => $logDetails,
        ]);

        return back()->with('success', 'Aksi ' . $action . ' pada Pot #' . $pot->nomor_pot . ' berhasil dicatat');
    }

    public function logs(Request $request)
    {
        $query = PaprikaLog::with(['pot.baris.gh'])->latest('id');

        if ($request->filled('gh_id')) {
            $ghId = $request->gh_id;
            $query->whereHas('pot.baris', fn ($q) => $q->where('gh_id', $ghId));
        }

        if ($request->filled('action_type')) {
            $query->where('action_type', $request->action_type);
        }

        $logs = $query->paginate(30)->withQueryString();
        $ghs = PaprikaGh::orderBy('id')->get();

        return view('paprika.v2.logs', compact('logs', 'ghs'));
    }
}
