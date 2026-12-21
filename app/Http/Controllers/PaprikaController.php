<?php

namespace App\Http\Controllers;

use App\Models\PaprikaFertilization;
use App\Models\PaprikaGh;
use App\Models\PaprikaGreenhouse;
use App\Models\PaprikaLog;
use App\Models\PaprikaPlant;
use App\Models\PaprikaPot;
use App\Models\PaprikaSpraying;
use Carbon\Carbon;
use Illuminate\Http\Request;

class PaprikaController extends Controller
{
    public function dashboard()
    {
        $now = Carbon::today();

        $totalGh = PaprikaGh::count();
        $totalPots = PaprikaPot::count();
        $plantedCount = PaprikaPot::where('status', 'ditanam')->count();
        $harvestedCount = PaprikaPot::where('status', 'panen')->count();
        $emptyCount = PaprikaPot::where('status', 'kosong')->count();
        $damagedCount = PaprikaPot::where('status', 'rusak')->count();

        $readyToHarvestCount = PaprikaPot::where('status', 'ditanam')
            ->whereNotNull('estimated_harvest_at')
            ->whereDate('estimated_harvest_at', '<=', $now)
            ->count();

        $fertilizationsThisMonth = PaprikaFertilization::whereMonth('date', now()->month)
            ->whereYear('date', now()->year)
            ->count();

        $sprayingsThisMonth = PaprikaSpraying::whereMonth('date', now()->month)
            ->whereYear('date', now()->year)
            ->count();

        $ghSummaries = PaprikaGh::with(['baris' => function ($q) {
            $q->orderBy('id')->withCount([
                'pots as total_pots',
                'pots as planted_pots' => fn ($p) => $p->where('status', 'ditanam'),
                'pots as ready_pots' => fn ($p) => $p->where('status', 'ditanam')->whereNotNull('estimated_harvest_at')->whereDate('estimated_harvest_at', '<=', now()->toDateString()),
                'pots as harvest_pots' => fn ($p) => $p->where('status', 'panen'),
                'pots as damaged_pots' => fn ($p) => $p->where('status', 'rusak'),
                'pots as empty_pots' => fn ($p) => $p->where('status', 'kosong'),
            ]);
        }])->orderBy('id')->get();

        $recentLogs = PaprikaLog::with(['pot.baris.gh'])
            ->latest('id')
            ->take(10)
            ->get();

        return view('paprika.dashboard', compact(
            'totalGh',
            'totalPots',
            'plantedCount',
            'harvestedCount',
            'emptyCount',
            'damagedCount',
            'readyToHarvestCount',
            'fertilizationsThisMonth',
            'sprayingsThisMonth',
            'ghSummaries',
            'recentLogs'
        ));
    }

    public function greenhouses()
    {
        return redirect()->route('paprika.v2.index');
    }

    public function greenhouseDetail($id)
    {
        $greenhouse = PaprikaGreenhouse::findOrFail($id);
        $plants = $greenhouse->plants()->orderBy('code')->get();
        return view('paprika.greenhouse_detail', compact('greenhouse', 'plants'));
    }

    public function bulkUpdatePlants(Request $request)
    {
        $request->validate([
            'greenhouse_id' => 'required|exists:paprika_greenhouses,id',
            'plant_ids' => 'required|array',
            'action' => 'required|in:tanam,panen,kosongkan',
        ]);

        $statusMap = [
            'tanam' => 'ditanam',
            'panen' => 'panen',
            'kosongkan' => 'kosong',
        ];

        $updateData = ['status' => $statusMap[$request->action]];
        if ($request->action === 'tanam') {
            $updateData['planted_at'] = now();
            $updateData['harvested_at'] = null;
        } elseif ($request->action === 'panen') {
            $updateData['harvested_at'] = now();
        } else {
            $updateData['planted_at'] = null;
            $updateData['harvested_at'] = null;
        }

        PaprikaPlant::where('paprika_greenhouse_id', $request->greenhouse_id)
            ->whereIn('id', $request->plant_ids)
            ->update($updateData);

        return redirect()->back()->with('success', count($request->plant_ids) . ' data pot berhasil diperbarui!');
    }

    public function pemupukan()
    {
        $ghs = PaprikaGh::with(['baris' => fn ($q) => $q->orderBy('id')])->orderBy('id')->get();
        $fertilizations = PaprikaFertilization::with(['gh', 'baris', 'greenhouse'])
            ->latest('date')
            ->latest('id')
            ->paginate(20);

        return view('paprika.pemupukan', compact('ghs', 'fertilizations'));
    }

