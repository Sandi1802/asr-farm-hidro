@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <nav aria-label="breadcrumb" class="mb-2">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('paprika.v2.index') }}">GH Paprika</a></li>
            <li class="breadcrumb-item"><a href="{{ route('paprika.v2.baris', $baris->gh_id) }}">{{ $baris->gh->nama_gh }}</a></li>
            <li class="breadcrumb-item active">{{ $baris->nama_baris }}</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h2 class="mb-1 fw-bold">{{ $baris->gh->nama_gh }} &bull; {{ $baris->nama_baris }}</h2>
            <p class="text-muted mb-0">Kelola tanam, perawatan, panen, rusak, dan reset pot secara massal maupun per pot.</p>
        </div>
        <a href="{{ route('paprika.v2.baris', $baris->gh_id) }}" class="btn btn-outline-secondary">Kembali ke Baris</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    @endif
    @if(session('info'))
        <div class="alert alert-info alert-dismissible fade show">{{ session('info') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    @endif

    <div class="row g-2 mb-3">
        <div class="col-6 col-md-2"><div class="card border-0 shadow-sm p-2 text-center"><small class="text-muted">Total Pot</small><div class="fs-4 fw-bold">{{ $stats['total'] }}</div></div></div>
        <div class="col-6 col-md-2"><div class="card border-0 shadow-sm p-2 text-center"><small class="text-secondary">Kosong</small><div class="fs-4 fw-bold text-secondary">{{ $stats['kosong'] }}</div></div></div>
        <div class="col-6 col-md-2"><div class="card border-0 shadow-sm p-2 text-center"><small class="text-success">Ditanam</small><div class="fs-4 fw-bold text-success">{{ $stats['ditanam'] }}</div></div></div>
        <div class="col-6 col-md-2"><div class="card border-0 shadow-sm p-2 text-center"><small class="text-warning-emphasis">Siap Panen</small><div class="fs-4 fw-bold text-warning-emphasis">{{ $stats['siap_panen'] }}</div></div></div>
        <div class="col-6 col-md-2"><div class="card border-0 shadow-sm p-2 text-center"><small class="text-info-emphasis">Panen</small><div class="fs-4 fw-bold text-info-emphasis">{{ $stats['panen'] }}</div></div></div>
        <div class="col-6 col-md-2"><div class="card border-0 shadow-sm p-2 text-center"><small class="text-danger">Rusak</small><div class="fs-4 fw-bold text-danger">{{ $stats['rusak'] }}</div></div></div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#tanamMassalModal">
                    Tanam Massal Baris
                </button>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#perawatanBarisModal">
                    Catat Pupuk / Semprot
                </button>
                <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#panenMassalModal">
                    Panen Massal Baris
                </button>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rusakMassalModal">
                    Lapor Rusak Baris
                </button>
                <form action="{{ route('paprika.v2.reset.massal', $baris->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Kosongkan seluruh pot (panen/rusak/ditanam) pada baris ini agar siap tanam ulang?')">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary">Kosongkan Baris</button>
                </form>
            </div>
            <div class="btn-group btn-group-sm" role="group">
                <button type="button" class="btn btn-dark filter-btn" data-filter="all">Semua</button>
                <button type="button" class="btn btn-outline-secondary filter-btn" data-filter="kosong">Kosong</button>
                <button type="button" class="btn btn-outline-success filter-btn" data-filter="ditanam">Ditanam</button>
                <button type="button" class="btn btn-outline-warning filter-btn" data-filter="siap_panen">Siap Panen</button>
                <button type="button" class="btn btn-outline-info filter-btn" data-filter="panen">Panen</button>
                <button type="button" class="btn btn-outline-danger filter-btn" data-filter="rusak">Rusak</button>
            </div>
        </div>
    </div>

    <div class="row g-2 mb-4" id="potsGrid">
        @foreach($baris->pots as $pot)
            @php
                $isReady = $pot->status === 'ditanam' && $pot->estimated_harvest_at && \Carbon\Carbon::parse($pot->estimated_harvest_at)->lte(\Carbon\Carbon::today());
                $badgeClass = match($pot->status) {
                    'ditanam' => $isReady ? 'bg-warning text-dark' : 'bg-success',
                    'panen' => 'bg-info text-dark',
                    'rusak' => 'bg-danger',
                    default => 'bg-secondary',
                };
            @endphp
            <div class="col-6 col-sm-4 col-md-3 col-xl-2 pot-card-col"
                 data-status="{{ $pot->status }}"
                 data-ready="{{ $isReady ? '1' : '0' }}">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body p-2 d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-bold">#{{ $pot->nomor_pot }}</span>
                            <span class="badge {{ $badgeClass }} text-uppercase" style="font-size: 0.68rem;">
                                {{ $isReady ? 'Siap Panen' : $pot->status }}
                            </span>
                        </div>
                        <div class="small fw-semibold text-truncate mb-1">{{ $pot->plant_name ?: '-' }}</div>
                        <div class="text-muted" style="font-size: 0.72rem;">
                            @if($pot->planted_at)
                                Tanam: {{ \Carbon\Carbon::parse($pot->planted_at)->format('d/m/y') }}<br>
                            @endif
                            @if($pot->estimated_harvest_at)
                                Est. Panen: {{ \Carbon\Carbon::parse($pot->estimated_harvest_at)->format('d/m/y') }}
                            @endif
                        </div>
                        <button type="button"
                                class="btn btn-sm btn-outline-dark mt-auto pt-1 pb-1 open-pot-modal"
                                data-pot-id="{{ $pot->id }}"
                                data-pot-nomor="{{ $pot->nomor_pot }}"
                                data-pot-status="{{ $pot->status }}"
                                data-plant-name="{{ $pot->plant_name }}"
                                data-bs-toggle="modal"
                                data-bs-target="#singlePotModal">
                            Aksi Pot
                        </button>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-0 py-3">
            <h5 class="mb-0 fw-semibold">Riwayat Aktivitas Baris Ini</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Waktu</th>
                            <th>Pot</th>
                            <th>Aksi</th>
                            <th>Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentLogs as $log)
                            <tr>
                                <td class="text-muted small">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                                <td>Pot #{{ $log->pot?->nomor_pot ?? '-' }}</td>
                                <td><span class="badge bg-secondary text-uppercase">{{ $log->action_type }}</span></td>
                                <td class="small">{{ $log->details }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center py-3 text-muted">Belum ada log aktivitas di baris ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Tanam Massal Modal -->
<div class="modal fade" id="tanamMassalModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="{{ route('paprika.v2.tanam.massal', $baris->id) }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Tanam Massal &mdash; {{ $baris->nama_baris }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Varietas / Nama Tanaman</label>
                    <input type="text" name="plant_name" class="form-control" value="Paprika Merah" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Tanggal Tanam</label>
                    <input type="date" name="planted_at" id="massPlantedAt" class="form-control" value="{{ date('Y-m-d') }}" required>
                </div>
                <div class="mb-0">
                    <label class="form-label">Estimasi Tanggal Panen</label>
                    <input type="date" name="estimated_harvest_at" id="massEstimasiAt" class="form-control" value="{{ date('Y-m-d', strtotime('+75 days')) }}" required>
                    <div class="mt-2 d-flex gap-1">
                        <button type="button" class="btn btn-xs btn-outline-secondary preset-hst" data-days="70">+70 Hari</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary preset-hst" data-days="75">+75 Hari</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary preset-hst" data-days="90">+90 Hari</button>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success">Tanam Semua Pot Non-Aktif</button>
            </div>
        </form>
    </div>
</div>

<!-- Perawatan Baris Modal -->
<div class="modal fade" id="perawatanBarisModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="{{ route('paprika.v2.baris.perawatan', $baris->id) }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Catat Perawatan &mdash; {{ $baris->nama_baris }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Jenis Perawatan</label>
                    <select name="action_type" class="form-select" required>
                        <option value="pupuk">Pemupukan</option>
                        <option value="semprot">Penyemprotan</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Nama Pupuk / Pestisida</label>
                    <input type="text" name="material_name" class="form-control" placeholder="Contoh: AB Mix / NPK / Abamectin" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Dosis</label>
                        <input type="text" name="dose" class="form-control" placeholder="Contoh: 2 ml/L">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Tanggal</label>
                        <input type="date" name="date" class="form-control" value="{{ date('Y-m-d') }}">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Petugas</label>
                    <input type="text" name="worker_name" class="form-control" value="{{ auth()->user()->name ?? '' }}" required>
                </div>
                <div class="mb-0">
                    <label class="form-label">Catatan (Opsional)</label>
                    <input type="text" name="details" class="form-control" placeholder="Catatan lapangan">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perawatan</button>
            </div>
        </form>
    </div>
</div>

<!-- Panen Massal Modal -->
<div class="modal fade" id="panenMassalModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="{{ route('paprika.v2.panen.massal', $baris->id) }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Panen Massal &mdash; {{ $baris->nama_baris }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Seluruh pot berstatus <strong>ditanam</strong> pada baris ini akan ditandai sebagai <strong>panen</strong>.</p>
                <label class="form-label">Catatan Panen (Opsional)</label>
                <input type="text" name="notes" class="form-control" placeholder="Contoh: Panen grade A 45 kg">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning">Konfirmasi Panen</button>
            </div>
        </form>
    </div>
</div>

<!-- Lapor Rusak Massal Modal -->
<div class="modal fade" id="rusakMassalModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="{{ route('paprika.v2.rusak.massal', $baris->id) }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Lapor Rusak Baris &mdash; {{ $baris->nama_baris }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label">Alasan Kerusakan</label>
                <input type="text" name="reason" class="form-control" placeholder="Contoh: Serangan hama trips / layu" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger">Tandai Rusak</button>
            </div>
        </form>
    </div>
</div>

<!-- Single Pot Action Modal -->
<div class="modal fade" id="singlePotModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="singlePotForm" method="POST" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="singlePotTitle">Aksi Pot</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Jenis Aksi</label>
                    <select name="action_type" id="singleActionSelect" class="form-select" required>
                        <option value="tanam">Tanam / Ganti Tanaman</option>
                        <option value="pupuk">Catat Pemupukan</option>
                        <option value="semprot">Catat Penyemprotan</option>
                        <option value="panen">Panen</option>
                        <option value="rusak">Lapor Rusak</option>
                        <option value="kosong">Kosongkan / Reset Pot</option>
                    </select>
                </div>
                <div id="singlePlantFields">
                    <div class="mb-2">
                        <label class="form-label">Nama Tanaman</label>
                        <input type="text" name="plant_name" id="singlePlantName" class="form-control" value="Paprika Merah">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label">Tanggal Tanam</label>
                            <input type="date" name="planted_at" class="form-control" value="{{ date('Y-m-d') }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label">Est. Panen</label>
                            <input type="date" name="estimated_harvest_at" class="form-control" value="{{ date('Y-m-d', strtotime('+75 days')) }}">
                        </div>
                    </div>
                </div>
                <div class="mb-0">
                    <label class="form-label">Keterangan / Detail</label>
                    <textarea name="details" class="form-control" rows="2" placeholder="Opsional"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-dark">Simpan Aksi</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const filterButtons = document.querySelectorAll('.filter-btn');
    const potCols = document.querySelectorAll('.pot-card-col');

    filterButtons.forEach(btn => {
        btn.addEventListener('click', function () {
            const filter = this.dataset.filter;
            potCols.forEach(col => {
                const status = col.dataset.status;
                const ready = col.dataset.ready === '1';
                const show = filter === 'all'
                    || (filter === 'siap_panen' && ready)
                    || status === filter;
                col.style.display = show ? '' : 'none';
            });
        });
    });

    document.querySelectorAll('.preset-hst').forEach(btn => {
        btn.addEventListener('click', function () {
            const days = parseInt(this.dataset.days, 10);
            const base = document.getElementById('massPlantedAt').value;
            const d = base ? new Date(base) : new Date();
            d.setDate(d.getDate() + days);
            document.getElementById('massEstimasiAt').value = d.toISOString().split('T')[0];
        });
    });

    const singleActionSelect = document.getElementById('singleActionSelect');
    const singlePlantFields = document.getElementById('singlePlantFields');
    const togglePlantFields = () => {
        singlePlantFields.style.display = singleActionSelect.value === 'tanam' ? '' : 'none';
    };
    singleActionSelect.addEventListener('change', togglePlantFields);

    document.querySelectorAll('.open-pot-modal').forEach(btn => {
        btn.addEventListener('click', function () {
            const potId = this.dataset.potId;
            const nomor = this.dataset.potNomor;
            const status = this.dataset.potStatus;
            const plantName = this.dataset.plantName;
            document.getElementById('singlePotTitle').textContent = 'Aksi Pot #' + nomor;
            document.getElementById('singlePotForm').action = "{{ url('/paprika/v2/pot') }}/" + potId + "/action";
            document.getElementById('singlePlantName').value = plantName || 'Paprika Merah';
            singleActionSelect.value = status === 'ditanam' ? 'panen' : 'tanam';
            togglePlantFields();
        });
    });
});
</script>
@endsection
