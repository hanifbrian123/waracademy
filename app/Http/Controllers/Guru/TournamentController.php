<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Tournament;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class TournamentController extends Controller
{
    /**
     * Display a listing of tournaments (legacy `turnamen` table).
     */
    public function index()
    {
        // Fetch tournaments with participant count
        $turnamens = DB::table('turnamen')
            ->leftJoin('pesertaturnamen', 'turnamen.id_turnamen', '=', 'pesertaturnamen.id_turnamen')
            ->selectRaw('turnamen.id_turnamen, turnamen.nama_turnamen, turnamen.created_at, turnamen.updated_at, COUNT(pesertaturnamen.id_peserta) as peserta_count')
            ->groupBy('turnamen.id_turnamen', 'turnamen.nama_turnamen', 'turnamen.created_at', 'turnamen.updated_at')
            ->orderBy('turnamen.created_at', 'desc')
            ->get();

        return view('guru.tournament.index', ['turnamens' => $turnamens]);
    }

    /**
     * Return tournaments as JSON for polling / realtime updates.
     */
    public function data()
    {
        $turnamens = DB::table('turnamen')
            ->leftJoin('pesertaturnamen', 'turnamen.id_turnamen', '=', 'pesertaturnamen.id_turnamen')
            ->select(
                'turnamen.id_turnamen',
                'turnamen.nama_turnamen',
                'turnamen.max_peserta',
                'turnamen.status',
                'turnamen.created_at',
                DB::raw('COUNT(pesertaturnamen.id_peserta) as peserta_count')
            )
            ->groupBy(
                'turnamen.id_turnamen',
                'turnamen.nama_turnamen',
                'turnamen.max_peserta',
                'turnamen.status',
                'turnamen.created_at'
            )
            ->orderBy('turnamen.created_at', 'desc')
            ->get();

        return response()->json($turnamens);
    }

    /**
     * Store a new tournament.
     * [DIPERBARUI]
     */
    public function store(Request $request)
    {
        // =========================
        // VALIDASI REQUEST
        // =========================
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'mode' => 'required|in:solo,tim',
            'maxTeamMembers' => 'nullable|integer|min:2',
            'max_participants' => 'required|integer|min:1',
            'start_time' => 'required|date',
            'end_time' => 'required|date|after:start_time',
            'description' => 'nullable|string',
            'point_per_question' => 'required|integer|min:0',
            'bonus_exp' => 'required|integer|min:0',
            'questions' => 'required|array|min:1',
        ]);

        // =========================
        // VALIDASI SOAL
        // =========================
        foreach ($data['questions'] as $idx => $q) {
            if (empty(trim($q['text'] ?? ''))) {
                return response()->json([
                    'message' => "Pertanyaan ke-" . ($idx + 1) . " belum diisi"
                ], 422);
            }

            if (
                !isset($q['options']) ||
                !is_array($q['options']) ||
                count(array_filter($q['options'], fn ($o) => trim($o) !== '')) < 2
            ) {
                return response()->json([
                    'message' => "Pilihan jawaban untuk pertanyaan ke-" . ($idx + 1) . " tidak valid"
                ], 422);
            }
        }

        // =========================
        // VALIDASI MODE TIM
        // =========================
        if ($data['mode'] === 'tim' && empty($data['maxTeamMembers'])) {
            return response()->json([
                'message' => 'Maksimal anggota tim wajib diisi untuk mode tim.'
            ], 422);
        }

        // =========================
        // GENERATE KODE ROOM
        // =========================
        do {
            $kode = Str::upper(Str::random(6));
        } while (DB::table('turnamen')->where('kode_room', $kode)->exists());

        $creatorId = session('pengguna_id');
        $now = Carbon::now();

        // =========================
        // TRANSAKSI DATABASE
        // =========================
        $result = DB::transaction(function () use ($data, $kode, $creatorId, $now) {

            // INSERT TURNAMEN
            $turnamenId = DB::table('turnamen')->insertGetId([
                'nama_turnamen' => $data['name'],
                'kode_room' => $kode,
                'dibuat_oleh' => $creatorId,
                'level_minimal' => 20,
                'status' => trim(strtolower('menunggu')),
                'mode' => $data['mode'],
                'max_team_members' => $data['mode'] === 'tim'
                    ? $data['maxTeamMembers']
                    : null,
                'start_time' => Carbon::parse($data['start_time']),
                'end_time' => Carbon::parse($data['end_time']),
                'skor_per_soal' => $data['point_per_question'],
                'max_peserta' => $data['max_participants'],
                'deskripsi' => $data['description'] ?? null,
                'bonus_exp' => $data['bonus_exp'],
                'created_at' => $now,
                'updated_at' => $now,
            ], 'id_turnamen');
            Log::info('store debut', [$turnamenId]);
            
            // INSERT SOAL
            foreach ($data['questions'] as $q) {
                $questionId = DB::table('turnamen_pertanyaan')->insertGetId([
                    'id_turnamen' => $turnamenId,
                    'teks_pertanyaan' => $q['text'],
                    'poin_per_soal' => (int) $data['point_per_question'],
                    'tingkat_kesulitan' => $q['difficulty'] ?? 'sedang',
                    'mata_pelajaran' => $q['subject'] ?? null,
                    'created_at' => $now,
                ], 'id');

                foreach ($q['options'] as $optIndex => $optText) {
                    DB::table('turnamen_pilihan_jawaban')->insert([
                        'id_pertanyaan_turnamen' => $questionId,
                        'teks_jawaban' => $optText,
                        'adalah_benar' => ((int) ($q['correctAnswer'] ?? -1) === $optIndex) ? 1 : 0,
                    ]);
                }
            }

            return [
                'id' => $turnamenId,
                'kode' => $kode
            ];
        });

        return response()->json([
            'success' => true,
            'room_code' => $result['kode'],
            'turnamen_id' => $result['id'],
        ], 201);
    }


    /**
     * TAMPILAN SHOW "PINTAR"
     * Menampilkan Lobi, Monitor, atau Hasil berdasarkan status turnamen.
     * [DIPERBARUI]
     */
    public function show($id)
    {
        // Update status berdasarkan waktu (start_time & end_time)
        $this->checkAndUpdateStatus($id);

        $turnamen = DB::table('turnamen')->where('id_turnamen', $id)->first();
        if (!$turnamen) {
            abort(404);
        }

        // ======================================================
        // 1. STATUS MENUNGGU → TAMPILKAN LOBI
        // ======================================================
        if ($turnamen->status === 'menunggu') {
            
            $participants = DB::table('pesertaturnamen')
                ->leftJoin('pengguna', 'pesertaturnamen.id_pengguna', '=', 'pengguna.id_pengguna')
                ->where('pesertaturnamen.id_turnamen', $id)
                ->select(
                    'pesertaturnamen.id_peserta as id',
                    'pengguna.username as nama'
                )
                ->orderBy('pesertaturnamen.joined_at', 'asc')
                ->get();

            return view('guru.tournament.show', [
                'tournament' => $turnamen,
                'participants' => $participants,
                'leaderboard' => [],
                'questions' => [],
            ]);
        }

        // ======================================================
        // 2. STATUS berlangsung / SELESAI → MONITOR & HASIL
        // ======================================================

        // ----------------------
        // QUESTIONS + ANSWERS
        // ----------------------
        $questionsRaw = DB::table('turnamen_pertanyaan')
            ->where('id_turnamen', $id)
            ->orderBy('id', 'asc')
            ->get();

        $questions = [];
        foreach ($questionsRaw as $q) {
            $choicesRaw = DB::table('turnamen_pilihan_jawaban')
                ->where('id_pertanyaan_turnamen', $q->id)
                ->orderBy('id_jawaban', 'asc')
                ->get();

            $opsi = [];
            $letters = range('A', 'Z');
            $correctKey = null;

            foreach ($choicesRaw as $idx => $c) {
                $key = $letters[$idx] ?? (string) $idx;
                $opsi[$key] = $c->teks_jawaban;
                if ((int) $c->adalah_benar === 1) {
                    $correctKey = $key;
                }
            }

            $questions[] = [
                'id' => $q->id,
                'tipe' => 'Pilihan Ganda',
                'pertanyaan' => $q->teks_pertanyaan,
                'opsi' => $opsi,
                'jawaban_benar' => $correctKey,
            ];
        }

        // ----------------------
        // PARTICIPANTS
        // ----------------------
        $participantsRaw = DB::table('pesertaturnamen')
            ->leftJoin('pengguna', 'pesertaturnamen.id_pengguna', '=', 'pengguna.id_pengguna')
            ->where('pesertaturnamen.id_turnamen', $id)
            ->select('pesertaturnamen.*', 'pengguna.username as nama')
            ->orderBy('pesertaturnamen.joined_at', 'asc')
            ->get();

        $participantIds = $participantsRaw->pluck('id_peserta')->filter()->all();

        // Aggregate jawaban
        $answersAgg = [];
        if (!empty($participantIds)) {
            $answers = DB::table('turnamen_jawaban_peserta')
                ->whereIn('id_peserta', $participantIds)
                ->select(
                    'id_peserta',
                    DB::raw('COUNT(*) as total_answered'),
                    DB::raw('SUM(is_correct) as correct'),
                    DB::raw('SUM(CASE WHEN is_correct = 0 AND id_jawaban_dipilih IS NOT NULL THEN 1 ELSE 0 END) as wrong'),
                    DB::raw('MAX(answered_at) as last_answered')
                )
                ->groupBy('id_peserta')
                ->get()
                ->keyBy('id_peserta');

            foreach ($answers as $a) {
                $answersAgg[$a->id_peserta] = [
                    'total_answered' => (int) $a->total_answered,
                    'correct' => (int) $a->correct,
                    'wrong' => (int) $a->wrong,
                    'last_answered' => $a->last_answered,
                ];
            }
        }

        // Hitung waktu tersisa GLOBAL
        $now = Carbon::now();
        $endTime = $turnamen->end_time ? Carbon::parse($turnamen->end_time) : null;
        $waktuTersisaDetik = $endTime
            ? max(0, $now->diffInSeconds($endTime, false))
            : 0;

        $participants = [];
        foreach ($participantsRaw as $p) {
            $agg = $answersAgg[$p->id_peserta] ?? null;

            $participants[] = [
                'id' => $p->id_peserta,
                'nama' => $p->nama ?? ('User ' . $p->id_pengguna),
                'kelas' => $p->kelas ?? '-',
                'status' => $p->status === 'finished'
                    ? 'selesai'
                    : ($turnamen->status === 'selesai' ? 'waktu habis' : 'mengerjakan'),
                'soal_dijawab' => $agg['total_answered'] ?? 0,
                'jawaban_benar' => $agg['correct'] ?? 0,
                'jawaban_salah' => $agg['wrong'] ?? 0,
                'waktu_tersisa' => $waktuTersisaDetik, // ⬅️ GLOBAL
            ];
        }

        // ----------------------
        // LEADERBOARD
        // ----------------------
        $leaderboardRaw = DB::table('pesertaturnamen')
            ->leftJoin('pengguna', 'pesertaturnamen.id_pengguna', '=', 'pengguna.id_pengguna')
            ->leftJoin('tim_turnamen', 'pesertaturnamen.team_id', '=', 'tim_turnamen.id_tim')
            ->where('pesertaturnamen.id_turnamen', $id)
            ->orderBy('pesertaturnamen.skor_akhir', 'desc')
            ->limit(50)
            ->get();

        $leaderboard = [];
        foreach ($leaderboardRaw as $r) {
            $leaderboard[] = [
                'id' => $r->id_peserta,
                'nama' => $r->username ?? ('User ' . $r->id_pengguna),
                'kelas' => $r->kelas ?? '-',
                'skor' => $r->skor_akhir ?? 0,
                'waktu_selesai' => $r->waktu_selesai,
                'lulus' => true,
                'team_id'=>$r->team_id
            ];
        }

        return view('guru.tournament.show', [
            'tournament' => $turnamen,
            'questions' => $questions,
            'participants' => $participants,
            'leaderboard' => $leaderboard,
        ]);
    }


    /**
     * [BARU] [AJAX] Mengambil daftar peserta untuk lobi
     */
    public function getParticipants($id)
    {
        $participants = DB::table('pesertaturnamen')
            ->leftJoin('pengguna', 'pesertaturnamen.id_pengguna', '=', 'pengguna.id_pengguna')
            ->where('pesertaturnamen.id_turnamen', $id)
            // Pastikan 'username' adalah kolom yang benar di tabel 'pengguna'
            ->select('pesertaturnamen.id_peserta as id', 'pengguna.username as nama')
            ->orderBy('pesertaturnamen.joined_at', 'asc')
            ->get();

        return response()->json($participants);
    }

    /**
     * [AJAX] Memulai turnamen (oleh guru)
     */
    public function startTournament(Request $request, $id)
    {
        $turnamen = DB::table('turnamen')
            ->where('id_turnamen', $id)
            ->first();

        if (!$turnamen) {
            return response()->json([
                'message' => 'Turnamen tidak ditemukan.'
            ], 404);
        }

        if ($turnamen->status !== 'menunggu') {
            return response()->json([
                'message' => 'Turnamen sudah dimulai atau sudah selesai.'
            ], 422);
        }

        // ============================
        // Validasi waktu
        // ============================
        $start = Carbon::now();

        if (empty($turnamen->end_time)) {
            return response()->json([
                'message' => 'Waktu selesai turnamen belum ditentukan.'
            ], 422);
        }

        if ($start->greaterThan(Carbon::parse($turnamen->end_time))) {
            return response()->json([
                'message' => 'Waktu selesai lebih kecil dari waktu sekarang.'
            ], 422);
        }

        // ============================
        // Update turnamen
        // ============================
        DB::table('turnamen')
            ->where('id_turnamen', $id)
            ->update([
                'status'     => 'berlangsung',
                'start_time' => $start,
                'updated_at' => Carbon::now()
            ]);

        return response()->json([
            'message'    => 'Turnamen berhasil dimulai.',
            'start_time' => $start->toIso8601String(),
            'end_time'   => Carbon::parse($turnamen->end_time)->toIso8601String(),
        ]);
    }



    /**
     * [BARU] [AJAX] Mengakhiri turnamen (mengubah status menjadi selesai)
     */
    public function endTournament(Request $request, $id)
    {
        $turnamen = DB::table('turnamen')->where('id_turnamen', $id)->first();

        // Validasi: Hanya bisa diakhiri jika status "berlangsung"
        if (!$turnamen || $turnamen->status !== 'berlangsung') {
            return response()->json(['message' => 'Turnamen tidak sedang berlangsung.'], 422);
        }

        // --- UBAH STATUS DI DATABASE ---
        DB::table('turnamen')
            ->where('id_turnamen', $id)
            ->update([
                'status' => 'selesai',
                'updated_at' => Carbon::now()
            ]);
        $this->giveBonusExpToTop3($id);
        return response()->json(['message' => 'Turnamen berhasil diakhiri!']);
    }

    /**
     * Cek dan update status turnamen berdasarkan start_time & end_time
     */
    public function checkAndUpdateStatus($id)
    {
        $turnamen = DB::table('turnamen')
            ->where('id_turnamen', $id)
            ->first();

        if (!$turnamen) {
            return;
        }

        $now = Carbon::now();

        // =========================
        // Dari MENUNGGU → berlangsung
        // =========================
        if ($turnamen->status === 'menunggu' && $turnamen->start_time) {
            if ($now->greaterThanOrEqualTo(Carbon::parse($turnamen->start_time))) {
                DB::table('turnamen')
                    ->where('id_turnamen', $id)
                    ->update([
                        'status' => 'berlangsung',
                        'updated_at' => $now
                    ]);
            }
        }

        // =========================
        // Dari berlangsung → SELESAI
        // =========================
        if ($turnamen->status === 'berlangsung' && $turnamen->end_time) {
            if ($now->greaterThanOrEqualTo(Carbon::parse($turnamen->end_time))) {
                DB::table('turnamen')
                    ->where('id_turnamen', $id)
                    ->update([
                        'status' => 'selesai',
                        'updated_at' => $now
                    ]);

                // Berikan bonus EXP setelah selesai
                $this->giveBonusExpToTop3($id);
            }
        }
    }


    public function getData()
    {
        $guruId = session('pengguna_id'); 

        $turnamen = DB::table('turnamen')
            ->leftJoin('pesertaturnamen', 'turnamen.id_turnamen', '=', 'pesertaturnamen.id_turnamen')
            ->where('turnamen.dibuat_oleh', $guruId)
            ->select(
                'turnamen.id_turnamen',
                'turnamen.nama_turnamen',
                'turnamen.status',
                'turnamen.max_peserta',
                DB::raw('COUNT(pesertaturnamen.id_peserta) as peserta_count')
            )
            ->groupBy(
                'turnamen.id_turnamen',
                'turnamen.nama_turnamen',
                'turnamen.status',
                'turnamen.max_peserta'
            )
            ->orderBy('turnamen.created_at', 'desc')
            ->get();

        return response()->json($turnamen);
    }


    public function create()
    {
        return view('guru.tournament.create');
    }

    public function participants($id)
    {
        $participants = DB::table('pesertaturnamen')
            ->leftJoin('pengguna', 'pesertaturnamen.id_pengguna', '=', 'pengguna.id_pengguna')
            ->where('pesertaturnamen.id_turnamen', $id)
            ->select(
                'pesertaturnamen.id_peserta as id',
                'pengguna.username as nama'
            )
            ->orderBy('pesertaturnamen.joined_at', 'asc')
            ->get();
    
        return response()->json($participants);
    }      

    public function ajaxStatus($id)
    {
        $turnamen = DB::table('turnamen')
            ->where('id_turnamen', $id)
            ->first();

        if (!$turnamen) {
            return response()->json([
                'error' => 'Turnamen tidak ditemukan'
            ], 404);
        }

        return response()->json([
            'id_turnamen' => $turnamen->id_turnamen,
            'status' => $turnamen->status,

            // waktu absolut (sumber kebenaran)
            'start_time' => $turnamen->start_time
                ? Carbon::parse($turnamen->start_time)->toIso8601String()
                : null,

            'end_time' => $turnamen->end_time
                ? Carbon::parse($turnamen->end_time)->toIso8601String()
                : null,

            // waktu server untuk sinkronisasi timer client
            'server_time' => Carbon::now()->toIso8601String(),
        ]);
    }


    public function ajaxForceEnd(Request $request, $id)
    {
        $turnamen = DB::table('turnamen')->where('id_turnamen', $id)->first();
        if (!$turnamen) {
            return response()->json(['error' => 'Turnamen tidak ditemukan'], 404);
        }

        // Jalankan check/update server-side
        $this->checkAndUpdateStatus($id);

        $turnamenUpdated = DB::table('turnamen')->where('id_turnamen', $id)->first();

        return response()->json([
            'message' => 'Check selesai',
            'status' => $turnamenUpdated->status,
            'end_time' => $turnamenUpdated->end_time,
        ]);
    }

    private function giveBonusExpToTop3($turnamenId)
    {
        // ambil bonus exp turnamen
        $turnamen = DB::table('turnamen')->where('id_turnamen', $turnamenId)->first();
        if (!$turnamen) return;

        $bonus = $turnamen->bonus_exp ?? 0;

        // ambil top 3 peserta berdasarkan skor_akhir
        $top3 = DB::table('pesertaturnamen')
            ->where('id_turnamen', $turnamenId)
            ->orderBy('skor_akhir', 'desc')
            ->limit(3)
            ->get();

        if ($top3->isEmpty()) return;

        // Hitungan bonus
        $bonusCalc = [
            0 => round($bonus * 0.50),
            1 => round($bonus * 0.30),
            2 => round($bonus * 0.20),
        ];

        foreach ($top3 as $i => $p) {
            DB::table('pesertaturnamen')
                ->where('id_peserta', $p->id_peserta)
                ->update([
                    'bonus_exp_didapat' => $bonusCalc[$i] ?? 0
                ]);
        }
    }

}