    public function storePemupukan(Request $request)
    {
        $validated = $request->validate([
            'paprika_gh_id' => 'required|exists:paprika_ghs,id',
            'paprika_baris_id' => 'nullable|exists:paprika_baris,id',
            'fertilizer_name' => 'required|string|max:255',
            'dose' => 'required|string|max:255',
            'date' => 'required|date',
            'worker_name' => 'required|string|max:255',
        ]);

        $record = PaprikaFertilization::create($validated);

        // Log representative entry on Paprika V2 logs
        $potQuery = PaprikaPot::query();
        if (!empty($validated['paprika_baris_id'])) {
            $pot = $potQuery->where('baris_id', $validated['paprika_baris_id'])->orderBy('nomor_pot')->first();
            $scopeLabel = $record->baris ? 'Baris ' . $record->baris->nama_baris : 'Baris';
        } else {
            $gh = PaprikaGh::find($validated['paprika_gh_id']);
            $barisIds = $gh ? $gh->baris()->pluck('id') : collect();
            $pot = $barisIds->isNotEmpty() ? $potQuery->whereIn('baris_id', $barisIds)->orderBy('baris_id')->orderBy('nomor_pot')->first() : null;
            $scopeLabel = $gh ? 'Seluruh ' . $gh->nama_gh : 'GH';
        }

        if ($pot) {
            PaprikaLog::create([
                'pot_id' => $pot->id,
                'action_type' => 'pupuk',
                'details' => "[{$scopeLabel}] {$validated['fertilizer_name']} ({$validated['dose']}) - {$validated['worker_name']}",
            ]);
        }

        return redirect()->back()->with('success', 'Data pemupukan paprika berhasil dicatat!');
    }

    public function destroyPemupukan($id)
    {
        PaprikaFertilization::findOrFail($id)->delete();
        return redirect()->back()->with('success', 'Catatan pemupukan berhasil dihapus.');
    }

    public function penyemprotan()
    {
        $ghs = PaprikaGh::with(['baris' => fn ($q) => $q->orderBy('id')])->orderBy('id')->get();
        $sprayings = PaprikaSpraying::with(['gh', 'baris', 'greenhouse'])
            ->latest('date')
            ->latest('id')
            ->paginate(20);

        return view('paprika.penyemprotan', compact('ghs', 'sprayings'));
    }

    public function storePenyemprotan(Request $request)
    {
        $validated = $request->validate([
            'paprika_gh_id' => 'required|exists:paprika_ghs,id',
            'paprika_baris_id' => 'nullable|exists:paprika_baris,id',
            'pesticide_name' => 'required|string|max:255',
            'dose' => 'required|string|max:255',
            'date' => 'required|date',
            'worker_name' => 'required|string|max:255',
        ]);

        $record = PaprikaSpraying::create($validated);

        $potQuery = PaprikaPot::query();
        if (!empty($validated['paprika_baris_id'])) {
            $pot = $potQuery->where('baris_id', $validated['paprika_baris_id'])->orderBy('nomor_pot')->first();
            $scopeLabel = $record->baris ? 'Baris ' . $record->baris->nama_baris : 'Baris';
        } else {
            $gh = PaprikaGh::find($validated['paprika_gh_id']);
            $barisIds = $gh ? $gh->baris()->pluck('id') : collect();
            $pot = $barisIds->isNotEmpty() ? $potQuery->whereIn('baris_id', $barisIds)->orderBy('baris_id')->orderBy('nomor_pot')->first() : null;
            $scopeLabel = $gh ? 'Seluruh ' . $gh->nama_gh : 'GH';
        }

        if ($pot) {
            PaprikaLog::create([
                'pot_id' => $pot->id,
                'action_type' => 'semprot',
                'details' => "[{$scopeLabel}] {$validated['pesticide_name']} ({$validated['dose']}) - {$validated['worker_name']}",
            ]);
        }

        return redirect()->back()->with('success', 'Data penyemprotan paprika berhasil dicatat!');
    }

    public function destroyPenyemprotan($id)
    {
        PaprikaSpraying::findOrFail($id)->delete();
        return redirect()->back()->with('success', 'Catatan penyemprotan berhasil dihapus.');
    }
}
