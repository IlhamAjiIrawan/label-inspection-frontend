@extends('layouts.app')

@section('title', 'Dashboard Stasiun Kerja — Label Inspection')

@section('content')
<nav class="sticky top-0 z-50 bg-[#F8F9FA] border-b border-[#6C757D]/20">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2">
                <img src="{{ asset('images/logo1.png') }}" alt="Label Inspection logo"
                     width="159" height="36" class="h-9 w-auto" />
            </a>

            <div class="hidden md:flex items-center gap-8 text-sm font-medium text-[#6C757D]">
                <a href="{{ route('dashboard') }}" class="text-[#0284C7] font-semibold">Dashboard</a>
                <a href="{{ route('reference') }}" class="hover:text-[#0284C7] transition">Reference</a>
                <a href="{{ route('check') }}" class="hover:text-[#0284C7] transition">Check Label</a>
                <a id="nav-users-link" href="{{ route('users') }}" class="hidden admin-only hover:text-[#0284C7] transition">Users</a>
            </div>

            <div class="flex items-center gap-3">
                <div id="user-panel" class="hidden sm:flex items-center gap-3">
                    <div class="text-right hidden md:block">
                        <div class="flex items-center justify-end gap-1.5">
                            <p id="user-name" class="text-sm font-semibold leading-none text-[#212529]"></p>
                            <span id="user-role-badge" class="hidden px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider"></span>
                        </div>
                        <p id="user-nik" class="text-xs leading-none text-[#6C757D] tabular-nums mt-1"></p>
                    </div>
                    <span id="user-initial" class="hidden sm:inline-flex size-8 items-center justify-center rounded-full bg-[#0284C7] text-white text-sm font-bold"></span>
                </div>
                <button id="logout-btn" class="px-4 py-2 rounded-xl border border-[#6C757D]/40 text-[#212529] text-sm font-semibold hover:bg-[#E9ECEF] transition disabled:opacity-60 disabled:cursor-not-allowed">
                    Logout
                </button>
            </div>
        </div>
    </div>
</nav>

