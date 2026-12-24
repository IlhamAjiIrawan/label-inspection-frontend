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

    // Inspection Log Table & Filter Elements
    var logTotalBadge, logSearchInput, logVerdictFilter, logDateFilter, logCorrectedFilter, logTestModeFilter;
    var logColOperator, logPageSummary, logPageInfo, logPrevBtn, logNextBtn;
    var logState = {
        page: 1,
        lastPage: 1,
        total: 0,
        perPage: 10,
        q: '',
        verdict: '',
        dateScope: 'all',
        manualCorrected: '',
        testMode: 'production'
    };
    var logSearchTimer = null;
    var logAbort = null;
    var currentUserRole = 'operator';
    var currentUserId = null;

    // Session Detail Modal Elements
    var dashSessionModal, dashModalClose, dashModalCloseBtn, dashModalTitle;
    var dashModalVerdictBadge, dashModalSetBadge, dashModalLoading, dashModalError, dashModalContent;
    var dashModalRef, dashModalMatchNote, dashModalOperator, dashModalTime, dashModalDuration, dashModalSummary, dashModalSlots, dashModalResumeLink;
    var modalBlobUrls = [];
    var modalAbort = null;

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

        // Log Table Elements
        logTotalBadge = document.getElementById('log-total-badge');
        logSearchInput = document.getElementById('log-search-input');
        logVerdictFilter = document.getElementById('log-verdict-filter');
        logDateFilter = document.getElementById('log-date-filter');
        logCorrectedFilter = document.getElementById('log-corrected-filter');
        logTestModeFilter = document.getElementById('log-test-mode-filter');
        logColOperator = document.getElementById('log-col-operator');
        logPageSummary = document.getElementById('log-page-summary');
        logPageInfo = document.getElementById('log-page-info');
        logPrevBtn = document.getElementById('log-prev-btn');
        logNextBtn = document.getElementById('log-next-btn');

        // Detail Modal Elements
        dashSessionModal = document.getElementById('dash-session-modal');
        dashModalClose = document.getElementById('dash-modal-close');
        dashModalCloseBtn = document.getElementById('dash-modal-close-btn');
        dashModalTitle = document.getElementById('dash-modal-title');
        dashModalVerdictBadge = document.getElementById('dash-modal-verdict-badge');
        dashModalSetBadge = document.getElementById('dash-modal-set-badge');
        dashModalLoading = document.getElementById('dash-modal-loading');
        dashModalError = document.getElementById('dash-modal-error');
        dashModalContent = document.getElementById('dash-modal-content');
        dashModalRef = document.getElementById('dash-modal-ref');
        dashModalMatchNote = document.getElementById('dash-modal-match-note');
        dashModalOperator = document.getElementById('dash-modal-operator');
        dashModalTime = document.getElementById('dash-modal-time');
        dashModalDuration = document.getElementById('dash-modal-duration');
        dashModalSummary = document.getElementById('dash-modal-summary');
        dashModalSlots = document.getElementById('dash-modal-slots');
        dashModalResumeLink = document.getElementById('dash-modal-resume-link');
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

    function verdictBadgeHtml(verdict) {
        var v = String(verdict || '').toUpperCase();
        if (v === 'PASS') {
            return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded font-semibold text-[11px] bg-emerald-50 text-emerald-700 border border-emerald-200">' +
                   '<span class="size-1.5 rounded-full bg-emerald-500"></span>Lulus (PASS)</span>';
        }
        if (v === 'FAIL') {
            return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded font-semibold text-[11px] bg-rose-50 text-rose-700 border border-rose-200">' +
                   '<span class="size-1.5 rounded-full bg-rose-500"></span>Ditolak (FAIL)</span>';
        }
        if (v === 'SKIP') {
            return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded font-semibold text-[11px] bg-amber-50 text-amber-700 border border-amber-200">' +
                   '<span class="size-1.5 rounded-full bg-amber-500"></span>Dilewati (SKIP)</span>';
        }
        return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded font-semibold text-[11px] bg-slate-50 text-slate-600 border border-slate-200">Menunggu</span>';
    }

    function renderRecentSessions(sessions) {
        if (!recentTableBody) return;
        var isAdmin = currentUserRole === 'admin';
        if (logColOperator) {
            logColOperator.classList.toggle('hidden', !isAdmin);
        }
        var colSpan = isAdmin ? 7 : 6;

        if (!sessions || sessions.length === 0) {
            var hasFilter = !!(logState.q || logState.verdict || logState.dateScope === 'today' || logState.manualCorrected === '1' || logState.testMode !== 'production');
            recentTableBody.innerHTML =
                '<tr>' +
                '  <td colspan="' + colSpan + '" class="px-5 py-8 text-center text-[#6C757D]">' +
                (hasFilter
                    ? 'Tidak ada catatan pemeriksaan yang sesuai dengan filter.'
                    : 'Belum ada catatan pemeriksaan. Tekan "Mulai Pemeriksaan" untuk memulai.') +
                '  </td>' +
                '</tr>';
            return;
        }

        var html = '';
        sessions.forEach(function (s) {
            var verdictBadge = verdictBadgeHtml(s.verdict);
            var timeMain = escapeHtml(s.created_at_time || '-');
            var timeSub = (s.created_at_date && s.created_at_date !== '-')
                ? '<div class="text-[11px] text-[#6C757D]">' + escapeHtml(s.created_at_date) + '</div>'
                : '';
            var timeTitle = s.created_at_human && s.created_at_human !== '-' ? (' title="' + escapeHtml(s.created_at_human) + '"') : '';

            var sheetNote = '';
            if (s.set_code && (s.sheet_count || 1) > 1) {
                sheetNote = '<div class="text-[11px] text-[#0284C7] font-medium mt-0.5">Lembar ' + (s.sheet_no || 1) + ' dari ' + s.sheet_count + '</div>';
            }

            var tplSub = '';
            if (s.is_manual_test) {
                var srcLabel = s.input_source === 'upload' ? 'Upload Foto' : 'Kamera';
                tplSub = '<div class="mt-0.5 flex flex-wrap items-center gap-1">' +
                    '<span class="px-1.5 py-0.5 rounded bg-sky-50 border border-[#0284C7]/30 text-[#0284C7] text-[10px] font-semibold">Uji Manual</span>' +
                    '<span class="text-[11px] text-[#6C757D]">' + escapeHtml(srcLabel) + '</span>' +
                    '</div>';
            } else if (s.template_id && s.template_id !== '-') {
                tplSub = '<div class="text-[11px] text-[#6C757D] mt-0.5">Template ' + escapeHtml(s.template_id) + '</div>';
            }

            var slotSummaryHtml = '<span class="text-[#212529] font-medium tabular-nums">' + (s.total_slots || 0) + ' slot</span>';
            if (s.slot_summary) {
                var sum = s.slot_summary;
                var subParts = [];
                if (sum.failed > 0) subParts.push('<span class="text-[#E04438] font-medium">' + sum.failed + ' gagal</span>');
                else if (sum.passed > 0) subParts.push('<span class="text-emerald-700">' + sum.passed + ' lulus</span>');
                if (sum.avg_score !== null && sum.avg_score !== undefined) {
                    subParts.push('<span>' + Math.round(Number(sum.avg_score) * 100) + '%</span>');
                }
                if (sum.manual_corrected_count > 0) {
                    subParts.push('<span class="text-[#0284C7] font-medium">' + sum.manual_corrected_count + ' dikoreksi</span>');
                }
                if (subParts.length) {
                    slotSummaryHtml += '<div class="text-[11px] text-[#6C757D] mt-0.5 tabular-nums">' + subParts.join(' &bull; ') + '</div>';
                }
            }

            var opCol = '';
            if (isAdmin) {
                var opName = s.operator_name ? escapeHtml(s.operator_name) : '-';
                var opNik = s.operator_nik ? '<div class="text-[11px] text-[#6C757D] tabular-nums">' + escapeHtml(s.operator_nik) + '</div>' : '';
                opCol = '<td class="px-5 py-3 text-[#212529]">' + opName + opNik + '</td>';
            }

            var actionsHtml = '<button type="button" data-action="detail" data-session-id="' + s.id + '" ' +
                'class="font-semibold text-[#0284C7] hover:underline cursor-pointer">Detail</button>';
            if (s.set_code && (s.sheet_count || 1) > 1) {
                actionsHtml += '<span class="mx-1.5 text-[#6C757D]/40">|</span>' +
                    '<a href="/check?set_code=' + encodeURIComponent(s.set_code) + '" onclick="event.stopPropagation()" ' +
                    'class="font-semibold text-[#212529] hover:text-[#0284C7] hover:underline">Lanjut</a>';
            }

            html += '<tr class="hover:bg-[#F8F9FA] cursor-pointer transition-colors dash-log-row" data-session-id="' + s.id + '">' +
                '<td class="px-5 py-3 font-semibold text-[#212529] whitespace-nowrap tabular-nums"' + timeTitle + '>' + timeMain + timeSub + '</td>' +
                '<td class="px-5 py-3"><span class="font-mono text-xs font-semibold text-[#212529]">' + escapeHtml(s.batch_code) + '</span>' + sheetNote + '</td>' +
                '<td class="px-5 py-3"><div class="font-semibold text-[#212529]">' + escapeHtml(s.reference_name) + '</div>' + tplSub + '</td>' +
                opCol +
                '<td class="px-5 py-3 text-center">' + slotSummaryHtml + '</td>' +
                '<td class="px-5 py-3 whitespace-nowrap">' + verdictBadge + '</td>' +
                '<td class="px-5 py-3 text-right whitespace-nowrap">' + actionsHtml + '</td>' +
                '</tr>';
        });

        recentTableBody.innerHTML = html;

        Array.prototype.forEach.call(recentTableBody.querySelectorAll('.dash-log-row'), function (tr) {
            tr.addEventListener('click', function () {
                var sid = tr.getAttribute('data-session-id');
                if (sid) openSessionDetailModal(sid);
            });
        });
        Array.prototype.forEach.call(recentTableBody.querySelectorAll('button[data-action="detail"]'), function (btn) {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                var sid = btn.getAttribute('data-session-id');
                if (sid) openSessionDetailModal(sid);
            });
        });
    }

    function updateLogPaginationUi(meta) {
        var cur = (meta && meta.current_page) ? meta.current_page : logState.page;
        var last = (meta && meta.last_page) ? Math.max(1, meta.last_page) : 1;
        var total = (meta && meta.total !== undefined) ? meta.total : 0;
        logState.page = cur;
        logState.lastPage = last;
        logState.total = total;

        if (logTotalBadge) {
            logTotalBadge.textContent = total.toLocaleString() + ' sesi';
        }
        if (logPageSummary) {
            logPageSummary.textContent = total > 0
                ? ('Total ' + total.toLocaleString() + ' sesi pemeriksaan')
                : 'Tidak ada sesi';
        }
        if (logPageInfo) {
            logPageInfo.textContent = 'Hal ' + cur + ' / ' + last;
        }
        if (logPrevBtn) logPrevBtn.disabled = cur <= 1;
        if (logNextBtn) logNextBtn.disabled = cur >= last;
    }

    function fetchInspectionLogs() {
        if (!recentTableBody) return;
        if (logAbort) {
            try { logAbort.abort(); } catch (e) {}
            logAbort = null;
        }
        try { logAbort = (typeof AbortController !== 'undefined') ? new AbortController() : null; }
        catch (e) { logAbort = null; }

        var params = new URLSearchParams();
        params.set('per_page', String(logState.perPage));
        params.set('page', String(logState.page));
        if (logState.q) params.set('q', logState.q);
        if (logState.verdict) params.set('verdict', logState.verdict);
        if (logState.dateScope) params.set('date_scope', logState.dateScope);
        if (logState.manualCorrected === '1') params.set('manual_corrected', '1');
        if (logState.testMode) params.set('test_mode', logState.testMode);

        var opts = { method: 'GET', headers: App.authHeaders() };
        if (logAbort && logAbort.signal) opts.signal = logAbort.signal;

        fetch('/api/check/sessions?' + params.toString(), opts)
            .then(function (res) {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(function (json) {
                logAbort = null;
                if (!json || !json.success) return;
                renderRecentSessions(json.data || []);
                updateLogPaginationUi(json.meta || {});
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                logAbort = null;
                console.error('Gagal mengambil log pemeriksaan:', err);
            });
    }

    function revokeModalBlobs() {
        while (modalBlobUrls.length) {
            try { URL.revokeObjectURL(modalBlobUrls.pop()); } catch (e) {}
        }
    }

    function closeSessionDetailModal() {
        if (modalAbort) {
            try { modalAbort.abort(); } catch (e) {}
            modalAbort = null;
        }
        revokeModalBlobs();
        if (dashSessionModal) dashSessionModal.classList.add('hidden');
    }

    function slotLabelName(slotNum) {
        var n = parseInt(slotNum, 10) || 1;
        if (n === 1) return 'Depan — Label 1';
        if (n === 2) return 'Depan — Label 2';
        if (n === 3) return 'Belakang — Label 1';
        if (n === 4) return 'Belakang — Label 2';
        return 'Slot ' + n;
    }

    function loadModalCaptureImage(imageUrl, imgEl, statusEl) {
        if (!imageUrl || !imgEl) {
            if (statusEl) statusEl.textContent = 'Gambar tidak tersedia';
            return;
        }
        fetch(imageUrl, { headers: App.authHeaders({ 'Accept': 'image/*' }) })
            .then(function (res) {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.blob();
            })
            .then(function (blob) {
                if (!imgEl.isConnected) return;
                var objUrl = URL.createObjectURL(blob);
                modalBlobUrls.push(objUrl);
                imgEl.src = objUrl;
                imgEl.classList.remove('hidden');
                if (statusEl) statusEl.classList.add('hidden');
            })
            .catch(function () {
                if (!imgEl.isConnected) return;
                if (statusEl) statusEl.textContent = 'Gambar tidak tersedia / terhapus';
            });
    }

    function renderSessionDetailModal(data) {
        var sess = (data && data.session) ? data.session : {};
        var caps = (data && Array.isArray(data.captures)) ? data.captures : [];
        var refObj = (data && data.reference) ? data.reference : (sess.reference || null);
        var manualRefObj = (data && data.manual_reference) ? data.manual_reference : (sess.manual_reference || null);

        var sessVerdict = 'PENDING';
        if (sess.compare_status === 'match') sessVerdict = 'PASS';
        else if (sess.compare_status === 'mismatch' || sess.compare_status === 'partial') sessVerdict = 'FAIL';

        if (dashModalTitle) dashModalTitle.textContent = sess.batch_code || ('SES-' + (sess.id || '-'));
        if (dashModalVerdictBadge) {
            dashModalVerdictBadge.innerHTML = verdictBadgeHtml(sessVerdict);
        }

        if (dashModalSetBadge) {
            if (sess.set_code && (sess.sheet_count || 1) > 1) {
                dashModalSetBadge.textContent = 'Lembar ' + (sess.sheet_no || 1) + ' dari ' + sess.sheet_count;
                dashModalSetBadge.classList.remove('hidden');
            } else {
                dashModalSetBadge.classList.add('hidden');
            }
        }

        if (dashModalRef) {
            var refLabel;
            if (sess.is_manual_test) {
                refLabel = manualRefObj
                    ? (manualRefObj.name + ' (Manual)')
                    : ((sess.template_name || 'Reference Manual dihapus') + ' (Manual)');
            } else {
                refLabel = refObj
                    ? (refObj.name || refObj.template_name || ('Acuan #' + refObj.id))
                    : 'Acuan sudah dihapus';
                if (refObj && refObj.template_id) refLabel += ' (' + refObj.template_id + ')';
            }
            dashModalRef.textContent = refLabel;
            dashModalRef.title = refLabel;
        }
        if (dashModalMatchNote) {
            var matchMode = sess.match_mode ? String(sess.match_mode) : '';
            var rawScore = (sess.auto_match_score !== undefined && sess.auto_match_score !== null)
                ? Number(sess.auto_match_score)
                : null;
            var scorePct = (rawScore !== null && !isNaN(rawScore))
                ? (Math.round((rawScore <= 1 ? rawScore * 100 : rawScore)) + '%')
                : '';
            var matchNote = '';
            if (sess.is_manual_test || matchMode === 'manual_reference') {
                var srcTxt = sess.input_source === 'upload' ? 'Upload Foto' : 'Kamera';
                matchNote = 'Uji Reference Manual · ' + srcTxt;
            } else if (matchMode === 'auto_confident') {
                matchNote = 'Deteksi otomatis' + (scorePct ? ' (' + scorePct + ')' : '');
            } else if (matchMode === 'ambiguous_picked') {
                matchNote = 'Dipilih dari kandidat ambigu' + (scorePct ? ' (' + scorePct + ')' : '');
            } else if (matchMode === 'auto_override') {
                matchNote = 'Diubah manual dari hasil deteksi';
            } else if (matchMode === 'manual_pool') {
                matchNote = 'Dipilih dari Pool Aktif';
            }
            if (matchNote) {
                dashModalMatchNote.textContent = matchNote;
                dashModalMatchNote.title = matchNote;
                dashModalMatchNote.classList.remove('hidden');
            } else {
                dashModalMatchNote.textContent = '';
                dashModalMatchNote.classList.add('hidden');
            }
        }

        if (dashModalOperator) {
            var opObj = sess.user || null;
            var opTxt = opObj ? (opObj.name + (opObj.nik ? ' (' + opObj.nik + ')' : '')) : '-';
            dashModalOperator.textContent = opTxt;
            dashModalOperator.title = opTxt;
        }

        if (dashModalTime) {
            var dtStr = '-';
            if (sess.created_at) {
                try {
                    dtStr = new Date(sess.created_at).toLocaleString('id-ID', {
                        day: '2-digit', month: 'short', year: 'numeric',
                        hour: '2-digit', minute: '2-digit'
                    });
                } catch (e) { dtStr = sess.created_at; }
            }
            dashModalTime.textContent = dtStr;
        }
        if (dashModalDuration) {
            var procSec = (sess.processing_time_total_seconds !== undefined && sess.processing_time_total_seconds !== null && !isNaN(Number(sess.processing_time_total_seconds)))
                ? Number(sess.processing_time_total_seconds)
                : ((sess.roundtrip_seconds !== undefined && sess.roundtrip_seconds !== null && !isNaN(Number(sess.roundtrip_seconds)))
                    ? Number(sess.roundtrip_seconds)
                    : null);
            var durParts = [];
            if (procSec !== null) {
                durParts.push('Proses AI ' + procSec.toFixed(2) + ' dtk');
            }
            if (sess.split_preview_time_seconds !== undefined && sess.split_preview_time_seconds !== null && !isNaN(Number(sess.split_preview_time_seconds))) {
                durParts.push('Preview ' + Number(sess.split_preview_time_seconds).toFixed(1) + ' dtk');
            }
            if (sess.avg_ocr_confidence !== undefined && sess.avg_ocr_confidence !== null && !isNaN(Number(sess.avg_ocr_confidence))) {
                durParts.push('OCR ' + Math.round(Number(sess.avg_ocr_confidence) * 100) + '%');
            }
            if (durParts.length) {
                var durText = durParts.join(' · ');
                dashModalDuration.textContent = durText;
                dashModalDuration.title = durText;
                dashModalDuration.classList.remove('hidden');
            } else {
                dashModalDuration.textContent = '';
                dashModalDuration.classList.add('hidden');
            }
        }

        var passCnt = 0, failCnt = 0, skipCnt = 0, scoreSum = 0, scoreCnt = 0;
        caps.forEach(function (c) {
            var sim = c.similarity || null;
            var sv = (sim && sim.verdict) ? String(sim.verdict).toUpperCase()
                : (c.compare_verdict ? String(c.compare_verdict).toUpperCase()
                    : (c.is_match !== undefined && c.is_match !== null ? (c.is_match ? 'PASS' : 'FAIL') : 'PENDING'));
            if (sv === 'PASS') passCnt++;
            else if (sv === 'FAIL') failCnt++;
            else if (sv === 'SKIP') skipCnt++;
            var sc = (sim && sim.score !== undefined && sim.score !== null) ? Number(sim.score)
                : (c.compare_score !== null && c.compare_score !== undefined ? Number(c.compare_score) : null);
            if (sc !== null && !isNaN(sc)) { scoreSum += sc; scoreCnt++; }
        });
        if (dashModalSummary) {
            var sumParts = [];
            if (passCnt > 0) sumParts.push(passCnt + ' lulus');
            if (failCnt > 0) sumParts.push(failCnt + ' gagal');
            if (skipCnt > 0) sumParts.push(skipCnt + ' dilewati');
            if (!sumParts.length) sumParts.push(caps.length + ' slot');
            if (scoreCnt > 0) sumParts.push('rata-rata ' + Math.round((scoreSum / scoreCnt) * 100) + '%');
            dashModalSummary.textContent = sumParts.join(', ');
        }

        if (dashModalResumeLink) {
            if (sess.set_code && (sess.sheet_count || 1) > 1) {
                dashModalResumeLink.href = '/check?set_code=' + encodeURIComponent(sess.set_code);
                dashModalResumeLink.classList.remove('hidden');
            } else {
                dashModalResumeLink.classList.add('hidden');
            }
        }

        if (dashModalSlots) {
            dashModalSlots.innerHTML = '';
            if (!caps.length) {
                dashModalSlots.innerHTML = '<div class="text-xs text-[#6C757D] py-8 text-center">Belum ada data capture slot pada sesi ini.</div>';
            } else {
                caps.forEach(function (c) {
                    var sim = c.similarity || null;
                    var sv = (sim && sim.verdict) ? String(sim.verdict).toUpperCase()
                        : (c.compare_verdict ? String(c.compare_verdict).toUpperCase()
                            : (c.is_match !== undefined && c.is_match !== null ? (c.is_match ? 'PASS' : 'FAIL') : 'PENDING'));
                    var sc = (sim && sim.score !== undefined && sim.score !== null) ? Number(sim.score)
                        : (c.compare_score !== null && c.compare_score !== undefined ? Number(c.compare_score) : null);
                    var pctText = (sc !== null && !isNaN(sc)) ? (Math.round(sc * 1000) / 10) + '%' : '-';

                    var row = document.createElement('div');
                    row.className = 'p-4 sm:px-5 grid grid-cols-1 sm:grid-cols-[148px_1fr] gap-4 items-start bg-white';

                    // Left: Specimen photo tray (#212529 matches reference/check views)
                    var imgWrap = document.createElement('div');
                    imgWrap.className = 'h-32 sm:h-28 rounded-lg bg-[#212529] flex items-center justify-center overflow-hidden relative';
                    var imgStatus = document.createElement('span');
                    imgStatus.className = 'text-[11px] text-white/70 px-2.5 text-center leading-snug';
                    if (c.image_purged) {
                        imgStatus.textContent = 'Foto dihapus (retensi)';
                        imgWrap.appendChild(imgStatus);
                    } else if (c.image_url) {
                        imgStatus.textContent = 'Memuat foto...';
                        var imgEl = document.createElement('img');
                        imgEl.alt = slotLabelName(c.slot_number);
                        imgEl.className = 'hidden w-full h-full object-contain';
                        imgWrap.appendChild(imgStatus);
                        imgWrap.appendChild(imgEl);
                        loadModalCaptureImage(c.image_url, imgEl, imgStatus);
                    } else {
                        imgStatus.textContent = 'Foto tidak tersedia';
                        imgWrap.appendChild(imgStatus);
                    }
                    row.appendChild(imgWrap);

                    // Right: Slot header + OCR text + findings
                    var rightCol = document.createElement('div');
                    rightCol.className = 'min-w-0 space-y-2';

                    var header = document.createElement('div');
                    header.className = 'flex flex-wrap items-center justify-between gap-2';

                    var titleGroup = document.createElement('div');
                    titleGroup.className = 'flex items-center gap-2.5 flex-wrap';
                    titleGroup.innerHTML =
                        '<span class="text-xs font-bold text-[#212529]">' + escapeHtml(slotLabelName(c.slot_number)) + '</span>' +
                        verdictBadgeHtml(sv) +
                        '<span class="text-xs font-semibold text-[#212529] tabular-nums">' + escapeHtml(pctText) + '</span>';

                    var engineParts = [];
                    if (c.ocr_engine) {
                        engineParts.push(c.ocr_rec_model ? (c.ocr_engine + ' / ' + c.ocr_rec_model) : c.ocr_engine);
                    }
                    var compEng = (sim && sim.compare_engine) || c.compare_engine || c.compare_model;
                    if (compEng) engineParts.push(compEng);
                    if (c.processing_time_seconds !== undefined && c.processing_time_seconds !== null && !isNaN(Number(c.processing_time_seconds))) {
                        engineParts.push(Number(c.processing_time_seconds).toFixed(2) + ' dtk');
                    }
                    if (c.ocr_confidence !== undefined && c.ocr_confidence !== null && !isNaN(Number(c.ocr_confidence))) {
                        engineParts.push('OCR ' + Math.round(Number(c.ocr_confidence) * 100) + '%');
                    }

                    var engineInfo = document.createElement('span');
                    engineInfo.className = 'text-[11px] text-[#6C757D] tabular-nums';
                    engineInfo.textContent = engineParts.join(' / ');

                    header.appendChild(titleGroup);
                    if (engineParts.length) header.appendChild(engineInfo);
                    rightCol.appendChild(header);

                    // Clean OCR text block (no nested border cards)
                    var pre = document.createElement('pre');
                    pre.className = 'text-xs font-mono text-[#212529] bg-[#F8F9FA] rounded-lg px-3 py-2 whitespace-pre-wrap break-words max-h-32 overflow-y-auto leading-relaxed';
                    var rawCleaned = c.cleaned_text != null ? String(c.cleaned_text).trim() : '';
                    if (rawCleaned.toLowerCase() === 'none') {
                        pre.textContent = 'Label kosong (tidak ada teks terdeteksi)';
                        pre.className = 'text-xs italic text-[#6C757D] bg-[#F8F9FA] rounded-lg px-3 py-2';
                    } else if (rawCleaned !== '') {
                        pre.textContent = c.cleaned_text;
                    } else {
                        pre.textContent = 'Belum ada hasil teks OCR';
                        pre.className = 'text-xs italic text-[#6C757D] bg-[#F8F9FA] rounded-lg px-3 py-2';
                    }
                    rightCol.appendChild(pre);

                    // Bila sesi Uji Reference Manual, tampilkan teks acuan ground truth slot ini
                    if (sess.is_manual_test && manualRefObj && Array.isArray(manualRefObj.sheets)) {
                        var mSheetNo = Number(sess.sheet_no || 1);
                        var mSheet = null;
                        for (var ms = 0; ms < manualRefObj.sheets.length; ms++) {
                            if (Number(manualRefObj.sheets[ms].sheet_no) === mSheetNo) {
                                mSheet = manualRefObj.sheets[ms];
                                break;
                            }
                        }
                        if (!mSheet) mSheet = manualRefObj.sheets[0] || null;
                        var slotKeyMap = { 1: 'front1_text', 2: 'front2_text', 3: 'back1_text', 4: 'back2_text' };
                        var mKey = slotKeyMap[Number(c.slot_number)] || 'front1_text';
                        var mText = (mSheet && mSheet[mKey] != null) ? String(mSheet[mKey]).trim() : '';
                        var refDetails = document.createElement('details');
                        refDetails.className = 'rounded-lg border border-[#0284C7]/25 bg-sky-50/40 px-3 py-1.5 text-xs';
                        var refSum = document.createElement('summary');
                        refSum.className = 'cursor-pointer font-semibold text-[#0284C7] select-none';
                        refSum.textContent = 'Lihat Teks Acuan Reference Manual';
                        var refPre = document.createElement('pre');
                        refPre.className = 'mt-1.5 font-mono text-[11px] text-[#212529] whitespace-pre-wrap break-words max-h-36 overflow-y-auto leading-relaxed';
                        refPre.textContent = mText !== '' ? mText : '(kosong / SKIP)';
                        refDetails.appendChild(refSum);
                        refDetails.appendChild(refPre);
                        rightCol.appendChild(refDetails);
                    }

                    // Care symbols if available (cache or DB fallback)
                    var iconFmt = (c.icon_summary && c.icon_summary.formatted_text) ? c.icon_summary.formatted_text : (c.icon_labels_text || '');
                    var iconCnt = (c.icon_summary && c.icon_summary.icon_count !== undefined && c.icon_summary.icon_count !== null)
                        ? Number(c.icon_summary.icon_count)
                        : (c.icon_count !== undefined && c.icon_count !== null ? Number(c.icon_count) : 0);
                    if (iconFmt && iconFmt !== '[]') {
                        var iconLine = document.createElement('p');
                        iconLine.className = 'text-[11px] text-[#6C757D]';
                        var matchMeta = '';
                        var iMatch = (c.icon_match !== undefined && c.icon_match !== null)
                            ? Boolean(c.icon_match)
                            : ((c.visual_checks && c.visual_checks.icon_match !== undefined && c.visual_checks.icon_match !== null) ? Boolean(c.visual_checks.icon_match) : null);
                        var iScore = (c.icon_score !== undefined && c.icon_score !== null && !isNaN(Number(c.icon_score)))
                            ? Math.round(Number(c.icon_score) * 100) + '%'
                            : ((c.visual_checks && c.visual_checks.icon_score !== undefined && c.visual_checks.icon_score !== null) ? Math.round(Number(c.visual_checks.icon_score) * 100) + '%' : '');
                        if (iMatch !== null) {
                            matchMeta = iMatch
                                ? (' <span class="text-emerald-700 font-medium">· Sesuai' + (iScore ? ' (' + iScore + ')' : '') + '</span>')
                                : (' <span class="text-[#B42318] font-medium">· Berbeda' + (iScore ? ' (' + iScore + ')' : '') + '</span>');
                        }
                        iconLine.innerHTML = '<span class="font-semibold text-[#212529]">Simbol perawatan (' + iconCnt + '):</span> ' +
                            escapeHtml(iconFmt) + matchMeta;
                        rightCol.appendChild(iconLine);
                    }

                    // Diffs / Notes (only when relevant)
                    var reasonTxt = (sim && sim.reason) || c.compare_notes || c.error_message || '';
                    var diffDetails = (sim && Array.isArray(sim.diff_details)) ? sim.diff_details : [];
                    var geminiDiffs = (sim && Array.isArray(sim.gemini_diffs)) ? sim.gemini_diffs : (Array.isArray(c.gemini_diffs_json) ? c.gemini_diffs_json : []);
                    if (reasonTxt || diffDetails.length || geminiDiffs.length) {
                        var noteBox = document.createElement('div');
                        noteBox.className = 'text-[11px] pl-2.5 border-l-2 space-y-0.5 ' +
                            (sv === 'FAIL' ? 'border-[#E04438] text-[#B42318]' : 'border-[#6C757D]/30 text-[#6C757D]');
                        var linesOut = [];
                        if (reasonTxt) linesOut.push('<div>' + escapeHtml(reasonTxt) + '</div>');
                        if (diffDetails.length) {
                            diffDetails.slice(0, 3).forEach(function (dd) {
                                linesOut.push('<div class="font-mono text-[11px]">' +
                                    escapeHtml(dd.ref_text || '-') + ' &rarr; ' + escapeHtml(dd.check_text || '-') + '</div>');
                            });
                            if (diffDetails.length > 3) {
                                linesOut.push('<div class="italic">+' + (diffDetails.length - 3) + ' perbedaan lainnya</div>');
                            }
                        } else if (geminiDiffs.length) {
                            geminiDiffs.slice(0, 3).forEach(function (gd) {
                                linesOut.push('<div class="font-mono text-[11px]">' +
                                    escapeHtml(gd.teks_acuan || '-') + ' &rarr; ' + escapeHtml(gd.teks_check || '-') + '</div>');
                            });
                        }
                        noteBox.innerHTML = linesOut.join('');
                        rightCol.appendChild(noteBox);
                    }

                    // Tahap 4: Riwayat koreksi manual + tombol Koreksi slot PASS di Modal Detail
                    var isOwnerOrAdmin = currentUserRole === 'admin' ||
                        (currentUserId !== null && sess.user_id != null && Number(currentUserId) === Number(sess.user_id));

                    if (c.manual_corrected || c.cleaned_text_original !== null) {
                        var auditWrap = document.createElement('div');
                        auditWrap.className = 'border-l-2 border-[#0284C7] pl-3 py-0.5 text-xs text-[#212529] space-y-1';

                        var auditTxt = c.manual_corrected
                            ? ('Dikoreksi oleh <strong>' + escapeHtml(c.text_edited_by_name || 'User') + '</strong>')
                            : ('Terakhir diperbarui oleh <strong>' + escapeHtml(c.text_edited_by_name || 'User') + '</strong>');
                        if (c.text_edited_at) {
                            try {
                                var dObj = new Date(c.text_edited_at);
                                if (!isNaN(dObj.getTime())) {
                                    auditTxt += ' pada ' + escapeHtml(dObj.toLocaleString('id-ID', {
                                        day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit'
                                    }));
                                }
                            } catch (e) {}
                        }
                        if (c.manual_corrected && c.compare_score_original !== undefined && c.compare_score_original !== null && !isNaN(Number(c.compare_score_original))) {
                            var origP = Math.round(Number(c.compare_score_original) * 100) + '%';
                            var nowP = (c.compare_score !== undefined && c.compare_score !== null && !isNaN(Number(c.compare_score)))
                                ? Math.round(Number(c.compare_score) * 100) + '%'
                                : pctText;
                            auditTxt += ', skor asli ' + escapeHtml(origP) + ' menjadi ' + escapeHtml(nowP);
                        }
                        var auditLine = document.createElement('p');
                        auditLine.className = 'text-[11px] leading-relaxed text-[#212529]';
                        auditLine.innerHTML = auditTxt;
                        auditWrap.appendChild(auditLine);

                        if (c.text_edit_note) {
                            var auditNote = document.createElement('p');
                            auditNote.className = 'text-[11px] text-[#6C757D]';
                            auditNote.textContent = 'Catatan: ' + c.text_edit_note;
                            auditWrap.appendChild(auditNote);
                        }

                        if (c.cleaned_text_original !== undefined && c.cleaned_text_original !== null) {
                            var origDetails = document.createElement('details');
                            origDetails.className = 'pt-0.5';
                            var origSum = document.createElement('summary');
                            origSum.className = 'cursor-pointer text-[11px] font-medium text-[#0284C7] hover:underline select-none';
                            origSum.textContent = 'Lihat teks asli model';
                            var origPre = document.createElement('pre');
                            origPre.className = 'mt-1.5 text-[11px] font-mono leading-5 bg-[#F8F9FA] border border-[#DEE2E6] rounded-lg px-2.5 py-2 whitespace-pre-wrap break-words text-[#495057] max-h-28 overflow-y-auto';
                            origPre.textContent = String(c.cleaned_text_original || '');
                            origDetails.appendChild(origSum);
                            origDetails.appendChild(origPre);
                            auditWrap.appendChild(origDetails);
                        }

                        rightCol.appendChild(auditWrap);
                    }

                    if (isOwnerOrAdmin && sv === 'PASS' && c.id) {
                        var modalEditBar = document.createElement('div');
                        modalEditBar.className = 'flex flex-wrap items-center gap-3 pt-0.5';

                        var modalEditBtn = document.createElement('button');
                        modalEditBtn.type = 'button';
                        modalEditBtn.className = 'text-xs font-semibold text-[#0284C7] hover:underline cursor-pointer';
                        modalEditBtn.textContent = 'Koreksi teks';
                        modalEditBar.appendChild(modalEditBtn);

                        if (c.cleaned_text_original !== undefined && c.cleaned_text_original !== null) {
                            var modalRevBtn = document.createElement('button');
                            modalRevBtn.type = 'button';
                            modalRevBtn.className = 'text-xs font-medium text-[#6C757D] hover:text-[#E04438] hover:underline cursor-pointer';
                            modalRevBtn.textContent = 'Kembalikan ke teks asli';
                            modalRevBtn.onclick = function () {
                                if (!window.confirm('Kembalikan teks dan skor slot ini ke hasil asli model?')) return;
                                modalRevBtn.disabled = true;
                                fetch('/api/check/captures/' + encodeURIComponent(c.id) + '/text/revert', {
                                    method: 'POST',
                                    headers: App.authHeaders({ 'Accept': 'application/json' })
                                }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, json: j }; }); })
                                  .then(function (resp) {
                                      if (!resp.ok || !resp.json || !resp.json.success) {
                                          throw new Error((resp.json && resp.json.message) || 'Gagal mengembalikan teks.');
                                      }
                                      openSessionDetailModal(sess.id);
                                      fetchInspectionLogs();
                                  })
                                  .catch(function (err) {
                                      modalRevBtn.disabled = false;
                                      window.alert((err && err.message) || 'Gagal mengembalikan teks.');
                                  });
                            };
                            modalEditBar.appendChild(modalRevBtn);
                        }

                        var inlineForm = document.createElement('div');
                        inlineForm.className = 'hidden space-y-2.5 pt-1';

                        var mHintBar = document.createElement('div');
                        mHintBar.className = 'flex items-center justify-between text-[11px] text-[#6C757D]';
                        mHintBar.innerHTML = '<span>Bandingkan langsung dengan foto di kiri</span><span>Ctrl+Enter simpan · Esc tutup</span>';

                        var mFrame = document.createElement('div');
                        mFrame.className = 'rounded-lg border border-[#CBD5E1] bg-white overflow-hidden transition-shadow focus-within:ring-2 focus-within:ring-[#0284C7]/25 focus-within:border-[#0284C7]';

                        var mCodeSurface = document.createElement('div');
                        mCodeSurface.className = 'flex items-stretch';

                        var mGutter = document.createElement('pre');
                        mGutter.setAttribute('aria-hidden', 'true');
                        mGutter.className = 'w-9 shrink-0 select-none bg-[#F8F9FA] border-r border-[#DEE2E6] py-2 px-2 text-right font-mono text-[11px] leading-6 text-[#6C757D] tabular-nums overflow-hidden';

                        var mTa = document.createElement('textarea');
                        mTa.rows = 6;
                        mTa.spellcheck = false;
                        mTa.className = 'w-full min-h-[152px] resize-y bg-white py-2 px-3 text-[13px] font-mono leading-6 text-[#212529] focus:outline-none';
                        mTa.value = String(c.cleaned_text || '');

                        function syncModalGutter() {
                            var cnt = Math.max(1, String(mTa.value || '').split(/\r?\n/).length);
                            var nums = [];
                            for (var n = 1; n <= cnt; n++) nums.push(String(n));
                            mGutter.textContent = nums.join('\n');
                        }
                        syncModalGutter();
                        mTa.addEventListener('scroll', function () {
                            mGutter.scrollTop = mTa.scrollTop;
                        });

                        mCodeSurface.appendChild(mGutter);
                        mCodeSurface.appendChild(mTa);

                        var mSugRibbon = document.createElement('div');
                        mSugRibbon.className = 'border-t border-[#DEE2E6] bg-[#F8F9FA] px-3 py-2 space-y-1.5';
                        var mSugHead = document.createElement('div');
                        mSugHead.className = 'flex items-center justify-between text-[11px]';
                        var mSugTitle = document.createElement('span');
                        mSugTitle.className = 'font-medium text-[#6C757D]';
                        mSugTitle.textContent = 'Pemeriksa ejaan (opsional)';
                        var mSugReload = document.createElement('button');
                        mSugReload.type = 'button';
                        mSugReload.className = 'font-medium text-[#0284C7] hover:underline cursor-pointer';
                        mSugReload.textContent = 'Periksa ulang';
                        mSugHead.appendChild(mSugTitle);
                        mSugHead.appendChild(mSugReload);
                        var mSugBody = document.createElement('div');
                        mSugBody.className = 'flex flex-wrap items-center gap-1.5 text-[11px] text-[#6C757D]';
                        mSugRibbon.appendChild(mSugHead);
                        mSugRibbon.appendChild(mSugBody);

                        mFrame.appendChild(mCodeSurface);
                        mFrame.appendChild(mSugRibbon);

                        var mNote = document.createElement('input');
                        mNote.type = 'text';
                        mNote.maxLength = 255;
                        mNote.className = 'w-full rounded-lg border border-[#DEE2E6] bg-[#F8F9FA] px-3 py-1.5 text-xs text-[#212529] placeholder-[#6C757D]/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0284C7]/25 focus:border-[#0284C7]';
                        mNote.placeholder = 'Catatan alasan koreksi (opsional)';

                        var mPreview = document.createElement('div');
                        mPreview.className = 'hidden rounded-lg px-3 py-1.5 text-xs font-medium';

                        var mErr = document.createElement('p');
                        mErr.className = 'hidden text-xs font-medium text-[#E04438]';

                        var mBtns = document.createElement('div');
                        mBtns.className = 'flex flex-wrap items-center gap-2';

                        var mRecBtn = document.createElement('button');
                        mRecBtn.type = 'button';
                        mRecBtn.className = 'px-3 py-1.5 rounded-lg border border-[#CED4DA] bg-white text-xs font-semibold text-[#212529] hover:bg-[#E9ECEF] cursor-pointer disabled:opacity-50';
                        mRecBtn.textContent = 'Hitung ulang';

                        var mSaveBtn = document.createElement('button');
                        mSaveBtn.type = 'button';
                        mSaveBtn.className = 'px-3.5 py-1.5 rounded-lg bg-[#0284C7] text-white text-xs font-semibold hover:bg-[#0369A1] cursor-pointer disabled:opacity-50';
                        mSaveBtn.textContent = 'Simpan perubahan';

                        var mCancelBtn = document.createElement('button');
                        mCancelBtn.type = 'button';
                        mCancelBtn.className = 'px-3 py-1.5 rounded-lg border border-[#CED4DA] bg-white text-xs font-medium text-[#6C757D] hover:text-[#212529] cursor-pointer';
                        mCancelBtn.textContent = 'Batal';

                        mBtns.appendChild(mRecBtn);
                        mBtns.appendChild(mSaveBtn);
                        mBtns.appendChild(mCancelBtn);

                        inlineForm.appendChild(mHintBar);
                        inlineForm.appendChild(mFrame);
                        inlineForm.appendChild(mNote);
                        inlineForm.appendChild(mPreview);
                        inlineForm.appendChild(mErr);
                        inlineForm.appendChild(mBtns);

                        var mBlocked = false;
                        var mAccepted = [];
                        var mIgnored = {};
                        var mSugSeq = 0;
                        var mSugTimer = null;

                        function modalSugLineIdx(sug) {
                            if (!sug || typeof sug !== 'object') return -1;
                            if (sug.line_index !== undefined && sug.line_index !== null && !isNaN(Number(sug.line_index))) {
                                return Number(sug.line_index);
                            }
                            if (sug.line !== undefined && sug.line !== null && !isNaN(Number(sug.line))) {
                                return Math.max(0, Number(sug.line) - 1);
                            }
                            return -1;
                        }

                        function applyModalToken(text, sug, next) {
                            var raw = String(text || '');
                            var lines = raw.split(/\r?\n/);
                            var li = modalSugLineIdx(sug);
                            var orig = String((sug && sug.original) || '');
                            if (!orig || !next) return raw;
                            if (!isNaN(li) && li >= 0 && li < lines.length) {
                                var ln = lines[li];
                                var sp = Array.isArray(sug.span)
                                    ? sug.span
                                    : ((sug && sug.start !== undefined && sug.end !== undefined) ? [sug.start, sug.end] : null);
                                if (sp && sp.length === 2 && ln.slice(Number(sp[0]), Number(sp[1])) === orig) {
                                    lines[li] = ln.slice(0, Number(sp[0])) + next + ln.slice(Number(sp[1]));
                                    return lines.join('\n');
                                }
                                var pos = ln.indexOf(orig);
                                if (pos !== -1) {
                                    lines[li] = ln.slice(0, pos) + next + ln.slice(pos + orig.length);
                                    return lines.join('\n');
                                }
                            }
                            return raw;
                        }

                        function renderModalSugs(resp, loading) {
                            mSugBody.innerHTML = '';
                            if (loading) {
                                mSugBody.textContent = 'Memeriksa ejaan...';
                                return;
                            }
                            if (!resp || resp.unavailable) {
                                mSugBody.textContent = 'Pemeriksa ejaan offline — silakan edit manual.';
                                return;
                            }
                            var all = Array.isArray(resp.data && resp.data.suggestions) ? resp.data.suggestions : [];
                            var visible = all.filter(function (s) {
                                var li = modalSugLineIdx(s);
                                return !mIgnored[String(li) + ':' + String(s.original)];
                            });
                            if (!visible.length) {
                                mSugBody.textContent = 'Tidak ada saran perubahan ejaan';
                                return;
                            }
                            visible.forEach(function (sug) {
                                var li = modalSugLineIdx(sug);
                                var key = String(li) + ':' + String(sug.original);
                                var grp = document.createElement('div');
                                grp.className = 'inline-flex flex-wrap items-center gap-1 rounded-md border border-[#DEE2E6] bg-white px-2 py-1';
                                var loc = document.createElement('span');
                                loc.className = 'text-[10px] text-[#6C757D] tabular-nums';
                                var scTag = (sug.script && sug.script !== 'latin') ? (' · ' + String(sug.script)) : '';
                                loc.textContent = 'B' + (li >= 0 ? (li + 1) : 1) + scTag;
                                grp.appendChild(loc);
                                var oSpan = document.createElement('span');
                                oSpan.className = 'line-through font-mono text-[11px] text-[#6C757D]';
                                oSpan.textContent = sug.original;
                                grp.appendChild(oSpan);
                                (Array.isArray(sug.candidates) ? sug.candidates : []).forEach(function (candRaw) {
                                    var candText = (candRaw && typeof candRaw === 'object') ? String(candRaw.text || '') : String(candRaw || '');
                                    var candReason = (candRaw && typeof candRaw === 'object' && candRaw.reason) ? candRaw.reason : sug.reason;
                                    if (!candText) return;
                                    var cb = document.createElement('button');
                                    cb.type = 'button';
                                    cb.className = 'px-1.5 py-0.5 rounded bg-sky-50 hover:bg-[#0284C7] hover:text-white text-[#0284C7] font-mono font-semibold text-[11px] cursor-pointer transition';
                                    cb.textContent = candText;
                                    cb.onclick = function () {
                                        var nxt = applyModalToken(mTa.value, sug, candText);
                                        if (nxt !== mTa.value) {
                                            mTa.value = nxt;
                                            syncModalGutter();
                                            mAccepted.push({
                                                from: sug.original,
                                                to: candText,
                                                line_index: li,
                                                reason: candReason || 'edit_distance'
                                            });
                                            mBlocked = false;
                                            mSaveBtn.disabled = false;
                                            mPreview.classList.add('hidden');
                                            scheduleModalSugs(60);
                                        }
                                        mTa.focus();
                                    };
                                    grp.appendChild(cb);
                                });
                                var ign = document.createElement('button');
                                ign.type = 'button';
                                ign.className = 'ml-0.5 text-[#6C757D] hover:text-[#212529] text-xs leading-none px-0.5 cursor-pointer';
                                ign.textContent = '×';
                                ign.onclick = function () {
                                    mIgnored[key] = true;
                                    renderModalSugs(resp, false);
                                };
                                grp.appendChild(ign);
                                mSugBody.appendChild(grp);
                            });
                        }

                        function scheduleModalSugs(delay) {
                            if (mSugTimer) clearTimeout(mSugTimer);
                            mSugTimer = setTimeout(function () {
                                var txt = String(mTa.value || '').trim();
                                if (!txt) {
                                    renderModalSugs({ unavailable: false, data: { suggestions: [] } }, false);
                                    return;
                                }
                                var mySeq = ++mSugSeq;
                                renderModalSugs(null, true);
                                fetch('/api/ocr/suggest-corrections', {
                                    method: 'POST',
                                    headers: App.authHeaders({ 'Accept': 'application/json', 'Content-Type': 'application/json' }),
                                    body: JSON.stringify({ text: mTa.value, mode: 'check' })
                                }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, json: j }; }); })
                                  .then(function (resp) {
                                      if (mySeq !== mSugSeq) return;
                                      if (!resp.ok || !resp.json || !resp.json.success) {
                                          renderModalSugs({ unavailable: true }, false);
                                          return;
                                      }
                                      renderModalSugs({ unavailable: !!resp.json.unavailable, data: resp.json.data }, false);
                                  })
                                  .catch(function () {
                                      if (mySeq !== mSugSeq) return;
                                      renderModalSugs({ unavailable: true }, false);
                                  });
                            }, delay);
                        }

                        mSugReload.onclick = function () { mIgnored = {}; scheduleModalSugs(0); };
                        mTa.addEventListener('input', function () {
                            syncModalGutter();
                            mBlocked = false;
                            mSaveBtn.disabled = false;
                            mPreview.classList.add('hidden');
                            scheduleModalSugs(450);
                        });
                        mTa.addEventListener('keydown', function (ev) {
                            if ((ev.ctrlKey || ev.metaKey) && ev.key === 'Enter') {
                                ev.preventDefault();
                                mSaveBtn.click();
                            } else if (ev.key === 'Escape') {
                                ev.preventDefault();
                                mCancelBtn.click();
                            }
                        });
                        modalEditBtn.onclick = function () {
                            var opening = inlineForm.classList.contains('hidden');
                            inlineForm.classList.toggle('hidden', !opening);
                            pre.classList.toggle('hidden', opening);
                            modalEditBtn.textContent = opening ? 'Tutup editor' : 'Koreksi teks';
                            if (opening) {
                                scheduleModalSugs(50);
                                setTimeout(function () { if (mTa.isConnected) mTa.focus(); }, 30);
                            }
                        };
                        mCancelBtn.onclick = function () {
                            inlineForm.classList.add('hidden');
                            pre.classList.remove('hidden');
                            modalEditBtn.textContent = 'Koreksi teks';
                        };
                        mRecBtn.onclick = function () {
                            var v = String(mTa.value || '').trim();
                            if (!v) return;
                            mErr.classList.add('hidden');
                            mRecBtn.disabled = true;
                            mRecBtn.textContent = 'Menghitung...';
                            fetch('/api/check/captures/' + encodeURIComponent(c.id) + '/recompare-preview', {
                                method: 'POST',
                                headers: App.authHeaders({ 'Accept': 'application/json', 'Content-Type': 'application/json' }),
                                body: JSON.stringify({ text: v })
                            }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, json: j }; }); })
                              .then(function (resp) {
                                  mRecBtn.disabled = false;
                                  mRecBtn.textContent = 'Hitung ulang';
                                  if (!resp.ok || !resp.json || !resp.json.success) {
                                      throw new Error((resp.json && resp.json.message) || 'Gagal hitung ulang.');
                                  }
                                  var d = resp.json.data || {};
                                  mPreview.classList.remove('hidden');
                                  if (resp.json.unavailable) {
                                      mPreview.className = 'rounded-lg px-3 py-1.5 text-xs font-medium bg-amber-50 border border-amber-200 text-amber-800';
                                      mPreview.textContent = 'FastAPI offline — simpan tetap memakai skor saat ini.';
                                      mBlocked = false;
                                      mSaveBtn.disabled = false;
                                  } else if (d.would_fail) {
                                      mPreview.className = 'rounded-lg px-3 py-1.5 text-xs font-semibold bg-rose-50 border border-rose-200 text-[#E04438]';
                                      mPreview.textContent = 'Skor turun ke ' + (d.score != null ? Math.round(Number(d.score) * 100) + '%' : '-') + ' (FAIL) — tidak dapat disimpan.';
                                      mBlocked = true;
                                      mSaveBtn.disabled = true;
                                  } else {
                                      mPreview.className = 'rounded-lg px-3 py-1.5 text-xs font-semibold bg-emerald-50 border border-emerald-200 text-emerald-700';
                                      mPreview.textContent = 'Pratinjau skor baru: ' + (d.verdict || 'PASS') + ' (' + (d.score != null ? Math.round(Number(d.score) * 100) + '%' : '-') + ')';
                                      mBlocked = false;
                                      mSaveBtn.disabled = false;
                                  }
                              })
                              .catch(function (err) {
                                  mRecBtn.disabled = false;
                                  mRecBtn.textContent = 'Hitung ulang';
                                  mErr.textContent = (err && err.message) || 'Gagal hitung ulang.';
                                  mErr.classList.remove('hidden');
                              });
                        };
                        mSaveBtn.onclick = function () {
                            if (mBlocked) return;
                            var v = String(mTa.value || '').trim();
                            if (!v) {
                                mErr.textContent = 'Teks koreksi tidak boleh kosong.';
                                mErr.classList.remove('hidden');
                                return;
                            }
                            mErr.classList.add('hidden');
                            mSaveBtn.disabled = true;
                            mSaveBtn.textContent = 'Menyimpan...';
                            var payload = { text: v };
                            if (mNote.value && String(mNote.value).trim()) payload.note = String(mNote.value).trim();
                            if (mAccepted.length) payload.suggestions_accepted = mAccepted;
                            fetch('/api/check/captures/' + encodeURIComponent(c.id) + '/text', {
                                method: 'PATCH',
                                headers: App.authHeaders({ 'Accept': 'application/json', 'Content-Type': 'application/json' }),
                                body: JSON.stringify(payload)
                            }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, json: j }; }); })
                              .then(function (resp) {
                                  if (!resp.ok || !resp.json || !resp.json.success) {
                                      throw new Error((resp.json && resp.json.message) || 'Gagal menyimpan koreksi.');
                                  }
                                  openSessionDetailModal(sess.id);
                                  fetchInspectionLogs();
                              })
                              .catch(function (err) {
                                  mSaveBtn.disabled = false;
                                  mSaveBtn.textContent = 'Simpan perubahan';
                                  mErr.textContent = (err && err.message) || 'Gagal menyimpan koreksi.';
                                  mErr.classList.remove('hidden');
                              });
                        };

                        rightCol.appendChild(modalEditBar);
                        rightCol.appendChild(inlineForm);
                    }

                    row.appendChild(rightCol);
                    dashModalSlots.appendChild(row);
                });
            }
        }
    }

    function openSessionDetailModal(sessionId) {
        if (!dashSessionModal) return;
        if (modalAbort) {
            try { modalAbort.abort(); } catch (e) {}
            modalAbort = null;
        }
        revokeModalBlobs();

        dashSessionModal.classList.remove('hidden');
        if (dashModalTitle) dashModalTitle.textContent = 'Memuat...';
        if (dashModalSetBadge) dashModalSetBadge.classList.add('hidden');
        if (dashModalResumeLink) dashModalResumeLink.classList.add('hidden');
        if (dashModalLoading) dashModalLoading.classList.remove('hidden');
        if (dashModalError) dashModalError.classList.add('hidden');
        if (dashModalContent) dashModalContent.classList.add('hidden');

        try { modalAbort = (typeof AbortController !== 'undefined') ? new AbortController() : null; }
        catch (e) { modalAbort = null; }
        var opts = { method: 'GET', headers: App.authHeaders() };
        if (modalAbort && modalAbort.signal) opts.signal = modalAbort.signal;

        fetch('/api/check/sessions/' + encodeURIComponent(sessionId), opts)
            .then(function (res) {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(function (json) {
                modalAbort = null;
                if (dashModalLoading) dashModalLoading.classList.add('hidden');
                if (!json || !json.success || !json.data) {
                    throw new Error('Data sesi tidak valid');
                }
                renderSessionDetailModal(json.data);
                if (dashModalContent) dashModalContent.classList.remove('hidden');
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') return;
                modalAbort = null;
                if (dashModalLoading) dashModalLoading.classList.add('hidden');
                if (dashModalError) {
                    dashModalError.textContent = 'Gagal memuat detail sesi: ' + (err && err.message ? err.message : 'Error');
                    dashModalError.classList.remove('hidden');
                }
            });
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
            currentUserRole = user.role || 'operator';
            currentUserId = user.id || null;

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

            // Render Recent Sessions Table (Initial/Fallback) & Fetch full paginated log
            if (logState.page === 1 && !logState.q && !logState.verdict && logState.dateScope === 'all') {
                // Keep initial fast render, then load paginated endpoint with full slot summary
                fetchInspectionLogs();
            } else {
                fetchInspectionLogs();
            }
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

        // Inspection Log Filter & Pagination Listeners
        if (logSearchInput) {
            logSearchInput.addEventListener('input', function () {
                if (logSearchTimer) clearTimeout(logSearchTimer);
                logSearchTimer = setTimeout(function () {
                    logState.q = String(logSearchInput.value || '').trim();
                    logState.page = 1;
                    fetchInspectionLogs();
                }, 300);
            });
        }
        if (logVerdictFilter) {
            logVerdictFilter.addEventListener('change', function () {
                logState.verdict = String(logVerdictFilter.value || '');
                logState.page = 1;
                fetchInspectionLogs();
            });
        }
        if (logDateFilter) {
            logDateFilter.addEventListener('change', function () {
                logState.dateScope = String(logDateFilter.value || 'all');
                logState.page = 1;
                fetchInspectionLogs();
            });
        }
        if (logCorrectedFilter) {
            logCorrectedFilter.addEventListener('change', function () {
                logState.manualCorrected = String(logCorrectedFilter.value || '');
                logState.page = 1;
                fetchInspectionLogs();
            });
        }
        if (logTestModeFilter) {
            logTestModeFilter.addEventListener('change', function () {
                logState.testMode = String(logTestModeFilter.value || 'production');
                logState.page = 1;
                fetchInspectionLogs();
            });
        }
        if (logPrevBtn) {
            logPrevBtn.addEventListener('click', function () {
                if (logState.page > 1) {
                    logState.page--;
                    fetchInspectionLogs();
                }
            });
        }
        if (logNextBtn) {
            logNextBtn.addEventListener('click', function () {
                if (logState.page < logState.lastPage) {
                    logState.page++;
                    fetchInspectionLogs();
                }
            });
        }

        // Session Detail Modal Listeners
        if (dashModalClose) dashModalClose.addEventListener('click', closeSessionDetailModal);
        if (dashModalCloseBtn) dashModalCloseBtn.addEventListener('click', closeSessionDetailModal);
        if (dashSessionModal) {
            dashSessionModal.addEventListener('click', function (e) {
                if (e.target === dashSessionModal) closeSessionDetailModal();
            });
        }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && dashSessionModal && !dashSessionModal.classList.contains('hidden')) {
                closeSessionDetailModal();
            }
        });
    });
})();
