<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use App\Models\Pengguna;

class UserExpService
{
    public static function calculate(int $userId): array
    {
        $user = Pengguna::findOrFail($userId);

        // EXP dari progres level
        $expFromProgres = DB::table('progreslevelpengguna')
            ->where('id_pengguna', $userId)
            ->sum('exp');

        // EXP dari turnamen (solo + tim)
        $expFromTournament = DB::table('pesertaturnamen')
            ->where('id_pengguna', $userId)
            ->sum('bonus_exp_didapat');

        // EXP dasar user
        $expFromUser = $user->total_exp ?? 0;

        // Total
        $totalExp = (int)$expFromUser
            + (int)$expFromProgres
            + (int)$expFromTournament;

        // Bintang
        $bintang = DB::table('progreslevelpengguna')
            ->where('id_pengguna', $userId)
            ->sum('bintang');

        return [
            'total_exp' => $totalExp,
            'exp_from_progres' => $expFromProgres,
            'exp_from_tournament' => $expFromTournament,
            'exp_from_user' => $expFromUser,
            'bintang' => (int)$bintang,
        ];
    }
}
