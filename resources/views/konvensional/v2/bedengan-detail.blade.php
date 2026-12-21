@extends('layouts.app')
@section('title', 'Detail Bedengan #' . $bedengan->nomor)
@section('content')

@php
    $zona   = $bedengan->zona;
    $kode   = $zona->kode;
    // Dukungan hierarki baru (lahan_id langsung) dan lama (via posisi)
    $lahan  = $kode->lahan ?? $kode->posisi?->lahan;
@endphp

<style>
.lubang-grid { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 1rem; }
.lubang-item {
    width: 52px; height: 52px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.65rem; font-weight: 700; cursor: pointer;
    border: 2px solid transparent;
    transition: transform 0.15s, box-shadow 0.15s;
    color: white; flex-direction: column; gap: 1px;
    text-align: center; line-height: 1.1;
}
.lubang-item:hover { transform: scale(1.12); box-shadow: 0 3px 10px rgba(0,0,0,0.2); z-index:5; }
.lubang-kosong  { background: #cbd5e1; border-color: #94a3b8; color: #475569; }
.lubang-ditanam { background: #16a34a; border-color: #15803d; }
.lubang-panen   { background: #2563eb; border-color: #1d4ed8; }
.lubang-rusak   { background: #dc2626; border-color: #b91c1c; }
</style>

{{-- Breadcrumb --}}
<nav style="font-size:0.8rem; color:var(--text-muted); margin-bottom:1.25rem;">
    <a href="{{ route('konven.v2.lahan') }}" style="color:var(--asr-green); text-decoration:none;">Lahan</a>
    <i class="ph ph-caret-right"></i>
    @if($kode->lahan)
    <a href="{{ route('konven.v2.kode.bylahan', $lahan->id) }}" style="color:var(--asr-green); text-decoration:none;">{{ $lahan->nama }}</a>
    @elseif($kode->posisi)
    <a href="{{ route('konven.v2.posisi', $lahan->id) }}" style="color:var(--asr-green); text-decoration:none;">{{ $lahan->nama }}</a>
    @endif
    <i class="ph ph-caret-right"></i>
    <a href="{{ route('konven.v2.zona', $kode->id) }}" style="color:var(--asr-green); text-decoration:none;">{{ $kode->kode }}</a>
    <i class="ph ph-caret-right"></i>
    <a href="{{ route('konven.v2.bedengan', $zona->id) }}" style="color:var(--asr-green); text-decoration:none;">{{ $zona->nama }}</a>
    <i class="ph ph-caret-right"></i>
    <span style="color:var(--text-main); font-weight:600;">Bedengan #{{ $bedengan->nomor }}</span>
</nav>

{{-- Header --}}
<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem; flex-wrap:wrap; gap:0.75rem;">
    <div>
        <h2 style="margin:0; font-size:1.2rem; font-weight:700; color:var(--text-main);">
            Bedengan #{{ $bedengan->nomor }} {{ $bedengan->nama_display ? '– '.$bedengan->nama_display : '' }}
        </h2>
        <p style="color:var(--text-muted); font-size:0.8rem; margin-top:0.2rem;">
            {{ $kode->kode }} › {{ $zona->nama }}
        </p>
    </div>
    <div style="display:flex; flex-wrap:wrap; gap:0.5rem;">
        @if($lubangStats['kosong'] > 0)
        <button onclick="document.getElementById('modalTanamMassal').style.display='flex'"
                style="background:var(--asr-green); color:white; border:none; padding:0.6rem 1rem; border-radius:8px; cursor:pointer; font-weight:600; display:flex; align-items:center; gap:0.4rem; font-size:0.85rem;">
            <i class="ph ph-leaf"></i> Tanam Massal ({{ $lubangStats['kosong'] }})
        </button>
        @endif
        @if($lubangStats['ditanam'] > 0)
        <button onclick="document.getElementById('modalPanenMassal').style.display='flex'"
                style="background:#d97706; color:white; border:none; padding:0.6rem 1rem; border-radius:8px; cursor:pointer; font-weight:600; display:flex; align-items:center; gap:0.4rem; font-size:0.85rem;">
            <i class="ph ph-basket"></i> Panen Massal
        </button>
        <button onclick="document.getElementById('modalLaporRusak').style.display='flex'"
                style="background:#dc2626; color:white; border:none; padding:0.6rem 1rem; border-radius:8px; cursor:pointer; font-weight:600; display:flex; align-items:center; gap:0.4rem; font-size:0.85rem;">
            <i class="ph ph-warning"></i> Lapor Rusak
        </button>
        @endif
        <button onclick="document.getElementById('modalPerawatan').style.display='flex'"
                style="background:#0284c7; color:white; border:none; padding:0.6rem 1rem; border-radius:8px; cursor:pointer; font-weight:600; display:flex; align-items:center; gap:0.4rem; font-size:0.85rem;">
            <i class="ph ph-flask"></i> Perawatan
        </button>
        @if(($lubangStats['panen'] + $lubangStats['rusak']) > 0)
        <form action="{{ route('konven.v2.reset.kosong', $bedengan->id) }}" method="POST" onsubmit="return confirm('Reset lubang panen/rusak menjadi kosong agar siap tanam ulang?')" style="margin:0;">
            @csrf
            <button type="submit" style="background:#475569; color:white; border:none; padding:0.6rem 1rem; border-radius:8px; cursor:pointer; font-weight:600; display:flex; align-items:center; gap:0.4rem; font-size:0.85rem;">
                <i class="ph ph-arrows-clockwise"></i> Kosongkan Lubang
            </button>
        </form>
        @endif
    </div>
</div>

@if(session('success'))
<div style="background:#dcfce7; color:#166534; padding:0.9rem 1rem; border-radius:8px; margin-bottom:1rem; font-weight:500;">
    <i class="ph ph-check-circle"></i> {{ session('success') }}
</div>
@endif
@if(session('error'))
<div style="background:#fee2e2; color:#b91c1c; padding:0.9rem 1rem; border-radius:8px; margin-bottom:1rem; font-weight:500;">
    <i class="ph ph-warning-circle"></i> {{ session('error') }}
</div>
@endif

{{-- Stats Bar --}}
<div style="display:flex; flex-wrap:wrap; gap:0.75rem; margin-bottom:1.5rem;">
    <div style="background:white; border:1px solid var(--border-color); border-radius:10px; padding:0.75rem 1.25rem; display:flex; align-items:center; gap:0.5rem;">
        <div style="width:12px; height:12px; background:#cbd5e1; border-radius:50%;"></div>
        <span style="font-size:0.85rem; color:var(--text-muted);">Kosong:</span>
        <strong>{{ $lubangStats['kosong'] }}</strong>
    </div>
    <div style="background:white; border:1px solid var(--border-color); border-radius:10px; padding:0.75rem 1.25rem; display:flex; align-items:center; gap:0.5rem;">
        <div style="width:12px; height:12px; background:#16a34a; border-radius:50%;"></div>
        <span style="font-size:0.85rem; color:var(--text-muted);">Ditanam:</span>
        <strong>{{ $lubangStats['ditanam'] }}</strong>
    </div>
    <div style="background:white; border:1px solid var(--border-color); border-radius:10px; padding:0.75rem 1.25rem; display:flex; align-items:center; gap:0.5rem;">
        <div style="width:12px; height:12px; background:#2563eb; border-radius:50%;"></div>
        <span style="font-size:0.85rem; color:var(--text-muted);">Panen:</span>
        <strong>{{ $lubangStats['panen'] }}</strong>
    </div>
    <div style="background:white; border:1px solid var(--border-color); border-radius:10px; padding:0.75rem 1.25rem; display:flex; align-items:center; gap:0.5rem;">
        <div style="width:12px; height:12px; background:#dc2626; border-radius:50%;"></div>
        <span style="font-size:0.85rem; color:var(--text-muted);">Rusak:</span>
        <strong>{{ $lubangStats['rusak'] }}</strong>
    </div>
    <div style="background:white; border:1px solid #94a3b8; border-radius:10px; padding:0.75rem 1.25rem; display:flex; align-items:center; gap:0.5rem;">
        <span style="font-size:0.85rem; color:var(--text-muted);">Total:</span>
        <strong>{{ $lubangStats['total'] }}</strong>
    </div>
</div>

{{-- Tanaman Aktif Summary --}}
@if(!empty($activePlants))
<div class="card" style="padding:1rem 1.25rem; border:1px solid var(--border-color); border-radius:12px; margin-bottom:1.5rem;">
    <h3 style="margin:0 0 0.75rem; font-size:0.9rem; font-weight:600; color:var(--text-main);">Tanaman Aktif di Bedengan Ini</h3>
    <div style="display:flex; flex-wrap:wrap; gap:0.75rem;">
        @foreach($activePlants as $ap)
        <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:0.65rem 1rem; font-size:0.82rem;">
            <strong style="color:#166534;">{{ $ap['name'] }}</strong> &bull; {{ $ap['count'] }} lubang
            <div style="color:var(--text-muted); font-size:0.75rem; margin-top:2px;">
                Tanam: {{ $ap['planted_at'] ?? '-' }} | Est. Panen: {{ $ap['estimated_harvest_at'] ?? '-' }}
            </div>
        </div>
        @endforeach
    </div>
</div>
@endif

{{-- Lubang Grid --}}
<div class="card" style="padding:1.5rem; border:1px solid var(--border-color); border-radius:12px;">
    <h3 style="margin:0 0 0.5rem; font-size:0.95rem; font-weight:600; color:var(--text-main);">Peta Lubang Tanam</h3>
    <p style="font-size:0.75rem; color:var(--text-muted); margin-bottom:0.5rem;">Klik lubang untuk update status</p>
    <div style="display:flex; gap:1rem; flex-wrap:wrap; margin-bottom:0.75rem; font-size:0.72rem;">
        <span><span style="display:inline-block; width:10px; height:10px; background:#cbd5e1; border-radius:50%; margin-right:3px;"></span>Kosong</span>
        <span><span style="display:inline-block; width:10px; height:10px; background:#16a34a; border-radius:50%; margin-right:3px;"></span>Ditanam</span>
        <span><span style="display:inline-block; width:10px; height:10px; background:#2563eb; border-radius:50%; margin-right:3px;"></span>Panen</span>
        <span><span style="display:inline-block; width:10px; height:10px; background:#dc2626; border-radius:50%; margin-right:3px;"></span>Rusak</span>
    </div>

    <div class="lubang-grid">
        @foreach($bedengan->lubangTanams as $lubang)
        <div class="lubang-item lubang-{{ $lubang->status }}"
             onclick="openEditLubang({{ $lubang->id }}, '{{ $lubang->status }}', '{{ addslashes($lubang->plant_name ?? '') }}', '{{ $lubang->planted_at?->format('Y-m-d') ?? '' }}', '{{ $lubang->estimated_harvest_at?->format('Y-m-d') ?? '' }}', '{{ $lubang->harvested_at?->format('Y-m-d') ?? '' }}', '{{ addslashes($lubang->catatan ?? '') }}')"
             title="Lubang #{{ $lubang->nomor_lubang }}{{ $lubang->plant_name ? ' – '.$lubang->plant_name : '' }}">
            <span>{{ $lubang->nomor_lubang }}</span>
            @if($lubang->plant_name)
            <span style="font-size:0.5rem; opacity:0.85; max-width:46px; overflow:hidden; white-space:nowrap; text-overflow:ellipsis;">
                {{ Str::limit($lubang->plant_name, 5, '') }}
            </span>
            @endif
        </div>
        @endforeach
    </div>
</div>

{{-- Riwayat Perawatan Bedengan --}}
<div class="card" style="padding:1.5rem; border:1px solid var(--border-color); border-radius:12px; margin-top:1.5rem;">
    <h3 style="margin:0 0 0.75rem; font-size:0.95rem; font-weight:600; color:var(--text-main);">Riwayat Perawatan Bedengan</h3>
    @if($bedengan->perawatans->isEmpty())
        <p style="font-size:0.82rem; color:var(--text-muted); margin:0;">Belum ada catatan pemupukan atau penyemprotan untuk bedengan ini.</p>
    @else
        <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse; font-size:0.82rem; text-align:left;">
                <thead>
                    <tr style="border-bottom:1px solid var(--border-color); color:var(--text-muted);">
                        <th style="padding:0.5rem;">Tanggal</th>
                        <th style="padding:0.5rem;">Jenis</th>
                        <th style="padding:0.5rem;">Bahan</th>
                        <th style="padding:0.5rem;">Dosis</th>
                        <th style="padding:0.5rem;">Keterangan</th>
                        <th style="padding:0.5rem;">Pencatat</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($bedengan->perawatans as $pr)
                    <tr style="border-bottom:1px solid var(--border-color);">
                        <td style="padding:0.5rem;">{{ \Carbon\Carbon::parse($pr->tanggal)->format('d M Y') }}</td>
                        <td style="padding:0.5rem;"><span style="background:{{ $pr->jenis === 'pemupukan' ? '#dbeafe' : '#fef3c7' }}; color:{{ $pr->jenis === 'pemupukan' ? '#1e40af' : '#92400e' }}; padding:2px 8px; border-radius:99px; font-weight:600; font-size:0.75rem;">{{ ucfirst($pr->jenis) }}</span></td>
                        <td style="padding:0.5rem; font-weight:600;">{{ $pr->nama_bahan }}</td>
                        <td style="padding:0.5rem;">{{ $pr->dosis ?? '-' }}</td>
                        <td style="padding:0.5rem;">{{ $pr->keterangan ?? '-' }}</td>
                        <td style="padding:0.5rem;">{{ $pr->creator?->name ?? 'Sistem' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

{{-- Modal Edit Lubang --}}
<div id="modalEditLubang" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center;">
    <div style="background:white; border-radius:12px; width:100%; max-width:500px; padding:1.5rem; margin:1rem; max-height:90vh; overflow-y:auto;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.25rem;">
            <h3 style="margin:0; font-size:1rem; font-weight:600;">Update Lubang Tanam</h3>
            <button onclick="document.getElementById('modalEditLubang').style.display='none'" style="background:none; border:none; font-size:1.25rem; cursor:pointer;"><i class="ph ph-x"></i></button>
        </div>
        <form id="formEditLubang" method="POST">
            @csrf @method('PUT')
            <div style="margin-bottom:1rem;">
                <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Status *</label>
                <select id="editLubangStatus" name="status" required
                        style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
                    <option value="kosong">Kosong</option>
                    <option value="ditanam">Ditanam</option>
                    <option value="panen">Panen</option>
                    <option value="rusak">Rusak</option>
                </select>
            </div>
            <div style="margin-bottom:1rem;">
                <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Nama Tanaman</label>
                <select id="editLubangPlant" name="plant_name" style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
    <option value="">- Kosong (Tidak Ditanam) -</option>
    @foreach($masterTanaman as $t)
        <option value="{{ $t->nama_lengkap }}">{{ $t->nama_lengkap }} ({{ $t->lama_hari_ke_panen }} Hari)</option>
    @endforeach
</select>
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.75rem; margin-bottom:1rem;">
                <div>
                    <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Tanggal Tanam</label>
                    <input type="date" id="editLubangPlanted" name="planted_at"
                           style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
                </div>
                <div>
                    <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Estimasi Panen</label>
                    <input type="date" id="editLubangEstHarvest" name="estimated_harvest_at"
                           style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
                </div>
            </div>
            <div style="margin-bottom:1rem;">
                <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Tanggal Panen Aktual</label>
                <input type="date" id="editLubangHarvested" name="harvested_at"
                       style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
            </div>
            <div style="margin-bottom:1.25rem;">
                <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Catatan</label>
                <textarea id="editLubangCatatan" name="catatan" rows="2"
                          style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;"></textarea>
            </div>
            <div style="display:flex; justify-content:flex-end; gap:0.5rem;">
                <button type="button" onclick="document.getElementById('modalEditLubang').style.display='none'"
                        style="padding:0.65rem 1.2rem; border:1px solid var(--border-color); background:white; border-radius:8px; cursor:pointer;">Batal</button>
                <button type="submit" style="padding:0.65rem 1.2rem; border:none; background:var(--asr-green); color:white; border-radius:8px; cursor:pointer; font-weight:600;">Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Tanam Massal --}}
<div id="modalTanamMassal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center;">
    <div style="background:white; border-radius:12px; width:100%; max-width:460px; padding:1.5rem; margin:1rem;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.25rem;">
            <h3 style="margin:0; font-size:1rem; font-weight:600;"><i class="ph ph-leaf"></i> Tanam Massal</h3>
            <button onclick="document.getElementById('modalTanamMassal').style.display='none'" style="background:none; border:none; font-size:1.25rem; cursor:pointer;"><i class="ph ph-x"></i></button>
        </div>
        <p style="font-size:0.85rem; color:var(--text-muted); margin-bottom:1rem;">
            Akan menanam <strong>{{ $lubangStats['kosong'] }}</strong> lubang kosong sekaligus.
        </p>
        <form action="{{ route('konven.v2.tanam.massal', $bedengan->id) }}" method="POST">
            @csrf
            <div style="margin-bottom:1rem;">
                <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Tanaman Utama *</label>
                <select name="plant_name_1" required style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
    <option value="" disabled selected>- Pilih Tanaman Utama -</option>
    @foreach($masterTanaman as $t)
        <option value="{{ $t->nama_lengkap }}">{{ $t->nama_lengkap }} ({{ $t->lama_hari_ke_panen }} Hari)</option>
    @endforeach
</select>
            </div>
            <div style="margin-bottom:1rem;">
                <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Tanaman Tumpang Sari (Opsional)</label>
                <select name="plant_name_2" style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
    <option value="">- Tidak Ada Tambahan -</option>
    @foreach($masterTanaman as $t)
        <option value="{{ $t->nama_lengkap }}">{{ $t->nama_lengkap }} ({{ $t->lama_hari_ke_panen }} Hari)</option>
    @endforeach
</select>
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.75rem; margin-bottom:1.25rem;">
                <div>
                    <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Tanggal Tanam *</label>
                    <input type="date" name="planted_at" required value="{{ date('Y-m-d') }}"
                           style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
                </div>
                <div>
                    <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Estimasi Panen</label>
                    <input type="date" name="estimated_harvest_at"
                           style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
                </div>
            </div>
            <div style="display:flex; justify-content:flex-end; gap:0.5rem;">
                <button type="button" onclick="document.getElementById('modalTanamMassal').style.display='none'"
                        style="padding:0.65rem 1.2rem; border:1px solid var(--border-color); background:white; border-radius:8px; cursor:pointer;">Batal</button>
                <button type="submit" style="padding:0.65rem 1.2rem; border:none; background:var(--asr-green); color:white; border-radius:8px; cursor:pointer; font-weight:600;">
                    <i class="ph ph-leaf"></i> Tanam Semua
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Panen Massal --}}
<div id="modalPanenMassal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center;">
    <div style="background:white; border-radius:12px; width:100%; max-width:440px; padding:1.5rem; margin:1rem;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
            <h3 style="margin:0; font-size:1rem; font-weight:600;"><i class="ph ph-basket"></i> Panen Massal</h3>
            <button onclick="document.getElementById('modalPanenMassal').style.display='none'" style="background:none; border:none; font-size:1.25rem; cursor:pointer;"><i class="ph ph-x"></i></button>
        </div>
        <form action="{{ route('konven.v2.panen.massal', $bedengan->id) }}" method="POST">
            @csrf
            <div style="margin-bottom:1rem;">
                <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Pilih Tanaman yang Dipanen</label>
                <select name="plant_name" style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
                    <option value="">-- Semua Tanaman Aktif ({{ $lubangStats['ditanam'] }} lubang) --</option>
                    @foreach($activePlants as $ap)
                        <option value="{{ $ap['name'] }}">{{ $ap['name'] }} ({{ $ap['count'] }} lubang)</option>
                    @endforeach
                </select>
                <small style="color:var(--text-muted); font-size:0.75rem;">Jika tumpang sari, Anda bisa memanen salah satu komoditas tanpa mengosongkan tanaman lain.</small>
            </div>
            <div style="margin-bottom:1.25rem;">
                <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Tanggal Panen *</label>
                <input type="date" name="harvested_at" required value="{{ date('Y-m-d') }}" style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
            </div>
            <div style="display:flex; justify-content:flex-end; gap:0.5rem;">
                <button type="button" onclick="document.getElementById('modalPanenMassal').style.display='none'" style="padding:0.65rem 1.2rem; border:1px solid var(--border-color); background:white; border-radius:8px; cursor:pointer;">Batal</button>
                <button type="submit" style="padding:0.65rem 1.2rem; border:none; background:#d97706; color:white; border-radius:8px; cursor:pointer; font-weight:600;">Simpan Panen</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Perawatan --}}
