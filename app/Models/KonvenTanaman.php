<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KonvenTanaman extends Model
{
    protected $table = 'konven_tanaman';
    protected $fillable = ['nama', 'varietas', 'lama_hari_ke_panen', 'satuan_hasil', 'rata2_hasil_per_tanaman', 'catatan'];

    public function tanam()
    {
        return $this->hasMany(KonvenTanam::class, 'tanaman_id');
    }

    /**
     * Nama lengkap termasuk varietas jika ada.
     */
    public function getNamaLengkapAttribute()
    {
        return $this->varietas ? "{$this->nama} ({$this->varietas})" : $this->nama;
    }

    /**
     * Hitung estimasi tanggal panen (Y-m-d) dari master tanaman berdasarkan nama tanaman & tanggal tanam.
     */
    public static function resolveEstimasiPanen(?string $plantName, $plantedAt): ?string
    {
        if (empty($plantName) || empty($plantedAt)) {
            return null;
        }

        $primary = trim(explode(',', $plantName)[0]);
        if ($primary === '') {
            return null;
        }

        $all = self::all();
        $matched = $all->first(function ($t) use ($primary) {
            return strcasecmp(trim($t->nama_lengkap), $primary) === 0
                || strcasecmp(trim($t->nama), $primary) === 0;
        });

        if (!$matched || !$matched->lama_hari_ke_panen) {
            return null;
        }

        return \Carbon\Carbon::parse($plantedAt)->addDays((int) $matched->lama_hari_ke_panen)->format('Y-m-d');
    }
}
