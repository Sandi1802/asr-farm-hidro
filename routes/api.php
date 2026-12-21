<?php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\MobileApiController;
use App\Http\Controllers\Api\DashboardApiController;
use App\Http\Controllers\Api\GreenhouseApiController;
use App\Http\Controllers\Api\RackApiController;
use App\Http\Controllers\Api\HoleApiController;
use App\Http\Controllers\Api\SemaiApiController;
use App\Http\Controllers\Api\DamageApiController;
use App\Http\Controllers\Api\PlantTypeApiController;
use App\Http\Controllers\Api\MaintenanceLogController;
use App\Http\Controllers\Api\WeatherApiController;
use App\Http\Controllers\Api\NotificationApiController;

// Public
Route::post('/login', [MobileApiController::class, 'login']);

// App Updater API (No auth required)
Route::get('/app-version', function () {
    return response()->json([
        'version' => '1.2.1',
        'url' => 'https://asrfarm.tech/download/asr_green_mobile.apk',
        'is_required' => false,
    ]);
});


// Authenticated routes
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [MobileApiController::class, 'logout']);
    Route::get('/user', fn(Request $request) => $request->user());

    // Read-only endpoints (all authenticated roles)
    Route::get('/dashboard', [DashboardApiController::class, 'index']);
    Route::get('/weather', [WeatherApiController::class, 'index']);
    Route::get('/notifications', [NotificationApiController::class, 'index']);
    Route::get('/greenhouses', [GreenhouseApiController::class, 'index']);
    Route::get('/greenhouses/{id}', [GreenhouseApiController::class, 'show']);
    Route::get('/racks', [RackApiController::class, 'index']);
    Route::get('/racks/{id}', [RackApiController::class, 'show']);

    // Multi-Batch & Pengukuran Hidroponik (Read-Only)
    Route::get('/racks/{id}/cycles', [\App\Http\Controllers\Api\HydroCycleApiController::class, 'index']);
    Route::get('/cycles/{id}', [\App\Http\Controllers\Api\HydroCycleApiController::class, 'show']);
    Route::get('/racks/{id}/measurements/history', [\App\Http\Controllers\Api\RackMeasurementApiController::class, 'history']);
    Route::get('/racks/{id}/measurements/latest', [\App\Http\Controllers\Api\RackMeasurementApiController::class, 'latest']);

    // Read-Only QR Info Sheet & Anti-Crash Resolver
    Route::get('/scan/rack/{id}/info', [\App\Http\Controllers\Api\ScanApiController::class, 'rackInfo']);
    Route::get('/scan', [\App\Http\Controllers\Api\ScanApiController::class, 'resolveQr']);
    Route::get('/konvensional/dashboard', [\App\Http\Controllers\Api\KonvensionalApiController::class, 'dashboard']);
    Route::get('/konvensional/master-tanaman', [\App\Http\Controllers\Api\KonvensionalApiController::class, 'masterTanaman']);
    Route::get('/konvensional/lahan/{id}', [\App\Http\Controllers\Api\KonvensionalApiController::class, 'detailLahan']);
    Route::get('/konvensional/kode/{id}', [\App\Http\Controllers\Api\KonvensionalApiController::class, 'detailKode']);
    Route::get('/konvensional/zona/{id}', [\App\Http\Controllers\Api\KonvensionalApiController::class, 'detailZona']);
    Route::get('/konvensional/bedengan/{id}', [\App\Http\Controllers\Api\KonvensionalApiController::class, 'detailBedengan']);

    // Konvensional Write Endpoints (produksi konvensional roles only)
    Route::middleware('api.role:produksi,produksi_konvensional,produksi_konven,kepala_konven,kepala_produksi')->group(function () {
        Route::post('/konvensional/zona/{id}/tanam', [\App\Http\Controllers\Api\KonvensionalApiController::class, 'tanamZona']);
        Route::post('/konvensional/bedengan/{id}/tanam', [\App\Http\Controllers\Api\KonvensionalApiController::class, 'tanam']);
        Route::post('/konvensional/bedengan/{id}/panen', [\App\Http\Controllers\Api\KonvensionalApiController::class, 'panen']);
        Route::post('/konvensional/bedengan/{id}/perawatan', [\App\Http\Controllers\Api\KonvensionalApiController::class, 'perawatan']);
        Route::post('/konvensional/bedengan/{id}/rusak', [\App\Http\Controllers\Api\KonvensionalApiController::class, 'laporRusak']);
    });

    // Paprika V2 Read-Only Endpoints (all authenticated roles)
    Route::get('/paprika/dashboard', [\App\Http\Controllers\Api\PaprikaApiController::class, 'dashboard']);
    Route::get('/paprika/gh/{id}', [\App\Http\Controllers\Api\PaprikaApiController::class, 'detailGh']);
    Route::get('/paprika/baris/{id}', [\App\Http\Controllers\Api\PaprikaApiController::class, 'detailBaris']);

    // Paprika V2 Write Endpoints (produksi paprika roles only)
    Route::middleware('api.role:produksi,produksi_paprika,kepala_produksi')->group(function () {
        Route::post('/paprika/baris/{id}/tanam', [\App\Http\Controllers\Api\PaprikaApiController::class, 'tanamBaris']);
        Route::post('/paprika/baris/{id}/panen', [\App\Http\Controllers\Api\PaprikaApiController::class, 'panenBaris']);
        Route::post('/paprika/baris/{id}/rusak', [\App\Http\Controllers\Api\PaprikaApiController::class, 'rusakBaris']);
        Route::post('/paprika/baris/{id}/reset', [\App\Http\Controllers\Api\PaprikaApiController::class, 'resetBaris']);
        Route::post('/paprika/baris/{id}/perawatan', [\App\Http\Controllers\Api\PaprikaApiController::class, 'perawatanBaris']);
        Route::post('/paprika/pot/{id}/action', [\App\Http\Controllers\Api\PaprikaApiController::class, 'actionPot']);
    });
    Route::get('/semai', [SemaiApiController::class, 'index']);
    Route::get('/plant-types', [PlantTypeApiController::class, 'index']);
    Route::get('/damage-notes', [DamageApiController::class, 'index']);
    Route::get('/damage-notes/stats', [DamageApiController::class, 'stats']);
    Route::get('/holes/{id}/history', [HoleApiController::class, 'history']);
    Route::get('/maintenance-logs', [MaintenanceLogController::class, 'index']);

    // Write endpoints (produksi roles only)
    Route::middleware('api.role:produksi,produksi_gh,kepala_produksi')->group(function () {
        // Greenhouse
        Route::post('/greenhouses/{id}/spray', [GreenhouseApiController::class, 'spray']);
        Route::post('/greenhouses/{id}/bulk-plant', [GreenhouseApiController::class, 'bulkPlant']);
        Route::post('/greenhouses/{id}/bulk-harvest', [GreenhouseApiController::class, 'bulkHarvest']);
        Route::post('/greenhouses/{id}/bulk-damage', [GreenhouseApiController::class, 'bulkDamage']);
        
        // Rack
        Route::post('/racks/{id}/ppm-ph', [RackApiController::class, 'updatePpmPh']);
        Route::post('/racks/{id}/drain', [RackApiController::class, 'drain']);
        Route::post('/racks/{id}/plant', [RackApiController::class, 'plant']);
        Route::post('/racks/{id}/harvest', [RackApiController::class, 'harvest']);
        Route::post('/racks/{id}/damage', [RackApiController::class, 'damage']);
        Route::post('/racks/{id}/note', [RackApiController::class, 'updateNote']);
        
        // Multi-Batch & Pengukuran Hidroponik (Write)
        Route::post('/racks/{id}/measurements', [\App\Http\Controllers\Api\RackMeasurementApiController::class, 'store']);
        Route::post('/racks/{id}/cycles/plant', [\App\Http\Controllers\Api\HydroCycleApiController::class, 'plant']);
        Route::post('/cycles/{id}/harvest', [\App\Http\Controllers\Api\HydroCycleApiController::class, 'harvest']);
        Route::post('/cycles/{id}/damage', [\App\Http\Controllers\Api\HydroCycleApiController::class, 'damage']);
        
        // Holes
        Route::post('/holes/{id}', [HoleApiController::class, 'update']);
        Route::post('/holes/bulk', [HoleApiController::class, 'bulkUpdate']);
        
        // Semai
        Route::post('/semai', [SemaiApiController::class, 'store']);
        Route::put('/semai/{id}', [SemaiApiController::class, 'update']);
        Route::post('/semai/{id}/transfer', [SemaiApiController::class, 'transfer']);
        Route::post('/semai/{id}/gagal', [SemaiApiController::class, 'gagal']);
        
        // Damage Notes
        Route::post('/damage-notes', [DamageApiController::class, 'store']);
        Route::put('/damage-notes/{id}', [DamageApiController::class, 'update']);
        
        // Daily Tasks API
    Route::get('/daily-tasks', [\App\Http\Controllers\DailyTaskController::class, 'apiIndex']);
    Route::post('/daily-tasks', [\App\Http\Controllers\DailyTaskController::class, 'apiStore']);
    Route::post('/daily-tasks/{id}/complete', [\App\Http\Controllers\DailyTaskController::class, 'apiToggleComplete']);
    Route::post('/daily-tasks/{id}/note', [\App\Http\Controllers\DailyTaskController::class, 'apiUpdateNote']);
    Route::delete('/daily-tasks/{id}', [\App\Http\Controllers\DailyTaskController::class, 'apiDelete']);

        // Maintenance Logs
        Route::post('/maintenance-logs', [MaintenanceLogController::class, 'store']);
    });
});
Route::post('/racks/{id}/update-age', [\App\Http\Controllers\Api\RackApiController::class, 'updateAge']);
