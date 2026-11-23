(function () {
    'use strict';

    var todayDateEl, btnRefreshDash, dashRefreshIcon;
    var activeRefCard, noActiveRefCard, activeRefTitle, activeRefTemplate, activeRefBuyer, activeRefStyle, activeRefItem;
    var statTodayTotal, statTodayPass, statTodayFail, statTodayRate, statTotalRefs;
    var mainNavGrid, userMgmtCard, recentTableBody;

    // AI Model Selector Elements
    var activeModelBadge, activeModelText;
    var aiModelForm, selectOcrProfile, selectCompareProfile;
    var ocrProfileDesc, compareProfileDesc;
    var btnApplyModel, btnApplyText, btnApplySpinner, modelStatusAlert;
    var currentAiCapabilities = null;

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

        // AI Model Elements
        activeModelBadge = document.getElementById('active-model-badge');
        activeModelText = document.getElementById('active-model-text');
        aiModelForm = document.getElementById('ai-model-form');
        selectOcrProfile = document.getElementById('select-ocr-profile');
        selectCompareProfile = document.getElementById('select-compare-profile');
        ocrProfileDesc = document.getElementById('ocr-profile-desc');
        compareProfileDesc = document.getElementById('compare-profile-desc');
        btnApplyModel = document.getElementById('btn-apply-model');
        btnApplyText = document.getElementById('btn-apply-text');
        btnApplySpinner = document.getElementById('btn-apply-spinner');
        modelStatusAlert = document.getElementById('model-status-alert');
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

    function renderAiModelSettings(data) {
        if (!data) return;
        currentAiCapabilities = data;
        var activeCfg = data.active_config || {};
        var ocrProfiles = data.ocr_profiles || [];
        var compProfiles = data.compare_profiles || [];

        // 1. Update Active Model Badge
        var activeOcrName = 'RapidOCR';
        var activeCompName = 'RapidFuzz';
        ocrProfiles.forEach(function (p) {
            if (p.profile === activeCfg.ocr_profile) activeOcrName = p.name;
        });
        compProfiles.forEach(function (p) {
            if (p.profile === activeCfg.compare_profile) activeCompName = p.name;
        });

        if (activeModelText) {
            activeModelText.textContent = activeOcrName + ' • ' + activeCompName;
        }

        // 2. Populate OCR Profiles
        if (selectOcrProfile) {
            selectOcrProfile.innerHTML = '';
            ocrProfiles.forEach(function (p) {
                var opt = document.createElement('option');
                opt.value = p.profile;
                var label = p.name + ' [' + p.speed + ']';
                if (!p.is_installed) {
                    label += ' — (Belum terpasang)';
                    opt.disabled = true;
                }
                opt.textContent = label;
                if (p.profile === activeCfg.ocr_profile) {
                    opt.selected = true;
                }
                selectOcrProfile.appendChild(opt);
            });
            updateOcrDesc();
        }

        // 3. Populate Compare Profiles
        if (selectCompareProfile) {
            selectCompareProfile.innerHTML = '';
            compProfiles.forEach(function (p) {
                var opt = document.createElement('option');
                opt.value = p.profile;
                var label = p.name;
                if (!p.is_installed) {
                    label += ' — (Belum siap / ' + (p.unavailable_reason || 'nonaktif') + ')';
                    opt.disabled = true;
                }
                opt.textContent = label;
                if (p.profile === activeCfg.compare_profile) {
                    opt.selected = true;
                }
                selectCompareProfile.appendChild(opt);
            });
            updateCompareDesc();
        }
    }

    function updateOcrDesc() {
        if (!selectOcrProfile || !ocrProfileDesc || !currentAiCapabilities) return;
        var val = selectOcrProfile.value;
        var profiles = currentAiCapabilities.ocr_profiles || [];
        for (var i = 0; i < profiles.length; i++) {
            if (profiles[i].profile === val) {
                var txt = profiles[i].description;
                if (!profiles[i].is_installed) {
                    txt += ' (Status: ' + (profiles[i].unavailable_reason || 'Belum terpasang') + ')';
                }
                ocrProfileDesc.textContent = txt;
                return;
            }
        }
        ocrProfileDesc.textContent = '-';
    }

    function updateCompareDesc() {
        if (!selectCompareProfile || !compareProfileDesc || !currentAiCapabilities) return;
        var val = selectCompareProfile.value;
        var profiles = currentAiCapabilities.compare_profiles || [];
        for (var i = 0; i < profiles.length; i++) {
            if (profiles[i].profile === val) {
                var txt = profiles[i].description;
                if (!profiles[i].is_installed) {
                    txt += ' (Status: ' + (profiles[i].unavailable_reason || 'Belum siap') + ')';
                }
                compareProfileDesc.textContent = txt;
                return;
            }
        }
        compareProfileDesc.textContent = '-';
    }

    function fetchAiModelSettings() {
        fetch('/api/settings/ai-models', {
            method: 'GET',
            headers: App.authHeaders()
        })
        .then(function (res) {
            return res.json();
        })
        .then(function (json) {
            if (json && json.success && json.data) {
                renderAiModelSettings(json.data);
            }
        })
        .catch(function (err) {
            console.error('Gagal memuat konfigurasi model AI:', err);
        });
    }

    function applyAiModelSettings(e) {
        if (e) e.preventDefault();
        if (!selectOcrProfile || !selectCompareProfile) return;

        var ocrVal = selectOcrProfile.value;
        var compVal = selectCompareProfile.value;

        if (btnApplyModel) btnApplyModel.disabled = true;
        if (btnApplyText) btnApplyText.textContent = 'Menyimpan...';
        if (btnApplySpinner) btnApplySpinner.classList.remove('hidden');
        if (modelStatusAlert) modelStatusAlert.classList.add('hidden');

        fetch('/api/settings/ai-models', {
            method: 'POST',
            headers: App.authHeaders({ 'Content-Type': 'application/json' }),
            body: JSON.stringify({
                ocr_profile: ocrVal,
                compare_profile: compVal
            })
        })
        .then(function (res) {
            return res.json().then(function (data) {
                return { status: res.status, ok: res.ok, data: data };
            });
        })
        .then(function (res) {
            if (modelStatusAlert) {
                modelStatusAlert.classList.remove('hidden');
                if (res.ok && res.data.success) {
                    modelStatusAlert.className = 'text-xs px-3.5 py-2.5 rounded-lg border bg-emerald-50 text-emerald-800 border-emerald-200';
                    modelStatusAlert.textContent = 'Berhasil! ' + (res.data.message || 'Model AI berhasil diubah secara instan tanpa restart.');
                    fetchAiModelSettings();
                    setTimeout(function () {
                        if (modelStatusAlert) modelStatusAlert.classList.add('hidden');
                    }, 4000);
                } else {
                    modelStatusAlert.className = 'text-xs px-3.5 py-2.5 rounded-lg border bg-rose-50 text-rose-800 border-rose-200';
                    modelStatusAlert.textContent = 'Gagal: ' + (res.data.message || 'Tidak dapat memperbarui model.');
                }
            }
        })
        .catch(function (err) {
            if (modelStatusAlert) {
                modelStatusAlert.classList.remove('hidden');
                modelStatusAlert.className = 'text-xs px-3.5 py-2.5 rounded-lg border bg-rose-50 text-rose-800 border-rose-200';
                modelStatusAlert.textContent = 'Kesalahan jaringan atau server offline: ' + err.message;
            }
        })
        .finally(function () {
            if (btnApplyModel) btnApplyModel.disabled = false;
            if (btnApplyText) btnApplyText.textContent = 'Terapkan';
            if (btnApplySpinner) btnApplySpinner.classList.add('hidden');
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

        // Fetch current user, dashboard stats, and AI model settings
        App.fetchCurrentUser().then(function () {
            fetchDashboardStats();
            fetchAiModelSettings();
        }).catch(function () {
            // protectPage handles redirect
        });

        if (btnRefreshDash) {
            btnRefreshDash.addEventListener('click', function () {
                fetchDashboardStats();
                fetchAiModelSettings();
            });
        }

        if (selectOcrProfile) {
            selectOcrProfile.addEventListener('change', updateOcrDesc);
        }

        if (selectCompareProfile) {
            selectCompareProfile.addEventListener('change', updateCompareDesc);
        }

        if (aiModelForm) {
            aiModelForm.addEventListener('submit', applyAiModelSettings);
        }
    });
})();
