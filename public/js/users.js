(function () {
    'use strict';

    var state = {
        currentPage: 1,
        lastPage: 1,
        total: 0,
        perPage: 15,
        search: '',
        role: '',
        status: '',
        currentUser: null,
        users: [],
        isLoading: false,
        deleteTarget: null
    };

    var searchTimer = null;

    // DOM Elements
    var tableBody, paginationContainer, paginationInfo, paginationPageNum, btnPrevPage, btnNextPage;
    var filterSearch, filterRole, filterStatus, btnRefreshList, refreshIcon;
    var toastBanner, toastMessage, toastIcon, toastClose;

    // KPI Stat elements
    var statTotal, statOperators, statAdmins, statInactive;

    // Modals
    var modalAdd, formAdd, addName, addNik, addNikCounter, addIsActive, addErrorBox, btnSubmitAdd;
    var modalEdit, formEdit, editUserId, editName, editNik, editNikCounter, editIsActive, editErrorBox, btnSubmitEdit, editRoleContainer, editSelfRoleNotice, editStatusToggleWrapper;
    var modalDelete, deleteUserName, deleteUserNik, deleteErrorBox, btnConfirmDelete;

    // Storage & Retention elements
    var storagePassCount, storagePassSize, storageFailedCount, storageFailedSize;
    var storagePendingCount, storagePendingSize, storageReferenceCount, storageReferenceSize;
    var storageTotalStat, storagePurgedStat, btnRefreshStorage, storageRefreshIcon, btnOpenCleanupModal;
    var diskCapacityWidget, diskAlertBadge, diskCapacityDetails, diskCapacityBar, cleanupLogsTableBody;
    var modalCleanup, formCleanup, cleanupPassDays, cleanupFailedDays, cleanupPendingDays;
    var cleanupDryRun, cleanupFastapi, labelDryRun, cleanupErrorBox;
    var cleanupResultBox, cleanupResultTitle, cleanupResultBadge, cleanupResultFiles, cleanupResultBytes, cleanupResultBreakdown;
    var btnSubmitCleanup, btnSubmitCleanupSpinner, btnSubmitCleanupLabel;

    function initDom() {
        tableBody = document.getElementById('user-table-body');
        paginationContainer = document.getElementById('pagination-container');
        paginationInfo = document.getElementById('pagination-info');
        paginationPageNum = document.getElementById('pagination-page-num');
        btnPrevPage = document.getElementById('btn-prev-page');
        btnNextPage = document.getElementById('btn-next-page');

        filterSearch = document.getElementById('filter-search');
        filterRole = document.getElementById('filter-role');
        filterStatus = document.getElementById('filter-status');
        btnRefreshList = document.getElementById('btn-refresh-list');
        refreshIcon = document.getElementById('refresh-icon');

        toastBanner = document.getElementById('toast-banner');
        toastMessage = document.getElementById('toast-message');
        toastIcon = document.getElementById('toast-icon');
        toastClose = document.getElementById('toast-close');

        // Stats
        statTotal = document.getElementById('stat-total');
        statOperators = document.getElementById('stat-operators');
        statAdmins = document.getElementById('stat-admins');
        statInactive = document.getElementById('stat-inactive');

        // Add User Modal elements
        modalAdd = document.getElementById('modal-add-user');
        formAdd = document.getElementById('form-add-user');
        addName = document.getElementById('add-name');
        addNik = document.getElementById('add-nik');
        addNikCounter = document.getElementById('add-nik-counter');
        addIsActive = document.getElementById('add-is-active');
        addErrorBox = document.getElementById('add-error-box');
        btnSubmitAdd = document.getElementById('btn-submit-add');

        // Edit User Modal elements
        modalEdit = document.getElementById('modal-edit-user');
        formEdit = document.getElementById('form-edit-user');
        editUserId = document.getElementById('edit-user-id');
        editName = document.getElementById('edit-name');
        editNik = document.getElementById('edit-nik');
        editNikCounter = document.getElementById('edit-nik-counter');
        editIsActive = document.getElementById('edit-is-active');
        editErrorBox = document.getElementById('edit-error-box');
        btnSubmitEdit = document.getElementById('btn-submit-edit');
        editRoleContainer = document.getElementById('edit-role-container');
        editSelfRoleNotice = document.getElementById('edit-self-role-notice');
        editStatusToggleWrapper = document.getElementById('edit-status-toggle-wrapper');

        // Delete Modal elements
        modalDelete = document.getElementById('modal-delete-user');
        deleteUserName = document.getElementById('delete-user-name');
        deleteUserNik = document.getElementById('delete-user-nik');
        deleteErrorBox = document.getElementById('delete-error-box');
        btnConfirmDelete = document.getElementById('btn-confirm-delete');

        // Storage & Retention elements
        storagePassCount = document.getElementById('storage-pass-count');
        storagePassSize = document.getElementById('storage-pass-size');
        storageFailedCount = document.getElementById('storage-failed-count');
        storageFailedSize = document.getElementById('storage-failed-size');
        storagePendingCount = document.getElementById('storage-pending-count');
        storagePendingSize = document.getElementById('storage-pending-size');
        storageReferenceCount = document.getElementById('storage-reference-count');
        storageReferenceSize = document.getElementById('storage-reference-size');
        storageTotalStat = document.getElementById('storage-total-stat');
        storagePurgedStat = document.getElementById('storage-purged-stat');
        btnRefreshStorage = document.getElementById('btn-refresh-storage');
        storageRefreshIcon = document.getElementById('storage-refresh-icon');
        btnOpenCleanupModal = document.getElementById('btn-open-cleanup-modal');

        // Disk Capacity & Logs elements (Fase I)
        diskCapacityWidget = document.getElementById('disk-capacity-widget');
        diskAlertBadge = document.getElementById('disk-alert-badge');
        diskCapacityDetails = document.getElementById('disk-capacity-details');
        diskCapacityBar = document.getElementById('disk-capacity-bar');
        cleanupLogsTableBody = document.getElementById('cleanup-logs-table-body');

        // Storage Cleanup Modal elements
        modalCleanup = document.getElementById('modal-cleanup-storage');
        formCleanup = document.getElementById('form-cleanup-storage');
        cleanupPassDays = document.getElementById('cleanup-pass-days');
        cleanupFailedDays = document.getElementById('cleanup-failed-days');
        cleanupPendingDays = document.getElementById('cleanup-pending-days');
        cleanupDryRun = document.getElementById('cleanup-dry-run');
        cleanupFastapi = document.getElementById('cleanup-fastapi');
        labelDryRun = document.getElementById('label-dry-run');
        cleanupErrorBox = document.getElementById('cleanup-error-box');
        cleanupResultBox = document.getElementById('cleanup-result-box');
        cleanupResultTitle = document.getElementById('cleanup-result-title');
        cleanupResultBadge = document.getElementById('cleanup-result-badge');
        cleanupResultFiles = document.getElementById('cleanup-result-files');
        cleanupResultBytes = document.getElementById('cleanup-result-bytes');
        cleanupResultBreakdown = document.getElementById('cleanup-result-breakdown');
        btnSubmitCleanup = document.getElementById('btn-submit-cleanup');
        btnSubmitCleanupSpinner = document.getElementById('btn-submit-cleanup-spinner');
        btnSubmitCleanupLabel = document.getElementById('btn-submit-cleanup-label');
    }

    // --- Toast / Notification Helper ---
    var toastTimeout = null;
    function showToast(message, type) {
        if (!toastBanner) return;
        if (toastTimeout) clearTimeout(toastTimeout);

        var isSuccess = type !== 'error';
        toastMessage.textContent = message;

        if (toastIcon) {
            toastIcon.innerHTML = isSuccess
                ? '<svg class="w-5 h-5 text-emerald-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>'
                : '<svg class="w-5 h-5 text-[#E04438]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
        }

        toastBanner.classList.remove('hidden');

        toastTimeout = setTimeout(function () {
            toastBanner.classList.add('hidden');
        }, 4000);
    }

    function formatDate(isoStr) {
        if (!isoStr) return '-';
        try {
            var d = new Date(isoStr);
            return d.toLocaleDateString('id-ID', {
                day: 'numeric',
                month: 'short',
                year: 'numeric'
            });
        } catch (e) {
            return isoStr.substring(0, 10);
        }
    }

    function formatNikDisplay(nik) {
        if (!nik) return '-';
        if (nik.length === 9) {
            return nik.slice(0, 3) + ' ' + nik.slice(3, 6) + ' ' + nik.slice(6);
        }
        return nik;
    }

    // --- Fetch Users API ---
    function fetchUsers(page) {
        if (state.isLoading) return;
        state.isLoading = true;
        state.currentPage = page || 1;

        renderLoading();
        if (refreshIcon) refreshIcon.classList.add('animate-spin');

        var params = new URLSearchParams({
            page: state.currentPage,
            per_page: state.perPage
        });
        if (state.search) params.append('search', state.search);
        if (state.role) params.append('role', state.role);
        if (state.status !== '') params.append('status', state.status);

        fetch('/api/users?' + params.toString(), {
            method: 'GET',
            headers: App.authHeaders()
        })
            .then(function (response) {
                if (response.status === 401) {
                    App.clearToken();
                    window.location.href = '/login';
                    throw new Error('unauthorized');
                }
                if (response.status === 403) {
                    alert('Akses Ditolak: Hanya Admin QC yang berhak mengakses halaman ini.');
                    window.location.href = '/dashboard';
                    throw new Error('forbidden');
                }
                if (!response.ok) throw new Error('fetch_error');
                return response.json();
            })
            .then(function (res) {
                if (!res.success) throw new Error(res.message || 'Gagal memuat user');
                state.users = res.data || [];
                var meta = res.meta || {};
                state.currentPage = meta.current_page || 1;
                state.lastPage = meta.last_page || 1;
                state.total = meta.total || 0;

                // Update Stats
                if (res.stats) {
                    if (statTotal) statTotal.textContent = res.stats.total;
                    if (statOperators) statOperators.textContent = res.stats.operators;
                    if (statAdmins) statAdmins.textContent = res.stats.admins;
                    if (statInactive) statInactive.textContent = res.stats.inactive;
                }

                renderTable();
                renderPagination();
            })
            .catch(function (err) {
                if (err.message !== 'unauthorized' && err.message !== 'forbidden') {
                    renderError(err.message || 'Gagal memuat data dari server.');
                }
            })
            .finally(function () {
                state.isLoading = false;
                if (refreshIcon) refreshIcon.classList.remove('animate-spin');
            });
    }

    function renderLoading() {
        if (!tableBody) return;
        tableBody.innerHTML =
            '<tr>' +
            '  <td colspan="6" class="px-6 py-12 text-center text-[#6C757D]">' +
            '    <div class="inline-flex items-center gap-2.5">' +
            '      <svg class="w-5 h-5 animate-spin text-[#0284C7]" fill="none" viewBox="0 0 24 24">' +
            '        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>' +
            '        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>' +
            '      </svg>' +
            '      <span class="text-sm font-medium">Memuat data karyawan...</span>' +
            '    </div>' +
            '  </td>' +
            '</tr>';
    }

    function renderError(msg) {
        if (!tableBody) return;
        tableBody.innerHTML =
            '<tr>' +
            '  <td colspan="6" class="px-6 py-8 text-center text-[#E04438]">' +
            '    <p class="font-semibold text-sm">' + escapeHtml(msg) + '</p>' +
            '    <button type="button" class="btn-retry mt-3 px-4 py-2 rounded-xl border border-[#6C757D]/30 bg-[#F8F9FA] text-xs font-semibold text-[#212529] hover:bg-white transition">Coba Segarkan Kembali</button>' +
            '  </td>' +
            '</tr>';

        var btnRetry = tableBody.querySelector('.btn-retry');
        if (btnRetry) {
            btnRetry.addEventListener('click', function () {
                fetchUsers(state.currentPage);
            });
        }
    }

    function renderTable() {
        if (!tableBody) return;
        if (!state.users || state.users.length === 0) {
            tableBody.innerHTML =
                '<tr>' +
                '  <td colspan="6" class="px-6 py-12 text-center text-[#6C757D]">' +
                '    <div class="max-w-xs mx-auto">' +
                '      <div class="w-12 h-12 mx-auto rounded-2xl bg-[#E9ECEF] border border-[#6C757D]/20 flex items-center justify-center text-[#6C757D] mb-3">' +
                '        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">' +
                '          <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z"/>' +
                '        </svg>' +
                '      </div>' +
                '      <p class="font-bold text-[#212529]">Tidak ada karyawan ditemukan</p>' +
                '      <p class="text-xs text-[#6C757D] mt-1">Coba sesuaikan kata kunci pencarian atau bersihkan filter.</p>' +
                '    </div>' +
                '  </td>' +
                '</tr>';
            return;
        }

        var myId = state.currentUser ? state.currentUser.id : null;
        var html = '';

        state.users.forEach(function (u) {
            var isSelf = (myId !== null && u.id === myId);
            var initial = u.name ? u.name.charAt(0).toUpperCase() : '?';
            var isAdmin = (u.role === 'admin');
            var isActive = Boolean(u.is_active);

            html += '<tr class="hover:bg-[#F8F9FA] transition group border-b border-[#6C757D]/10 last:border-b-0" data-user-id="' + u.id + '">';

            // 1. User (Avatar + Name + Self badge)
            html += '<td class="px-5 py-3.5 whitespace-nowrap">';
            html += '  <div class="flex items-center gap-3">';
            html += '    <div class="size-9 rounded-full flex items-center justify-center text-sm font-bold ' +
                (isAdmin ? 'bg-amber-100 text-amber-800 border border-amber-300' : 'bg-sky-100 text-[#0284C7] border border-[#0284C7]/30') + '">' +
                escapeHtml(initial) + '</div>';
            html += '    <div class="min-w-0">';
            html += '      <div class="flex items-center gap-2">';
            html += '        <span class="font-bold text-[#212529] text-sm">' + escapeHtml(u.name || '-') + '</span>';
            if (isSelf) {
                html += '        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-[#0284C7] border border-[#0284C7]/20">Akun Anda</span>';
            }
            html += '      </div>';
            html += '      <span class="text-xs text-[#6C757D]">' + escapeHtml(u.username || '-') + '</span>';
            html += '    </div>';
            html += '  </div>';
            html += '</td>';

            // 2. NIK (Monospace Tag)
            html += '<td class="px-5 py-3.5 whitespace-nowrap">';
            html += '  <span class="font-mono text-xs font-bold text-[#212529] tracking-wider bg-[#F8F9FA] px-2.5 py-1 rounded-lg border border-[#6C757D]/20 inline-block">' +
                escapeHtml(formatNikDisplay(u.nik)) + '</span>';
            html += '</td>';

            // 3. Role Badge
            html += '<td class="px-5 py-3.5 whitespace-nowrap">';
            if (isAdmin) {
                html += '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-500/10 text-amber-800 border border-amber-500/30">';
                html += '<svg class="w-3.5 h-3.5 text-amber-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>';
                html += 'Admin QC</span>';
            } else {
                html += '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-sky-500/10 text-[#0284C7] border border-[#0284C7]/30">';
                html += '<svg class="w-3.5 h-3.5 text-[#0284C7]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>';
                html += 'Operator QC</span>';
            }
            html += '</td>';

            // 4. Status Toggle Switch
            html += '<td class="px-5 py-3.5 whitespace-nowrap">';
            if (isSelf) {
                html += '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-300 cursor-default" title="Akun Anda selalu aktif">';
                html += '<span class="size-1.5 rounded-full bg-emerald-500"></span> Aktif</span>';
            } else {
                html += '<button type="button" data-action="toggle-status" data-id="' + u.id + '" data-status="' + (isActive ? 'active' : 'inactive') + '" ' +
                    'class="inline-flex items-center gap-1.5 group/btn cursor-pointer transition focus:outline-none" title="Klik untuk ubah status aktif">';
                if (isActive) {
                    html += '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-300 group-hover/btn:border-emerald-400 transition">';
                    html += '<span class="size-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Aktif</span>';
                } else {
                    html += '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-[#E9ECEF] text-[#6C757D] border border-[#6C757D]/30 group-hover/btn:border-[#6C757D]/50 transition">';
                    html += '<span class="size-1.5 rounded-full bg-gray-400"></span> Nonaktif</span>';
                }
                html += '<svg class="w-3.5 h-3.5 text-[#6C757D] opacity-40 group-hover/btn:opacity-100 transition" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>';
                html += '</button>';
            }
            html += '</td>';

            // 5. Created At
            html += '<td class="px-5 py-3.5 whitespace-nowrap text-xs text-[#6C757D]">';
            html += escapeHtml(formatDate(u.created_at));
            html += '</td>';

            // 6. Actions (Edit & Delete)
            html += '<td class="px-5 py-3.5 whitespace-nowrap text-right text-sm font-medium">';
            html += '  <div class="inline-flex items-center justify-end gap-2">';
            // Edit
            html += '    <button type="button" data-action="edit" data-id="' + u.id + '" ' +
                'class="px-2.5 py-1.5 rounded-xl border border-[#6C757D]/30 bg-[#F8F9FA] hover:bg-white text-[#212529] hover:border-[#0284C7] hover:text-[#0284C7] text-xs font-semibold inline-flex items-center gap-1 transition" title="Edit Data Karyawan">';
            html += '      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>';
            html += '      <span>Edit</span>';
            html += '    </button>';

            // Delete (disabled if self)
            if (isSelf) {
                html += '    <button type="button" disabled class="px-2.5 py-1.5 rounded-xl border border-[#6C757D]/20 bg-[#F8F9FA] text-[#6C757D]/40 text-xs font-semibold inline-flex items-center gap-1 cursor-not-allowed" title="Tidak dapat menghapus akun sendiri">';
                html += '      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>';
                html += '      <span>Delete</span>';
                html += '    </button>';
            } else {
                html += '    <button type="button" data-action="delete" data-id="' + u.id + '" ' +
                    'class="px-2.5 py-1.5 rounded-xl border border-[#E04438]/40 bg-[#F8F9FA] hover:bg-[#E04438]/10 text-[#E04438] text-xs font-semibold inline-flex items-center gap-1 transition" title="Hapus Karyawan">';
                html += '      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>';
                html += '      <span>Delete</span>';
                html += '    </button>';
            }

            html += '  </div>';
            html += '</td>';

            html += '</tr>';
        });

        tableBody.innerHTML = html;
        attachTableEvents();
    }

    function renderPagination() {
        if (!paginationContainer) return;
        if (state.total === 0) {
            paginationContainer.classList.add('hidden');
            return;
        }

        paginationContainer.classList.remove('hidden');
        var from = ((state.currentPage - 1) * state.perPage) + 1;
        var to = Math.min(state.currentPage * state.perPage, state.total);

        if (paginationInfo) {
            paginationInfo.textContent = 'Menampilkan ' + from + '-' + to + ' dari ' + state.total + ' user terdaftar';
        }
        if (paginationPageNum) {
            paginationPageNum.textContent = state.currentPage + ' / ' + state.lastPage;
        }
        if (btnPrevPage) {
            btnPrevPage.disabled = (state.currentPage <= 1);
        }
        if (btnNextPage) {
            btnNextPage.disabled = (state.currentPage >= state.lastPage);
        }
    }

    function attachTableEvents() {
        if (!tableBody) return;

        // Toggle Status buttons
        tableBody.querySelectorAll('[data-action="toggle-status"]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var id = btn.getAttribute('data-id');
                var currentStatus = btn.getAttribute('data-status');
                var newStatus = (currentStatus !== 'active');
                handleToggleStatus(id, newStatus, btn);
            });
        });

        // Edit buttons
        tableBody.querySelectorAll('[data-action="edit"]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var id = parseInt(btn.getAttribute('data-id'), 10);
                var user = state.users.find(function (x) { return x.id === id; });
                if (user) openEditModal(user);
            });
        });

        // Delete buttons
        tableBody.querySelectorAll('[data-action="delete"]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var id = parseInt(btn.getAttribute('data-id'), 10);
                var user = state.users.find(function (x) { return x.id === id; });
                if (user) openDeleteModal(user);
            });
        });
    }

    // --- Action: Toggle Status Aktif/Nonaktif ---
    function handleToggleStatus(userId, shouldBeActive, btnEl) {
        btnEl.disabled = true;
        btnEl.classList.add('opacity-50');

        fetch('/api/users/' + userId + '/toggle-active', {
            method: 'PATCH',
            headers: App.authHeaders(),
            body: JSON.stringify({ is_active: shouldBeActive })
        })
            .then(function (res) {
                return res.json().then(function (data) {
                    return { ok: res.ok, status: res.status, data: data };
                });
            })
            .then(function (result) {
                if (!result.ok) {
                    throw new Error(result.data.message || 'Gagal mengubah status user.');
                }
                var updated = result.data.data;
                showToast(result.data.message || 'Status user berhasil diperbarui.', 'success');
                // Refresh list & stats
                fetchUsers(state.currentPage);
            })
            .catch(function (err) {
                showToast(err.message || 'Terjadi kesalahan saat mengubah status.', 'error');
            })
            .finally(function () {
                btnEl.disabled = false;
                btnEl.classList.remove('opacity-50');
            });
    }

    // --- Modal Add User Handlers ---
    function openAddModal() {
        if (!modalAdd) return;
        if (formAdd) formAdd.reset();
        if (addNikCounter) addNikCounter.textContent = '0/9 digit';
        if (addErrorBox) {
            addErrorBox.textContent = '';
            addErrorBox.classList.add('hidden');
        }
        modalAdd.classList.remove('hidden');
        if (addName) addName.focus();
    }

    function closeAddModal() {
        if (modalAdd) modalAdd.classList.add('hidden');
    }

    function handleAddSubmit(e) {
        e.preventDefault();
        var name = (addName ? addName.value : '').trim();
        var nik = (addNik ? addNik.value : '').trim();
        var roleEl = formAdd ? formAdd.querySelector('input[name="add_role"]:checked') : null;
        var role = roleEl ? roleEl.value : 'operator';
        var isActive = Boolean(addIsActive && addIsActive.checked);

        if (!name) {
            showAddError('Nama lengkap karyawan wajib diisi.');
            return;
        }
        if (!/^[0-9]{9}$/.test(nik)) {
            showAddError('NIK karyawan harus tepat 9 digit angka.');
            return;
        }

        setAddBusy(true);

        fetch('/api/users', {
            method: 'POST',
            headers: App.authHeaders(),
            body: JSON.stringify({
                name: name,
                nik: nik,
                role: role,
                is_active: isActive
            })
        })
            .then(function (res) {
                return res.json().then(function (data) {
                    return { ok: res.ok, status: res.status, data: data };
                });
            })
            .then(function (result) {
                if (!result.ok) {
                    var msg = result.data.message || 'Gagal menambahkan user.';
                    if (result.status === 422 && result.data.errors) {
                        var firstErrKey = Object.keys(result.data.errors)[0];
                        msg = result.data.errors[firstErrKey][0];
                    }
                    throw new Error(msg);
                }

                closeAddModal();
                showToast(result.data.message || 'Karyawan baru berhasil didaftarkan.', 'success');
                fetchUsers(1);
            })
            .catch(function (err) {
                showAddError(err.message);
            })
            .finally(function () {
                setAddBusy(false);
            });
    }

    function showAddError(msg) {
        if (!addErrorBox) return;
        addErrorBox.textContent = msg;
        addErrorBox.classList.remove('hidden');
    }

    function setAddBusy(busy) {
        if (!btnSubmitAdd) return;
        btnSubmitAdd.disabled = busy;
        btnSubmitAdd.innerHTML = busy
            ? '<svg class="w-4 h-4 animate-spin text-white inline-block" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg><span>Menyimpan...</span>'
            : '<span>Simpan Karyawan</span>';
    }

    // --- Modal Edit User Handlers ---
    function openEditModal(user) {
        if (!modalEdit || !user) return;
        if (editErrorBox) {
            editErrorBox.textContent = '';
            editErrorBox.classList.add('hidden');
        }

        var isSelf = (state.currentUser && state.currentUser.id === user.id);

        if (editUserId) editUserId.value = user.id;
        if (editName) editName.value = user.name || '';
        if (editNik) {
            editNik.value = user.nik || '';
            if (editNikCounter) editNikCounter.textContent = (user.nik ? user.nik.length : 0) + '/9 digit';
        }

        // Set role radio
        if (formEdit) {
            var radios = formEdit.querySelectorAll('input[name="edit_role"]');
            radios.forEach(function (r) {
                r.checked = (r.value === user.role);
                r.disabled = isSelf; // tidak bisa ubah role sendiri
            });
        }
        if (editSelfRoleNotice) {
            if (isSelf) editSelfRoleNotice.classList.remove('hidden');
            else editSelfRoleNotice.classList.add('hidden');
        }

        // Set status
        if (editIsActive) {
            editIsActive.checked = Boolean(user.is_active);
            editIsActive.disabled = isSelf;
        }
        if (editStatusToggleWrapper) {
            if (isSelf) editStatusToggleWrapper.classList.add('opacity-50', 'pointer-events-none');
            else editStatusToggleWrapper.classList.remove('opacity-50', 'pointer-events-none');
        }

        modalEdit.classList.remove('hidden');
        if (editName) editName.focus();
    }

    function closeEditModal() {
        if (modalEdit) modalEdit.classList.add('hidden');
    }

    function handleEditSubmit(e) {
        e.preventDefault();
        var id = editUserId ? editUserId.value : null;
        if (!id) return;

        var name = (editName ? editName.value : '').trim();
        var nik = (editNik ? editNik.value : '').trim();
        var roleEl = formEdit ? formEdit.querySelector('input[name="edit_role"]:checked') : null;
        var role = roleEl ? roleEl.value : 'operator';
        var isActive = Boolean(editIsActive && editIsActive.checked);

        if (!name) {
            showEditError('Nama lengkap karyawan wajib diisi.');
            return;
        }
        if (!/^[0-9]{9}$/.test(nik)) {
            showEditError('NIK karyawan harus tepat 9 digit angka.');
            return;
        }

        setEditBusy(true);

        fetch('/api/users/' + id, {
            method: 'PUT',
            headers: App.authHeaders(),
            body: JSON.stringify({
                name: name,
                nik: nik,
                role: role,
                is_active: isActive
            })
        })
            .then(function (res) {
                return res.json().then(function (data) {
                    return { ok: res.ok, status: res.status, data: data };
                });
            })
            .then(function (result) {
                if (!result.ok) {
                    var msg = result.data.message || 'Gagal menyimpan perubahan.';
                    if (result.status === 422 && result.data.errors) {
                        var firstErrKey = Object.keys(result.data.errors)[0];
                        msg = result.data.errors[firstErrKey][0];
                    }
                    throw new Error(msg);
                }

                closeEditModal();
                showToast(result.data.message || 'Data karyawan berhasil diperbarui.', 'success');
                fetchUsers(state.currentPage);
            })
            .catch(function (err) {
                showEditError(err.message);
            })
            .finally(function () {
                setEditBusy(false);
            });
    }

    function showEditError(msg) {
        if (!editErrorBox) return;
        editErrorBox.textContent = msg;
        editErrorBox.classList.remove('hidden');
    }

    function setEditBusy(busy) {
        if (!btnSubmitEdit) return;
        btnSubmitEdit.disabled = busy;
        btnSubmitEdit.innerHTML = busy
            ? '<svg class="w-4 h-4 animate-spin text-white inline-block" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg><span>Menyimpan...</span>'
            : '<span>Simpan Perubahan</span>';
    }

    // --- Modal Delete Handlers ---
    function openDeleteModal(user) {
        if (!modalDelete || !user) return;
        state.deleteTarget = user;

        if (deleteUserName) deleteUserName.textContent = user.name || '-';
        if (deleteUserNik) deleteUserNik.textContent = formatNikDisplay(user.nik);
        if (deleteErrorBox) {
            deleteErrorBox.textContent = '';
            deleteErrorBox.classList.add('hidden');
        }

        modalDelete.classList.remove('hidden');
        if (btnConfirmDelete) btnConfirmDelete.focus();
    }

    function closeDeleteModal() {
        state.deleteTarget = null;
        if (modalDelete) modalDelete.classList.add('hidden');
    }

    function handleConfirmDelete() {
        if (!state.deleteTarget) return;
        var id = state.deleteTarget.id;

        if (btnConfirmDelete) {
            btnConfirmDelete.disabled = true;
            btnConfirmDelete.textContent = 'Menghapus...';
        }

        fetch('/api/users/' + id, {
            method: 'DELETE',
            headers: App.authHeaders()
        })
            .then(function (res) {
                return res.json().then(function (data) {
                    return { ok: res.ok, status: res.status, data: data };
                });
            })
            .then(function (result) {
                if (!result.ok) {
                    throw new Error(result.data.message || 'Gagal menghapus user.');
                }
                closeDeleteModal();
                showToast(result.data.message || 'Karyawan berhasil dihapus.', 'success');
                if (state.users.length === 1 && state.currentPage > 1) {
                    state.currentPage -= 1;
                }
                fetchUsers(state.currentPage);
            })
            .catch(function (err) {
                if (deleteErrorBox) {
                    deleteErrorBox.textContent = err.message || 'Terjadi kesalahan saat menghapus user.';
                    deleteErrorBox.classList.remove('hidden');
                }
            })
            .finally(function () {
                if (btnConfirmDelete) {
                    btnConfirmDelete.disabled = false;
                    btnConfirmDelete.textContent = 'Ya, Hapus';
                }
            });
    }

    // --- Sanitization & Counters ---
    function setupNikInputs() {
        function attachNikCounter(input, counter) {
            if (!input || !counter) return;
            input.addEventListener('input', function () {
                var clean = input.value.replace(/[^0-9]/g, '').slice(0, 9);
                input.value = clean;
                counter.textContent = clean.length + '/9 digit';
            });
        }
        attachNikCounter(addNik, addNikCounter);
        attachNikCounter(editNik, editNikCounter);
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

    // --- Storage Stats & Cleanup Logic ---
    function renderStorageSummary(summary, logs) {
        if (!summary) return;

        if (storagePassCount) storagePassCount.textContent = (summary.check_pass ? summary.check_pass.count.toLocaleString() : '0') + ' file';
        if (storagePassSize) storagePassSize.textContent = summary.check_pass ? summary.check_pass.formatted : '0 B';

        if (storageFailedCount) storageFailedCount.textContent = (summary.check_failed ? summary.check_failed.count.toLocaleString() : '0') + ' file';
        if (storageFailedSize) storageFailedSize.textContent = summary.check_failed ? summary.check_failed.formatted : '0 B';

        if (storagePendingCount) storagePendingCount.textContent = (summary.check_pending ? summary.check_pending.count.toLocaleString() : '0') + ' file';
        if (storagePendingSize) storagePendingSize.textContent = summary.check_pending ? summary.check_pending.formatted : '0 B';

        if (storageReferenceCount) storageReferenceCount.textContent = (summary.reference ? summary.reference.count.toLocaleString() : '0') + ' file';
        if (storageReferenceSize) storageReferenceSize.textContent = summary.reference ? summary.reference.formatted : '0 B';

        if (storageTotalStat) {
            var totalFiles = summary.total ? summary.total.count.toLocaleString() : '0';
            var totalSize = summary.total ? summary.total.formatted : '0 B';
            storageTotalStat.textContent = totalFiles + ' file (' + totalSize + ')';
        }

        if (storagePurgedStat) {
            var purged = summary.purged_captures_count !== undefined ? summary.purged_captures_count.toLocaleString() : '0';
            storagePurgedStat.textContent = purged + ' record';
        }

        // Render disk capacity widget (Fase I3)
        if (summary.disk_capacity && diskCapacityWidget) {
            diskCapacityWidget.classList.remove('hidden');
            var cap = summary.disk_capacity;
            var pct = cap.used_percent || 0;

            if (diskCapacityDetails) {
                diskCapacityDetails.textContent = cap.used_formatted + ' terpakai dari ' + cap.total_formatted + ' (' + pct + '% terpakai, ' + cap.free_formatted + ' bebas)';
            }

            if (diskCapacityBar) {
                diskCapacityBar.style.width = Math.min(100, Math.max(0, pct)) + '%';
                if (pct >= 90) {
                    diskCapacityBar.className = 'h-2.5 rounded-full bg-rose-500 transition-all duration-500';
                } else if (pct >= 80) {
                    diskCapacityBar.className = 'h-2.5 rounded-full bg-amber-500 transition-all duration-500';
                } else {
                    diskCapacityBar.className = 'h-2.5 rounded-full bg-emerald-500 transition-all duration-500';
                }
            }

            if (diskAlertBadge) {
                if (pct >= 90) {
                    diskAlertBadge.textContent = 'Kritis (>90%)';
                    diskAlertBadge.className = 'px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-rose-50 text-rose-700 border border-rose-200';
                } else if (pct >= 80) {
                    diskAlertBadge.textContent = 'Peringatan (>80%)';
                    diskAlertBadge.className = 'px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-amber-50 text-amber-700 border border-amber-200';
                } else {
                    diskAlertBadge.textContent = 'Normal';
                    diskAlertBadge.className = 'px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-emerald-50 text-emerald-700 border border-emerald-200';
                }
            }
        }

        // Render Riwayat Pembersihan (Fase I2)
        if (cleanupLogsTableBody && Array.isArray(logs)) {
            if (logs.length === 0) {
                cleanupLogsTableBody.innerHTML = '<tr><td colspan="8" class="py-4 text-center text-[#6C757D]">Belum ada riwayat pembersihan yang tercatat.</td></tr>';
            } else {
                var html = '';
                logs.forEach(function (log) {
                    var dateStr = log.created_at ? new Date(log.created_at).toLocaleString('id-ID', { dateStyle: 'short', timeStyle: 'short' }) : '-';
                    var modeBadge = log.dry_run
                        ? '<span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase bg-amber-50 text-amber-700 border border-amber-200">Simulasi</span>'
                        : '<span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">Live</span>';
                    var triggerName = log.triggered_by === 'system_cron' ? 'Otomatis (Cron)' : (log.triggered_by || 'Admin');

                    html += '<tr class="hover:bg-[#F8F9FA] transition">' +
                        '<td class="py-2.5 px-4 font-mono text-[11px] text-[#212529]">' + escapeHtml(dateStr) + '</td>' +
                        '<td class="py-2.5 px-4 text-[#212529] font-medium">' + escapeHtml(triggerName) + '</td>' +
                        '<td class="py-2.5 px-4">' + modeBadge + '</td>' +
                        '<td class="py-2.5 px-4 text-center tabular-nums text-emerald-700 font-semibold">' + (log.pass_deleted || 0).toLocaleString() + '</td>' +
                        '<td class="py-2.5 px-4 text-center tabular-nums text-rose-700 font-semibold">' + (log.failed_deleted || 0).toLocaleString() + '</td>' +
                        '<td class="py-2.5 px-4 text-center tabular-nums text-amber-700 font-semibold">' + (log.pending_deleted || 0).toLocaleString() + '</td>' +
                        '<td class="py-2.5 px-4 text-right tabular-nums font-bold text-[#212529]">' + (log.total_deleted || 0).toLocaleString() + ' file</td>' +
                        '<td class="py-2.5 px-4 text-right tabular-nums text-sky-700 font-semibold">' + escapeHtml(log.freed_formatted || '0 B') + '</td>' +
                        '</tr>';
                });
                cleanupLogsTableBody.innerHTML = html;
            }
        }
    }

    function fetchStorageStats() {
        if (storageRefreshIcon) storageRefreshIcon.classList.add('animate-spin');

        fetch('/api/admin/check-images/stats', {
            method: 'GET',
            headers: App.authHeaders()
        })
        .then(function (res) {
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        })
        .then(function (json) {
            if (json && json.success && json.data && json.data.summary) {
                renderStorageSummary(json.data.summary, json.data.recent_logs);
            }
        })
        .catch(function (err) {
            console.error('Gagal mengambil statistik penyimpanan:', err);
        })
        .finally(function () {
            if (storageRefreshIcon) {
                setTimeout(function () {
                    storageRefreshIcon.classList.remove('animate-spin');
                }, 300);
            }
        });
    }

    function updateDryRunUI() {
        if (!cleanupDryRun || !btnSubmitCleanup || !btnSubmitCleanupLabel) return;

        var isDry = cleanupDryRun.checked;
        if (isDry) {
            btnSubmitCleanup.className = 'flex-1 px-4 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold transition shadow-sm inline-flex items-center justify-center gap-2';
            btnSubmitCleanupLabel.textContent = 'Jalankan Simulasi';
            if (labelDryRun) {
                labelDryRun.className = 'flex items-start gap-3 p-3 rounded-xl border border-amber-300 bg-amber-50/70 cursor-pointer transition';
            }
        } else {
            btnSubmitCleanup.className = 'flex-1 px-4 py-2.5 rounded-xl bg-[#E04438] hover:bg-red-700 text-white text-sm font-semibold transition shadow-sm inline-flex items-center justify-center gap-2';
            btnSubmitCleanupLabel.textContent = 'Eksekusi Pembersihan Permanen';
            if (labelDryRun) {
                labelDryRun.className = 'flex items-start gap-3 p-3 rounded-xl border border-[#6C757D]/30 bg-white cursor-pointer transition';
            }
        }
    }

    function openCleanupModal() {
        if (!modalCleanup) return;
        if (cleanupErrorBox) cleanupErrorBox.classList.add('hidden');
        if (cleanupResultBox) cleanupResultBox.classList.add('hidden');

        if (cleanupPassDays) cleanupPassDays.value = '30';
        if (cleanupFailedDays) cleanupFailedDays.value = '90';
        if (cleanupPendingDays) cleanupPendingDays.value = '1';
        if (cleanupDryRun) cleanupDryRun.checked = true;
        if (cleanupFastapi) cleanupFastapi.checked = true;

        updateDryRunUI();
        modalCleanup.classList.remove('hidden');
    }

    function closeCleanupModal() {
        if (modalCleanup) modalCleanup.classList.add('hidden');
    }

    function handleCleanupSubmit(e) {
        e.preventDefault();
        if (!btnSubmitCleanup) return;

        var passDays = parseInt(cleanupPassDays ? cleanupPassDays.value : 30, 10);
        var failedDays = parseInt(cleanupFailedDays ? cleanupFailedDays.value : 90, 10);
        var pendingDays = parseInt(cleanupPendingDays ? cleanupPendingDays.value : 1, 10);
        var isDryRun = cleanupDryRun ? cleanupDryRun.checked : true;
        var callFastapi = cleanupFastapi ? cleanupFastapi.checked : true;

        if (isNaN(passDays) || passDays < 0) passDays = 30;
        if (isNaN(failedDays) || failedDays < 0) failedDays = 90;
        if (isNaN(pendingDays) || pendingDays < 0) pendingDays = 1;

        if (!isDryRun) {
            var confirmed = window.confirm(
                'PERINGATAN PEMBERSIHAN PERMANEN:\n\n' +
                'Apakah Anda yakin ingin MENGHAPUS file gambar fisik hasil check label yang melebihi batas retensi?\n\n' +
                '• PASS: > ' + passDays + ' hari\n' +
                '• FAILED: > ' + failedDays + ' hari\n' +
                '• PENDING: > ' + pendingDays + ' hari\n\n' +
                'File gambar fisik di disk akan dihapus permanen. Data riwayat inspeksi di database tetap utuh.'
            );
            if (!confirmed) return;
        }

        btnSubmitCleanup.disabled = true;
        if (btnSubmitCleanupSpinner) btnSubmitCleanupSpinner.classList.remove('hidden');
        if (cleanupErrorBox) cleanupErrorBox.classList.add('hidden');
        if (cleanupResultBox) cleanupResultBox.classList.add('hidden');

        fetch('/api/admin/check-images/cleanup', {
            method: 'POST',
            headers: App.authHeaders(),
            body: JSON.stringify({
                pass_days: passDays,
                failed_days: failedDays,
                pending_days: pendingDays,
                dry_run: isDryRun,
                call_fastapi: callFastapi
            })
        })
        .then(function (res) {
            return res.json().then(function (json) {
                if (!res.ok) {
                    throw new Error(json.message || 'Gagal menjalankan pembersihan storage.');
                }
                return json;
            });
        })
        .then(function (json) {
            var data = json.data || {};
            var cleanup = data.cleanup || {};

            // Render result box
            if (cleanupResultBox) {
                cleanupResultBox.classList.remove('hidden');

                if (cleanupResultBadge) {
                    cleanupResultBadge.textContent = isDryRun ? 'SIMULASI (DRY RUN)' : 'EKSEKUSI SELESAI';
                    cleanupResultBadge.className = isDryRun
                        ? 'px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-amber-100 text-amber-800'
                        : 'px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-emerald-100 text-emerald-800';
                }

                if (cleanupResultFiles) {
                    cleanupResultFiles.textContent = (cleanup.total_deleted || 0).toLocaleString() + ' file';
                }
                if (cleanupResultBytes) {
                    cleanupResultBytes.textContent = cleanup.total_freed_formatted || '0 B';
                }

                if (cleanupResultBreakdown) {
                    var passText = '• PASS: ' + ((cleanup.pass && cleanup.pass.total_deleted) || 0) + ' file (' + ((cleanup.pass && cleanup.pass.freed_formatted) || '0 B') + ')';
                    var failText = '• FAILED: ' + ((cleanup.failed && cleanup.failed.total_deleted) || 0) + ' file (' + ((cleanup.failed && cleanup.failed.freed_formatted) || '0 B') + ')';
                    var pendText = '• PENDING: ' + ((cleanup.pending && cleanup.pending.total_deleted) || 0) + ' file (' + ((cleanup.pending && cleanup.pending.freed_formatted) || '0 B') + ')';
                    var fastText = '';
                    if (cleanup.fastapi) {
                        fastText = '• FastAPI AI: ' + (cleanup.fastapi.success ? ((cleanup.fastapi.deleted_files || 0) + ' cache file dibersihkan') : 'Dilewati/Offline');
                    }

                    cleanupResultBreakdown.innerHTML =
                        '<div>' + passText + '</div>' +
                        '<div>' + failText + '</div>' +
                        '<div>' + pendText + '</div>' +
                        (fastText ? '<div>' + fastText + '</div>' : '');
                }
            }

            // Update stats di latar belakang
            if (data.summary) {
                renderStorageSummary(data.summary, data.recent_logs);
            } else {
                fetchStorageStats();
            }

            showToast(json.message || 'Pembersihan storage berhasil.', 'success');
        })
        .catch(function (err) {
            if (cleanupErrorBox) {
                cleanupErrorBox.textContent = err.message || 'Terjadi kesalahan sistem.';
                cleanupErrorBox.classList.remove('hidden');
            }
            showToast(err.message || 'Gagal membersihkan storage.', 'error');
        })
        .finally(function () {
            btnSubmitCleanup.disabled = false;
            if (btnSubmitCleanupSpinner) btnSubmitCleanupSpinner.classList.add('hidden');
        });
    }

    // --- Init ---
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.App) return;

        initDom();
        App.protectPage({ requireAdmin: true });
        App.initLogout();
        setupNikInputs();

        // Ambil currentUser saat ini
        App.fetchCurrentUser().then(function (u) {
            state.currentUser = u;
            fetchUsers(1);
            fetchStorageStats();
        }).catch(function () {
            // protectPage redirects
        });

        // Storage events
        if (btnRefreshStorage) {
            btnRefreshStorage.addEventListener('click', fetchStorageStats);
        }
        if (btnOpenCleanupModal) {
            btnOpenCleanupModal.addEventListener('click', openCleanupModal);
        }
        if (cleanupDryRun) {
            cleanupDryRun.addEventListener('change', updateDryRunUI);
        }
        if (formCleanup) {
            formCleanup.addEventListener('submit', handleCleanupSubmit);
        }

        // Filter events
        if (filterSearch) {
            filterSearch.addEventListener('input', function () {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(function () {
                    state.search = filterSearch.value.trim();
                    fetchUsers(1);
                }, 300);
            });
        }

        if (filterRole) {
            filterRole.addEventListener('change', function () {
                state.role = filterRole.value;
                fetchUsers(1);
            });
        }

        if (filterStatus) {
            filterStatus.addEventListener('change', function () {
                state.status = filterStatus.value;
                fetchUsers(1);
            });
        }

        if (btnRefreshList) {
            btnRefreshList.addEventListener('click', function () {
                fetchUsers(state.currentPage);
            });
        }

        // Pagination events
        if (btnPrevPage) {
            btnPrevPage.addEventListener('click', function () {
                if (state.currentPage > 1) fetchUsers(state.currentPage - 1);
            });
        }
        if (btnNextPage) {
            btnNextPage.addEventListener('click', function () {
                if (state.currentPage < state.lastPage) fetchUsers(state.currentPage + 1);
            });
        }

        // Toast close
        if (toastClose) {
            toastClose.addEventListener('click', function () {
                if (toastBanner) toastBanner.classList.add('hidden');
            });
        }

        // Modal triggers
        var btnAddUser = document.getElementById('btn-add-user');
        if (btnAddUser) {
            btnAddUser.addEventListener('click', openAddModal);
        }

        if (formAdd) {
            formAdd.addEventListener('submit', handleAddSubmit);
        }
        if (formEdit) {
            formEdit.addEventListener('submit', handleEditSubmit);
        }
        if (btnConfirmDelete) {
            btnConfirmDelete.addEventListener('click', handleConfirmDelete);
        }

        // Modal close buttons (including backdrop click)
        document.querySelectorAll('[data-close-modal="add"]').forEach(function (btn) {
            btn.addEventListener('click', closeAddModal);
        });
        document.querySelectorAll('[data-close-modal="edit"]').forEach(function (btn) {
            btn.addEventListener('click', closeEditModal);
        });
        document.querySelectorAll('[data-close-modal="delete"]').forEach(function (btn) {
            btn.addEventListener('click', closeDeleteModal);
        });
        document.querySelectorAll('[data-close-modal="cleanup"]').forEach(function (btn) {
            btn.addEventListener('click', closeCleanupModal);
        });

        // Close on ESC
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeAddModal();
                closeEditModal();
                closeDeleteModal();
                closeCleanupModal();
            }
        });
    });
})();
