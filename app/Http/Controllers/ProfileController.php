<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Models\Pengguna;
use App\Models\ProgresLevelUser;
use App\Models\Level;
use App\Models\PesertaTurnamen;

class ProfileController extends Controller
{
    public function index($idPengguna)
    {
        /** @var Pengguna $user */

        $user = \App\Models\Pengguna::findOrFail($idPengguna);

        if (!$user) {
            return redirect()->route('login');
        }

        $id = $user->id_pengguna;

        // EXP dari Level (tabel progresslevel pengguna)
        $expFromProgres = ProgresLevelUser::where('id_pengguna', $id)->sum('exp');

        // EXP dari Turnamen SOLO (anggota_tim_turnamen, diambil dari: tim_turnaman->pesertaturnamen)
        $expFromTournamentSolo = DB::table('pesertaturnamen')
        ->join('turnamen', 'pesertaturnamen.id_turnamen', '=', 'turnamen.id_turnamen')
        ->where('pesertaturnamen.id_pengguna', $id)
        ->where('turnamen.mode', 'solo')
        ->sum('pesertaturnamen.bonus_exp_didapat');
        
        // EXP dari Turnamen TIM (melalui anggota_tim_turnamen, diambil dari: tim_turnaman->pesertaturnamen)
        $expFromTournamentTim = DB::table('anggota_tim_turnamen as att')
        ->join('tim_turnamen as tt', 'att.id_tim', '=', 'tt.id_tim')
        ->join('pesertaturnamen as pt', function ($join) {
            $join->on('pt.team_id', '=', 'tt.id_tim');
        })
        ->join('turnamen as t', 'pt.id_turnamen', '=', 't.id_turnamen')
        ->where('att.id_pengguna', $id)
        ->where('t.mode', 'tim')
        ->sum('pt.bonus_exp_didapat');

        $totalExp = (int) $expFromProgres + (int) $expFromTournamentTim + (int) $expFromTournamentSolo;

        // Total bintang: ambil max bintang per level lalu jumlahkan
        $bintangPerLevel = DB::table('progreslevelpengguna')
            ->where('id_pengguna', $id)
            ->select(DB::raw('MAX(bintang) as b'))
            ->groupBy('id_level')
            ->pluck('b');

        $totalBintang = $bintangPerLevel->sum();

        $jumlahLevel = Level::count();
        $maxBintangPossible = $jumlahLevel * 3; // asumsi max 3 bintang per level

        // Riwayat level (ambil data progres per level)
        $riwayatLevel = ProgresLevelUser::with('level')
            ->where('id_pengguna', $id)
            ->orderBy('id_level')
            ->get();


        // riwayat turnamen
        $riwayatSolo = DB::table('pesertaturnamen as pt')
            ->join('turnamen as t', 'pt.id_turnamen', '=', 't.id_turnamen')
            ->where('pt.id_pengguna', $id)
            ->where('t.mode', 'solo')
            ->select([
                'pt.id_peserta',
                'pt.id_turnamen',
                'pt.skor_akhir',
                'pt.bonus_exp_didapat',
                'pt.updated_at',
                DB::raw('NULL as team_id'),
                DB::raw("'solo' as mode"),
                't.nama_turnamen',
            ]);

        $riwayatTim = DB::table('anggota_tim_turnamen as att')
        ->join('tim_turnamen as tt', 'att.id_tim', '=', 'tt.id_tim')
        ->join('pesertaturnamen as pt', 'pt.team_id', '=', 'tt.id_tim')
        ->join('turnamen as t', 'pt.id_turnamen', '=', 't.id_turnamen')
        ->where('att.id_pengguna', $id)
        ->where('t.mode', 'tim')
        ->select([
            'pt.id_peserta',
            'pt.id_turnamen',
            'pt.skor_akhir',
            'pt.bonus_exp_didapat',
            'pt.updated_at',
            'tt.id_tim as team_id',
            DB::raw("'tim' as mode"),
            't.nama_turnamen',
        ]);

        $riwayatTurnamen = $riwayatSolo
            ->unionAll($riwayatTim)
            ->orderByDesc('updated_at')
            ->get();

        foreach ($riwayatTurnamen as $rt) {

            $participantsOrdered = DB::table('pesertaturnamen')
                ->where('id_turnamen', $rt->id_turnamen)
                ->orderByDesc('skor_akhir')
                ->orderBy('updated_at', 'asc')
                ->pluck('id_peserta')
                ->toArray();

            $pos = array_search($rt->id_peserta, $participantsOrdered, true);

            $rt->peringkat = $pos === false ? null : $pos + 1;
            $rt->total_participants = count($participantsOrdered);
            $rt->bonus_exp_didapat = $rt->bonus_exp_didapat ?? 0;
        }


        $jumlahTurnamen = $riwayatTurnamen->count();


        // Daftar avatar statis (sesuaikan dengan file di public/avatars)
        $availableAvatars = [
            'cat.png','dog.png','fox.png','lion.png','owl.png','panda.png'
        ];

        session(['pengguna_id' => $id]);
        // dd(session('pengguna_id'));
        return view('profil', compact(
            'user', 'totalExp', 'totalBintang', 'maxBintangPossible',
            'riwayatLevel', 'riwayatTurnamen', 'jumlahTurnamen', 'availableAvatars'
        ));
    }
    public function update(Request $request, $id)
    {
        // $id = session('id_pengguna');
        $user = Pengguna::find($id);

        if (!$user) {
            return redirect()->route('login');
        }

        $rules = [
            'username' => [
                'required', 'string', 'max:50',
                Rule::unique('pengguna', 'username')->ignore($id, 'id_pengguna')
            ],
            'deskripsi_profil' => ['nullable', 'string', 'max:1000'],
            'avatar_url' => ['nullable', Rule::in(['cat.png','dog.png','fox.png','lion.png','owl.png','panda.png'])],
        ];

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $user->username = $request->input('username');
        $user->deskripsi_profil = $request->input('deskripsi_profil');
        if ($request->filled('avatar_url')) {
            $user->avatar_url = $request->input('avatar_url');
        }

        $user->save();

       
        session(['id_pengguna' => $user->id_pengguna]);
        session(['pengguna_username' => $user->username]);

        return redirect()->route('profil', session('pengguna_id'))->with('success', 'Profil berhasil diperbarui.');
    }

}
