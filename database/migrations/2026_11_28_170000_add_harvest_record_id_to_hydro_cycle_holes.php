<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Tambahkan kolom harvest_record_id ke hydro_cycle_holes.
     *
     * Kolom bersifat NULLABLE sehingga seluruh data lama tetap valid dengan NULL.
     * ON DELETE RESTRICT mencegah penghapusan harvest_record yang sudah terikat lubang.
     * Perubahan ini bersifat ADDITIVE — tidak ada kolom atau data lama yang diubah/dihapus.
     */
    public function up(): void
    {
        Schema::table('hydro_cycle_holes', function (Blueprint $table) {
            // Kolom nullable: data lama tetap sah dengan harvest_record_id = NULL
            $table->unsignedBigInteger('harvest_record_id')
                  ->nullable()
                  ->after('damage_reason')
                  ->comment('FK ke transaksi panen tertentu; NULL = panen individual tanpa rekor batch');

            $table->foreign('harvest_record_id', 'fk_hch_harvest_record')
                  ->references('id')
                  ->on('hydro_harvest_records')
                  ->onDelete('restrict'); // Cegah hapus harvest_record yang sudah terikat lubang
        });

        // Index terpisah untuk query "lubang mana saja yang masuk transaksi panen X"
        DB::statement('CREATE INDEX idx_hch_harvest_rec ON hydro_cycle_holes (harvest_record_id)');

        // Trigger validasi cross-batch: Pastikan harvest_record.cycle_id == hydro_cycle_holes.cycle_id
        // PostgreSQL CHECK CONSTRAINT tidak bisa referensikan tabel lain, sehingga digunakan trigger.
        DB::unprepared("
            CREATE OR REPLACE FUNCTION fn_validate_harvest_cycle_consistency()
            RETURNS TRIGGER AS \$\$
            DECLARE
                rec_cycle_id BIGINT;
            BEGIN
                IF NEW.harvest_record_id IS NOT NULL THEN
                    SELECT cycle_id INTO rec_cycle_id
                    FROM hydro_harvest_records
                    WHERE id = NEW.harvest_record_id;

                    IF rec_cycle_id IS NULL THEN
                        RAISE EXCEPTION 'harvest_record_id=% tidak ditemukan', NEW.harvest_record_id;
                    END IF;

                    IF rec_cycle_id <> NEW.cycle_id THEN
                        RAISE EXCEPTION 'Cross-batch violation: hole cycle_id=% tetapi harvest_record cycle_id=%. Lubang hanya boleh terikat ke transaksi panen dari batch yang sama.',
                            NEW.cycle_id, rec_cycle_id
                            USING ERRCODE = 'foreign_key_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql;
        ");

        DB::unprepared("
            DROP TRIGGER IF EXISTS trg_validate_harvest_cycle ON hydro_cycle_holes;
            CREATE TRIGGER trg_validate_harvest_cycle
                BEFORE INSERT OR UPDATE ON hydro_cycle_holes
                FOR EACH ROW
                EXECUTE FUNCTION fn_validate_harvest_cycle_consistency();
        ");
    }

    /**
     * Rollback: hapus trigger, index, FK, dan kolom.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_validate_harvest_cycle ON hydro_cycle_holes');
        DB::unprepared('DROP FUNCTION IF EXISTS fn_validate_harvest_cycle_consistency()');
        DB::statement('DROP INDEX IF EXISTS idx_hch_harvest_rec');

        Schema::table('hydro_cycle_holes', function (Blueprint $table) {
            $table->dropForeign('fk_hch_harvest_record');
            $table->dropColumn('harvest_record_id');
        });
    }
};
