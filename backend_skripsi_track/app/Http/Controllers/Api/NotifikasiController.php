<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class NotifikasiController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        // Endpoint notifikasi dipanggil berkala oleh aplikasi. Ini juga menjadi
        // pemicu ringan untuk menghitung semester mahasiswa tiap empat bulan,
        // tanpa mengharuskan scheduler Laravel terus berjalan.
        $mahasiswa = $user->role === 'mahasiswa' ? $user->mahasiswa : null;
        $mahasiswa?->refreshSemesterProgress();

        $items = $user->notifikasi()->latest()->limit(100)->get();
        return response()->json([
            'data' => $items,
            'semester_mahasiswa' => $mahasiswa ? (int) $mahasiswa->fresh()->semester : null,
        ]);
    }

    public function readAll(Request $request)
    {
        $request->user()->notifikasi()
            ->whereNull('dibaca_pada')
            ->update(['dibaca_pada' => now()]);

        return response()->json(['message' => 'Semua notifikasi ditandai sudah dibaca.']);
    }
}
