<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\ProgressChecklist;
use App\Models\TemplateChecklist;
use Illuminate\Http\Request;

class MahasiswaController extends Controller
{
    public function index(Request $request)
    {
        if ($request->user()->role !== 'dosen') {
            return response()->json(['message' => 'Hanya dosen yang dapat melihat daftar mahasiswa.'], 403);
        }

        $dosen = Dosen::where('user_id', $request->user()->id)->first();
        if (!$dosen) {
            return response()->json(['message' => 'Data dosen tidak ditemukan.'], 404);
        }

        $items = Mahasiswa::query()
            ->where('dosen_id', $dosen->id)
            ->with([
                'user:id,name,email,role',
                'dokumenSkripsi' => fn ($query) => $query->with('mahasiswa:id,nim,nama_lengkap')->latest('waktu_upload'),
                'progressChecklist.templateChecklist',
                'jadwalBimbingan.antreanBimbingan',
                'pengajuanSidang' => fn ($query) => $query->with('sidang.antreanSidang')->latest('tanggal_pengajuan'),
            ])
            ->orderBy('nama_lengkap')
            ->get();

        // Buat checklist awal untuk mahasiswa lama yang belum pernah membuka menu Progress.
        $templates = TemplateChecklist::where('is_active', true)->get();
        foreach ($items as $student) {
            $student->refreshSemesterProgress();
            foreach ($templates as $template) {
                ProgressChecklist::firstOrCreate([
                    'mahasiswa_id' => $student->id,
                    'template_checklist_id' => $template->id,
                ], ['status' => 'belum_mulai']);
            }
        }
        $items->load('progressChecklist.templateChecklist');

        return response()->json(['data' => $items]);
    }
}
