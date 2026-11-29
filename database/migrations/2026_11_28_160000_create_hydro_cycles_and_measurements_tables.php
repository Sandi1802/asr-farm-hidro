<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Tabel Siklus Tanam Hidroponik (hydro_planting_cycles)
        Schema::create('hydro_planting_cycles', function (Blueprint $table) {
            $table->id();
            $table->string('cycle_code', 60)->unique();
            $table->foreignId('rack_id')->constrained('racks')->onDelete('restrict');
            $table->foreignId('plant_type_id')->nullable()->constrained('plant_types')->nullOnDelete();
            $table->string('commodity_name', 100);
            $table->string('variety', 100)->nullable();
            $table->date('planted_at');
            $table->integer('initial_holes_count');
            $table->integer('active_holes_count');
            $table->integer('harvested_holes_count')->default(0);
            $table->integer('damaged_holes_count')->default(0);
            $table->integer('semai_days_snapshot')->default(0);
            $table->integer('growth_days_snapshot')->default(30);
            $table->integer('target_rack_days')->default(25);
            $table->date('estimated_harvest_at');
            $table->decimal('estimated_yield_kg', 8, 2)->default(0);
            $table->string('status', 30)->default('aktif'); // aktif, panen_sebagian, selesai, dibatalkan, rusak
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['rack_id', 'status'], 'idx_hpc_rack_status');
            $table->index(['estimated_harvest_at', 'status'], 'idx_hpc_est_harvest');
            $table->index('planted_at', 'idx_hpc_planted_at');
        });

        // 2. Tabel Pemetaan Lubang Fisik ke Siklus (hydro_cycle_holes)
        Schema::create('hydro_cycle_holes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cycle_id')->constrained('hydro_planting_cycles')->onDelete('restrict');
            $table->foreignId('hole_id')->constrained('holes')->onDelete('restrict');
            $table->string('status', 20)->default('ditanam'); // ditanam, panen, rusak
            $table->timestamp('harvested_at')->nullable();
            $table->timestamp('damaged_at')->nullable();
            $table->string('damage_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['cycle_id', 'hole_id'], 'uq_cycle_hole');
            $table->index(['hole_id', 'status'], 'idx_hch_hole_status');
            $table->index(['cycle_id', 'status'], 'idx_hch_cycle_status');
        });

        // PostgreSQL Partial Unique Index: satu lubang fisik hanya boleh ditanam pada 1 siklus aktif dalam satu waktu
        DB::statement("CREATE UNIQUE INDEX uq_active_hole_per_cycle ON hydro_cycle_holes (hole_id) WHERE (status = 'ditanam')");

        // 3. Tabel Histori Panen Hidroponik (hydro_harvest_records)
        Schema::create('hydro_harvest_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cycle_id')->constrained('hydro_planting_cycles')->onDelete('restrict');
            $table->foreignId('rack_id')->constrained('racks')->onDelete('restrict');
            $table->date('harvest_date');
            $table->integer('holes_harvested');
            $table->decimal('weight_kg', 8, 2)->default(0);
            $table->string('quality_grade', 5)->nullable(); // A, B, C
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('cycle_id', 'idx_hhr_cycle');
            $table->index(['rack_id', 'harvest_date'], 'idx_hhr_rack_date');
        });

        // 4. Tabel Histori Pengukuran Sensor (rack_measurements)
        Schema::create('rack_measurements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rack_id')->constrained('racks')->onDelete('restrict');
            $table->string('rack_name_snapshot', 100);
            $table->decimal('ppm', 8, 2);
            $table->decimal('ph', 4, 2);
            $table->decimal('suhu', 5, 2)->nullable();
            $table->timestampTz('measured_at');
            $table->timestampTz('recorded_at')->useCurrent();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();

            $table->index(['rack_id', 'measured_at'], 'idx_rm_rack_time');
            $table->index('measured_at', 'idx_rm_time');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("DROP INDEX IF EXISTS uq_active_hole_per_cycle");

        Schema::dropIfExists('rack_measurements');
        Schema::dropIfExists('hydro_harvest_records');
        Schema::dropIfExists('hydro_cycle_holes');
        Schema::dropIfExists('hydro_planting_cycles');
    }
};
