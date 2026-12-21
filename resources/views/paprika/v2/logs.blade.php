@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="mb-1 fw-bold">Riwayat Aktivitas Paprika</h2>
            <p class="text-muted mb-0">Log seluruh kegiatan tanam, pemupukan, penyemprotan, panen, kerusakan, dan reset pot.</p>
        </div>
        <a href="{{ route('paprika.v2.index') }}" class="btn btn-outline-success">Kelola GH &amp; Pot</a>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('paprika.v2.logs') }}" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small">Green House</label>
                    <select name="gh_id" class="form-select">
                        <option value="">Semua Green House</option>
                        @foreach($ghs as $gh)
                            <option value="{{ $gh->id }}" {{ request('gh_id') == $gh->id ? 'selected' : '' }}>{{ $gh->nama_gh }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Jenis Aktivitas</label>
                    <select name="action_type" class="form-select">
                        <option value="">Semua Aktivitas</option>
                        @foreach(['tanam', 'pupuk', 'semprot', 'panen', 'rusak', 'kosong'] as $act)
                            <option value="{{ $act }}" {{ request('action_type') === $act ? 'selected' : '' }}>{{ strtoupper($act) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-success">Filter</button>
                    <a href="{{ route('paprika.v2.logs') }}" class="btn btn-light">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Waktu</th>
                            <th>Green House</th>
                            <th>Baris</th>
                            <th>Pot</th>
                            <th>Aksi</th>
                            <th>Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            <tr>
                                <td class="small text-muted">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                                <td>{{ $log->pot?->baris?->gh?->nama_gh ?? '-' }}</td>
                                <td>{{ $log->pot?->baris?->nama_baris ?? '-' }}</td>
                                <td>#{{ $log->pot?->nomor_pot ?? '-' }}</td>
                                <td><span class="badge bg-secondary text-uppercase">{{ $log->action_type }}</span></td>
                                <td class="small">{{ $log->details }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center py-4 text-muted">Belum ada log aktivitas paprika.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($logs->hasPages())
            <div class="card-footer bg-white">{{ $logs->links() }}</div>
        @endif
    </div>
</div>
@endsection
