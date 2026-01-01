<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Pengguna;
use App\Services\TournamentScoringService;
use Carbon\Carbon;

class SiswaTournamentController extends Controller
{
    public function join(Request $req)
    {
        // =========================
        // Ambil kode room
        // =========================
        $kode = $req->input('kode')
            ?? $req->input('code')
            ?? $req->input('kode_room')
            ?? $req->input('roomCode');

        if (!$kode) {
            return response()->json(['message' => 'Kode turnamen harus diisi.'], 422);
        }

        // =========================
        // Validasi session
        // =========================
        $userId = session('pengguna_id');
        if (!$userId) {
            return response()->json(['message' => 'Sesi tidak valid. Silakan login.'], 401);
        }

        // =========================
        // Ambil turnamen
        // =========================
        $turnamen = DB::table('turnamen')
            ->where('kode_room', $kode)
            ->first();

        if (!$turnamen) {
            return response()->json(['message' => 'Turnamen tidak ditemukan.'], 404);
        }

        if (strtolower($turnamen->status) !== 'menunggu') {
            return response()->json(['message' => 'Turnamen tidak bisa diikuti saat ini.'], 403);
        }

        // =========================
        // MODE SOLO
        // =========================
        if ($turnamen->mode === 'solo') {

            DB::table('pesertaturnamen')->updateOrInsert(
                [
                    'id_turnamen' => $turnamen->id_turnamen,
                    'id_pengguna' => $userId
                ],
                [
                    'status' => 'waiting',
                    'joined_at' => now(),
                    'updated_at' => now()
                ]
            );

            return response()->json([
                'redirect_url' => route('tournament.lobby', ['kode' => $kode])
            ]);
        }

        // =========================
        // MODE TIM
        // =========================
        // ⚠️ PENTING:
        // - TIDAK insert apa pun
        // - Lobby yang menentukan: daftar tim / ruang tunggu

        return response()->json([
            'redirect_url' => route('tournament.lobby', ['kode' => $kode])
        ]);
    }




    public function searchUser(Request $request, $id)
    {
        $userId = session('pengguna_id');
        if (!$userId) {
            return response()->json([], 401);
        }
        
        $q = trim($request->query('q', ''));

        // Ambil semua user yang SUDAH ikut turnamen ini (solo / tim)
        $usedUserIds = DB::table('anggota_tim_turnamen')
            ->join('tim_turnamen', 'tim_turnamen.id_tim', '=', 'anggota_tim_turnamen.id_tim')
            ->where('tim_turnamen.id_turnamen', $id)
            ->pluck('anggota_tim_turnamen.id_pengguna')
            ->toArray();
        // Tambahkan diri sendiri
        $usedUserIds[] = $userId;

        $users = DB::table('pengguna')
            ->where('username', 'like', "%{$q}%")
            ->where('role', '!=', 'teacher')
            ->whereNotIn('id_pengguna', $usedUserIds)
            ->limit(10)
            ->select('id_pengguna as id', 'username', 'avatar_url')
            ->get();
        Log::info('search debug 2 users', [$users, strlen($q)]);

        return response()->json($users);
    }
    public function registerTeam(Request $request, $id)
    {
        $userId = session('pengguna_id');
        if (!$userId) {
            return response()->json(['message' => 'Sesi tidak valid'], 401);
        }

        // =========================
        // Ambil turnamen
        // =========================
        $turnamen = DB::table('turnamen')
            ->where('id_turnamen', $id)
            ->first();

        if (!$turnamen || $turnamen->mode !== 'tim') {
            return response()->json(['message' => 'Turnamen tidak valid'], 404);
        }

        if ($turnamen->status !== 'menunggu') {
            return response()->json(['message' => 'Turnamen sudah dimulai'], 403);
        }

        // =========================
        // Pastikan user BELUM di tim
        // =========================
        $alreadyInTeam = DB::table('anggota_tim_turnamen')
            ->join('tim_turnamen', 'tim_turnamen.id_tim', '=', 'anggota_tim_turnamen.id_tim')
            ->where('tim_turnamen.id_turnamen', $id)
            ->where('anggota_tim_turnamen.id_pengguna', $userId)
            ->exists();

        if ($alreadyInTeam) {
            return response()->json(['message' => 'Anda sudah terdaftar dalam tim'], 409);
        }

        // =========================
        // Validasi request
        // =========================
        $request->validate([
            'name' => 'required|string|max:50',
            'members' => 'required|array|min:1',
            'members.*' => 'integer'
        ]);

        $memberIds = array_unique($request->members);
        $totalMembers = count($memberIds) + 1; // + ketua

        if ($totalMembers < 2 || $totalMembers > $turnamen->max_team_members) {
            return response()->json(['message' => 'Jumlah anggota tidak valid'], 422);
        }

        // =========================
        // Validasi anggota tidak bentrok
        // =========================
        $conflict = DB::table('anggota_tim_turnamen')
            ->join('tim_turnamen', 'tim_turnamen.id_tim', '=', 'anggota_tim_turnamen.id_tim')
            ->where('tim_turnamen.id_turnamen', $id)
            ->whereIn('anggota_tim_turnamen.id_pengguna', $memberIds)
            ->exists();

        if ($conflict) {
            return response()->json(['message' => 'Salah satu anggota sudah masuk tim lain'], 409);
        }

        DB::transaction(function () use ($id, $userId, $request, $memberIds) {

            // =========================
            // 1. Buat tim
            // =========================
            $teamId = DB::table('tim_turnamen')->insertGetId([
                'id_turnamen' => $id,
                'nama_tim' => $request->name,
                'id_ketua' => $userId,
                'status' => 'menunggu',
                'created_at' => now(),
                'updated_at' => now()
            ]);

            // =========================
            // 2. Masukkan ketua
            // =========================
            DB::table('anggota_tim_turnamen')->insert([
                'id_tim' => $teamId,
                'id_pengguna' => $userId,
                'created_at' => now()
            ]);

            // =========================
            // 3. Masukkan anggota
            // =========================
            foreach ($memberIds as $memberId) {
                DB::table('anggota_tim_turnamen')->insert([
                    'id_tim' => $teamId,
                    'id_pengguna' => $memberId,
                    'created_at' => now()
                ]);
            }

            // =========================
            // 4. DAFTARKAN TIM SEBAGAI PESERTA (INSERT!)
            // =========================
            DB::table('pesertaturnamen')->insert([
                'id_turnamen' => $id,
                'id_pengguna' => $userId, // KETUA
                'team_id' => $teamId,
                'tipe' => 'tim',
                'status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now()
            ]);
        });

        return response()->json(['success' => true]);
    }



