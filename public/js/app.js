(function () {
    'use strict';

    var TOKEN_KEY = 'label_inspection_token';
    var currentUser = null;
    var userLoadedCallbacks = [];
    var isFetchingUser = false;
    var userFetchPromise = null;

    function getToken() {
        try {
            return sessionStorage.getItem(TOKEN_KEY);
        } catch (e) {
            return null;
        }
    }

    function clearToken() {
        try {
            sessionStorage.removeItem(TOKEN_KEY);
        } catch (e) {
            /* ignore */
        }
        currentUser = null;
    }

    function authHeaders(extra) {
        var headers = Object.assign({
            'Accept': 'application/json',
            'Content-Type': 'application/json'
        }, extra || {});

        var token = getToken();
        if (token) headers['Authorization'] = 'Bearer ' + token;

        return headers;
    }

    function redirectToLogin(message) {
        clearToken();
        if (message) {
            try {
                sessionStorage.setItem('login_notice', message);
            } catch (e) {}
        }
        window.location.href = '/login';
    }

    function maskNik(nik) {
        if (!nik) return '-';
        if (nik.length === 9) return nik.slice(0, 3) + '***' + nik.slice(6);
        if (nik.length === 16) return nik.slice(0, 4) + '********' + nik.slice(12);
        return nik;
    }

    function applyUserToUI(user) {
        if (!user) return;

        // Role classes pada body
        if (user.role === 'admin') {
            document.body.classList.add('is-admin');
            document.body.classList.remove('is-operator');
            document.querySelectorAll('.admin-only, #nav-users-link').forEach(function (el) {
                el.classList.remove('hidden');
            });
        } else {
            document.body.classList.add('is-operator');
            document.body.classList.remove('is-admin');
            document.querySelectorAll('.admin-only, #nav-users-link').forEach(function (el) {
                el.classList.add('hidden');
            });
        }

        // Update User info panel di navbar (jika elemen tersedia di halaman)
        var nameEl = document.getElementById('user-name');
        var nikEl = document.getElementById('user-nik');
        var initialEl = document.getElementById('user-initial');
        var panel = document.getElementById('user-panel');
        var roleBadgeEl = document.getElementById('user-role-badge');

        if (nameEl) nameEl.textContent = user.name || '-';
        if (nikEl) {
            nikEl.textContent = user.nik ? maskNik(user.nik) : (user.username || '-');
            nikEl.title = user.nik || user.username || '';
            nikEl.setAttribute('data-nik-full', user.nik || '');
        }
        if (initialEl) initialEl.textContent = user.name ? user.name.charAt(0).toUpperCase() : '?';

        if (roleBadgeEl) {
            roleBadgeEl.textContent = (user.role === 'admin' ? 'ADMIN QC' : 'OPERATOR QC');
            roleBadgeEl.className = 'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider border ' +
                (user.role === 'admin'
                    ? 'bg-amber-500/10 text-amber-800 border-amber-500/30'
                    : 'bg-sky-500/10 text-[#0284C7] border-[#0284C7]/30');
            roleBadgeEl.classList.remove('hidden');
        }

        if (panel && user.name) panel.classList.remove('hidden');
    }

    function fetchCurrentUser() {
        if (currentUser) {
            return Promise.resolve(currentUser);
        }
        if (userFetchPromise) {
            return userFetchPromise;
        }

        var token = getToken();
        if (!token) {
            return Promise.reject(new Error('no_token'));
        }

        userFetchPromise = fetch('/api/user', {
            method: 'GET',
            headers: authHeaders()
        }).then(function (response) {
            if (response.status === 401) {
                redirectToLogin();
                throw new Error('unauthorized');
            }
            if (response.status === 403) {
                return response.json().then(function (data) {
                    var msg = data.message || 'Akun Anda sedang dinonaktifkan. Hubungi Supervisor QC.';
                    redirectToLogin(msg);
                    throw new Error('account_inactive');
                }).catch(function (err) {
                    redirectToLogin('Akun Anda tidak aktif.');
                    throw err;
                });
            }
            if (!response.ok) {
                throw new Error('http_' + response.status);
            }
            return response.json();
        }).then(function (user) {
            currentUser = user;
            window.App.currentUser = user;
            applyUserToUI(user);

            // Jalankan antrean listener
            while (userLoadedCallbacks.length > 0) {
                var cb = userLoadedCallbacks.shift();
                try { cb(user); } catch (e) { console.error('Error in onUserLoaded callback:', e); }
            }

            return user;
        }).finally(function () {
            userFetchPromise = null;
        });

        return userFetchPromise;
    }

    function protectPage(options) {
        var opts = options || {};
        var token = getToken();
        if (!token) {
            redirectToLogin();
            return;
        }

        fetchCurrentUser().then(function (user) {
            if (opts.requireAdmin && user.role !== 'admin') {
                alert('Akses Ditolak: Halaman ini hanya dapat diakses oleh Admin QC.');
                window.location.href = '/dashboard';
            }
        }).catch(function (error) {
            if (error.message === 'unauthorized' || error.message === 'account_inactive' || error.message === 'no_token') {
                // redirectToLogin sudah dipanggil
            } else {
                console.warn('Network issue or transient error while verifying user:', error);
            }
        });
    }

    function onUserLoaded(cb) {
        if (typeof cb !== 'function') return;
        if (currentUser) {
            cb(currentUser);
        } else {
            userLoadedCallbacks.push(cb);
        }
    }

    function isAdmin() {
        return currentUser && currentUser.role === 'admin';
    }

    function isOperator() {
        return currentUser && currentUser.role === 'operator';
    }

    function initLogout() {
        var logoutBtn = document.getElementById('logout-btn');
        if (!logoutBtn) return;

        logoutBtn.addEventListener('click', function () {
            logoutBtn.disabled = true;
            logoutBtn.textContent = 'Logging out...';

            fetch('/api/logout', {
                method: 'POST',
                headers: authHeaders()
            }).then(function () {
                redirectToLogin();
            }).catch(function () {
                redirectToLogin();
            });
        });
    }

    function formatToday() {
        try {
            return new Date().toLocaleDateString('en-GB', {
                weekday: 'long',
                day: 'numeric',
                month: 'long',
                year: 'numeric'
            });
        } catch (e) {
            return new Date().toDateString();
        }
    }

    window.App = {
        getToken: getToken,
        clearToken: clearToken,
        authHeaders: authHeaders,
        protectPage: protectPage,
        fetchCurrentUser: fetchCurrentUser,
        getCurrentUser: function () { return currentUser; },
        onUserLoaded: onUserLoaded,
        isAdmin: isAdmin,
        isOperator: isOperator,
        maskNik: maskNik,
        initLogout: initLogout,
        formatToday: formatToday
    };
})();
