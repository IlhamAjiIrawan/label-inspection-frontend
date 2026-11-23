@extends('layouts.app')

@section('title', 'Manajemen User — Label Inspection')

@section('content')
<nav class="sticky top-0 z-50 bg-[#F8F9FA] border-b border-[#6C757D]/20">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2">
                <img src="{{ asset('images/logo1.png') }}" alt="Label Inspection logo"
                     width="159" height="36" class="h-9 w-auto" />
            </a>

            <div class="hidden md:flex items-center gap-8 text-sm font-medium text-[#6C757D]">
                <a href="{{ route('dashboard') }}" class="hover:text-[#0284C7] transition">Dashboard</a>
                <a href="{{ route('reference') }}" class="hover:text-[#0284C7] transition">Reference</a>
                <a href="{{ route('check') }}" class="hover:text-[#0284C7] transition">Check Label</a>
                <a href="{{ route('users') }}" class="text-[#0284C7] font-semibold">Users</a>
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

<main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10 md:py-14">
    <!-- Top Header: Title, Subtitle, & Primary Action -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl md:text-3xl font-bold text-[#212529]">Manajemen User</h1>
            </div>
            <p class="mt-1 text-sm text-[#6C757D]">Kelola data karyawan Quality Control, hak akses peran sistem, dan kontrol izin login.</p>
        </div>
        <div class="flex items-center gap-3">
            <button id="btn-add-user" type="button"
                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#0284C7] text-white text-sm font-semibold transition shadow-sm hover:bg-[#0369A1] focus:outline-none focus:ring-2 focus:ring-[#0284C7]">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                </svg>
                Tambah Karyawan
            </button>
        </div>
    </div>

    <!-- Floating / Top Toast Notification -->
    <div id="toast-banner" class="hidden fixed top-20 right-4 sm:right-8 z-[110] max-w-md bg-[#212529] text-white rounded-2xl shadow-xl border border-white/10 px-5 py-3.5 flex items-center justify-between gap-3 transition-all">
        <div class="flex items-center gap-3 min-w-0">
            <span id="toast-icon" class="shrink-0"></span>
            <span id="toast-message" class="text-sm font-medium leading-snug truncate"></span>
        </div>
        <button type="button" id="toast-close" class="text-white/60 hover:text-white text-lg font-bold p-1 leading-none shrink-0">&times;</button>
    </div>

    <!-- KPI / Operational Summary Stats Cards -->
    <div class="mt-8 grid grid-cols-2 md:grid-cols-4 gap-4">
        <!-- Stat: Total Karyawan -->
        <div class="bg-[#E9ECEF] rounded-2xl border border-[#6C757D]/30 p-5 shadow-sm transition hover:border-[#6C757D]/50">
            <div class="flex items-center justify-between">
                <span class="inline-flex items-center justify-center w-10 h-10 rounded-xl bg-[#F8F9FA] text-[#6C757D] border border-[#6C757D]/20">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                </span>
                <span class="text-2xl font-bold text-[#212529] tabular-nums" id="stat-total">-</span>
            </div>
            <p class="mt-3 text-xs font-semibold text-[#6C757D] uppercase tracking-wider">Total Karyawan</p>
            <p class="mt-0.5 text-[11px] text-[#6C757D]">Terdaftar di database</p>
        </div>

        <!-- Stat: Operator QC -->
        <div class="bg-[#E9ECEF] rounded-2xl border border-[#6C757D]/30 p-5 shadow-sm transition hover:border-[#6C757D]/50">
            <div class="flex items-center justify-between">
                <span class="inline-flex items-center justify-center w-10 h-10 rounded-xl bg-[#F8F9FA] text-[#0284C7] border border-[#0284C7]/20">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                    </svg>
                </span>
                <span class="text-2xl font-bold text-[#0284C7] tabular-nums" id="stat-operators">-</span>
            </div>
            <p class="mt-3 text-xs font-semibold text-[#6C757D] uppercase tracking-wider">Operator QC</p>
            <p class="mt-0.5 text-[11px] text-[#6C757D]">Status login aktif</p>
        </div>

        <!-- Stat: Admin / Supervisor QC -->
        <div class="bg-[#E9ECEF] rounded-2xl border border-[#6C757D]/30 p-5 shadow-sm transition hover:border-[#6C757D]/50">
            <div class="flex items-center justify-between">
                <span class="inline-flex items-center justify-center w-10 h-10 rounded-xl bg-[#F8F9FA] text-amber-700 border border-amber-500/20">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                </span>
                <span class="text-2xl font-bold text-amber-700 tabular-nums" id="stat-admins">-</span>
            </div>
            <p class="mt-3 text-xs font-semibold text-[#6C757D] uppercase tracking-wider">Admin QC</p>
            <p class="mt-0.5 text-[11px] text-[#6C757D]">Supervisor berwenang</p>
        </div>

        <!-- Stat: Nonaktif -->
        <div class="bg-[#E9ECEF] rounded-2xl border border-[#6C757D]/30 p-5 shadow-sm transition hover:border-[#6C757D]/50">
            <div class="flex items-center justify-between">
                <span class="inline-flex items-center justify-center w-10 h-10 rounded-xl bg-[#F8F9FA] text-[#E04438] border border-[#E04438]/20">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                    </svg>
                </span>
                <span class="text-2xl font-bold text-[#E04438] tabular-nums" id="stat-inactive">-</span>
            </div>
            <p class="mt-3 text-xs font-semibold text-[#6C757D] uppercase tracking-wider">Nonaktif</p>
            <p class="mt-0.5 text-[11px] text-[#6C757D]">Izin login ditolak</p>
        </div>
    </div>

    <!-- Main Card Container: Standard Factory QC Layout -->
    <div class="mt-8 bg-[#E9ECEF] rounded-2xl border border-[#6C757D]/30 shadow-sm p-6 md:p-8">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-5 border-b border-[#6C757D]/20">
            <div>
                <h2 class="text-lg font-bold text-[#212529]">Daftar Karyawan Quality Control</h2>
                <p class="mt-0.5 text-xs text-[#6C757D]">Cari, filter peranan, dan atur status akses operasional pabrik.</p>
            </div>
        </div>

        <!-- Filter & Search Toolbar -->
        <div class="mt-5 flex flex-col md:flex-row items-stretch md:items-center gap-3">
            <!-- Search Input -->
            <div class="relative flex-1">
                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-[#6C757D]">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M16 11a5 5 0 11-10 0 5 5 0 0110 0z"/>
                    </svg>
                </div>
                <input type="search" id="filter-search" autocomplete="off"
                       placeholder="Cari nama karyawan, username, atau NIK (9 digit)..."
                       class="w-full pl-10 pr-4 py-2.5 text-sm rounded-xl bg-[#F8F9FA] border border-[#6C757D]/30 text-[#212529] placeholder-[#6C757D]/60 focus:outline-none focus:ring-2 focus:ring-[#0284C7] focus:bg-white transition" />
            </div>

            <!-- Role Filter Dropdown -->
            <div class="w-full md:w-48 shrink-0">
                <select id="filter-role"
                        class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-[#F8F9FA] border border-[#6C757D]/30 text-[#212529] focus:outline-none focus:ring-2 focus:ring-[#0284C7] focus:bg-white transition">
                    <option value="">Semua Peran (Role)</option>
                    <option value="admin">Admin / Supervisor QC</option>
                    <option value="operator">Operator QC</option>
                </select>
            </div>

            <!-- Status Filter Dropdown -->
            <div class="w-full md:w-44 shrink-0">
                <select id="filter-status"
                        class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-[#F8F9FA] border border-[#6C757D]/30 text-[#212529] focus:outline-none focus:ring-2 focus:ring-[#0284C7] focus:bg-white transition">
                    <option value="">Semua Status</option>
                    <option value="active">Aktif</option>
                    <option value="inactive">Nonaktif</option>
                </select>
            </div>

            <!-- Refresh Button -->
            <button id="btn-refresh-list" type="button" title="Segarkan data user" aria-label="Segarkan data user"
                    class="p-2.5 rounded-xl border border-[#6C757D]/30 bg-[#F8F9FA] hover:bg-white text-[#6C757D] hover:text-[#212529] transition flex items-center justify-center shrink-0">
                <svg id="refresh-icon" class="w-5 h-5 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                </svg>
            </button>
        </div>

        <!-- Table Frame Card -->
        <div class="mt-5 bg-white border border-[#6C757D]/20 rounded-xl overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[#6C757D]/15 text-left text-sm">
                    <thead class="bg-[#F8F9FA] text-[#6C757D] font-bold text-xs uppercase tracking-wider">
                        <tr>
                            <th scope="col" class="px-5 py-3.5">Karyawan QC</th>
                            <th scope="col" class="px-5 py-3.5">NIK (Login)</th>
                            <th scope="col" class="px-5 py-3.5">Peran / Hak Akses</th>
                            <th scope="col" class="px-5 py-3.5">Status Login</th>
                            <th scope="col" class="px-5 py-3.5">Terdaftar</th>
                            <th scope="col" class="px-5 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="user-table-body" class="divide-y divide-[#6C757D]/10 text-[#212529]">
                        <!-- Loading skeleton placeholder -->
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-[#6C757D]">
                                <div class="inline-flex items-center gap-2.5">
                                    <svg class="w-5 h-5 animate-spin text-[#0284C7]" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                    </svg>
                                    <span class="text-sm font-medium">Memuat data karyawan...</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Table Pagination & Counter Footer -->
            <div id="pagination-container" class="hidden px-5 py-3.5 bg-[#F8F9FA] border-t border-[#6C757D]/15 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs text-[#6C757D]">
                <div id="pagination-info" class="font-medium">Menampilkan 0 user</div>
                <div class="flex items-center gap-2">
                    <button type="button" id="btn-prev-page"
                            class="px-3.5 py-1.5 rounded-lg border border-[#6C757D]/30 bg-white font-semibold text-[#212529] hover:bg-[#E9ECEF] transition disabled:opacity-40 disabled:cursor-not-allowed">
                        &larr; Sebelumnya
                    </button>
                    <span id="pagination-page-num" class="px-2 font-mono font-bold text-[#212529]">1 / 1</span>
                    <button type="button" id="btn-next-page"
                            class="px-3.5 py-1.5 rounded-lg border border-[#6C757D]/30 bg-white font-semibold text-[#212529] hover:bg-[#E9ECEF] transition disabled:opacity-40 disabled:cursor-not-allowed">
                        Selanjutnya &rarr;
                    </button>
                </div>
            </div>
        </div>

        <p class="mt-4 text-xs text-[#6C757D]">
            Setiap karyawan QC login menggunakan <strong class="text-[#212529]">9 digit NIK</strong>. Menolak akun nonaktif dilakukan seketika pada level database &amp; gateway API.
        </p>
    </div>

    <!-- Storage & Retention Management Panel -->
    <div class="mt-8 bg-[#E9ECEF] rounded-2xl border border-[#6C757D]/30 shadow-sm p-6 md:p-8">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-5 border-b border-[#6C757D]/20">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg bg-[#0284C7]/15 text-[#0284C7]">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7v10c0 2 1.5 3 3.5 3h9c2 0 3.5-1 3.5-3V7M4 7c0-2 1.5-3 3.5-3h9c2 0 3.5 1 3.5 3M4 7h16m-16 5c0 2 1.5 3 3.5 3h9c2 0 3.5-1 3.5-3m-16 0h16"/>
                        </svg>
                    </span>
                    <h2 class="text-lg font-bold text-[#212529]">Penyimpanan &amp; Retensi Gambar</h2>
                </div>
                <p class="mt-0.5 text-xs text-[#6C757D]">Pantau kapasitas penyimpanan disk dan kelola pembersihan otomatis gambar hasil inspeksi acuan.</p>
            </div>
            <div class="flex items-center gap-2.5">
                <button type="button" id="btn-refresh-storage" title="Segarkan statistik penyimpanan" aria-label="Segarkan statistik penyimpanan"
                        class="p-2.5 rounded-xl border border-[#6C757D]/30 bg-[#F8F9FA] hover:bg-white text-[#6C757D] hover:text-[#212529] transition flex items-center justify-center shrink-0">
                    <svg id="storage-refresh-icon" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                    </svg>
                </button>
                <button type="button" id="btn-open-cleanup-modal"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#212529] text-white text-xs font-semibold hover:bg-[#343A40] transition shadow-sm focus:outline-none focus:ring-2 focus:ring-[#212529]">
                    <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                    <span>Pembersihan Manual</span>
                </button>
            </div>
        </div>

        <!-- Disk Capacity Bar & Warning Indicator Widget (Fase I3) -->
        <div id="disk-capacity-widget" class="mt-4 p-4 rounded-xl bg-white border border-[#6C757D]/20 shadow-sm hidden">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-2">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-bold text-[#212529] uppercase tracking-wider">Kapasitas Disk Server</span>
                    <span id="disk-alert-badge" class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-emerald-50 text-emerald-700 border border-emerald-200">
                        Normal
                    </span>
                </div>
                <div class="text-xs text-[#6C757D]" id="disk-capacity-details">
                    Memuat status disk...
                </div>
            </div>
            <!-- Progress Bar -->
            <div class="w-full bg-[#E9ECEF] rounded-full h-2.5 overflow-hidden mt-1">
                <div id="disk-capacity-bar" class="h-2.5 rounded-full bg-emerald-500 transition-all duration-500" style="width: 0%"></div>
            </div>
        </div>

        <!-- 4 Storage Category Metric Cards -->
        <div class="mt-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <!-- 1. Check PASS -->
            <div class="bg-white rounded-xl border border-[#6C757D]/20 p-4 shadow-sm flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between">
                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider bg-emerald-50 text-emerald-700 border border-emerald-200">
                            <span class="size-1.5 rounded-full bg-emerald-500"></span>
                            Retensi 30 Hari
                        </span>
                        <span class="text-xs font-semibold text-[#6C757D]" id="storage-pass-size">-</span>
                    </div>
                    <div class="mt-3">
                        <h3 class="text-xs font-semibold text-[#6C757D] uppercase tracking-wider">Capture PASS</h3>
                        <p class="text-xl font-bold text-[#212529] tabular-nums mt-0.5" id="storage-pass-count">-</p>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-[#6C757D]/10 text-[11px] text-[#6C757D] flex items-center justify-between">
                    <span>Direktori fisik</span>
                    <span class="font-mono text-[10px] text-[#212529] bg-[#F8F9FA] px-1.5 py-0.5 rounded">check-pass/</span>
                </div>
            </div>

            <!-- 2. Check FAILED -->
            <div class="bg-white rounded-xl border border-[#6C757D]/20 p-4 shadow-sm flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between">
                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider bg-rose-50 text-rose-700 border border-rose-200">
                            <span class="size-1.5 rounded-full bg-rose-500"></span>
                            Retensi 90 Hari
                        </span>
                        <span class="text-xs font-semibold text-[#6C757D]" id="storage-failed-size">-</span>
                    </div>
                    <div class="mt-3">
                        <h3 class="text-xs font-semibold text-[#6C757D] uppercase tracking-wider">Capture FAILED</h3>
                        <p class="text-xl font-bold text-[#212529] tabular-nums mt-0.5" id="storage-failed-count">-</p>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-[#6C757D]/10 text-[11px] text-[#6C757D] flex items-center justify-between">
                    <span>Direktori fisik</span>
                    <span class="font-mono text-[10px] text-[#212529] bg-[#F8F9FA] px-1.5 py-0.5 rounded">check-failed/</span>
                </div>
            </div>

            <!-- 3. Check PENDING -->
            <div class="bg-white rounded-xl border border-[#6C757D]/20 p-4 shadow-sm flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between">
                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider bg-amber-50 text-amber-700 border border-amber-200">
                            <span class="size-1.5 rounded-full bg-amber-500"></span>
                            Retensi 1 Hari
                        </span>
                        <span class="text-xs font-semibold text-[#6C757D]" id="storage-pending-size">-</span>
                    </div>
                    <div class="mt-3">
                        <h3 class="text-xs font-semibold text-[#6C757D] uppercase tracking-wider">Capture PENDING</h3>
                        <p class="text-xl font-bold text-[#212529] tabular-nums mt-0.5" id="storage-pending-count">-</p>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-[#6C757D]/10 text-[11px] text-[#6C757D] flex items-center justify-between">
                    <span>Direktori fisik</span>
                    <span class="font-mono text-[10px] text-[#212529] bg-[#F8F9FA] px-1.5 py-0.5 rounded">check-pending/</span>
                </div>
            </div>

            <!-- 4. Reference Library -->
            <div class="bg-white rounded-xl border border-[#6C757D]/20 p-4 shadow-sm flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between">
                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider bg-sky-50 text-[#0284C7] border border-sky-200">
                            <span class="size-1.5 rounded-full bg-[#0284C7]"></span>
                            Permanen (Ground Truth)
                        </span>
                        <span class="text-xs font-semibold text-[#6C757D]" id="storage-reference-size">-</span>
                    </div>
                    <div class="mt-3">
                        <h3 class="text-xs font-semibold text-[#6C757D] uppercase tracking-wider">Reference Image</h3>
                        <p class="text-xl font-bold text-[#212529] tabular-nums mt-0.5" id="storage-reference-count">-</p>
                    </div>
                </div>
                <div class="mt-3 pt-2.5 border-t border-[#6C757D]/10 text-[11px] text-[#6C757D] flex items-center justify-between">
                    <span>Direktori fisik</span>
                    <span class="font-mono text-[10px] text-[#212529] bg-[#F8F9FA] px-1.5 py-0.5 rounded">reference/</span>
                </div>
            </div>
        </div>

        <!-- Informational Banner / Summary strip -->
        <div class="mt-4 p-4 rounded-xl bg-white border border-[#6C757D]/20 flex flex-col md:flex-row md:items-center md:justify-between gap-3 text-xs text-[#6C757D]">
            <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                <div class="flex items-center gap-1.5">
                    <span class="size-2 rounded-full bg-[#0284C7]"></span>
                    <span>Total Fisik: <strong class="text-[#212529]" id="storage-total-stat">- file (-)</strong></span>
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="size-2 rounded-full bg-emerald-500"></span>
                    <span>File Telah Dibersihkan: <strong class="text-[#212529]" id="storage-purged-stat">- record</strong></span>
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="size-2 rounded-full bg-slate-400"></span>
                    <span>Database Log: <strong class="text-emerald-700 font-semibold">Tersimpan Permanen</strong></span>
                </div>
            </div>
            <div class="text-[11px] text-[#6C757D] flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5 text-[#0284C7]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>Jadwal Pembersihan: <strong>02:00 WIB Setiap Hari</strong></span>
            </div>
        </div>

        <!-- Riwayat Pembersihan Terakhir Table (Fase I2) -->
        <div class="mt-4 bg-white rounded-xl border border-[#6C757D]/20 shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 border-b border-[#6C757D]/15 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <svg class="w-4 h-4 text-[#0284C7]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <h3 class="text-xs font-bold text-[#212529] uppercase tracking-wider">Riwayat Pembersihan Terakhir</h3>
                </div>
                <span class="text-[11px] text-[#6C757D]">5 Transaksi Terakhir</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-[#F8F9FA] border-b border-[#6C757D]/15 text-[#6C757D] font-semibold">
                            <th class="py-2.5 px-4">Waktu</th>
                            <th class="py-2.5 px-4">Pemicu</th>
                            <th class="py-2.5 px-4">Mode</th>
                            <th class="py-2.5 px-4 text-center">PASS</th>
                            <th class="py-2.5 px-4 text-center">FAILED</th>
                            <th class="py-2.5 px-4 text-center">PENDING</th>
                            <th class="py-2.5 px-4 text-right">Total File</th>
                            <th class="py-2.5 px-4 text-right">Storage Bebas</th>
                        </tr>
                    </thead>
                    <tbody id="cleanup-logs-table-body" class="divide-y divide-[#6C757D]/10 text-[#212529]">
                        <tr>
                            <td colspan="8" class="py-4 text-center text-[#6C757D]">Belum ada riwayat pembersihan yang tercatat.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<!-- ================= MODAL TAMBAH USER ================= -->
<div id="modal-add-user" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-[#212529]/50 backdrop-blur-[2px]" data-close-modal="add"></div>
    <div role="dialog" aria-modal="true" aria-labelledby="add-modal-title"
         class="relative w-full max-w-md bg-[#F8F9FA] rounded-2xl border border-[#6C757D]/20 shadow-xl p-6">
        <div class="flex items-center justify-between pb-3 border-b border-[#6C757D]/20">
            <div>
                <h3 id="add-modal-title" class="text-base font-bold text-[#212529]">Tambah Karyawan Baru</h3>
                <p class="text-xs text-[#6C757D]">Daftarkan akun operator atau supervisor QC baru.</p>
            </div>
            <button type="button" data-close-modal="add" class="text-[#6C757D] hover:text-[#212529] text-xl font-bold p-1 leading-none">&times;</button>
        </div>

        <form id="form-add-user" class="mt-4 space-y-4">
            <div id="add-error-box" class="hidden p-3 rounded-xl bg-[#E04438]/10 border border-[#E04438]/30 text-[#E04438] text-xs font-medium"></div>

            <!-- Nama Lengkap -->
            <div>
                <label for="add-name" class="block text-xs font-semibold text-[#212529] mb-1">Nama Lengkap *</label>
                <input type="text" id="add-name" required placeholder="Contoh: Budi Santoso" autocomplete="off"
                       class="w-full px-4 py-2.5 text-sm rounded-xl bg-white border border-[#6C757D]/30 text-[#212529] placeholder-[#6C757D]/60 focus:outline-none focus:ring-2 focus:ring-[#0284C7] transition" />
            </div>

            <!-- NIK (9 Digit) -->
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label for="add-nik" class="block text-xs font-semibold text-[#212529]">NIK Karyawan (Login) *</label>
                    <span id="add-nik-counter" class="text-xs font-mono font-semibold text-[#6C757D]">0/9 digit</span>
                </div>
                <input type="text" id="add-nik" required maxlength="9" placeholder="9 digit angka (contoh: 123456789)" autocomplete="off"
                       class="w-full px-4 py-2.5 text-sm font-mono tracking-wider rounded-xl bg-white border border-[#6C757D]/30 text-[#212529] placeholder-[#6C757D]/60 focus:outline-none focus:ring-2 focus:ring-[#0284C7] transition" />
                <p class="mt-1 text-[11px] text-[#6C757D]">Karyawan login menggunakan NIK ini tanpa perlu kata sandi.</p>
            </div>

            <!-- Role Selector -->
            <div>
                <label class="block text-xs font-semibold text-[#212529] mb-1.5">Peran / Hak Akses *</label>
                <div class="grid grid-cols-2 gap-2.5">
                    <label class="relative flex flex-col p-3 rounded-xl border border-[#6C757D]/30 bg-white cursor-pointer hover:border-[#0284C7] transition has-[:checked]:border-[#0284C7] has-[:checked]:bg-sky-50/50">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-[#212529]">Operator QC</span>
                            <input type="radio" name="add_role" value="operator" checked class="text-[#0284C7] focus:ring-[#0284C7]" />
                        </div>
                        <span class="mt-1 text-[10px] text-[#6C757D] leading-tight">Input &amp; check label. Tanpa izin hapus acuan.</span>
                    </label>

                    <label class="relative flex flex-col p-3 rounded-xl border border-[#6C757D]/30 bg-white cursor-pointer hover:border-amber-500 transition has-[:checked]:border-amber-500 has-[:checked]:bg-amber-50/50">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-[#212529]">Admin QC</span>
                            <input type="radio" name="add_role" value="admin" class="text-amber-600 focus:ring-amber-500" />
                        </div>
                        <span class="mt-1 text-[10px] text-[#6C757D] leading-tight">Full akses, hapus acuan, &amp; manajemen user.</span>
                    </label>
                </div>
            </div>

            <!-- Status Aktif Toggle -->
            <div class="pt-2 flex items-center justify-between border-t border-[#6C757D]/20">
                <div>
                    <span class="text-xs font-semibold text-[#212529] block">Izin Login Langsung Aktif</span>
                    <span class="text-[11px] text-[#6C757D] block">User dapat segera login setelah disimpan</span>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" id="add-is-active" checked class="sr-only peer">
                    <div class="w-11 h-6 bg-[#E9ECEF] border border-[#6C757D]/30 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-[#0284C7] peer-checked:border-[#0284C7]"></div>
                </label>
            </div>

            <!-- Modal Action Buttons -->
            <div class="pt-3 flex items-center gap-2 border-t border-[#6C757D]/20">
                <button type="button" data-close-modal="add"
                        class="flex-1 px-4 py-2.5 rounded-xl border border-[#6C757D]/40 text-[#212529] text-sm font-semibold hover:bg-[#E9ECEF] transition">
                    Batal
                </button>
                <button type="submit" id="btn-submit-add"
                        class="flex-1 px-4 py-2.5 rounded-xl bg-[#0284C7] text-white text-sm font-semibold hover:bg-[#0369A1] transition shadow-sm inline-flex items-center justify-center gap-2">
                    <span>Simpan Karyawan</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL EDIT USER ================= -->
<div id="modal-edit-user" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-[#212529]/50 backdrop-blur-[2px]" data-close-modal="edit"></div>
    <div role="dialog" aria-modal="true" aria-labelledby="edit-modal-title"
         class="relative w-full max-w-md bg-[#F8F9FA] rounded-2xl border border-[#6C757D]/20 shadow-xl p-6">
        <div class="flex items-center justify-between pb-3 border-b border-[#6C757D]/20">
            <div>
                <h3 id="edit-modal-title" class="text-base font-bold text-[#212529]">Edit Data Karyawan</h3>
                <p class="text-xs text-[#6C757D]">Perbarui nama, NIK, peran, atau status akses user.</p>
            </div>
            <button type="button" data-close-modal="edit" class="text-[#6C757D] hover:text-[#212529] text-xl font-bold p-1 leading-none">&times;</button>
        </div>

        <form id="form-edit-user" class="mt-4 space-y-4">
            <input type="hidden" id="edit-user-id" />
            <div id="edit-error-box" class="hidden p-3 rounded-xl bg-[#E04438]/10 border border-[#E04438]/30 text-[#E04438] text-xs font-medium"></div>

            <!-- Nama Lengkap -->
            <div>
                <label for="edit-name" class="block text-xs font-semibold text-[#212529] mb-1">Nama Lengkap *</label>
                <input type="text" id="edit-name" required autocomplete="off"
                       class="w-full px-4 py-2.5 text-sm rounded-xl bg-white border border-[#6C757D]/30 text-[#212529] placeholder-[#6C757D]/60 focus:outline-none focus:ring-2 focus:ring-[#0284C7] transition" />
            </div>

            <!-- NIK (9 Digit) -->
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label for="edit-nik" class="block text-xs font-semibold text-[#212529]">NIK Karyawan (Login) *</label>
                    <span id="edit-nik-counter" class="text-xs font-mono font-semibold text-[#6C757D]">0/9 digit</span>
                </div>
                <input type="text" id="edit-nik" required maxlength="9" autocomplete="off"
                       class="w-full px-4 py-2.5 text-sm font-mono tracking-wider rounded-xl bg-white border border-[#6C757D]/30 text-[#212529] placeholder-[#6C757D]/60 focus:outline-none focus:ring-2 focus:ring-[#0284C7] transition" />
            </div>

            <!-- Role Selector -->
            <div>
                <label class="block text-xs font-semibold text-[#212529] mb-1.5">Peran / Hak Akses *</label>
                <div class="grid grid-cols-2 gap-2.5" id="edit-role-container">
                    <label class="relative flex flex-col p-3 rounded-xl border border-[#6C757D]/30 bg-white cursor-pointer hover:border-[#0284C7] transition has-[:checked]:border-[#0284C7] has-[:checked]:bg-sky-50/50">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-[#212529]">Operator QC</span>
                            <input type="radio" name="edit_role" value="operator" class="text-[#0284C7] focus:ring-[#0284C7]" />
                        </div>
                        <span class="mt-1 text-[10px] text-[#6C757D] leading-tight">Akses standar inspeksi &amp; acuan.</span>
                    </label>

                    <label class="relative flex flex-col p-3 rounded-xl border border-[#6C757D]/30 bg-white cursor-pointer hover:border-amber-500 transition has-[:checked]:border-amber-500 has-[:checked]:bg-amber-50/50">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-[#212529]">Admin QC</span>
                            <input type="radio" name="edit_role" value="admin" class="text-amber-600 focus:ring-amber-500" />
                        </div>
                        <span class="mt-1 text-[10px] text-[#6C757D] leading-tight">Akses manajemen &amp; hapus acuan.</span>
                    </label>
                </div>
                <p id="edit-self-role-notice" class="hidden mt-1 text-[11px] text-amber-700 italic">Anda tidak dapat menurunkan peran akun sendiri.</p>
            </div>

            <!-- Status Aktif Toggle -->
            <div class="pt-2 flex items-center justify-between border-t border-[#6C757D]/20">
                <div>
                    <span class="text-xs font-semibold text-[#212529] block">Status Izin Login</span>
                    <span id="edit-status-hint" class="text-[11px] text-[#6C757D] block">Jika dinonaktifkan, sesi aktif user langsung dicabut</span>
                </div>
                <label class="relative inline-flex items-center cursor-pointer" id="edit-status-toggle-wrapper">
                    <input type="checkbox" id="edit-is-active" class="sr-only peer">
                    <div class="w-11 h-6 bg-[#E9ECEF] border border-[#6C757D]/30 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-[#0284C7] peer-checked:border-[#0284C7]"></div>
                </label>
            </div>

            <!-- Action buttons -->
            <div class="pt-3 flex items-center gap-2 border-t border-[#6C757D]/20">
                <button type="button" data-close-modal="edit"
                        class="flex-1 px-4 py-2.5 rounded-xl border border-[#6C757D]/40 text-[#212529] text-sm font-semibold hover:bg-[#E9ECEF] transition">
                    Batal
                </button>
                <button type="submit" id="btn-submit-edit"
                        class="flex-1 px-4 py-2.5 rounded-xl bg-[#0284C7] text-white text-sm font-semibold hover:bg-[#0369A1] transition shadow-sm inline-flex items-center justify-center gap-2">
                    <span>Simpan Perubahan</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL KONFIRMASI HAPUS ================= -->
<div id="modal-delete-user" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-[#212529]/50 backdrop-blur-[2px]" data-close-modal="delete"></div>
    <div role="dialog" aria-modal="true" aria-labelledby="delete-modal-title"
         class="relative w-full max-w-sm bg-[#F8F9FA] rounded-2xl border border-[#6C757D]/20 shadow-xl p-5">
        <div class="flex items-start gap-3">
            <span class="inline-flex items-center justify-center w-10 h-10 rounded-full bg-[#E04438]/10 border border-[#E04438]/30 shrink-0">
                <svg class="w-5 h-5 text-[#E04438]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
            </span>
            <div class="min-w-0">
                <h3 id="delete-modal-title" class="text-base font-bold text-[#212529]">Hapus Karyawan Ini?</h3>
                <p class="mt-0.5 text-xs text-[#6C757D]">Tindakan ini menghapus akun secara permanen dan mencabut sesi login saat ini.</p>
            </div>
        </div>

        <div class="mt-4 p-3 bg-white border border-[#6C757D]/20 rounded-xl">
            <p class="text-xs font-semibold text-[#212529]" id="delete-user-name">-</p>
            <p class="text-[11px] font-mono text-[#6C757D] mt-0.5">NIK: <span id="delete-user-nik">-</span></p>
        </div>

        <p id="delete-error-box" class="hidden mt-3 text-xs font-medium text-[#E04438]"></p>

        <div class="mt-5 flex items-center gap-2">
            <button type="button" data-close-modal="delete"
                    class="flex-1 px-4 py-2.5 rounded-xl border border-[#6C757D]/40 text-[#212529] text-sm font-semibold hover:bg-[#E9ECEF] transition">
                Batal
            </button>
            <button type="button" id="btn-confirm-delete"
                    class="flex-1 px-4 py-2.5 rounded-xl bg-[#E04438] text-white text-sm font-semibold transition shadow-sm hover:brightness-95">
                Ya, Hapus
            </button>
        </div>
    </div>
</div>

<!-- ================= MODAL CLEANUP STORAGE ================= -->
<div id="modal-cleanup-storage" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-[#212529]/50 backdrop-blur-[2px]" data-close-modal="cleanup"></div>
    <div role="dialog" aria-modal="true" aria-labelledby="cleanup-modal-title"
         class="relative w-full max-w-lg bg-[#F8F9FA] rounded-2xl border border-[#6C757D]/20 shadow-xl p-6 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-[#6C757D]/20">
            <div>
                <h3 id="cleanup-modal-title" class="text-base font-bold text-[#212529]">Pembersihan Penyimpanan Gambar</h3>
                <p class="text-xs text-[#6C757D]">Hapus file fisik capture hasil inspeksi label yang melewati batas umur.</p>
            </div>
            <button type="button" data-close-modal="cleanup" class="text-[#6C757D] hover:text-[#212529] text-xl font-bold p-1 leading-none">&times;</button>
        </div>

        <form id="form-cleanup-storage" class="mt-4 space-y-4">
            <!-- Info Notice -->
            <div class="p-3.5 rounded-xl bg-sky-50 border border-sky-200 text-sky-950 text-xs flex items-start gap-2.5">
                <svg class="w-4 h-4 text-[#0284C7] shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <div class="leading-relaxed">
                    <strong>Integritas Database Terjamin:</strong> File gambar fisik akan dibersihkan dari disk untuk membebaskan ruang simpan. Riwayat inspeksi, similarity, teks OCR, dan log audit tetap tersimpan di database MySQL.
                </div>
            </div>

            <div id="cleanup-error-box" class="hidden p-3 rounded-xl bg-[#E04438]/10 border border-[#E04438]/30 text-[#E04438] text-xs font-medium"></div>

            <!-- Parameters -->
            <div class="space-y-3">
                <!-- Pass Days -->
                <div>
                    <label for="cleanup-pass-days" class="block text-xs font-semibold text-[#212529] mb-1">
                        Umur Capture PASS (Hari) *
                    </label>
                    <div class="relative">
                        <input type="number" id="cleanup-pass-days" min="0" max="3650" value="30" required
                               class="w-full px-4 py-2.5 text-sm rounded-xl bg-white border border-[#6C757D]/30 text-[#212529] focus:outline-none focus:ring-2 focus:ring-[#0284C7] transition" />
                        <span class="absolute inset-y-0 right-3 flex items-center text-xs text-[#6C757D]">Hari</span>
                    </div>
                    <p class="mt-1 text-[11px] text-[#6C757D]">Standar: <strong>30 hari</strong>. Capture PASS lebih tua dari ini akan dibersihkan.</p>
                </div>

                <!-- Failed Days -->
                <div>
                    <label for="cleanup-failed-days" class="block text-xs font-semibold text-[#212529] mb-1">
                        Umur Capture FAILED (Hari) *
                    </label>
                    <div class="relative">
                        <input type="number" id="cleanup-failed-days" min="0" max="3650" value="90" required
                               class="w-full px-4 py-2.5 text-sm rounded-xl bg-white border border-[#6C757D]/30 text-[#212529] focus:outline-none focus:ring-2 focus:ring-[#0284C7] transition" />
                        <span class="absolute inset-y-0 right-3 flex items-center text-xs text-[#6C757D]">Hari</span>
                    </div>
                    <p class="mt-1 text-[11px] text-[#6C757D]">Standar: <strong>90 hari</strong>. Disimpan lebih lama untuk investigasi defect.</p>
                </div>

                <!-- Pending Days -->
                <div>
                    <label for="cleanup-pending-days" class="block text-xs font-semibold text-[#212529] mb-1">
                        Umur Capture PENDING (Hari) *
                    </label>
                    <div class="relative">
                        <input type="number" id="cleanup-pending-days" min="0" max="3650" value="1" required
                               class="w-full px-4 py-2.5 text-sm rounded-xl bg-white border border-[#6C757D]/30 text-[#212529] focus:outline-none focus:ring-2 focus:ring-[#0284C7] transition" />
                        <span class="absolute inset-y-0 right-3 flex items-center text-xs text-[#6C757D]">Hari</span>
                    </div>
                    <p class="mt-1 text-[11px] text-[#6C757D]">Standar: <strong>1 hari</strong>. File sementara tanpa penyelesaian vonis.</p>
                </div>
            </div>

            <!-- Reference Protection Notice -->
            <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-center gap-2">
                <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                </svg>
                <span>Direktori <code class="bg-amber-100/70 px-1 py-0.5 rounded font-mono text-[11px]">reference/</code> dilindungi &amp; <strong>TIDAK AKAN</strong> pernah dihapus.</span>
            </div>

            <!-- Toggles: Dry Run & FastAPI -->
            <div class="pt-2 border-t border-[#6C757D]/20 space-y-2.5">
                <label id="label-dry-run" class="flex items-start gap-3 p-3 rounded-xl border border-amber-300 bg-amber-50/70 cursor-pointer transition">
                    <input type="checkbox" id="cleanup-dry-run" checked
                           class="mt-0.5 rounded text-amber-600 focus:ring-amber-500 size-4" />
                    <div>
                        <span class="text-xs font-bold text-[#212529] block">Simulasi Saja (Dry Run)</span>
                        <span class="text-[11px] text-[#6C757D] block leading-tight">
                            Hanya menghitung kandidat file dan ukuran tanpa menghapus file sebenarnya dari server.
                        </span>
                    </div>
                </label>

                <label class="flex items-start gap-3 p-3 rounded-xl border border-[#6C757D]/20 bg-white cursor-pointer transition hover:border-[#6C757D]/40">
                    <input type="checkbox" id="cleanup-fastapi" checked
                           class="mt-0.5 rounded text-[#0284C7] focus:ring-[#0284C7] size-4" />
                    <div>
                        <span class="text-xs font-bold text-[#212529] block">Sinkronkan Pembersihan ke Backend FastAPI (AI)</span>
                        <span class="text-[11px] text-[#6C757D] block leading-tight">
                            Bersihkan juga cache capture lokal di service AI Python jika tersedia.
                        </span>
                    </div>
                </label>
            </div>

            <!-- Execution Result Box -->
            <div id="cleanup-result-box" class="hidden p-4 rounded-xl bg-white border border-[#6C757D]/30 space-y-2.5">
                <div class="flex items-center justify-between">
                    <span id="cleanup-result-title" class="text-xs font-bold text-[#212529]">Ringkasan Eksekusi</span>
                    <span id="cleanup-result-badge" class="px-2 py-0.5 rounded text-[10px] font-bold uppercase"></span>
                </div>
                <div class="grid grid-cols-2 gap-2 text-xs pt-1">
                    <div class="p-2.5 rounded-lg bg-[#F8F9FA] border border-[#6C757D]/10">
                        <span class="text-[10px] text-[#6C757D] uppercase font-bold block">Total File Dihapus</span>
                        <span id="cleanup-result-files" class="text-base font-bold text-[#212529] tabular-nums">-</span>
                    </div>
                    <div class="p-2.5 rounded-lg bg-[#F8F9FA] border border-[#6C757D]/10">
                        <span class="text-[10px] text-[#6C757D] uppercase font-bold block">Kapasitas Dibebaskan</span>
                        <span id="cleanup-result-bytes" class="text-base font-bold text-emerald-600 tabular-nums">-</span>
                    </div>
                </div>
                <div id="cleanup-result-breakdown" class="text-[11px] text-[#6C757D] pt-1 space-y-1"></div>
            </div>

            <!-- Modal Action Buttons -->
            <div class="pt-3 flex items-center gap-2 border-t border-[#6C757D]/20">
                <button type="button" data-close-modal="cleanup"
                        class="flex-1 px-4 py-2.5 rounded-xl border border-[#6C757D]/40 text-[#212529] text-sm font-semibold hover:bg-[#E9ECEF] transition">
                    Tutup
                </button>
                <button type="submit" id="btn-submit-cleanup"
                        class="flex-1 px-4 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold transition shadow-sm inline-flex items-center justify-center gap-2">
                    <span id="btn-submit-cleanup-spinner" class="hidden">
                        <svg class="w-4 h-4 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                    </span>
                    <span id="btn-submit-cleanup-label">Jalankan Simulasi</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
<script src="{{ asset('js/users.js') }}?v={{ filemtime(public_path('js/users.js')) }}"></script>
@endpush
