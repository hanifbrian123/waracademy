<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class TournamentScoringService
{
    /**
     * Hitung skor untuk satu peserta (bisa peserta tim atau solo)
     * Menggunakan formula:
     * base_score = correct * 10
     * accuracy_bonus = (correct/answered) * 20
     * speed_bonus = (remaining_time / total_time) * 20
     *
     * @param int $id_peserta  -- id_peserta dari tabel pesertaturnamen
     * @param int $id_turnamen
     * @return float
     */
    public static function calculateParticipantScore(int $id_peserta, int $id_turnamen): float
    {
        // =========================
        // Ambil agregat jawaban
        // =========================
        $agg = DB::table('turnamen_jawaban_peserta')
            ->where('id_peserta', $id_peserta)
            ->selectRaw('
                COUNT(*) as answered,
                SUM(is_correct) as correct,
                MAX(answered_at) as last_answered
            ')
            ->first();

        $answered = (int) ($agg->answered ?? 0);
        $correct  = (int) ($agg->correct ?? 0);

        // =========================
        // Base score
        // =========================
        $baseScore = $correct * 10;

        // =========================
        // Accuracy bonus
        // =========================
        $accuracyBonus = 0.0;
        if ($answered > 0) {
            $accuracyBonus = ($correct / $answered) * 20;
        }

        // =========================
        // Speed bonus (PAKAI start_time & end_time)
        // =========================
        $speedBonus = 0.0;

        $turnamen = DB::table('turnamen')
            ->where('id_turnamen', $id_turnamen)
            ->select('start_time', 'end_time')
            ->first();

        if (
            $turnamen &&
            $turnamen->start_time &&
            $turnamen->end_time &&
            $agg->last_answered
        ) {
            $start = Carbon::parse($turnamen->start_time);
            $end   = Carbon::parse($turnamen->end_time);
            $last  = Carbon::parse($agg->last_answered);

            $totalSeconds = max(1, $start->diffInSeconds($end));
            $remainingSeconds = max(0, $end->diffInSeconds($last));

            $remainingRatio = $remainingSeconds / $totalSeconds;
            $speedBonus = $remainingRatio * 20;
        }

        // =========================
        // Total score
        // =========================
        $total = $baseScore + $accuracyBonus + $speedBonus;

        return round($total, 2);
    }


    /**
     * Hitung skor tim: rata-rata skor anggota (jika peserta adalah tim,
     * skor anggota diambil dari jawaban per penguna -> mapping via tim_anggota)
     */
    public static function calculateTeamScore(int $id_tim, int $id_turnamen): float
    {
        // ambil anggota tim
        $anggota = DB::table('tim_anggota')->where('id_tim', $id_tim)->pluck('id_pengguna')->toArray();
        if (empty($anggota)) {
            // jika tidak ada anggota, fallback ke 0
            return 0.0;
        }
        // Pertama: coba ambil row peserta yang mewakili tim (biasanya dibuat saat startTournament)
        $part = DB::table('pesertaturnamen')
            ->where('id_turnamen', $id_turnamen)
            ->where('id_tim', $id_tim)
            ->first();

        if ($part && isset($part->id_peserta)) {
            // Jika ada peserta yang mewakili tim, hitung skor berdasarkan jawaban pada peserta tersebut
            return self::calculateParticipantScore((int)$part->id_peserta, $id_turnamen);
        }

        // Jika tidak ada peserta tim (mis. struktur menyimpan jawaban per-user), fallback: hitung rata-rata skor peserta per anggota
        $scores = [];
        foreach ($anggota as $u) {
            // cari pesertaturnamen untuk setiap anggota (id_pengguna)
            $p = DB::table('pesertaturnamen')
                ->where('id_turnamen', $id_turnamen)
                ->where('id_pengguna', $u)
                ->first();

            if ($p && isset($p->id_peserta)) {
                $scores[] = self::calculateParticipantScore((int)$p->id_peserta, $id_turnamen);
            }
        }

        if (empty($scores)) return 0.0;
        $avg = array_sum($scores) / count($scores);
        return round($avg, 2);
    }
}
