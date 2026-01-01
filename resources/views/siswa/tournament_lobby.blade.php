<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Lobi Turnamen | WarAcademy</title>
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;800&family=Black+Ops+One&display=swap"
            rel="stylesheet">
        <script src="https://cdn.tailwindcss.com"></script>
        <style>
            body {
                font-family: 'Poppins', sans-serif;
                background-image: url('./images/tournament.png');
                /* Pastikan path ini benar */
                background-size: cover;
                background-position: center;
                background-repeat: no-repeat;
                background-attachment: fixed;
            }
            .font-blackops {
                font-family: '"Black Ops One"', sans-serif;
            }
            /* [STYLE BARU UNTUK TIM] */
            .team-box {
                background: rgba(0, 0, 0, 0.4);
                border: 1px solid rgba(106, 168, 250, 0.3);
                backdrop-filter: blur(10px);
                border-radius: 0.75rem;
                padding: 1.25rem;
                margin-bottom: 1rem;
            }
            .team-slot {
                width: 80px;
                /* Lebar slot */
                height: 100px;
                /* Tinggi slot + nama */
                display: flex;
                flex-direction: column;
                align-items: center;
            }
            .slot-box {
                width: 80px;
                height: 80px;
                background: rgba(0, 0, 0, 0.3);
                border: 2px dashed rgba(106, 168, 250, 0.4);
                border-radius: 0.5rem;
                display: flex;
                align-items: center;
                justify-content: center;
                cursor: pointer;
                transition: all 0.2s;
                overflow: hidden;
                /* Untuk avatar */
            }
            .slot-box:hover {
                background: rgba(106, 168, 250, 0.2);
                border-color: rgba(106, 168, 250, 0.8);
            }
            .slot-box.occupied {
                background: rgba(255, 255, 255, 0.1);
                border: 2px solid rgba(106, 168, 250, 0.8);
                cursor: not-allowed;
            }
            .slot-box.is-me {
                border: 3px solid #38bdf8;
                box-shadow: 0 0 15px rgba(56, 189, 248, 0.7);
            }
            .slot-avatar {
                width: 100%;
                height: 100%;
                object-fit: cover;
            }
            .slot-name {
                width: 80px;
                text-align: center;
                font-size: 0.75rem;
                /* 12px */
                color: #e2e8f0;
                margin-top: 0.5rem;
                /* 8px */
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .slot-empty-icon {
                font-size: 2.5rem;
                /* 40px */
                color: rgba(106, 168, 250, 0.5);
                line-height: 1;
            }
            [x-cloak] { display: none !important; }
        </style>
</head>
<body class="relative font-poppins min-h-screen flex flex-col p-4 md:p-6 text-white overflow-y-auto">
        <div class="absolute inset-0 bg-gradient-to-b from-[#0f1b2e]/80 via-[#304863]/80 to-[#3b5875]/80 z-0 pointer-events-none"></div>
        {{-- ====================================================== --}}
        {{-- PENGECEKAN MODE DIMULAI DI SINI --}}
        {{-- ====================================================== --}}
        <script>
            window.lobbyData = {
                needsRegistration: @json($needs_registration),
                team: @json($team),
                maxMembers: {{ $maxMembers }},
                turnamenId: {{ $turnamen->id_turnamen }},
            };
        </script>
        @if($turnamen->mode === 'tim')
            {{-- =================================== --}}
            {{-- TAMPILAN LOBI MODE TIM --}}
            {{-- =================================== --}}
            <div x-data="teamLobbyController(window.lobbyData)"
            class="relative z-10 min-h-screen flex flex-col"
            x-init="init()">
                <header class="relative w-full text-center z-10 mb-8">
                    <h1
                        class="font-blackops text-2xl md:text-4xl font-extrabold bg-gradient-to-b from-[#dce6f2] via-[#a3d3fa] to-[#6aa8fa] bg-clip-text text-transparent drop-shadow-[0_0_15px_rgba(70,150,255,0.6)] mb-2">
                        {{ $turnamen->nama_turnamen }}
                    </h1>
                    <p class="text-lg text-cyan-300">Kode Room:
                        <strong class="font-bold text-2xl tracking-widest text-white">{{ $turnamen->kode_room }}</strong>
                    </p>
                    <div
                        class="mt-2 text-sm text-gray-200 bg-black/20 backdrop-blur-sm inline-block px-3 py-1 rounded-full border border-cyan-400/50">
                        Mode: <strong class="font-semibold text-white">Tim</strong>
                        <span class="mx-2">|</span>
                        Maks. Anggota per Tim: <strong class="font-semibold text-white">{{ $turnamen->max_team_members }}
                            orang</strong>
                        <span class="mx-2">|</span>
                        Total Tim: <strong
                            class="font-semibold text-white">{{ (int) ($turnamen->max_peserta / $turnamen->max_team_members) }}
                            tim</strong>
                    </div>
                </header>
                <main class="flex-1 flex items-center justify-center px-4">
                <div x-show="needsRegistration" x-cloak>
                    <div
                        class="w-full max-w-md bg-gradient-to-b from-[#0f223a]/90 to-[#162f4d]/90
                            backdrop-blur-md border border-cyan-400/40
                            rounded-2xl p-6 shadow-2xl">

                        <h2 class="text-2xl font-bold text-white text-center mb-6">
                            Daftarkan Tim
                        </h2>

                        <!-- Nama Tim -->
                        <input type="text"
                            x-model="teamName"
                            placeholder="Nama Tim"
                            class="w-full h-12 px-4 mb-4 rounded-lg
                                bg-black/40 border border-cyan-400/40
                                text-white placeholder-gray-400
                                focus:outline-none focus:ring-2 focus:ring-cyan-400">

                        <!-- Cari anggota -->
                        {{-- <input type="text"
                            x-model="search"
                            @input="searchUser"
                            placeholder="Cari username anggota"
                            class="w-full h-12 px-4 mb-3 rounded-lg
                                bg-black/40 border border-cyan-400/40
                                text-white placeholder-gray-400
                                focus:outline-none focus:ring-2 focus:ring-cyan-400"> --}}
                        <input
                            x-model.debounce.500ms="search"
                            placeholder="Cari username anggota"
                            class="w-full h-12 px-4 mb-3 rounded-lg
                                bg-black/40 border border-cyan-400/40
                                text-white placeholder-gray-400
                                focus:outline-none focus:ring-2 focus:ring-cyan-400">
                        {{-- <input
                            x-model="search"
                            @input="$nextTick(() => searchUser())"
                            
                        > --}}
                        <!-- Hasil pencarian -->
                        <div class="space-y-2 max-h-40 overflow-y-auto">
                            <template x-for="user in searchResults" :key="user.id">
                                <button @click="addMember(user)"
                                        class="w-full text-left px-3 py-2 rounded-lg
                                            bg-black/30 hover:bg-cyan-500/20
                                            transition">
                                    <span x-text="user.username"></span>
                                </button>
                            </template>
                        </div>

                        <!-- Anggota -->
                        <div class="mt-5">
                            <p class="text-sm text-gray-300 mb-2">Anggota Tim</p>

                            <template x-for="(member, idx) in selectedMembers" :key="member.id">
                                <div class="flex justify-between items-center
                                            bg-black/30 px-3 py-2 rounded-lg mb-2">
                                    <span x-text="member.username"></span>
                                    <button @click="removeMember(idx)"
                                            class="text-red-400 hover:text-red-500">
                                        ✕
                                    </button>
                                </div>
                            </template>
                        </div>

                        <!-- Button -->
                        <button @click="submitTeam"
                                :disabled="!canSubmit"
                                class="mt-6 w-full h-12 rounded-xl font-bold
                                    bg-gradient-to-r from-cyan-400 to-blue-500
                                    text-black disabled:opacity-40
                                    hover:scale-[1.02] transition">
                            Daftarkan Tim
                        </button>
                    </div>
                </div>

                <template x-if="!needsRegistration">
                    <div
                        class="w-full max-w-md bg-gradient-to-b from-[#0f223a]/90 to-[#162f4d]/90
                            backdrop-blur-md border border-cyan-400/40
                            rounded-2xl p-6 shadow-2xl text-center">

                        <h2 class="text-2xl font-bold text-white mb-4"
                            x-text="myTeam.name"></h2>

                        <p class="text-gray-300 mb-4">Anggota Tim</p>

                        <div class="space-y-2">
                            <template x-for="member in myTeam.members" :key="member.id">
                                <div class="bg-black/30 px-3 py-2 rounded-lg">
                                    <span x-text="member.username"></span>
                                    <template x-if="member.id === myTeam.leader_id">
                                        <span class="text-xs text-yellow-400 ml-1">(Ketua)</span>
                                    </template>
                                </div>
                            </template>
                        </div>

                        <p class="mt-6 text-cyan-300 animate-pulse">
                            Menunggu guru memulai turnamen…
                        </p>
                    </div>
                </template>
                </main>

            </div>
        @else
            {{-- =================================== --}}
            {{-- TAMPILAN LOBI MODE SOLO --}}
            {{-- =================================== --}}
            <div x-data="soloLobbyController(
                                '{{ $turnamen->kode_room }}',
                                {{ json_encode($initialParticipants) }}
                            )">
                <header class="relative w-full text-center z-10 mb-6">
                    <h1 class="font-blackops text-2xl md:text-4xl font-extrabold bg-gradient-to-b 
                            from-[#dce6f2] via-[#a3d3fa] to-[#6aa8fa] bg-clip-text text-transparent 
                            drop-shadow-[0_0_15px_rgba(70,150,255,0.6)] mb-2">
                            {{ $turnamen->nama_turnamen }}
                    </h1>
                    <p class="text-lg text-cyan-300">Kode Room:
                        <strong class="font-bold text-2xl tracking-widest text-white">{{ $turnamen->kode_room }}</strong>
                </p>
                    <div
                        class="mt-2 text-sm text-gray-200 bg-black/20 backdrop-blur-sm inline-block px-3 py-1 rounded-full border border-cyan-400/50">
                        Mode: <strong class="font-semibold text-white">Solo (Individu)</strong>
                </div>
            </header>
                <main class="flex-1 relative flex flex-col justify-center items-center z-10 w-full pb-6">
                    <div class="w-full max-w-md text-center mb-8">
                        <div class="bg-white/10 border border-[#6aa8fa]/50 rounded-xl p-6 shadow-xl backdrop-blur-md">
                            <h2 class="text-2xl font-bold text-white mb-3">menunggu Guru Memulai...</h2>
                            <p class="text-gray-300">Tetap di halaman ini. Permainan akan dimulai secara otomatis.</p>
                            <svg class="animate-spin h-8 w-8 text-cyan-400 mx-auto mt-4" xmlns="http://www.w3.org/2000/svg"
                                fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4">
                                </circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                </path>
                        </svg>
                    </div>
                </div>
                    <div class="text-center mb-6">
                        <p class="text-gray-300 mb-4" id="participantCount"
                            x-text="`${participants.length} / {{ $turnamen->max_peserta }} Peserta Telah Bergabung`"></p>
                        <div class="grid grid-cols-4 sm:grid-cols-6 md:grid-cols-8 gap-4 justify-center max-w-2xl mx-auto"
                            id="participantsContainer">
                            <template x-if="participants.length === 0">
                                <p class="col-span-4 text-gray-400">Belum ada peserta yang bergabung.</p>
                        </template>
                            <template x-for="p in participants" :key="p.username">
                                <div class="flex flex-col items-center w-20">
                                    <div
                                        class="w-20 h-20 rounded-full border-2 border-cyan-400 flex items-center justify-center overflow-hidden bg-gray-800">
                                        <img :src="'./avatars/' + (p.avatar_url ?? 'cat.png')" :alt="p.username" class="w-full h-full object-cover">
                                </div>
                                    <p class="text-sm text-gray-300 mt-2 truncate w-full text-center" x-text="p.username"></p>
                            </div>
                        </template>
                    </div>
                </div>
            </main>
        </div>
        @endif
        <footer class="relative z-10 text-center text-gray-400 text-sm mt-6">
            © {{ date('Y') }} WarAcademy.
        </footer>
        <script>
            // ===============================
            // Controller untuk Lobi SOLO
            // ===============================
            function soloLobbyController(roomCode, initialParticipants) {
                return {
                    participants: initialParticipants,
                    pollInterval: null,
                    pollUrl: null,

                    init() {
                        this.pollUrl = '{{ route("tournament.lobby.status", ["kode" => $turnamen->kode_room]) }}';
                        this.pollInterval = setInterval(() => this.pollStatus(), 3000);
                    },

                    destroy() {
                        clearInterval(this.pollInterval);
                    },

                    async pollStatus() {
                        try {
                            const res = await fetch(this.pollUrl);
                            const data = await res.json();
                            console.log(data.status);
                            
                            if (data.status === 'berlangsung') {

                                const server = new Date(data.server_time).getTime();
                                const start  = new Date(data.start_time).getTime();

                                if (server < start) {
                                    const diff = Math.floor((start - server) / 1000);
                                    console.log("Countdown:", diff);

                                    setTimeout(() => {
                                        window.location.href = data.redirect_url;
                                    }, diff * 1000);

                                    clearInterval(this.pollInterval);
                                    return;
                                }

                                window.location.href = data.redirect_url;
                                return;
                            }

                            if (data.participants) {
                                this.participants = data.participants;
                            }
                        } catch (e) {
                            console.error('Polling error:', e);
                        }
                    }
                };
            }

            // ===============================
            // Controller untuk Lobi TIM
            // ===============================
            function teamLobbyController(data) {
                console.log(data);
                
                return {
                    // ===== STATE DARI BACKEND =====
                    needsRegistration: data.needsRegistration,
                    myTeam: data.team,
                    maxMembers: data.maxMembers,
                    turnamenId: data.turnamenId,

                    // ===== STATE FORM =====
                    teamName: '',
                    search: '',
                    searchResults: [],
                    selectedMembers: [],
                    
                    init() {
                        console.log('Alpine init jalan');
                        console.log('turnamenId:', this.turnamenId);
                        this.startPolling();

                        this.$watch('search', value => {
                            if (!value.trim()) {
                                this.searchResults = [];
                                return;
                            }
                            this.searchUser();
                        });

                    },
                    // ===== POLLING STATUS TURNAMEN =====
                    startPolling() {
                        this.pollInterval = setInterval(async () => {
                            try {
                                const res = await fetch(
                                    `/tournament/ajax-status/${this.turnamenId}`
                                );
                                const data = await res.json();

                                if (data.status === 'berlangsung') {
                                    clearInterval(this.pollInterval);
                                    window.location.href = `/tournament/start/${this.turnamenId}`;
                                }

                                if (data.status === 'selesai') {
                                    clearInterval(this.pollInterval);
                                    window.location.href = `/tournament/leaderboard/${this.turnamenId}`;
                                }

                            } catch (e) {
                                console.error('Polling error:', e);
                            }
                        }, 3000);
                    },
                    
                    // ===== COMPUTED =====
                    get canSubmit() {
                        return this.teamName.trim().length > 0 &&
                            (this.selectedMembers.length + 1) >= 2 &&
                            (this.selectedMembers.length + 1) <= this.maxMembers;
                    },

                    // ===== METHODS =====
                    async searchUser() {
                        if (!this.search.trim()) {
                            this.searchResults = [];
                            return;
                        }
                        
                        
                        const res = await fetch(
                            `/api/tournament/${this.turnamenId}/search-user?q=${encodeURIComponent(this.search)}`
                        );
                        this.searchResults = await res.json();
                        console.log(`search user: ${this.searchResults}`);
                        
                    },

                    addMember(user) {
                        if (this.selectedMembers.find(u => u.id === user.id)) return;
                        if (this.selectedMembers.length + 1 >= this.maxMembers) return;
                        this.selectedMembers.push(user);
                    },

                    removeMember(index) {
                        this.selectedMembers.splice(index, 1);
                    },

                    async submitTeam() {
                        const res = await fetch(`/tournament/${this.turnamenId}/register-team`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document
                                    .querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify({
                                name: this.teamName,
                                members: this.selectedMembers.map(u => u.id)
                            })
                        });

                        if (!res.ok) {
                            alert(res.json());
                            return;
                        }

                        location.reload();
                    }
                };
            }

        </script>
        <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>

</body>
</html>