<main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 md:py-10 space-y-7">
    <!-- Station Console Header -->
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 pb-6 border-b border-[#6C757D]/20">
        <div>
            <p class="text-xs font-semibold text-[#6C757D]">Apparel One Indonesia &bull; Lini Quality Control</p>
            <h1 class="text-2xl sm:text-3xl font-bold text-[#212529] mt-0.5">Stasiun Kerja Inspeksi Label</h1>
            <p class="text-xs sm:text-sm text-[#6C757D] mt-1">Pemeriksaan otomatis kesesuaian label produksi terhadap standar acuan master.</p>
        </div>
        <div class="flex items-center gap-3 self-start sm:self-auto">
            <div class="text-left sm:text-right">
                <p id="today-date" class="text-xs font-semibold text-[#212529] tabular-nums">-</p>
                <p class="text-[11px] text-[#6C757D]">Shift Aktif</p>
            </div>
            <button type="button" id="btn-refresh-dash" title="Segarkan status stasiun" aria-label="Segarkan status stasiun"
                    class="size-9 rounded-lg border border-[#6C757D]/30 bg-white hover:bg-[#E9ECEF] text-[#212529] transition flex items-center justify-center shrink-0 shadow-sm">
                <svg id="dash-refresh-icon" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                </svg>
            </button>
        </div>
    </div>

    <!-- Active Production Standard Console -->
    <div id="active-ref-container">
        <!-- Ready State: Active Reference Loaded -->
        <div id="active-ref-card" class="bg-white rounded-xl border border-[#6C757D]/25 p-5 sm:p-6 shadow-sm flex flex-col md:flex-row md:items-center md:justify-between gap-5 transition">
            <div class="space-y-2">
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <span class="size-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        Acuan Aktif di Lini
                    </span>
                    <span id="active-ref-template" class="text-xs font-mono text-[#6C757D]">Template -</span>
                </div>
                <div>
                    <h2 class="text-lg sm:text-xl font-bold text-[#212529] leading-tight" id="active-ref-title">
                        Memeriksa status acuan...
                    </h2>
                    <div class="mt-1.5 flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-[#6C757D]" id="active-ref-pills">
                        <span>Nama template: <strong class="text-[#212529]" id="active-ref-buyer">-</strong></span>
                        <span>Sisi label: <strong class="text-[#212529]" id="active-ref-style">-</strong></span>
                        <span id="active-ref-item" class="hidden"></span>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2.5 shrink-0 self-start md:self-center pt-2 md:pt-0 border-t md:border-t-0 border-[#6C757D]/15 w-full md:w-auto">
                <a href="{{ route('reference') }}"
                   class="px-4 py-2.5 rounded-lg border border-[#6C757D]/30 text-xs font-semibold text-[#212529] hover:bg-[#E9ECEF] transition text-center flex-1 md:flex-none">
                    Ganti Acuan
                </a>
                <a href="{{ route('check') }}"
                   class="px-5 py-2.5 rounded-lg bg-[#0284C7] text-white text-xs font-semibold hover:bg-[#0369A1] transition shadow-sm text-center flex-1 md:flex-none">
                    Mulai Pemeriksaan
                </a>
            </div>
        </div>

        <!-- Warning State: No Active Reference Loaded -->
        <div id="no-active-ref-card" class="hidden bg-amber-50/70 rounded-xl border border-amber-200 p-5 sm:p-6 shadow-sm flex flex-col md:flex-row md:items-center md:justify-between gap-5 transition">
            <div class="space-y-1">
                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-semibold bg-amber-100 text-amber-800 border border-amber-300">
                    Stasiun Menunggu Acuan
                </span>
                <h2 class="text-base sm:text-lg font-bold text-[#212529]">
                    Belum Ada Master Acuan yang Aktif
                </h2>
                <p class="text-xs text-[#6C757D]">
                    Pilih salah satu master label acuan standar dari pustaka sebelum memulai pemindaian di stasiun kerja ini.
                </p>
            </div>

            <div class="shrink-0 self-start md:self-center">
                <a href="{{ route('reference') }}"
                   class="px-4 py-2.5 rounded-lg bg-amber-700 text-white text-xs font-semibold hover:bg-amber-800 transition shadow-sm inline-block">
                    Pilih Master Acuan
                </a>
            </div>
        </div>
    </div>

    <!-- AI Model Engine & Multi-Model Selector (Zero-Restart Dynamic Switching) -->
    <div id="ai-model-card" class="bg-white rounded-xl border border-[#6C757D]/25 p-5 sm:p-6 shadow-sm space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-[#6C757D]/15">
            <div class="flex items-center gap-2.5">
                <div class="size-8 rounded-lg bg-sky-50 text-[#0284C7] flex items-center justify-center shrink-0 border border-sky-200">
                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                    </svg>
                </div>
                <div>
                    <h2 class="text-sm sm:text-base font-bold text-[#212529]">Konfigurasi Mesin AI &amp; Multi-Model OCR</h2>
                    <p class="text-xs text-[#6C757D]">Ganti model OCR dan similarity secara dinamis tanpa perlu edit .env atau restart server.</p>
                </div>
            </div>
            <!-- Active Model Badge -->
            <div class="flex items-center gap-2 self-start sm:self-center">
                <span id="active-model-badge" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <span class="size-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span id="active-model-text">Memuat model...</span>
                </span>
            </div>
        </div>

        <form id="ai-model-form" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            <!-- OCR Profile -->
            <div class="md:col-span-6 space-y-1.5">
                <label for="select-ocr-profile" class="block text-xs font-semibold text-[#212529]">
                    Model OCR (Ekstraksi Teks Label)
                </label>
                <select id="select-ocr-profile" class="w-full text-xs rounded-lg border border-[#6C757D]/30 bg-white px-3 py-2.5 text-[#212529] focus:outline-none focus:ring-2 focus:ring-[#0284C7] focus:border-transparent transition">
                    <option value="" disabled selected>Memuat pilihan OCR...</option>
                </select>
                <p id="ocr-profile-desc" class="text-[11px] text-[#6C757D] leading-tight">-</p>
            </div>

            <!-- Similarity Profile -->
            <div class="md:col-span-4 space-y-1.5">
                <label for="select-compare-profile" class="block text-xs font-semibold text-[#212529]">
                    Mesin Pencocokan (Similarity)
                </label>
                <select id="select-compare-profile" class="w-full text-xs rounded-lg border border-[#6C757D]/30 bg-white px-3 py-2.5 text-[#212529] focus:outline-none focus:ring-2 focus:ring-[#0284C7] focus:border-transparent transition">
                    <option value="" disabled selected>Memuat pilihan Similarity...</option>
                </select>
                <p id="compare-profile-desc" class="text-[11px] text-[#6C757D] leading-tight">-</p>
            </div>

            <!-- Apply Button -->
            <div class="md:col-span-2">
                <button type="submit" id="btn-apply-model" class="w-full px-4 py-2.5 rounded-lg bg-[#0284C7] text-white text-xs font-semibold hover:bg-[#0369A1] transition shadow-sm flex items-center justify-center gap-1.5 disabled:opacity-50 disabled:cursor-not-allowed">
                    <span id="btn-apply-text">Terapkan</span>
                    <svg id="btn-apply-spinner" class="hidden size-3.5 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                </button>
            </div>
        </form>

        <!-- Status Toast / Alert -->
        <div id="model-status-alert" class="hidden text-xs px-3.5 py-2.5 rounded-lg border transition"></div>
    </div>

    <!-- Shift Performance Counters (Integrated Ribbon) -->
    <div class="bg-white border border-[#6C757D]/25 rounded-xl divide-y sm:divide-y-0 sm:divide-x divide-[#6C757D]/15 grid grid-cols-2 sm:grid-cols-4 shadow-sm">
        <div class="p-4 sm:p-5">
            <p class="text-xs text-[#6C757D]">Pemeriksaan Shift</p>
            <p class="text-2xl font-bold text-[#212529] tabular-nums mt-0.5" id="stat-today-total">0</p>
            <p class="text-[11px] text-[#6C757D] mt-0.5">Total batch hari ini</p>
        </div>
        <div class="p-4 sm:p-5">
            <p class="text-xs text-[#6C757D]">Lulus (PASS)</p>
            <p class="text-2xl font-bold text-emerald-600 tabular-nums mt-0.5" id="stat-today-pass">0</p>
            <p class="text-[11px] text-emerald-700 mt-0.5 font-medium" id="stat-today-rate">0% kelulusan</p>
        </div>
        <div class="p-4 sm:p-5">
            <p class="text-xs text-[#6C757D]">Ditolak (FAIL)</p>
            <p class="text-2xl font-bold text-[#E04438] tabular-nums mt-0.5" id="stat-today-fail">0</p>
            <p class="text-[11px] text-[#6C757D] mt-0.5">Penyimpangan terdeteksi</p>
        </div>
        <div class="p-4 sm:p-5">
            <p class="text-xs text-[#6C757D]">Pustaka Master</p>
            <p class="text-2xl font-bold text-[#212529] tabular-nums mt-0.5" id="stat-total-refs">0</p>
            <p class="text-[11px] text-[#6C757D] mt-0.5">Acuan terdaftar</p>
        </div>
    </div>

    <!-- Workstation Modules (Functional Station Launchers) -->
    <div id="main-nav-grid" class="grid gap-5 grid-cols-1 md:grid-cols-2">
        <!-- Module 1: Checking Workstation -->
        <a href="{{ route('check') }}"
           class="group bg-white rounded-xl border border-[#6C757D]/25 p-6 hover:border-[#0284C7] transition shadow-sm flex flex-col justify-between">
            <div>
                <p class="text-[11px] font-semibold text-[#0284C7]">Pemeriksaan Lapangan</p>
                <h3 class="text-lg font-bold text-[#212529] group-hover:text-[#0284C7] transition mt-1">
                    Checking Label
                </h3>
                <p class="text-xs text-[#6C757D] mt-2 leading-relaxed">
                    Stasiun pemindaian kamera multi-slot langsung untuk memverifikasi teks dan layout label produksi terhadap acuan standar.
                </p>
            </div>
            <div class="mt-6 pt-4 border-t border-[#6C757D]/15 flex items-center justify-between text-xs font-semibold">
                <span class="text-[#6C757D]">Kamera Multi-Slot</span>
                <span class="text-[#0284C7] group-hover:underline">Buka Stasiun Pemeriksaan</span>
            </div>
        </a>

        <!-- Module 2: Reference Library -->
        <a href="{{ route('reference') }}"
           class="group bg-white rounded-xl border border-[#6C757D]/25 p-6 hover:border-[#6C757D]/50 transition shadow-sm flex flex-col justify-between">
            <div>
                <p class="text-[11px] font-semibold text-[#6C757D]">Database Ground Truth</p>
                <h3 class="text-lg font-bold text-[#212529] group-hover:text-[#0284C7] transition mt-1">
                    Reference Library
                </h3>
                <p class="text-xs text-[#6C757D] mt-2 leading-relaxed">
                    Koleksi acuan standar resmi (original), parameter template, toleransi, dan pemilihan acuan yang akan diterapkan pada lini.
                </p>
            </div>
            <div class="mt-6 pt-4 border-t border-[#6C757D]/15 flex items-center justify-between text-xs font-semibold">
                <span class="text-[#6C757D]">Master Acuan</span>
                <span class="text-[#212529] group-hover:text-[#0284C7]">Buka Pustaka Acuan</span>
            </div>
        </a>

        <!-- Module 3: Admin Only -->
        <a id="user-mgmt-card" href="{{ route('users') }}"
           class="hidden admin-only group bg-white rounded-xl border border-[#6C757D]/25 p-6 hover:border-amber-500 transition shadow-sm flex flex-col justify-between">
            <div>
                <p class="text-[11px] font-semibold text-amber-700">Supervisor &amp; Sistem</p>
                <h3 class="text-lg font-bold text-[#212529] group-hover:text-amber-700 transition mt-1">
                    Manajemen User &amp; Storage
                </h3>
                <p class="text-xs text-[#6C757D] mt-2 leading-relaxed">
                    Pengelolaan karyawan QC, otorisasi login NIK, serta pemantauan dan pembersihan retensi kapasitas penyimpanan gambar.
                </p>
            </div>
            <div class="mt-6 pt-4 border-t border-[#6C757D]/15 flex items-center justify-between text-xs font-semibold">
                <span class="text-[#6C757D]">Kontrol Admin</span>
                <span class="text-amber-700 group-hover:underline">Buka Panel Admin</span>
            </div>
        </a>
    </div>

    <!-- Live Shift Inspection Log -->
    <div class="bg-white rounded-xl border border-[#6C757D]/25 shadow-sm overflow-hidden">
        <div class="p-5 border-b border-[#6C757D]/15 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-bold text-[#212529]">Log Pemeriksaan Shift Ini</h2>
                <p class="text-xs text-[#6C757D]">Sesi verifikasi label terbaru pada stasiun kerja ini.</p>
            </div>
            <a href="{{ route('check') }}" class="text-xs font-semibold text-[#0284C7] hover:underline">
                Buka Layar Penuh Check
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[#6C757D]/15 text-left text-xs">
                <thead class="bg-[#F8F9FA] text-[#6C757D] font-semibold uppercase tracking-wider text-[11px]">
                    <tr>
                        <th scope="col" class="px-5 py-3">Waktu</th>
                        <th scope="col" class="px-5 py-3">Kode Sesi</th>
                        <th scope="col" class="px-5 py-3">Acuan Label</th>
                        <th scope="col" class="px-5 py-3 text-center">Jumlah</th>
                        <th scope="col" class="px-5 py-3">Status Vonis</th>
                        <th scope="col" class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="recent-table-body" class="divide-y divide-[#6C757D]/10 text-[#212529]">
                    <tr>
                        <td colspan="6" class="px-5 py-8 text-center text-[#6C757D]">
                            Memuat log shift...
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</main>
@endsection

@push('scripts')
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
<script src="{{ asset('js/dashboard.js') }}?v={{ filemtime(public_path('js/dashboard.js')) }}"></script>
@endpush
