@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="mb-1 fw-bold">Manajemen Green House Paprika (V2)</h2>
            <p class="text-muted mb-0">Pilih Green House untuk mengelola baris dan pot tanaman paprika.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('paprika.v2.logs') }}" class="btn btn-outline-secondary">Riwayat Aktivitas</a>
            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addGhModal">
                + Tambah Green House
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    @endif

    <div class="row g-3">
        @forelse($ghs as $gh)
            @php
                $totalPots = $gh->baris->sum('total_pots');
                $planted = $gh->baris->sum('planted_pots');
                $ready = $gh->baris->sum('ready_pots');
                $empty = $gh->baris->sum('empty_pots');
                $damaged = $gh->baris->sum('damaged_pots');
            @endphp
            <div class="col-md-6 col-xl-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <h5 class="fw-bold mb-1">{{ $gh->nama_gh }}</h5>
                                <p class="text-muted small mb-0">{{ $gh->keterangan ?: 'Tidak ada keterangan' }}</p>
                            </div>
                            <span class="badge bg-light text-dark border">{{ $gh->baris->count() }} Baris</span>
                        </div>

                        <div class="row g-2 my-2 text-center">
                            <div class="col-3">
                                <div class="p-2 rounded bg-light">
                                    <div class="small text-muted">Total</div>
                                    <div class="fw-bold">{{ $totalPots }}</div>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="p-2 rounded bg-success-subtle">
                                    <div class="small text-success">Ditanam</div>
                                    <div class="fw-bold text-success">{{ $planted }}</div>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="p-2 rounded bg-warning-subtle">
                                    <div class="small text-warning-emphasis">Panen</div>
                                    <div class="fw-bold text-warning-emphasis">{{ $ready }}</div>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="p-2 rounded bg-secondary-subtle">
                                    <div class="small text-secondary">Kosong</div>
                                    <div class="fw-bold text-secondary">{{ $empty }}</div>
                                </div>
                            </div>
                        </div>

                        @if($damaged > 0)
                            <div class="small text-danger mb-2">Pot rusak: {{ $damaged }}</div>
                        @endif

                        <div class="mt-auto pt-2 d-flex justify-content-between gap-2">
                            <a href="{{ route('paprika.v2.baris', $gh->id) }}" class="btn btn-success flex-grow-1">Masuk Baris</a>
                            <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editGhModal{{ $gh->id }}">Edit</button>
                            <form action="{{ route('paprika.v2.gh.destroy', $gh->id) }}" method="POST" onsubmit="return confirm('Hapus Green House {{ $gh->nama_gh }} beserta seluruh baris dan pot?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger">Hapus</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="editGhModal{{ $gh->id }}" tabindex="-1">
                <div class="modal-dialog">
                    <form action="{{ route('paprika.v2.gh.update', $gh->id) }}" method="POST" class="modal-content">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title">Edit Green House</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label">Nama Green House</label>
                                <input type="text" name="nama_gh" class="form-control" value="{{ $gh->nama_gh }}" required>
                            </div>
                            <div class="mb-0">
                                <label class="form-label">Keterangan</label>
                                <textarea name="keterangan" class="form-control" rows="2">{{ $gh->keterangan }}</textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary">Simpan</button>
                        </div>
                    </form>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card border-0 shadow-sm p-5 text-center text-muted">
                    Belum ada Green House Paprika. Klik "Tambah Green House" untuk memulai.
                </div>
            </div>
        @endforelse
    </div>
</div>

<div class="modal fade" id="addGhModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="{{ route('paprika.v2.gh.store') }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Tambah Green House Paprika</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Nama Green House</label>
                    <input type="text" name="nama_gh" class="form-control" placeholder="Contoh: GH Paprika 1" required>
                </div>
                <div class="mb-0">
                    <label class="form-label">Keterangan</label>
                    <textarea name="keterangan" class="form-control" rows="2" placeholder="Opsional"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success">Simpan</button>
            </div>
        </form>
    </div>
</div>
@endsection
