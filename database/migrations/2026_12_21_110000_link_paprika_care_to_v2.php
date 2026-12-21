<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        $driver = DB::getDriverName();

        foreach (['paprika_fertilizations', 'paprika_sprayings'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            if ($driver === 'pgsql') {
                DB::statement("ALTER TABLE {$tableName} ALTER COLUMN paprika_greenhouse_id DROP NOT NULL");
            } else {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->unsignedBigInteger('paprika_greenhouse_id')->nullable()->change();
                });
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (!Schema::hasColumn($tableName, 'paprika_gh_id')) {
                    $table->foreignId('paprika_gh_id')
                        ->nullable()
                        ->after('paprika_greenhouse_id')
                        ->constrained('paprika_ghs')
                        ->cascadeOnDelete();
                }
                if (!Schema::hasColumn($tableName, 'paprika_baris_id')) {
                    $table->foreignId('paprika_baris_id')
                        ->nullable()
                        ->after('paprika_gh_id')
                        ->constrained('paprika_baris')
                        ->cascadeOnDelete();
                }
            });
        }
    }

    public function down()
    {
        foreach (['paprika_fertilizations', 'paprika_sprayings'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'paprika_baris_id')) {
                    $table->dropForeign(['paprika_baris_id']);
                    $table->dropColumn('paprika_baris_id');
                }
                if (Schema::hasColumn($tableName, 'paprika_gh_id')) {
                    $table->dropForeign(['paprika_gh_id']);
                    $table->dropColumn('paprika_gh_id');
                }
            });
        }
    }
};
