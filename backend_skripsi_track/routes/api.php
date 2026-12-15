<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DokumenSkripsiController;
use App\Http\Controllers\Api\JadwalBimbinganController;
use App\Http\Controllers\Api\MahasiswaController;
use App\Http\Controllers\Api\NotifikasiController;
use App\Http\Controllers\Api\ProgressChecklistController;
use App\Http\Controllers\Api\SidangController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'application' => 'SkripsiTrack API',
        'timestamp' => now()->toIso8601String(),
    ]);
});

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/password/change', [AuthController::class, 'changePassword']);

    Route::get('/user', function (Request $request) {
        $user = $request->user()->load(['mahasiswa.dosen', 'dosen']);
        $user->mahasiswa?->refreshSemesterProgress();
        $user->refresh()->load(['mahasiswa.dosen', 'dosen']);

        return response()->json(['user' => $user]);
    });

    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/mahasiswa', [MahasiswaController::class, 'index']);
    Route::get('/admin/mahasiswa', [AdminController::class, 'index']);
    Route::post('/admin/mahasiswa', [AdminController::class, 'store']);
    Route::patch('/admin/mahasiswa/{id}', [AdminController::class, 'update']);
    Route::get('/admin/dosen', [AdminController::class, 'lecturers']);
    Route::post('/admin/dosen', [AdminController::class, 'storeLecturer']);
    Route::get('/admin/referensi', [AdminController::class, 'references']);
    Route::post('/admin/referensi/{type}', [AdminController::class, 'storeReference']);
    Route::patch('/admin/mahasiswa/{id}/semester', [AdminController::class, 'updateSemester']);

    Route::get('/jadwal', [JadwalBimbinganController::class, 'index']);
    Route::post('/jadwal', [JadwalBimbinganController::class, 'store']);
    Route::post('/jadwal/pengajuan', [JadwalBimbinganController::class, 'storeWithDocuments']);
    Route::get('/jadwal/{id}', [JadwalBimbinganController::class, 'show']);
    Route::patch('/jadwal/{id}/status', [JadwalBimbinganController::class, 'updateStatus']);
    Route::post('/jadwal/{id}/complete', [JadwalBimbinganController::class, 'complete']);

    Route::get('/dokumen', [DokumenSkripsiController::class, 'index']);
    Route::post('/dokumen', [DokumenSkripsiController::class, 'store']);
    Route::post('/dokumen/batch', [DokumenSkripsiController::class, 'storeMany']);
    Route::get('/dokumen/{id}/download', [DokumenSkripsiController::class, 'download']);
    Route::get('/dokumen/{id}/preview', [DokumenSkripsiController::class, 'preview']);
    Route::patch('/dokumen/{id}/status', [DokumenSkripsiController::class, 'updateStatus']);

    Route::get('/progress', [ProgressChecklistController::class, 'index']);
    Route::patch('/progress/{id}', [ProgressChecklistController::class, 'update']);

    Route::post('/sidang', [SidangController::class, 'store']);
    Route::patch('/sidang/{id}/status', [SidangController::class, 'updateStatus']);

    Route::get('/notifikasi', [NotifikasiController::class, 'index']);
    Route::patch('/notifikasi/read-all', [NotifikasiController::class, 'readAll']);
});