    private function checkTournamentStatus($id)
    {
        $turnamen = DB::table('turnamen')->where('id_turnamen', $id)->first();

        if (!$turnamen) {
            return;
        }

        $now = now();

        // Jika turnamen berstatus "berlangsung" dan waktu sudah habis
        if ($turnamen->status === 'berlangsung' && $turnamen->end_time && $now->gt($turnamen->end_time)) {
            // Update status ke "selesai"
            DB::table('turnamen')->where('id_turnamen', $id)
                ->update(['status' => 'selesai']);
        }
        
        // Jika turnamen berstatus "menunggu" dan sudah waktunya mulai
        if ($turnamen->status === 'menunggu' && $turnamen->start_time && $now->gte($turnamen->start_time)) {
            // Update status ke "berlangsung"
            DB::table('turnamen')->where('id_turnamen', $id)
                ->update(['status' => 'berlangsung']);
        }
    }

    public function startTournament($id)
    {
        $userId = session('pengguna_id');

        $turnamen = DB::table('turnamen')
            ->where('id_turnamen', $id)
            ->first();

        if (!$turnamen) {
            abort(404, 'Turnamen tidak ditemukan.');
        }

        // =========================
        // Validasi status turnamen
        // =========================
        if ($turnamen->status !== 'berlangsung') {
            return redirect()
                ->route('tournament.lobby', ['kode' => $turnamen->kode_room])
                ->with('error', 'Turnamen belum dimulai atau sudah selesai.');
        }

        // =========================
        // Validasi waktu
        // =========================
        if ($turnamen->end_time && now()->gt($turnamen->end_time)) {
            return redirect()
                ->route('tournament.leaderboard', $id)
                ->with('error', 'Waktu turnamen telah habis.');
        }

        // =========================
        // Tentukan isLeader
        // =========================
        $isLeader = true; // default utk solo

        if ($turnamen->mode === 'tim') {

            // Cari tim user ini
            $team = DB::table('tim_turnamen')
                ->join('anggota_tim_turnamen', 'anggota_tim_turnamen.id_tim', '=', 'tim_turnamen.id_tim')
                ->where('tim_turnamen.id_turnamen', $id)
                ->where('anggota_tim_turnamen.id_pengguna', $userId)
                ->select('tim_turnamen.id_tim', 'tim_turnamen.id_ketua')
                ->first();

            if (!$team) {
                return redirect()
                    ->route('tournament.lobby', ['kode' => $turnamen->kode_room])
                    ->with('error', 'Anda belum terdaftar dalam tim.');
            }

            $isLeader = ((int) $team->id_ketua === (int) $userId);
        }

        // =========================
        // Ambil soal turnamen
        // =========================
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

            if ($choicesRaw->isEmpty()) {
                continue;
            }

            $questions[] = [
                'id' => $q->id,
                'teks_pertanyaan' => $q->teks_pertanyaan ?? '',
                'options' => $choicesRaw->map(function ($c) {
                    return [
                        'id_jawaban' => $c->id_jawaban,
                        'teks_jawaban' => $c->teks_jawaban ?? ''
                    ];
                })->toArray()
            ];
        }

