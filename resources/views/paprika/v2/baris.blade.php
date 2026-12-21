@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <nav aria-label="breadcrumb" class="mb-2">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('paprika.v2.index') }}">GH Paprika</a></li>
            <li class="breadcrumb-item active">{{ $gh->nama_gh }}</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="mb-1 fw-bold">Baris &mdash; {{ $gh->nama_gh }}</h2>
            <p class="text-muted mb-0">{{ $gh->keterangan ?: 'Kelola daftar baris dan kapasitas pot di Green House ini.' }}</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('paprika.v2.index') }}" class="btn btn-outline-secondary">Kembali</a>
            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addBarisModal">
                + Tambah Baris
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    @endif

    <div class="row g-3">
        @forelse($gh->baris as $baris)
            <div class="col-md-6 col-xl-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h5 class="fw-bold mb-0">{{ $baris->nama_baris }}</h5>
                            <span class="badge bg-dark">{{ $baris->total_pots }} Pot</span>
                        </div>

                        <div class="d-flex flex-wrap gap-2 my-2">
                            <span class="badge bg-success-subtle text-success">Ditanam: {{ $baris->planted_pots }}</span>
                            @if($baris->ready_pots > 0)
                                <span class="badge bg-warning text-dark">Siap Panen: {{ $baris->ready_pots }}</span>
                            @endif
                            <span class="badge bg-secondary-subtle text-secondary">Kosong: {{ $baris->empty_pots }}</span>
                            <span class="badge bg-info-subtle text-info-emphasis">Panen: {{ $baris->harvest_pots }}</span>
                            @if($baris->damaged_pots > 0)
                                <span class="badge bg-danger-subtle text-danger">Rusak: {{ $baris->damaged_pots }}</span>
                            @endif
                        </div>

                        <div class="mt-auto pt-3 d-flex justify-content-between gap-2">
                            <a href="{{ route('paprika.v2.pot', $baris->id) }}" class="btn btn-success flex-grow-1">Kelola Pot</a>
                            <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editBarisModal{{ $baris->id }}">Edit</button>
                            <form action="{{ route('paprika.v2.baris.destroy', $baris->id) }}" method="POST" onsubmit="return confirm('Hapus baris {{ $baris->nama_baris }} dan semua potnya?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger">Hapus</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="editBarisModal{{ $baris->id }}" tabindex="-1">
                <div class="modal-dialog">
                    <form action="{{ route('paprika.v2.baris.update', $baris->id) }}" method="POST" class="modal-content">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title">Edit Baris</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <label class="form-label">Nama Baris</label>
                            <input type="text" name="nama_baris" class="form-control" value="{{ $baris->nama_baris }}" required>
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
                    Belum ada baris pada {{ $gh->nama_gh }}. Klik "Tambah Baris" untuk membuat baris dan pot.
                </div>
            </div>
        @endforelse
    </div>
</div>

<div class="modal fade" id="addBarisModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="{{ route('paprika.v2.baris.store', $gh->id) }}" method="POST" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Tambah Baris &amp; Pot Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Nama Baris</label>
                    <input type="text" name="nama_baris" class="form-control" placeholder="Contoh: Baris 1" required>
                </div>
                <div class="mb-0">
                    <label class="form-label">Jumlah Pot</label>
                    <input type="number" name="jumlah_pot" class="form-control" min="1" max="5000" value="50" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success">Simpan &amp; Buat Pot</button>
            </div>
        </form>
    </div>
</div>
@endsection
