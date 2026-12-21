@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="mb-1 fw-bold text-dark">Dashboard Budidaya Paprika</h2>
            <p class="text-muted mb-0">Ringkasan operasional Green House, baris, pot, siap panen, dan perawatan Paprika (V2).</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('paprika.v2.index') }}" class="btn btn-success">
                <i class="bi bi-grid-3x3-gap me-1"></i> Kelola GH &amp; Pot
            </a>
            <a href="{{ route('paprika.pemupukan') }}" class="btn btn-outline-primary">
                <i class="bi bi-droplet me-1"></i> Pemupukan
            </a>
            <a href="{{ route('paprika.penyemprotan') }}" class="btn btn-outline-warning">
                <i class="bi bi-shield-plus me-1"></i> Penyemprotan
            </a>
            <a href="{{ route('paprika.v2.logs') }}" class="btn btn-outline-secondary">
                <i class="bi bi-clock-history me-1"></i> Riwayat Log
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Green House</div>
                    <div class="fs-3 fw-bold text-dark">{{ number_format($totalGh) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Total Pot</div>
                    <div class="fs-3 fw-bold text-dark">{{ number_format($totalPots) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm h-100 border-start border-4 border-success">
                <div class="card-body">
                    <div class="text-muted small">Pot Ditanam</div>
                    <div class="fs-3 fw-bold text-success">{{ number_format($plantedCount) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm h-100 border-start border-4 border-warning">
                <div class="card-body">
                    <div class="text-muted small">Siap Panen</div>
                    <div class="fs-3 fw-bold text-warning">{{ number_format($readyToHarvestCount) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Kosong / Panen</div>
                    <div class="fs-4 fw-bold text-secondary">{{ number_format($emptyCount) }} <small class="fs-6 text-muted">/ {{ number_format($harvestedCount) }}</small></div>
                    @if($damagedCount > 0)
                        <div class="small text-danger mt-1">Rusak: {{ number_format($damagedCount) }}</div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Perawatan Bln Ini</div>
                    <div class="fs-4 fw-bold text-primary">{{ number_format($fertilizationsThisMonth + $sprayingsThisMonth) }}</div>
                    <div class="small text-muted">Pupuk: {{ $fertilizationsThisMonth }} | Semprot: {{ $sprayingsThisMonth }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-semibold">Ringkasan Green House Paprika</h5>
                    <a href="{{ route('paprika.v2.index') }}" class="btn btn-sm btn-outline-success">Semua GH</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Green House</th>
                                    <th class="text-center">Baris</th>
                                    <th class="text-center">Total Pot</th>
                                    <th class="text-center">Ditanam</th>
                                    <th class="text-center">Siap Panen</th>
                                    <th class="text-center">Kosong</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($ghSummaries as $gh)
                                    @php
                                        $totPot = $gh->baris->sum('total_pots');
                                        $totPlanted = $gh->baris->sum('planted_pots');
                                        $totReady = $gh->baris->sum('ready_pots');
                                        $totEmpty = $gh->baris->sum('empty_pots');
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="fw-semibold">{{ $gh->nama_gh }}</div>
                                            @if($gh->keterangan)
                                                <small class="text-muted">{{ $gh->keterangan }}</small>
                                            @endif
                                        </td>
                                        <td class="text-center">{{ $gh->baris->count() }}</td>
                                        <td class="text-center">{{ number_format($totPot) }}</td>
                                        <td class="text-center"><span class="badge bg-success-subtle text-success">{{ number_format($totPlanted) }}</span></td>
                                        <td class="text-center">
                                            @if($totReady > 0)
                                                <span class="badge bg-warning text-dark">{{ number_format($totReady) }}</span>
                                            @else
                                                <span class="text-muted">0</span>
                                            @endif
                                        </td>
                                        <td class="text-center">{{ number_format($totEmpty) }}</td>
                                        <td class="text-end">
                                            <a href="{{ route('paprika.v2.baris', $gh->id) }}" class="btn btn-sm btn-success">Kelola</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center py-4 text-muted">Belum ada Green House Paprika.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-semibold">Aktivitas Terbaru</h5>
                    <a href="{{ route('paprika.v2.logs') }}" class="btn btn-sm btn-outline-secondary">Lihat Semua</a>
                </div>
                <div class="card-body p-0">
                    <div class="list-group list-group-flush">
                        @forelse($recentLogs as $log)
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div>
                                        <span class="badge bg-secondary text-uppercase me-1">{{ $log->action_type }}</span>
                                        <span class="fw-semibold small">
                                            {{ $log->pot?->baris?->gh?->nama_gh ?? '-' }} &bull; {{ $log->pot?->baris?->nama_baris ?? '-' }} &bull; Pot #{{ $log->pot?->nomor_pot ?? '-' }}
                                        </span>
                                        <div class="small text-muted mt-1">{{ $log->details }}</div>
                                    </div>
                                    <small class="text-muted text-nowrap">{{ $log->created_at?->format('d/m H:i') }}</small>
                                </div>
                            </div>
                        @empty
                            <div class="p-4 text-center text-muted">Belum ada log aktivitas pot.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
