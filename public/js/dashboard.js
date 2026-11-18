(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        if (!window.App) return;

        App.protectPage();
        App.initLogout();

        var dateEl = document.getElementById('today-date');
        if (dateEl) dateEl.textContent = App.formatToday();
    });
})();