<div id="modalPerawatan" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center;">
    <div style="background:white; border-radius:12px; width:100%; max-width:440px; padding:1.5rem; margin:1rem;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
            <h3 style="margin:0; font-size:1rem; font-weight:600;"><i class="ph ph-flask"></i> Catat Perawatan Bedengan</h3>
            <button onclick="document.getElementById('modalPerawatan').style.display='none'" style="background:none; border:none; font-size:1.25rem; cursor:pointer;"><i class="ph ph-x"></i></button>
        </div>
        <form action="{{ route('konven.v2.perawatan', $bedengan->id) }}" method="POST">
            @csrf
            <div style="margin-bottom:1rem;">
                <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Jenis *</label>
                <select name="jenis" required style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
                    <option value="pemupukan">Pemupukan</option>
                    <option value="penyemprotan">Penyemprotan</option>
                </select>
            </div>
            <div style="margin-bottom:1rem;">
                <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Nama Bahan / Pupuk / Obat *</label>
                <input type="text" name="nama_bahan" required placeholder="Contoh: NPK Mutiara / Furadan" style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.75rem; margin-bottom:1rem;">
                <div>
                    <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Dosis</label>
                    <input type="text" name="dosis" placeholder="Contoh: 2 ml/liter" style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
                </div>
                <div>
                    <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Tanggal *</label>
                    <input type="date" name="tanggal" required value="{{ date('Y-m-d') }}" style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
                </div>
            </div>
            <div style="margin-bottom:1.25rem;">
                <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Keterangan</label>
                <input type="text" name="keterangan" placeholder="Opsional" style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
            </div>
            <div style="display:flex; justify-content:flex-end; gap:0.5rem;">
                <button type="button" onclick="document.getElementById('modalPerawatan').style.display='none'" style="padding:0.65rem 1.2rem; border:1px solid var(--border-color); background:white; border-radius:8px; cursor:pointer;">Batal</button>
                <button type="submit" style="padding:0.65rem 1.2rem; border:none; background:#0284c7; color:white; border-radius:8px; cursor:pointer; font-weight:600;">Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Lapor Rusak --}}