        // =========================
        // Render gameplay
        // =========================
        return view('siswa.tournament_game', [
            'turnamen'  => $turnamen,
            'questions' => $questions,
            'isLeader'  => $isLeader
        ]);
    }

    public function submitAnswers(Request $req, $id)
    {
        $penggunaId = session('pengguna_id');
        if (!$penggunaId) {
            return redirect()->route('login');
        }

        // Temukan peserta untuk pengguna ini pada turnamen yang diberikan
        $peserta = DB::table('pesertaturnamen')
            ->where('id_turnamen', $id)
            ->where('id_pengguna', $penggunaId)
            ->first();

        if (!$peserta) {
            abort(403, 'Anda belum terdaftar sebagai peserta turnamen ini.');
        }

        $answersJson = $req->input('answers');
        $answers = [];
        
        if (!empty($answersJson)) {
            if (is_string($answersJson)) {
                $answers = json_decode($answersJson, true) ?? [];
            } elseif (is_array($answersJson)) {
                $answers = $answersJson;
            }
        }        

        $turnamen = DB::table('turnamen')->where('id_turnamen', $id)->first();
        $skorPerSoal = $turnamen->skor_per_soal ?? 10; 
        $timeTaken = max(0, Carbon::parse($turnamen->start_time)->diffInSeconds(now()));

        // Simpan jawaban dan hitung skor dengan formula baru
        $totalScore = 0;
        $correctCount = 0;
        $answeredCount = 0;
        $remainingTime = 0;
        $totalTime = 0;

        // Ambil data turnamen untuk mendapatkan durasi
        $turnamen = DB::table('turnamen')->where('id_turnamen', $id)->first();
        if (!$turnamen) {
            return redirect()->route('home')->with('error', 'Turnamen tidak ditemukan.');
        }
        $totalTime = ($turnamen->durasi_pengerjaan ?? 45) * 60; // Convert menit ke detik
        
        // OPTIMASI: Ambil semua pertanyaan dan pilihan jawaban sekali saja (hindari N+1 query)
        $allQuestions = collect();
        $allChoices = collect();

        if (!empty($answers)) {
            $questionIds = array_keys($answers);
            $allQuestions = DB::table('turnamen_pertanyaan')
                ->whereIn('id', $questionIds)
                ->get()
                ->keyBy('id'); // Key by ID untuk lookup cepat

            $choiceIds = array_values(array_filter($answers, fn($v) => $v !== null));
            if (!empty($choiceIds)) {
                $allChoices = DB::table('turnamen_pilihan_jawaban')
                    ->whereIn('id_jawaban', $choiceIds)
                    ->get()
                    ->keyBy('id_jawaban'); // Key by id_jawaban untuk lookup cepat
            }
        }

        try {
            DB::transaction(function () use ($peserta, $answers, &$totalScore, &$correctCount, &$answeredCount, $timeTaken, $totalTime, &$remainingTime, $allQuestions, $allChoices, $skorPerSoal) {
                // Hapus jawaban lama (jika ada) untuk peserta ini agar tidak duplikat
                DB::table('turnamen_jawaban_peserta')
                    ->where('id_peserta', $peserta->id_peserta)
                    ->delete();

                $baseScore = 0; // Base score akan dihitung dari poin_per_soal

                foreach ($answers as $questionId => $choiceId) {
                    $answeredCount++; // Hitung jumlah soal yang dijawab

                    // Ambil data pertanyaan dari collection yang sudah di-load (tidak perlu query lagi)
                    $question = $allQuestions->get($questionId);
                    $poinPerSoal = $skorPerSoal;

                    // Cari pilihan dari collection yang sudah di-load (tidak perlu query lagi)
                    $choice = $allChoices->get($choiceId);
                    $isCorrect = ($choice && ($choice->adalah_benar == 1)) ? 1 : 0;

                    if ($isCorrect) {
                        $correctCount++; // Hitung jumlah jawaban benar
                        // Tambahkan poin dari pertanyaan ini ke base score
                        $baseScore += $poinPerSoal;
                    }

                    DB::table('turnamen_jawaban_peserta')->insert([
                        'id_peserta' => $peserta->id_peserta,
                        'id_pertanyaan_turnamen' => $questionId,
                        'id_jawaban_dipilih' => $choiceId,
                        'waktu_jawab' => $timeTaken !== null ? intval($timeTaken) : null,
                        'is_correct' => $isCorrect,
                        'answered_at' => now()
                    ]);
                }

                // Hitung remaining_time (waktu tersisa dalam detik)
                $remainingTime = max(0, $totalTime - ($timeTaken ?? 0));

                // PERHITUNGAN SKOR BARU (TERINTEGRASI DENGAN POIN PER SOAL)
                // 1. Base Score = sum(poin_per_soal untuk setiap jawaban benar)
                //    Base score sudah dihitung di loop di atas

                // 2. Bonus Akurasi
                // accuracy = correct / answered_questions
                $accuracy = $answeredCount > 0 ? ($correctCount / $answeredCount) : 0;
                // accuracy_bonus = accuracy × (20% dari total poin maksimal)
                // Atau bisa menggunakan persentase tetap (20 poin maksimal)
                $accuracyBonusMax = 20; // Maksimal 20 poin untuk bonus akurasi
                $accuracyBonus = $accuracy * $accuracyBonusMax;

                // 3. Speed Bonus
                // speed_bonus = (remaining_time / total_time) × 20
                $speedBonusMax = 20; // Maksimal 20 poin untuk bonus kecepatan
                $speedBonus = $totalTime > 0 ? (($remainingTime / $totalTime) * $speedBonusMax) : 0;

                // 4. Total Score
                // total_score = base_score + accuracy_bonus + speed_bonus
                $totalScore = $baseScore + $accuracyBonus + $speedBonus;

                // Update skor_akhir di tabel pesertaturnamen
                DB::table('pesertaturnamen')
                    ->where('id_peserta', $peserta->id_peserta)
                    ->update([
                        'skor_akhir' => $totalScore, // Bulatkan ke 2 desimal
                        'status' => 'finished',
                        'updated_at' => now()
                    ]);
            });

            // Setelah submit, arahkan ke halaman leaderboard
            return redirect()->route('tournament.leaderboard', ['id' => $id])->with('message', 'Jawaban berhasil dikirim.');

        } catch (\Exception $e) {
            // Log error untuk debugging
            Log::error('Error submitting tournament answers: ' . $e->getMessage(), [
                'tournament_id' => $id,
                'user_id' => $penggunaId,
                'trace' => $e->getTraceAsString()
            ]);

            // Tetap redirect ke leaderboard meskipun ada error (jangan biarkan user stuck)
            return redirect()->route('tournament.leaderboard', ['id' => $id])
                ->with('error', 'Terjadi kesalahan saat menyimpan jawaban. Silakan coba lagi.');
        }
    }

    public function leaderboard($id)
    {
        $penggunaId = session('pengguna_id');
        if (!$penggunaId) {
            return redirect()->route('login');
        }

        // =========================
        // Ambil turnamen
        // =========================
        $turnamen = DB::table('turnamen')->where('id_turnamen', $id)->first();
        if (!$turnamen) {
            abort(404, 'Turnamen tidak ditemukan.');
        }

        // =========================
        // Ambil peserta (ROW pesertaturnamen)
        // SOLO  -> by id_pengguna
        // TIM   -> by team ketua
        // =========================
        if ($turnamen->mode === 'tim') {

            // cari tim user
            $myTeamId = DB::table('anggota_tim_turnamen')
                ->join('tim_turnamen', 'anggota_tim_turnamen.id_tim', '=', 'tim_turnamen.id_tim')
                ->where('tim_turnamen.id_turnamen', $id)
                ->where('anggota_tim_turnamen.id_pengguna', $penggunaId)
                ->value('anggota_tim_turnamen.id_tim');

            if (!$myTeamId) {
                return redirect()->route('home')
                    ->with('error', 'Anda bukan peserta turnamen ini.');
            }

            // peserta = row pesertaturnamen milik ketua tim
            $peserta = DB::table('pesertaturnamen')
                ->where('id_turnamen', $id)
                ->where('team_id', $myTeamId)
                ->first();

        } else {
            // MODE SOLO
            $peserta = DB::table('pesertaturnamen')
                ->where('id_turnamen', $id)
                ->where('id_pengguna', $penggunaId)
                ->first();
        }

        if (!$peserta) {
            return redirect()->route('home')
                ->with('error', 'Anda bukan peserta turnamen ini.');
        }

        // =========================
        // Ambil total soal
        // =========================
        $totalQuestions = DB::table('turnamen_pertanyaan')
            ->where('id_turnamen', $id)
            ->count();

        // =========================
        // Jawaban saya (selalu berdasarkan id_peserta ketua)
        // =========================
        $myAnswers = DB::table('turnamen_jawaban_peserta')
            ->where('id_peserta', $peserta->id_peserta)
            ->get();

        $myCorrect  = $myAnswers->where('is_correct', 1)->count();
        $myAnswered = $myAnswers->count();
        $myWrong    = $myAnswered - $myCorrect;

        // =========================
        // LEADERBOARD
        // =========================
        if ($turnamen->mode === 'tim') {

            // ===== MODE TIM =====
            $leaderboardRaw = DB::table('pesertaturnamen')
                ->join('tim_turnamen', 'pesertaturnamen.team_id', '=', 'tim_turnamen.id_tim')
                ->where('pesertaturnamen.id_turnamen', $id)
                ->select(
                    'pesertaturnamen.id_peserta',
                    'pesertaturnamen.team_id',
                    'pesertaturnamen.skor_akhir',
                    'pesertaturnamen.status',
                    'pesertaturnamen.updated_at',
                    'tim_turnamen.nama_tim as nama'
                )
                ->orderByDesc('pesertaturnamen.skor_akhir')
                ->orderBy('pesertaturnamen.updated_at')
                ->get();

        } else {

            // ===== MODE SOLO =====
            $leaderboardRaw = DB::table('pesertaturnamen')
                ->join('pengguna', 'pesertaturnamen.id_pengguna', '=', 'pengguna.id_pengguna')
                ->where('pesertaturnamen.id_turnamen', $id)
                ->select(
                    'pesertaturnamen.id_peserta',
                    'pesertaturnamen.id_pengguna',
                    'pesertaturnamen.skor_akhir',
                    'pesertaturnamen.status',
                    'pesertaturnamen.updated_at',
                    'pengguna.username as nama',
                    'pengguna.avatar_url'
                )
                ->orderByDesc('pesertaturnamen.skor_akhir')
                ->orderBy('pesertaturnamen.updated_at')
                ->get();
        }

        // =========================
        // PROSES RANKING
        // =========================
        $leaderboard = [];
        $rank = 1;
        $prevScore = null;

        foreach ($leaderboardRaw as $idx => $row) {

            if ($prevScore !== null && $row->skor_akhir != $prevScore) {
                $rank = $idx + 1;
            }

            $prevScore = $row->skor_akhir;

            // ambil jawaban peserta (selalu id_peserta ketua)
            $answers = DB::table('turnamen_jawaban_peserta')
                ->where('id_peserta', $row->id_peserta)
                ->get();

            $correct  = $answers->where('is_correct', 1)->count();
            $answered = $answers->count();

            // is_me
            $isMe = false;
            if ($turnamen->mode === 'tim') {
                $isMe = ($row->team_id == $peserta->team_id);
            } else {
                $isMe = ($row->id_pengguna == $penggunaId);
            }

            $leaderboard[] = [
                'rank'      => $rank,
                'nama'      => $row->nama,
                'avatar'    => $row->avatar_url ?? null,
                'skor'      => $row->skor_akhir ?? 0,
                'correct'   => $correct,
                'answered'  => $answered,
                'status'    => $row->status,
                'is_me'     => $isMe,
            ];
        }

        // =========================
        // RENDER VIEW
        // =========================
        return view('siswa.tournament_leaderboard', [
            'turnamen'        => $turnamen,
            'leaderboard'     => $leaderboard,
            'myRank'          => collect($leaderboard)->where('is_me', true)->first()['rank'] ?? null,
            'myScore'         => $peserta->skor_akhir ?? 0,
            'myCorrect'       => $myCorrect,
            'myAnswered'      => $myAnswered,
            'myWrong'         => $myWrong,
            'totalQuestions'  => $totalQuestions,
        ]);
    }



    public function leaderboardStatus($id)
    {
        $penggunaId = session('pengguna_id');
        if (!$penggunaId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $turnamen = DB::table('turnamen')->where('id_turnamen', $id)->first();
        if (!$turnamen) {
            return response()->json(['error' => 'Tournament not found'], 404);
        }

        // Ambil peserta untuk user
        $peserta = DB::table('pesertaturnamen')
            ->where('id_turnamen', $id)
            ->where('id_pengguna', $penggunaId)
            ->first();

        // Mode TIM: Ambil leaderboard per tim dari tim_turnamen
        if ($turnamen->mode === 'tim') {
            $leaderboardRaw = DB::table('pesertaturnamen')
                ->join('tim_turnamen', function($join) use ($id) {
                    $join->on('pesertaturnamen.id_tim', '=', 'tim_turnamen.id_tim')
                         ->where('tim_turnamen.id_turnamen', '=', $id);
                })
                ->where('pesertaturnamen.id_turnamen', $id)
                ->where('pesertaturnamen.id_pengguna', null)  // Hanya ambil peserta tim (bukan individual)
                ->select(
                    'pesertaturnamen.*',
                    'tim_turnamen.nama_tim as nama',
                    DB::raw("NULL as avatar_url")
                )
                ->orderBy('pesertaturnamen.skor_akhir', 'desc')
                ->orderBy('pesertaturnamen.updated_at', 'asc')
                ->get();
        } else {
            // Mode SOLO: Ambil leaderboard per individu
            $leaderboardRaw = DB::table('pesertaturnamen')
                ->leftJoin('pengguna', 'pesertaturnamen.id_pengguna', '=', 'pengguna.id_pengguna')
                ->where('pesertaturnamen.id_turnamen', $id)
                ->select(
                    'pesertaturnamen.*',
                    'pengguna.username as nama',
                    'pengguna.avatar_url'
                )
                ->orderBy('pesertaturnamen.skor_akhir', 'desc')
                ->orderBy('pesertaturnamen.updated_at', 'asc')
                ->get();
        }

        // Hitung peringkat dan siapkan data leaderboard
        $leaderboard = [];
        $currentRank = 1;
        $previousScore = null;

        foreach ($leaderboardRaw as $index => $r) {
            // Jika skor berbeda dengan peserta sebelumnya, update ranking
            if ($previousScore !== null && $r->skor_akhir != $previousScore) {
                $currentRank = $index + 1;
            } elseif ($previousScore === null) {
                $currentRank = 1;
            }

            $previousScore = $r->skor_akhir;

            // Ambil data jawaban untuk peserta ini
            $participantAnswers = DB::table('turnamen_jawaban_peserta')
                ->where('id_peserta', $r->id_peserta)
                ->get();

            $participantCorrect = $participantAnswers->where('is_correct', 1)->count();
            $participantAnswered = $participantAnswers->count();

            // Cek apakah ini data user saat ini (untuk solo: id_pengguna; untuk tim: id_tim)
            $isMe = $turnamen->mode === 'tim' ? ($r->id_tim == ($peserta->id_tim ?? null)) : ($r->id_pengguna == $penggunaId);

            $leaderboard[] = [
                'rank' => $currentRank,
                'id' => $r->id_peserta,
                'nama' => $r->nama ?? 'Tim Tidak Diketahui',
                'kelas' => '-',
                'avatar_url' => $r->avatar_url,
                'skor' => $r->skor_akhir ?? 0,
                'correct' => $participantCorrect,
                'answered' => $participantAnswered,
                'status' => $r->status ?? 'active',
                'is_me' => $isMe,
            ];
        }

        $myRank = collect($leaderboard)->where('is_me', true)->first()['rank'] ?? null;
        $myScore = $peserta->skor_akhir ?? 0;

        return response()->json([
            'status' => $turnamen->status,
            'leaderboard' => $leaderboard,
            'myRank' => $myRank,
            'myScore' => $myScore,
        ]);
    }
    public function lobby($kode)
    {
        $userId = session('pengguna_id');
        if (!$userId) abort(401);

        $turnamen = DB::table('turnamen')
            ->where('kode_room', $kode)
            ->first();

        if (!$turnamen) abort(404);

        // =========================
        // MODE SOLO
        // =========================
        if ($turnamen->mode === 'solo') {
            $initialParticipants = DB::table('pesertaturnamen')
            ->join('pengguna', 'pesertaturnamen.id_pengguna', '=', 'pengguna.id_pengguna')
            ->where('pesertaturnamen.id_turnamen', $turnamen->id_turnamen)
            ->select(
                'pengguna.id_pengguna as id',
                'pengguna.username',
                'pengguna.avatar_url'
            )
            ->orderBy('pesertaturnamen.joined_at', 'asc')
            ->get();
            return view('siswa.tournament_lobby', [
                'turnamen' => $turnamen,
                'mode' => 'solo',
                'initialParticipants'=>$initialParticipants,
                'needs_registration'=>false,
                'team'=>null,
                'maxMembers'=>$turnamen->max_peserta
            ]);
        }

        // =========================
        // MODE TIM
        // =========================

        // cek apakah user SUDAH tergabung di tim
        $team = DB::table('tim_turnamen')
            ->join('anggota_tim_turnamen', 'tim_turnamen.id_tim', '=', 'anggota_tim_turnamen.id_tim')
            ->where('tim_turnamen.id_turnamen', $turnamen->id_turnamen)
            ->where('anggota_tim_turnamen.id_pengguna', $userId)
            ->select('tim_turnamen.*')
            ->first();

        return view('siswa.tournament_lobby', [
            'turnamen' => $turnamen,
            'mode' => 'tim',

            // 🔑 KUNCI UTAMA
            // jika belum ada di anggota_tim_turnamen → daftar tim
            'needs_registration' => $team ? false : true,

            // null jika belum daftar
            'team' => $team,

            'maxMembers' => $turnamen->max_team_members,
        ]);
    }





    public function lobbyStatus($kode)
    {
        $turnamen = DB::table('turnamen')
            ->where('kode_room', $kode)
            ->first();

        if (!$turnamen) {
            return response()->json([
                'status' => 'error',
                'message' => 'Not Found'
            ], 404);
        }
        // Log::info('lobby status', [$turnamen]);

        $response = [
            'status' => $turnamen->status,
            'server_time' => now()->toIso8601String(),
            'start_time' => $turnamen->start_time
                ? Carbon::parse($turnamen->start_time)->toIso8601String()
                : null,
            'redirect_url' => url('/tournament/start/' . $turnamen->id_turnamen),
        ];

        // ===============================
        // MODE SOLO
        // ===============================
        if ($turnamen->mode === 'solo') {

            $participants = DB::table('pesertaturnamen')
                ->join('pengguna', 'pesertaturnamen.id_pengguna', '=', 'pengguna.id_pengguna')
                ->where('pesertaturnamen.id_turnamen', $turnamen->id_turnamen)
                ->select('pengguna.username', 'pengguna.avatar_url')
                ->get();

            $response['participants'] = $participants;

            return response()->json($response);
        }

        // ===============================
        // MODE TIM
        // ===============================
        $teamsRaw = DB::table('tim_turnamen')
            ->where('id_turnamen', $turnamen->id_turnamen)
            ->get();

        $maxMembers = (int) $turnamen->max_team_members;

        $teams = [];
        foreach ($teamsRaw as $team) {
            $teams[$team->id_tim] = [
                'id' => $team->id_tim,
                'name' => $team->nama_tim,
                'members' => array_fill(0, $maxMembers, null),
            ];
        }

        $membersRaw = DB::table('anggota_tim_turnamen')
            ->join('pengguna', 'anggota_tim_turnamen.id_pengguna', '=', 'pengguna.id_pengguna')
            ->whereIn('anggota_tim_turnamen.id_tim', array_keys($teams))
            ->select(
                'anggota_tim_turnamen.id_tim',
                'pengguna.id_pengguna',
                'pengguna.username',
                'pengguna.avatar_url'
            )
            ->get();

        foreach ($membersRaw as $m) {
            if (isset($teams[$m->id_tim]) && $m->slot_index !== null) {
                $teams[$m->id_tim]['members'][$m->slot_index] = [
                    'id' => $m->id_pengguna,
                    'username' => $m->username,
                    'avatar_url' => $m->avatar_url,
                ];
            }
        }

        $response['teams'] = array_values($teams);

        return response()->json($response);
    }


    public function moveTeam(Request $request, $kode)
    {
        $penggunaId = session('pengguna_id');
        if (!$penggunaId) {
            return response()->json(['message' => 'Sesi tidak valid.'], 401);
        }

        $turnamen = DB::table('turnamen')->where('kode_room', $kode)->first();
        if (!$turnamen || $turnamen->status !== 'menunggu') {
            return response()->json(['message' => 'Turnamen tidak bisa digabungi.'], 403);
        }

        // Ambil data 'peserta' untuk pengguna ini
        $peserta = DB::table('pesertaturnamen')
            ->where('id_turnamen', $turnamen->id_turnamen)
            ->where('id_pengguna', $penggunaId)
            ->first();

        if (!$peserta) {
            return response()->json(['message' => 'Anda belum bergabung dengan turnamen ini.'], 403);
        }

        $newTeamId = $request->input('id_tim');
        $newSlotIndex = $request->input('slot_index');

        // Jika newTeamId atau newSlotIndex adalah null, berarti siswa 'Keluar dari Tim'
        if ($newTeamId === null || $newSlotIndex === null) {
            DB::table('pesertaturnamen')
                ->where('id_peserta', $peserta->id_peserta)
                ->update(['id_tim' => null, 'slot_index' => null]);
            // Hapus juga entri di `tim_anggota` agar sumber kebenaran tetap konsisten
            $deleted = DB::table('tim_anggota')->where('id_pengguna', $penggunaId)->delete();
            if ($deleted) {
                Log::info('Removed tim_anggota entry when user left team', [
                    'user_id' => $penggunaId,
                    'turnamen_kode' => $kode ?? null,
                    'context' => 'moveTeam.leave'
                ]);
            }
            return response()->json(['success' => true, 'message' => 'Keluar dari tim.']);
        }

        // --- Logika Pindah Slot ---
        try {
            DB::transaction(function () use ($turnamen, $peserta, $penggunaId, $newTeamId, $newSlotIndex) {
                // 1. Validasi slot index tidak melebihi max_team_members
                $maxTeamSize = $turnamen->max_team_members ?? 4;
                if ($newSlotIndex >= $maxTeamSize || $newSlotIndex < 0) {
                    throw new \Exception('Slot index tidak valid.');
                }

                // 2. Cek apakah slot baru sudah terisi (kecuali jika itu slot yang sama dengan user ini)
                $existingSlot = DB::table('pesertaturnamen')
                    ->where('id_turnamen', $turnamen->id_turnamen)
                    ->where('id_tim', $newTeamId)
                    ->where('slot_index', $newSlotIndex)
                    ->where('id_peserta', '!=', $peserta->id_peserta) // Kecuali jika itu slot user sendiri
                    ->lockForUpdate() // Kunci baris agar tidak ada 'race condition'
                    ->first();

                if ($existingSlot) {
                    throw new \Exception('Slot sudah terisi oleh pemain lain.');
                }

                // 3. Kosongkan slot lama (jika ada)
                DB::table('pesertaturnamen')
                    ->where('id_peserta', $peserta->id_peserta)
                    ->update(['id_tim' => null, 'slot_index' => null]);

                // 4. Isi slot baru
                DB::table('pesertaturnamen')
                    ->where('id_peserta', $peserta->id_peserta)
                    ->update([
                        'id_tim' => $newTeamId,
                        'slot_index' => $newSlotIndex
                    ]);

                // --- Sinkronisasi: pastikan `tim_anggota` mencerminkan perubahan ini ---
                // Hapus entri lama (jika ada) untuk pengguna ini
                DB::table('tim_anggota')->where('id_pengguna', $penggunaId)->delete();

                // Masukkan entri baru untuk anggota tim
                DB::table('tim_anggota')->insert([
                    'id_tim' => $newTeamId,
                    'id_pengguna' => $penggunaId,
                    'slot_index' => $newSlotIndex,
                    'joined_at' => now()
                ]);

                Log::info('Synchronized tim_anggota after moveTeam', [
                    'user_id' => $penggunaId,
                    'turnamen_id' => $turnamen->id_turnamen ?? null,
                    'new_team_id' => $newTeamId,
                    'new_slot_index' => $newSlotIndex,
                    'context' => 'moveTeam.update'
                ]);
            });
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 409); // 409 = Conflict
        }

        return response()->json(['success' => true, 'message' => 'Berhasil pindah tim.']);
    }

    public function finishTournament($idPeserta)
    {
        try {
            $peserta = DB::table('pesertaturnamen')
            ->where('id_peserta', $idPeserta)
            ->first();

            if (!$peserta) {
                return response()->json(['message' => 'Peserta tidak ditemukan'], 404);
            }

            $turnamen = DB::table('turnamen')
                ->where('id_turnamen', $peserta->id_turnamen)
                ->first();

            // Ambil aggregate jawaban
            $stat = DB::table('turnamen_jawaban_peserta')
                ->where('id_peserta', $idPeserta)
                ->selectRaw('COUNT(*) as answered, SUM(is_correct) as correct')
                ->first();

            $answered = (int) ($stat->answered ?? 0);
            $correct  = (int) ($stat->correct ?? 0);

            // === BASE SCORE ===
            $baseScore = $correct * ($turnamen->skor_per_soal);

            // === ACCURACY BONUS ===
            if ($answered > 0) {
                $accuracy = $correct / $answered;
                $accuracyBonus = $accuracy * 20;
            } else {
                $accuracy = 0;
                $accuracyBonus = 0;
            }

            // === SPEED BONUS ===
            $totalTime = (int) $turnamen->durasi_pengerjaan * 60; // detik

            $start = Carbon::parse($turnamen->start_time);
            $finish = Carbon::now();
            $elapsed = $finish->diffInSeconds($start);

            $remaining = max(0, $totalTime - $elapsed);

            $speedBonus = ($totalTime > 0)
                ? ($remaining / $totalTime) * 20
                : 0;

            // === FINAL SCORE ===
            $totalScore = $baseScore + $accuracyBonus + $speedBonus;

            DB::table('pesertaturnamen')
                ->where('id_peserta', $idPeserta)
                ->update([
                    'skor_akhir' => round($totalScore, 2),
                    'waktu_selesai' => Carbon::now(),
                    'status' => 'finished',
                ]);

            return response()->json([
                'success' => true,
                'total_score' => round($totalScore, 2),
                'detail' => [
                    'correct' => $correct,
                    'answered' => $answered,
                    'base_score' => round($baseScore, 2),
                    'accuracy_bonus' => round($accuracyBonus, 2),
                    'speed_bonus' => round($speedBonus, 2),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => true,
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ], 500);
        }
        
    }

    public function submitAll(Request $request, $id)
    {
        $userId = session('pengguna_id');
        if (!$userId) {
            return response()->json(['message' => 'Sesi tidak valid'], 401);
        }

        $answers = $request->input('answers');
        if (!is_array($answers) || empty($answers)) {
            return response()->json(['message' => 'Jawaban kosong'], 422);
        }

        // Ambil peserta (ketua tim)
        $peserta = DB::table('pesertaturnamen')
            ->where('id_turnamen', $id)
            ->where('id_pengguna', $userId)
            ->first();

        if (!$peserta) {
            return response()->json(['message' => 'Peserta tidak ditemukan'], 404);
        }
        
        if ($peserta->status === 'finished') {
            return response()->json(['message' => 'Sudah submit'], 409);
        }
        
        $now = now();
        Log::info("debug submitall", [$peserta]);

        DB::transaction(function () use ($answers, $peserta, $now) {

            foreach ($answers as $questionId => $answerId) {

                // Ambil jawaban benar
                $correct = DB::table('turnamen_pilihan_jawaban')
                    ->where('id_jawaban', $answerId)
                    ->value('adalah_benar');
                DB::table('turnamen_jawaban_peserta')->insert([
                    'id_peserta' => $peserta->id_peserta,
                    'id_pertanyaan_turnamen' => $questionId,
                    'id_jawaban_dipilih' => $answerId,
                    'is_correct' => $correct ? 1 : 0,
                    'answered_at' => $now,
                ]);
                
            }
            
            DB::table('pesertaturnamen')
                ->where('id_peserta', $peserta->id_peserta)
                ->update([
                    'status' => 'finished',
                    'waktu_submit' => $now,
                    'waktu_selesai' => $now,
                    'updated_at' => $now,
                ]);
        });
        
        // BARU hitung skor
        $score = TournamentScoringService::calculateParticipantScore(
            $peserta->id_peserta,
            $id
        );

        // masukkan bonus exp
        if ($score > 10) {
            DB::table('pesertaturnamen')
                ->join('turnamen', 'pesertaturnamen.id_turnamen', '=', 'turnamen.id_turnamen')
                ->where('pesertaturnamen.id_peserta', $peserta->id_peserta)
                ->update([
                    'pesertaturnamen.bonus_exp_didapat' => DB::raw('turnamen.bonus_exp'),
                ]);
        }

        Log::info("debug submitall s", [$score]);

        DB::table('pesertaturnamen')
            ->where('id_peserta', $peserta->id_peserta)
            ->update(['skor_akhir' => $score]);

        return response()->json([
            'success' => true,
            'skor_akhir' => $score
        ]);
    }


    public function ajaxLeaderboard($id)
    {
        $leaderboard = $this->leaderboardStatus($id); // method yang sudah ada

        return response()->json([
            'leaderboard' => $leaderboard,
        ]);
    }

    /**
     * AJAX: cek status turnamen (dipakai lobby SOLO & TIM)
     */
    public function ajaxStatus($id)
    {
        $turnamen = DB::table('turnamen')
            ->where('id_turnamen', $id)
            ->first();

        if (!$turnamen) {
            return response()->json([
                'status' => 'error',
                'message' => 'Turnamen tidak ditemukan'
            ], 404);
        }

        return response()->json([
            'id_turnamen' => $turnamen->id_turnamen,
            'status'      => $turnamen->status, // menunggu | berlangsung | selesai
            'mode'        => $turnamen->mode,
            'server_time' => now()->toIso8601String(),
            'start_time'  => $turnamen->start_time
                ? Carbon::parse($turnamen->start_time)->toIso8601String()
                : null,
            'end_time'    => $turnamen->end_time
                ? Carbon::parse($turnamen->end_time)->toIso8601String()
                : null,
            'redirect' => [
                'game'        => url("/tournament/start/{$turnamen->id_turnamen}"),
                'leaderboard' => url("/tournament/leaderboard/{$turnamen->id_turnamen}")
            ]
        ]);
    }


}