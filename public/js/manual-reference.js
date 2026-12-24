(function () {
    'use strict';

    var MAX_SHEETS = 4;
    var PER_PAGE = 25;

    var el = {};
    var items = [];
    var page = 1;
    var totalPages = 1;
    var totalItems = 0;
    var searchQ = '';
    var searchTimer = null;
    var activeAbort = null;

    var selectedId = null;     // null = buat baru; number = edit item existing
    var selectedIsPreset = false;
    var formSheetCount = 1;    // 1..4
    var formActiveSheet = 1;   // 1..formSheetCount
    var formSheetsData = createEmptySheets();
    var isSaving = false;
    var isDeleting = false;

    var SLOT_MAP = [
        { shortKey: 'f1', prefix: 'front1' },
        { shortKey: 'f2', prefix: 'front2' },
        { shortKey: 'b1', prefix: 'back1' },
        { shortKey: 'b2', prefix: 'back2' }
    ];

    function createEmptySheets() {
        var map = {};
        for (var i = 1; i <= MAX_SHEETS; i++) {
            var sh = { sheet_no: i };
            for (var s = 0; s < SLOT_MAP.length; s++) {
                var p = SLOT_MAP[s].prefix;
                sh[p + '_text'] = '';
                sh[p + '_bold'] = null;
                sh[p + '_icons'] = null;
            }
            map[i] = sh;
        }
        return map;
    }

    function parseBoldInput(raw) {
        var str = String(raw || '');
        if (!str.trim()) return null;
        var lines = str.replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n');
        var out = [];
        for (var i = 0; i < lines.length; i++) {
            var clean = lines[i].replace(/\s+/g, ' ').trim();
            if (clean && clean.toLowerCase() !== 'none') out.push(clean);
        }
        return out.length > 0 ? out : null;
    }

    function formatBoldTextarea(arr) {
        return Array.isArray(arr) && arr.length > 0 ? arr.join('\n') : '';
    }

    function getToken() {
        try { return sessionStorage.getItem('label_inspection_token') || ''; } catch (e) { return ''; }
    }

    function authHeaders(jsonBody) {
        var h = { 'Accept': 'application/json', 'Authorization': 'Bearer ' + getToken() };
        if (jsonBody) h['Content-Type'] = 'application/json';
        return h;
    }

    function handleUnauthorized() {
        try { sessionStorage.removeItem('label_inspection_token'); } catch (e) {}
        if (window.App && typeof window.App.redirectToLogin === 'function') {
            window.App.redirectToLogin();
        } else {
            window.location.href = '/login';
        }
    }

    function setLoading(on) {
        if (el.loading) el.loading.classList.toggle('hidden', !on);
        if (on && el.error) el.error.classList.add('hidden');
    }

    function showListError(msg) {
        if (!el.error) return;
        el.error.textContent = msg;
        el.error.classList.remove('hidden');
    }

    function showFormFeedback(msg, isErr) {
        if (!el.formFeedback) return;
        if (!msg) {
            el.formFeedback.classList.add('hidden');
            el.formFeedback.textContent = '';
            return;
        }
        el.formFeedback.textContent = msg;
        el.formFeedback.className = 'mt-3 px-3.5 py-2.5 rounded-xl text-xs font-medium border ' + (isErr
            ? 'bg-[#E04438]/10 border-[#E04438]/30 text-[#E04438]'
            : 'bg-emerald-50 border-emerald-200 text-emerald-800');
        el.formFeedback.classList.remove('hidden');
    }

    function hideOtherPanels() {
        var menu = document.getElementById('reference-menu-step');
        var tpl = document.getElementById('template-step');
        var scan = document.getElementById('scan-step');
        var choose = document.getElementById('choose-panel');
        if (menu) menu.classList.add('hidden');
        if (tpl) tpl.classList.add('hidden');
        if (scan) scan.classList.add('hidden');
        if (choose) choose.classList.add('hidden');
    }

    function openPanel() {
        hideOtherPanels();
        if (el.panel) el.panel.classList.remove('hidden');
        fetchList(true);
    }

    function hidePanel() {
        if (activeAbort) {
            try { activeAbort.abort(); } catch (e) {}
            activeAbort = null;
        }
        if (el.panel) el.panel.classList.add('hidden');
        closeDeleteModal();
    }

    function syncActiveSheetFromInputs() {
        if (!formSheetsData[formActiveSheet]) {
            formSheetsData[formActiveSheet] = createEmptySheets()[1];
            formSheetsData[formActiveSheet].sheet_no = formActiveSheet;
        }
        var sh = formSheetsData[formActiveSheet];
        for (var i = 0; i < SLOT_MAP.length; i++) {
            var m = SLOT_MAP[i];
            var txtEl = el[m.shortKey];
            var boldEl = el[m.shortKey + 'Bold'];
            if (txtEl) sh[m.prefix + '_text'] = txtEl.value;
            if (boldEl) sh[m.prefix + '_bold'] = parseBoldInput(boldEl.value);
        }
    }

    function renderIconChipsForSlot(shortKey, prefix) {
        var wrap = el[shortKey + 'IconsChips'];
        if (!wrap) return;
        wrap.innerHTML = '';

        var sh = formSheetsData[formActiveSheet] || {};
        var list = sh[prefix + '_icons'];

        if (list === null || list === undefined) {
            var skipBadge = document.createElement('span');
            skipBadge.className = 'inline-block px-2 py-0.5 rounded-full bg-[#F6F7F9] border border-[#DCE1E7] text-[10px] text-[#5B6673]';
            skipBadge.textContent = 'Simbol: Dilewati (tidak dicek)';
            wrap.appendChild(skipBadge);
            return;
        }

        if (Array.isArray(list) && list.length === 0) {
            var zeroBadge = document.createElement('span');
            zeroBadge.className = 'inline-block px-2 py-0.5 rounded-full bg-sky-50 border border-[#0B6E99]/30 text-[10px] font-semibold text-[#0B6E99]';
            zeroBadge.textContent = 'Simbol: Tidak Ada (0 ikon)';
            wrap.appendChild(zeroBadge);
            return;
        }

        for (var idx = 0; idx < list.length; idx++) {
            (function (pos, label) {
                var chip = document.createElement('span');
                chip.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-[#EFF6FA] border border-[#0B6E99]/30 text-[10px] font-semibold text-[#0B6E99]';
                chip.textContent = (pos + 1) + '. ' + label;

                var rm = document.createElement('button');
                rm.type = 'button';
                rm.setAttribute('aria-label', 'Hapus simbol ' + label);
                rm.className = 'ml-0.5 text-[#5B6673] hover:text-[#E04438] font-bold leading-none';
                rm.textContent = '×';
                rm.addEventListener('click', function () {
                    if (!Array.isArray(sh[prefix + '_icons'])) return;
                    sh[prefix + '_icons'].splice(pos, 1);
                    renderIconChipsForSlot(shortKey, prefix);
                });
                chip.appendChild(rm);
                wrap.appendChild(chip);
            })(idx, list[idx]);
        }
    }

    function renderInputsForActiveSheet() {
        var data = formSheetsData[formActiveSheet] || {};
        for (var i = 0; i < SLOT_MAP.length; i++) {
            var m = SLOT_MAP[i];
            if (el[m.shortKey]) el[m.shortKey].value = data[m.prefix + '_text'] || '';
            if (el[m.shortKey + 'Bold']) el[m.shortKey + 'Bold'].value = formatBoldTextarea(data[m.prefix + '_bold']);
            renderIconChipsForSlot(m.shortKey, m.prefix);
        }
    }

    function renderSheetCountButtons() {
        var btns = document.querySelectorAll('.manual-sheet-count-btn');
        for (var i = 0; i < btns.length; i++) {
            var cnt = parseInt(btns[i].getAttribute('data-sheet-count'), 10) || 1;
            var active = cnt === formSheetCount;
            btns[i].className = 'manual-sheet-count-btn px-3 py-1.5 rounded-xl text-xs font-semibold border transition ' + (active
                ? 'bg-[#0B6E99] text-white border-[#0B6E99]'
                : 'border-[#DCE1E7] bg-white text-[#141A21] hover:bg-[#F6F7F9]');
        }
    }

    function renderSheetTabs() {
        if (!el.sheetTabs) return;
        el.sheetTabs.innerHTML = '';
        if (formSheetCount <= 1) {
            el.sheetTabs.classList.add('hidden');
            return;
        }
        el.sheetTabs.classList.remove('hidden');
        for (var i = 1; i <= formSheetCount; i++) {
            (function (sNo) {
                var btn = document.createElement('button');
                btn.type = 'button';
                var active = sNo === formActiveSheet;
                var d = formSheetsData[sNo] || {};
                var filled = !!(String(d.front1_text || '').trim() || String(d.front2_text || '').trim() || String(d.back1_text || '').trim() || String(d.back2_text || '').trim());
                btn.className = 'px-3 py-1.5 rounded-xl text-xs font-semibold border transition ' + (active
                    ? 'bg-[#0B6E99] text-white border-[#0B6E99]'
                    : (filled
                        ? 'bg-[#EFF6FA] text-[#0B6E99] border-[#0B6E99]/40 hover:bg-[#0B6E99]/10'
                        : 'bg-white text-[#5B6673] border-[#DCE1E7] hover:bg-[#F6F7F9]'));
                btn.textContent = 'Lembar ' + sNo;
                btn.addEventListener('click', function () {
                    syncActiveSheetFromInputs();
                    formActiveSheet = sNo;
                    renderSheetTabs();
                    renderInputsForActiveSheet();
                });
                el.sheetTabs.appendChild(btn);
            })(i);
        }
    }

    function updateFormHeader() {
        if (el.formModeBadge) {
            if (selectedId) {
                el.formModeBadge.textContent = selectedIsPreset ? 'Preset · Edit' : 'Edit Reference Manual';
                el.formModeBadge.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-semibold border ' + (selectedIsPreset
                    ? 'bg-sky-50 text-[#0B6E99] border-[#0B6E99]/30'
                    : 'bg-[#EFF6FA] text-[#0B6E99] border-[#0B6E99]/30');
            } else {
                el.formModeBadge.textContent = 'Buat Baru';
                el.formModeBadge.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-semibold border bg-emerald-50 text-emerald-700 border-emerald-200';
            }
        }
        if (el.deleteBtn) {
            el.deleteBtn.classList.toggle('hidden', !selectedId);
        }
        if (el.testBtn) {
            if (selectedId) {
                el.testBtn.href = '/check?manual_ref=' + encodeURIComponent(selectedId);
                el.testBtn.classList.remove('hidden');
            } else {
                el.testBtn.href = '/check';
                el.testBtn.classList.add('hidden');
            }
        }
        if (el.testTopBtn) {
            if (selectedId) {
                el.testTopBtn.href = '/check?manual_ref=' + encodeURIComponent(selectedId);
                el.testTopBtn.classList.remove('hidden');
            } else {
                el.testTopBtn.href = '/check';
                el.testTopBtn.classList.add('hidden');
            }
        }
    }

    function resetFormToNew() {
        selectedId = null;
        selectedIsPreset = false;
        formSheetCount = 1;
        formActiveSheet = 1;
        formSheetsData = createEmptySheets();
        if (el.nameInput) el.nameInput.value = '';
        if (el.descInput) el.descInput.value = '';
        showFormFeedback('');
        renderSheetCountButtons();
        renderSheetTabs();
        renderInputsForActiveSheet();
        updateFormHeader();
        renderList();
        if (el.nameInput) el.nameInput.focus();
    }

    function selectItem(item) {
        if (!item) return;
        selectedId = item.id;
        selectedIsPreset = !!item.is_preset;
        formSheetCount = Math.max(1, Math.min(MAX_SHEETS, parseInt(item.sheet_count, 10) || 1));
        formActiveSheet = 1;
        formSheetsData = createEmptySheets();

        var sheets = Array.isArray(item.sheets) ? item.sheets : [];
        for (var i = 0; i < sheets.length; i++) {
            var s = sheets[i];
            var sNo = parseInt(s.sheet_no, 10);
            if (sNo >= 1 && sNo <= MAX_SHEETS) {
                var entry = { sheet_no: sNo };
                for (var k = 0; k < SLOT_MAP.length; k++) {
                    var p = SLOT_MAP[k].prefix;
                    entry[p + '_text'] = s[p + '_text'] || '';
                    entry[p + '_bold'] = Array.isArray(s[p + '_bold']) ? s[p + '_bold'].slice() : null;
                    entry[p + '_icons'] = Array.isArray(s[p + '_icons']) ? s[p + '_icons'].slice() : null;
                }
                formSheetsData[sNo] = entry;
            }
        }

        if (el.nameInput) el.nameInput.value = item.name || '';
        if (el.descInput) el.descInput.value = item.description || '';
        showFormFeedback('');
        renderSheetCountButtons();
        renderSheetTabs();
        renderInputsForActiveSheet();
        updateFormHeader();
        renderList();
    }

    function formatShortDate(iso) {
        if (!iso) return '-';
        try {
            var d = new Date(iso);
            return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
        } catch (e) { return '-'; }
    }

    function renderList() {
        if (!el.list) return;
        el.list.innerHTML = '';

        if (el.countBadge) {
            el.countBadge.textContent = totalItems + ' item';
        }

        if (!items.length) {
            if (el.empty) el.empty.classList.remove('hidden');
            if (el.workspace) el.workspace.classList.remove('hidden');
            var emptyRow = document.createElement('div');
            emptyRow.className = 'px-4 py-8 text-center text-xs text-[#5B6673]';
            emptyRow.textContent = searchQ ? 'Tidak ada Reference Manual yang cocok.' : 'Belum ada data. Isi formulir di kanan untuk menambah.';
            el.list.appendChild(emptyRow);
            updatePager();
            return;
        }

        if (el.empty) el.empty.classList.add('hidden');
        if (el.workspace) el.workspace.classList.remove('hidden');

        for (var i = 0; i < items.length; i++) {
            (function (item) {
                var isSelected = selectedId && Number(selectedId) === Number(item.id);
                var row = document.createElement('button');
                row.type = 'button';
                row.className = 'w-full text-left px-4 py-3 transition flex flex-col gap-1 cursor-pointer focus:outline-none ' + (isSelected
                    ? 'bg-[#EFF6FA] border-l-4 border-[#0B6E99]'
                    : 'bg-white hover:bg-[#F6F7F9]');

                var top = document.createElement('div');
                top.className = 'flex items-center justify-between gap-2';
                var title = document.createElement('span');
                title.className = 'text-xs font-bold text-[#141A21] truncate';
                title.textContent = item.name || ('Manual #' + item.id);
                top.appendChild(title);

                if (item.is_preset) {
                    var badge = document.createElement('span');
                    badge.className = 'shrink-0 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-sky-50 text-[#0B6E99] border border-[#0B6E99]/30';
                    badge.textContent = 'Preset';
                    top.appendChild(badge);
                }

                var meta = document.createElement('div');
                meta.className = 'flex items-center flex-wrap gap-1.5 text-[11px] text-[#5B6673]';
                meta.textContent = (item.sheet_count || 1) + ' Lembar · ' + (item.created_by_name || 'Sistem') + ' · ' + formatShortDate(item.updated_at);

                row.appendChild(top);
                row.appendChild(meta);
                row.addEventListener('click', function () { selectItem(item); });
                el.list.appendChild(row);
            })(items[i]);
        }

        updatePager();
    }

    function updatePager() {
        if (el.pageInfo) {
            el.pageInfo.textContent = totalItems > 0 ? ('Hal ' + page + ' / ' + totalPages) : '-';
        }
        if (el.prevBtn) el.prevBtn.disabled = page <= 1;
        if (el.nextBtn) el.nextBtn.disabled = page >= totalPages;
    }

    function fetchList(selectFirstIfNone, preferredSelectId) {
        var token = getToken();
        if (!token) { handleUnauthorized(); return; }

        if (activeAbort) {
            try { activeAbort.abort(); } catch (e) {}
        }
        activeAbort = typeof AbortController !== 'undefined' ? new AbortController() : null;

        setLoading(true);
        if (el.refreshIcon) el.refreshIcon.classList.add('animate-spin');

        var url = '/api/manual-references?per_page=' + PER_PAGE + '&page=' + page;
        if (searchQ) url += '&q=' + encodeURIComponent(searchQ);

        fetch(url, {
            headers: authHeaders(false),
            signal: activeAbort ? activeAbort.signal : undefined
        }).then(function (res) {
            if (res.status === 401) { handleUnauthorized(); throw new Error('UNAUTHORIZED'); }
            return res.json().then(function (j) {
                if (!res.ok || !j.success) throw new Error((j && j.message) || 'Gagal memuat daftar Reference Manual.');
                return j;
            });
        }).then(function (json) {
            setLoading(false);
            if (el.refreshIcon) el.refreshIcon.classList.remove('animate-spin');
            items = Array.isArray(json.data) ? json.data : [];
            var meta = json.meta || {};
            page = meta.current_page || 1;
            totalPages = meta.last_page || 1;
            totalItems = meta.total !== undefined ? meta.total : items.length;

            if (preferredSelectId) {
                var target = items.find(function (x) { return Number(x.id) === Number(preferredSelectId); });
                if (target) selectItem(target);
                else renderList();
            } else if (selectFirstIfNone && !selectedId && items.length > 0) {
                selectItem(items[0]);
            } else if (selectedId) {
                var current = items.find(function (x) { return Number(x.id) === Number(selectedId); });
                if (current) selectItem(current);
                else renderList();
            } else {
                renderList();
            }
        }).catch(function (err) {
            if (err && err.name === 'AbortError') return;
            setLoading(false);
            if (el.refreshIcon) el.refreshIcon.classList.remove('animate-spin');
            if (err && err.message !== 'UNAUTHORIZED') {
                showListError((err && err.message) || 'Gagal memuat daftar Reference Manual.');
            }
        });
    }

    function saveCurrentForm() {
        if (isSaving) return;
        var token = getToken();
        if (!token) { handleUnauthorized(); return; }

        syncActiveSheetFromInputs();

        var name = el.nameInput ? el.nameInput.value.trim() : '';
        var desc = el.descInput ? el.descInput.value.trim() : '';

        if (name.length < 3) {
            showFormFeedback('Nama Reference Manual minimal 3 karakter.', true);
            if (el.nameInput) el.nameInput.focus();
            return;
        }

        var sheetsPayload = [];
        for (var i = 1; i <= formSheetCount; i++) {
            var s = formSheetsData[i] || {};
            var f1 = String(s.front1_text || '').trim();
            var f2 = String(s.front2_text || '').trim();
            var b1 = String(s.back1_text || '').trim();
            var b2 = String(s.back2_text || '').trim();
            if (!f1 && !f2 && !b1 && !b2) {
                showFormFeedback('Lembar ' + i + ' masih kosong semua. Isi minimal 1 slot atau tekan "Tandai Kosong (none)".', true);
                formActiveSheet = i;
                renderSheetTabs();
                renderInputsForActiveSheet();
                return;
            }
            var shObj = { sheet_no: i };
            for (var k = 0; k < SLOT_MAP.length; k++) {
                var p = SLOT_MAP[k].prefix;
                shObj[p + '_text'] = String(s[p + '_text'] || '').trim() || null;
                shObj[p + '_bold'] = Array.isArray(s[p + '_bold']) ? s[p + '_bold'] : null;
                shObj[p + '_icons'] = Array.isArray(s[p + '_icons']) ? s[p + '_icons'] : null;
            }
            sheetsPayload.push(shObj);
        }

        isSaving = true;
        if (el.saveBtn) el.saveBtn.disabled = true;
        if (el.saveBtnText) el.saveBtnText.textContent = 'Menyimpan...';
        showFormFeedback('');

        var isUpdate = !!selectedId;
        var url = isUpdate ? ('/api/manual-references/' + encodeURIComponent(selectedId)) : '/api/manual-references';
        var method = isUpdate ? 'PUT' : 'POST';

        fetch(url, {
            method: method,
            headers: authHeaders(true),
            body: JSON.stringify({
                name: name,
                description: desc || null,
                sheet_count: formSheetCount,
                sheets: sheetsPayload
            })
        }).then(function (res) {
            if (res.status === 401) { handleUnauthorized(); throw new Error('UNAUTHORIZED'); }
            return res.json().then(function (j) {
                if (!res.ok || !j.success) {
                    var msg = (j && j.message) || 'Gagal menyimpan Reference Manual.';
                    if (j && j.errors) {
                        var firstKey = Object.keys(j.errors)[0];
                        if (firstKey && j.errors[firstKey] && j.errors[firstKey][0]) {
                            msg = j.errors[firstKey][0];
                        }
                    }
                    throw new Error(msg);
                }
                return j;
            });
        }).then(function (json) {
            isSaving = false;
            if (el.saveBtn) el.saveBtn.disabled = false;
            if (el.saveBtnText) el.saveBtnText.textContent = 'Simpan Reference Manual';

            var saved = json.data;
            if (saved && saved.id) {
                selectedId = saved.id;
                selectItem(saved);
                fetchList(false, saved.id);
            } else {
                fetchList(false);
            }
            showFormFeedback(isUpdate ? 'Perubahan Reference Manual berhasil disimpan.' : 'Reference Manual baru berhasil ditambahkan.', false);
        }).catch(function (err) {
            isSaving = false;
            if (el.saveBtn) el.saveBtn.disabled = false;
            if (el.saveBtnText) el.saveBtnText.textContent = 'Simpan Reference Manual';
            if (err && err.message !== 'UNAUTHORIZED') {
                showFormFeedback((err && err.message) || 'Gagal menyimpan Reference Manual.', true);
            }
        });
    }

    function openDeleteModal() {
        if (!selectedId || !el.deleteModal) return;
        if (el.deleteModalName) {
            el.deleteModalName.textContent = (el.nameInput && el.nameInput.value.trim()) || ('Manual #' + selectedId);
        }
        if (el.deleteModalError) {
            el.deleteModalError.classList.add('hidden');
            el.deleteModalError.textContent = '';
        }
        el.deleteModal.classList.remove('hidden');
    }

    function closeDeleteModal() {
        if (el.deleteModal) el.deleteModal.classList.add('hidden');
    }

    function confirmDelete() {
        if (isDeleting || !selectedId) return;
        var token = getToken();
        if (!token) { handleUnauthorized(); return; }

        isDeleting = true;
        if (el.deleteModalConfirm) {
            el.deleteModalConfirm.disabled = true;
            el.deleteModalConfirm.textContent = 'Menghapus...';
        }

        var targetId = selectedId;
        fetch('/api/manual-references/' + encodeURIComponent(targetId), {
            method: 'DELETE',
            headers: authHeaders(false)
        }).then(function (res) {
            if (res.status === 401) { handleUnauthorized(); throw new Error('UNAUTHORIZED'); }
            return res.json().then(function (j) {
                if (!res.ok || !j.success) throw new Error((j && j.message) || 'Gagal menghapus Reference Manual.');
                return j;
            });
        }).then(function () {
            isDeleting = false;
            if (el.deleteModalConfirm) {
                el.deleteModalConfirm.disabled = false;
                el.deleteModalConfirm.textContent = 'Ya, Hapus';
            }
            closeDeleteModal();
            resetFormToNew();
            fetchList(true);
            showFormFeedback('Reference Manual telah dihapus.', false);
        }).catch(function (err) {
            isDeleting = false;
            if (el.deleteModalConfirm) {
                el.deleteModalConfirm.disabled = false;
                el.deleteModalConfirm.textContent = 'Ya, Hapus';
            }
            if (err && err.message !== 'UNAUTHORIZED' && el.deleteModalError) {
                el.deleteModalError.textContent = (err && err.message) || 'Gagal menghapus.';
                el.deleteModalError.classList.remove('hidden');
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        el = {
            openMenuBtn: document.getElementById('btn-manual-reference'),
            panel: document.getElementById('manual-ref-panel'),
            backBtn: document.getElementById('back-to-menu-from-manual'),
            newBtn: document.getElementById('manual-ref-new-btn'),
            search: document.getElementById('manual-ref-search'),
            refreshBtn: document.getElementById('manual-ref-refresh-btn'),
            refreshIcon: document.getElementById('manual-ref-refresh-icon'),
            loading: document.getElementById('manual-ref-loading'),
            error: document.getElementById('manual-ref-error'),
            empty: document.getElementById('manual-ref-empty'),
            workspace: document.getElementById('manual-ref-workspace'),
            list: document.getElementById('manual-ref-list'),
            countBadge: document.getElementById('manual-ref-count'),
            prevBtn: document.getElementById('manual-ref-prev'),
            nextBtn: document.getElementById('manual-ref-next'),
            pageInfo: document.getElementById('manual-ref-page-info'),
            formModeBadge: document.getElementById('manual-ref-form-mode'),
            testTopBtn: document.getElementById('manual-ref-test-top-btn'),
            nameInput: document.getElementById('manual-ref-name'),
            descInput: document.getElementById('manual-ref-desc'),
            sheetTabs: document.getElementById('manual-ref-sheet-tabs'),
            f1: document.getElementById('manual-ref-f1'),
            f2: document.getElementById('manual-ref-f2'),
            b1: document.getElementById('manual-ref-b1'),
            b2: document.getElementById('manual-ref-b2'),
            f1Bold: document.getElementById('manual-ref-f1-bold'),
            f2Bold: document.getElementById('manual-ref-f2-bold'),
            b1Bold: document.getElementById('manual-ref-b1-bold'),
            b2Bold: document.getElementById('manual-ref-b2-bold'),
            f1IconsChips: document.getElementById('manual-ref-f1-icons-chips'),
            f2IconsChips: document.getElementById('manual-ref-f2-icons-chips'),
            b1IconsChips: document.getElementById('manual-ref-b1-icons-chips'),
            b2IconsChips: document.getElementById('manual-ref-b2-icons-chips'),
            f1IconSelect: document.getElementById('manual-ref-f1-icon-select'),
            f2IconSelect: document.getElementById('manual-ref-f2-icon-select'),
            b1IconSelect: document.getElementById('manual-ref-b1-icon-select'),
            b2IconSelect: document.getElementById('manual-ref-b2-icon-select'),
            formFeedback: document.getElementById('manual-ref-form-feedback'),
            saveBtn: document.getElementById('manual-ref-save-btn'),
            saveBtnText: document.getElementById('manual-ref-save-text'),
            deleteBtn: document.getElementById('manual-ref-delete-btn'),
            testBtn: document.getElementById('manual-ref-test-btn'),
            deleteModal: document.getElementById('manual-ref-delete-modal'),
            deleteModalBackdrop: document.getElementById('manual-ref-delete-backdrop'),
            deleteModalName: document.getElementById('manual-ref-delete-name'),
            deleteModalError: document.getElementById('manual-ref-delete-error'),
            deleteModalCancel: document.getElementById('manual-ref-delete-cancel'),
            deleteModalConfirm: document.getElementById('manual-ref-delete-confirm')
        };

        if (!el.panel) return;

        if (el.openMenuBtn) el.openMenuBtn.addEventListener('click', openPanel);
        if (el.backBtn) el.backBtn.addEventListener('click', function () {
            hidePanel();
            var menu = document.getElementById('reference-menu-step');
            if (menu) menu.classList.remove('hidden');
        });
        if (el.newBtn) el.newBtn.addEventListener('click', resetFormToNew);
        if (el.refreshBtn) el.refreshBtn.addEventListener('click', function () { fetchList(false); });
        if (el.saveBtn) el.saveBtn.addEventListener('click', saveCurrentForm);
        if (el.deleteBtn) el.deleteBtn.addEventListener('click', openDeleteModal);
        if (el.deleteModalCancel) el.deleteModalCancel.addEventListener('click', closeDeleteModal);
        if (el.deleteModalBackdrop) el.deleteModalBackdrop.addEventListener('click', closeDeleteModal);
        if (el.deleteModalConfirm) el.deleteModalConfirm.addEventListener('click', confirmDelete);

        if (el.search) {
            el.search.addEventListener('input', function () {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(function () {
                    searchQ = el.search.value.trim();
                    page = 1;
                    fetchList(false);
                }, 350);
            });
        }
        if (el.prevBtn) el.prevBtn.addEventListener('click', function () {
            if (page > 1) { page -= 1; fetchList(false); }
        });
        if (el.nextBtn) el.nextBtn.addEventListener('click', function () {
            if (page < totalPages) { page += 1; fetchList(false); }
        });

        var countBtns = document.querySelectorAll('.manual-sheet-count-btn');
        for (var i = 0; i < countBtns.length; i++) {
            countBtns[i].addEventListener('click', function () {
                syncActiveSheetFromInputs();
                var cnt = parseInt(this.getAttribute('data-sheet-count'), 10) || 1;
                formSheetCount = Math.max(1, Math.min(MAX_SHEETS, cnt));
                if (formActiveSheet > formSheetCount) formActiveSheet = formSheetCount;
                renderSheetCountButtons();
                renderSheetTabs();
                renderInputsForActiveSheet();
            });
        }

        var blankBtns = document.querySelectorAll('.manual-mark-none-btn');
        for (var j = 0; j < blankBtns.length; j++) {
            blankBtns[j].addEventListener('click', function () {
                var targetId = this.getAttribute('data-target');
                var ta = targetId ? document.getElementById(targetId) : null;
                if (ta) {
                    ta.value = 'none';
                    syncActiveSheetFromInputs();
                }
            });
        }

        function findPrefixByShortKey(shortKey) {
            for (var k = 0; k < SLOT_MAP.length; k++) {
                if (SLOT_MAP[k].shortKey === shortKey) return SLOT_MAP[k].prefix;
            }
            return null;
        }

        var addIconBtns = document.querySelectorAll('[data-manual-icon-add]');
        for (var a = 0; a < addIconBtns.length; a++) {
            addIconBtns[a].addEventListener('click', function () {
                var sk = this.getAttribute('data-manual-icon-add');
                var prefix = findPrefixByShortKey(sk);
                var sel = el[sk + 'IconSelect'];
                if (!prefix || !sel || !sel.value) return;
                syncActiveSheetFromInputs();
                var sh = formSheetsData[formActiveSheet];
                if (!Array.isArray(sh[prefix + '_icons'])) sh[prefix + '_icons'] = [];
                sh[prefix + '_icons'].push(sel.value);
                renderIconChipsForSlot(sk, prefix);
            });
        }

        var emptyIconBtns = document.querySelectorAll('[data-manual-icon-empty]');
        for (var b = 0; b < emptyIconBtns.length; b++) {
            emptyIconBtns[b].addEventListener('click', function () {
                var sk = this.getAttribute('data-manual-icon-empty');
                var prefix = findPrefixByShortKey(sk);
                if (!prefix) return;
                syncActiveSheetFromInputs();
                formSheetsData[formActiveSheet][prefix + '_icons'] = [];
                renderIconChipsForSlot(sk, prefix);
            });
        }

        var skipIconBtns = document.querySelectorAll('[data-manual-icon-skip]');
        for (var c = 0; c < skipIconBtns.length; c++) {
            skipIconBtns[c].addEventListener('click', function () {
                var sk = this.getAttribute('data-manual-icon-skip');
                var prefix = findPrefixByShortKey(sk);
                if (!prefix) return;
                syncActiveSheetFromInputs();
                formSheetsData[formActiveSheet][prefix + '_icons'] = null;
                renderIconChipsForSlot(sk, prefix);
            });
        }

        window.ManualReferenceUI = {
            open: openPanel,
            hide: hidePanel
        };

        // Deep-link ?manual=1 atau ?manual_ref={id} dari Check Label
        try {
            var u = new URL(window.location.href);
            if (u.searchParams.get('manual') === '1' || u.searchParams.get('manual_ref')) {
                var reqId = parseInt(u.searchParams.get('manual_ref') || '0', 10) || null;
                hideOtherPanels();
                el.panel.classList.remove('hidden');
                fetchList(true, reqId);
            }
        } catch (e) {}
    });
})();