<div id="modalLaporRusak" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center;">
    <div style="background:white; border-radius:12px; width:100%; max-width:420px; padding:1.5rem; margin:1rem;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
            <h3 style="margin:0; font-size:1rem; font-weight:600; color:#dc2626;"><i class="ph ph-warning"></i> Lapor Kerusakan Massal</h3>
            <button onclick="document.getElementById('modalLaporRusak').style.display='none'" style="background:none; border:none; font-size:1.25rem; cursor:pointer;"><i class="ph ph-x"></i></button>
        </div>
        <p style="font-size:0.85rem; color:var(--text-muted); margin-bottom:1rem;">Semua lubang berstatus <strong>Ditanam ({{ $lubangStats['ditanam'] }})</strong> di bedengan ini akan ditandai rusak.</p>
        <form action="{{ route('konven.v2.lapor.rusak', $bedengan->id) }}" method="POST">
            @csrf
            <div style="margin-bottom:1.25rem;">
                <label style="display:block; margin-bottom:0.4rem; font-size:0.85rem; font-weight:500;">Alasan / Catatan</label>
                <input type="text" name="catatan" placeholder="Contoh: Serangan hama / layu" style="width:100%; padding:0.65rem; border:1px solid var(--border-color); border-radius:8px; box-sizing:border-box;">
            </div>
            <div style="display:flex; justify-content:flex-end; gap:0.5rem;">
                <button type="button" onclick="document.getElementById('modalLaporRusak').style.display='none'" style="padding:0.65rem 1.2rem; border:1px solid var(--border-color); background:white; border-radius:8px; cursor:pointer;">Batal</button>
                <button type="submit" style="padding:0.65rem 1.2rem; border:none; background:#dc2626; color:white; border-radius:8px; cursor:pointer; font-weight:600;">Tandai Rusak</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditLubang(id, status, plant, planted, estHarvest, harvested, catatan) {
    document.getElementById('editLubangStatus').value      = status;
    document.getElementById('editLubangPlant').value       = plant;
    document.getElementById('editLubangPlanted').value     = planted;
    document.getElementById('editLubangEstHarvest').value  = estHarvest;
    document.getElementById('editLubangHarvested').value   = harvested;
    document.getElementById('editLubangCatatan').value     = catatan;
    document.getElementById('formEditLubang').action       = '/konvensional/v2/lubang/' + id;
    document.getElementById('modalEditLubang').style.display = 'flex';
}
</script>
@endsection
