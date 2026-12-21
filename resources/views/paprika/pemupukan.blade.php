@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="mb-1 fw-bold">Pemupukan Paprika</h2>
            <p class="text-muted mb-0">Pencatatan jadwal dan dosis pemupukan terhubung dengan Green House &amp; Baris Paprika V2.</p>
        </div>
        <a href="{{ route('paprika.dashboard') }}" class="btn btn-outline-secondary">Dashboard Paprika</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    @endif

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 fw-semibold">Catat Pemupukan Baru</div>
                <div class="card-body">
                    <form action="{{ route('paprika.pemupukan.store') }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">Green House</label>
                            <select name="paprika_gh_id" id="ghSelect" class="form-select" required>
                                <option value="">-- Pilih GH --</option>
                                @foreach($ghs as $gh)
                                    <option value="{{ $gh->id }}">{{ $gh->nama_gh }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Baris (Opsional)</label>
                            <select name="paprika_baris_id" id="barisSelect" class="form-select">
                                <option value="">Semua Baris (Seluruh GH)</option>
                                @foreach($ghs as $gh)
                                    @foreach($gh->baris as $b)
                                        <option value="{{ $b->id }}" data-gh="{{ $gh->id }}">{{ $gh->nama_gh }} &mdash; {{ $b->nama_baris }}</option>
                                    @endforeach
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Jenis Pupuk</label>
                            <input type="text" name="fertilizer_name" class="form-control" placeholder="Contoh: AB Mix / NPK Mutiara" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Dosis</label>
                            <input type="text" name="dose" class="form-control" placeholder="Contoh: 1200 PPM / 500 ml" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Tanggal</label>
                            <input type="date" name="date" class="form-control" value="{{ date('Y-m-d') }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Nama Petugas</label>
                            <input type="text" name="worker_name" class="form-control" value="{{ auth()->user()->name ?? '' }}" required>
                        </div>
                        <button type="submit" class="btn btn-success w-100">Simpan Catatan Pemupukan</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 fw-semibold">Riwayat Pemupukan</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Green House &amp; Baris</th>
                                    <th>Pupuk</th>
                                    <th>Dosis</th>
                                    <th>Petugas</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($fertilizations as $item)
                                    <tr>
                                        <td>{{ $item->date?->format('d/m/Y') }}</td>
                                        <td>
                                            <div class="fw-semibold">{{ $item->gh?->nama_gh ?? $item->greenhouse?->name ?? '-' }}</div>
                                            <small class="text-muted">{{ $item->baris?->nama_baris ?? 'Seluruh GH' }}</small>
                                        </td>
                                        <td>{{ $item->fertilizer_name }}</td>
                                        <td><span class="badge bg-info-subtle text-info-emphasis">{{ $item->dose }}</span></td>
                                        <td>{{ $item->worker_name }}</td>
                                        <td class="text-end">
                                            <form action="{{ route('paprika.pemupukan.destroy', $item->id) }}" method="POST" onsubmit="return confirm('Hapus catatan pemupukan ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center py-4 text-muted">Belum ada data pemupukan paprika.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if($fertilizations->hasPages())
                    <div class="card-footer bg-white">{{ $fertilizations->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('ghSelect')?.addEventListener('change', function () {
    const ghId = this.value;
    const barisSelect = document.getElementById('barisSelect');
    barisSelect.value = '';
    Array.from(barisSelect.options).forEach(opt => {
        if (!opt.value) return;
        opt.hidden = ghId !== '' && opt.dataset.gh !== ghId;
    });
});
</script>
@endsection
