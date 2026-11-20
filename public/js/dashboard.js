(function () {
    'use strict';

    var todayDateEl, btnRefreshDash, dashRefreshIcon;
    var activeRefCard, noActiveRefCard, activeRefTitle, activeRefTemplate, activeRefBuyer, activeRefStyle, activeRefItem;
    var statTodayTotal, statTodayPass, statTodayFail, statTodayRate, statTotalRefs;
    var mainNavGrid, userMgmtCard, recentTableBody;

    function initDom() {
        todayDateEl = document.getElementById('today-date');
        btnRefreshDash = document.getElementById('btn-refresh-dash');
        dashRefreshIcon = document.getElementById('dash-refresh-icon');

        activeRefCard = document.getElementById('active-ref-card');
        noActiveRefCard = document.getElementById('no-active-ref-card');
        activeRefTitle = document.getElementById('active-ref-title');
        activeRefTemplate = document.getElementById('active-ref-template');
        activeRefBuyer = document.getElementById('active-ref-buyer');
        activeRefStyle = document.getElementById('active-ref-style');
        activeRefItem = document.getElementById('active-ref-item');

        statTodayTotal = document.getElementById('stat-today-total');
        statTodayPass = document.getElementById('stat-today-pass');
        statTodayFail = document.getElementById('stat-today-fail');
        statTodayRate = document.getElementById('stat-today-rate');
        statTotalRefs = document.getElementById('stat-total-refs');

        mainNavGrid = document.getElementById('main-nav-grid');
        userMgmtCard = document.getElementById('user-mgmt-card');
        recentTableBody = document.getElementById('recent-table-body');
    }

    function formatIndonesianDate() {
        try {
            return new Date().toLocaleDateString('id-ID', {
                weekday: 'long',
                day: 'numeric',
                month: 'long',
                year: 'numeric'
            });
        } catch (e) {
            return new Date().toDateString();
        }
    }

    function renderActiveReference(ref) {
        if (!activeRefCard || !noActiveRefCard) return;

        if (ref) {
            activeRefCard.classList.remove('hidden');
            noActiveRefCard.classList.add('hidden');

            if (activeRefTitle) {
                activeRefTitle.textContent = ref.name || 'Acuan tanpa nama';
            }
            if (activeRefTemplate) {
                activeRefTemplate.textContent = 'Template ' + (ref.template_id || '-');
            }
            if (activeRefBuyer) activeRefBuyer.textContent = ref.template_name || '-';
            if (activeRefStyle) {
                var sides = (ref.sides || []).map(function (x) { return x === 'back' ? 'Belakang' : 'Depan'; });
                activeRefStyle.textContent = sides.length ? sides.join(' + ') : '-';
            }
            if (activeRefItem) activeRefItem.textContent = '';
        } else {
            activeRefCard.classList.add('hidden');
            noActiveRefCard.classList.remove('hidden');
        }
    }

    function renderRecentSessions(sessions) {
        if (!recentTableBody) return;

        if (!sessions || sessions.length === 0) {
            recentTableBody.innerHTML =
                '<tr>' +
                '  <td colspan="6" class="px-5 py-8 text-center text-[#6C757D]">' +
                '    Belum ada catatan pemeriksaan pada shift ini. Tekan "Mulai Pemeriksaan" untuk memulai.' +
                '  </td>' +
                '</tr>';
            return;
        }

        var html = '';
        sessions.forEach(function (s) {
            var verdictBadge = '';
            if (s.verdict === 'PASS') {
                verdictBadge = '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded font-semibold text-[11px] bg-emerald-50 text-emerald-700 border border-emerald-200">' +
                               '<span class="size-1.5 rounded-full bg-emerald-500"></span>Lulus (PASS)</span>';
            } else if (s.verdict === 'FAIL') {
                verdictBadge = '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded font-semibold text-[11px] bg-rose-50 text-rose-700 border border-rose-200">' +
                               '<span class="size-1.5 rounded-full bg-rose-500"></span>Ditolak (FAIL)</span>';
            } else {
                verdictBadge = '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded font-semibold text-[11px] bg-slate-50 text-slate-600 border border-slate-200">Menunggu</span>';
            }

            var timeDisplay = s.created_at_time || '-';
            if (s.created_at_human && s.created_at_human !== '-') {
                timeDisplay += ' <span class="text-[10px] text-[#6C757D]">(' + s.created_at_human + ')</span>';
            }

            html += '<tr class="hover:bg-[#F8F9FA]/70 transition">' +
                '<td class="px-5 py-3 font-medium text-[#212529] whitespace-nowrap">' + timeDisplay + '</td>' +
                '<td class="px-5 py-3"><code class="font-mono text-xs font-semibold text-[#212529] bg-[#F8F9FA] px-1.5 py-0.5 rounded border border-[#6C757D]/15">' + escapeHtml(s.batch_code) + '</code></td>' +
                '<td class="px-5 py-3 text-[#212529] font-semibold">' + escapeHtml(s.reference_name) + '</td>' +
                '<td class="px-5 py-3 text-center text-[#6C757D] font-mono">' + (s.total_slots || 0) + ' slot</td>' +
                '<td class="px-5 py-3">' + verdictBadge + '</td>' +
                '<td class="px-5 py-3 text-right">' +
                  '<a href="/check" class="font-semibold text-[#0284C7] hover:underline">Buka Sesi</a>' +
                '</td>' +
                '</tr>';
        });

        recentTableBody.innerHTML = html;
    }

    function fetchDashboardStats() {
        if (dashRefreshIcon) dashRefreshIcon.classList.add('animate-spin');

        fetch('/api/dashboard/stats', {
            method: 'GET',
            headers: App.authHeaders()
        })
        .then(function (res) {
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        })
        .then(function (json) {
            if (!json || !json.success || !json.data) return;

            var d = json.data;
            var user = d.user || {};

            // Adjust navigation grid columns based on role
            if (mainNavGrid) {
                if (user.role === 'admin') {
                    mainNavGrid.className = 'grid gap-5 grid-cols-1 md:grid-cols-2 lg:grid-cols-3';
                    if (userMgmtCard) userMgmtCard.classList.remove('hidden');
                } else {
                    mainNavGrid.className = 'grid gap-5 grid-cols-1 md:grid-cols-2';
                    if (userMgmtCard) userMgmtCard.classList.add('hidden');
                }
            }

            // Render Active Reference
            renderActiveReference(d.active_reference);

            // Render Shift Performance Counters
            var stats = d.today_stats || {};
            if (statTodayTotal) statTodayTotal.textContent = (stats.total || 0).toLocaleString();
            if (statTodayPass) statTodayPass.textContent = (stats.pass || 0).toLocaleString();
            if (statTodayFail) statTodayFail.textContent = (stats.fail || 0).toLocaleString();
            if (statTodayRate) statTodayRate.textContent = (stats.pass_rate || 0) + '% kelulusan';
            if (statTotalRefs) statTotalRefs.textContent = (d.total_references || 0).toLocaleString();

            // Render Recent Sessions Table
            renderRecentSessions(d.recent_sessions);
        })
        .catch(function (err) {
            console.error('Gagal mengambil data status stasiun kerja:', err);
        })
        .finally(function () {
            if (dashRefreshIcon) {
                setTimeout(function () {
                    dashRefreshIcon.classList.remove('animate-spin');
                }, 300);
            }
        });
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!window.App) return;

        initDom();
        App.protectPage();
        App.initLogout();

        if (todayDateEl) {
            todayDateEl.textContent = formatIndonesianDate();
        }

        // Fetch current user & dashboard stats
        App.fetchCurrentUser().then(function () {
            fetchDashboardStats();
        }).catch(function () {
            // protectPage handles redirect
        });

        if (btnRefreshDash) {
            btnRefreshDash.addEventListener('click', fetchDashboardStats);
        }
    });
})();
