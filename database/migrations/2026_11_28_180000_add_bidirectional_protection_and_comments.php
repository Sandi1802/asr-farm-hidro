<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * 1. Perbaiki komentar kolom harvest_record_id pada hydro_cycle_holes agar mencakup:
     *    - NULL dapat berarti lubang belum terhubung dengan transaksi panen batch
     *    - Termasuk lubang yang masih aktif (ditanam)
     *    - Atau data historis yang belum memiliki relasi transaksi
     *
     * 2. Tambahkan database trigger proteksi cross-batch dua arah pada hydro_harvest_records:
     *    Mencegah modifikasi cycle_id pada transaksi panen yang telah memiliki lubang terikat di hydro_cycle_holes.
     */
    public function up(): void
    {
        // 1. Perbarui komentar kolom pada PostgreSQL
        DB::statement("
            COMMENT ON COLUMN hydro_cycle_holes.harvest_record_id IS 
            'FK ke transaksi panen batch (hydro_harvest_records.id); NULL berarti lubang belum terhubung dengan transaksi panen batch, termasuk lubang yang masih aktif (ditanam) atau data historis yang belum memiliki relasi transaksi.'
        ");

        // 2. Proteksi Cross-Batch Dua Arah: Trigger pada hydro_harvest_records
        DB::unprepared("
            CREATE OR REPLACE FUNCTION fn_validate_harvest_record_cycle_immutability()
            RETURNS TRIGGER AS \$\$
            BEGIN
                IF NEW.cycle_id <> OLD.cycle_id THEN
                    IF EXISTS (SELECT 1 FROM hydro_cycle_holes WHERE harvest_record_id = OLD.id) THEN
                        RAISE EXCEPTION 'Cross-batch violation: cycle_id pada hydro_harvest_records (id=%) tidak boleh diubah dari % ke % karena telah memiliki lubang terkait pada batch asal.',
                            OLD.id, OLD.cycle_id, NEW.cycle_id
                            USING ERRCODE = 'foreign_key_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql;
        ");

        DB::unprepared("
            DROP TRIGGER IF EXISTS trg_validate_harvest_record_cycle_update ON hydro_harvest_records;
            CREATE TRIGGER trg_validate_harvest_record_cycle_update
                BEFORE UPDATE OF cycle_id ON hydro_harvest_records
                FOR EACH ROW
                EXECUTE FUNCTION fn_validate_harvest_record_cycle_immutability();
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // 1. Hapus trigger proteksi dua arah
        DB::unprepared("DROP TRIGGER IF EXISTS trg_validate_harvest_record_cycle_update ON hydro_harvest_records");
        DB::unprepared("DROP FUNCTION IF EXISTS fn_validate_harvest_record_cycle_immutability()");

        // 2. Kembalikan komentar kolom ke versi sebelumnya
        DB::statement("
            COMMENT ON COLUMN hydro_cycle_holes.harvest_record_id IS 
            'FK ke transaksi panen tertentu; NULL = panen individual tanpa rekor batch'
        ");
    }
};
