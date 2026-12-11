// ============================================================================
// DESAPP - Kontrol Sidebar (Perbesar / Perkecil / Sembunyikan) & Pencarian Cepat
// Lokasi: assets/js/app.js
// ============================================================================

document.addEventListener('DOMContentLoaded', function () {
    const STORAGE_KEY = 'desapp_sidebar_mode'; // 'expanded' | 'compact' | 'hidden'
    const body = document.body;

    function applySidebarMode(mode) {
        body.classList.remove('sidebar-compact', 'sidebar-hidden');
        if (mode === 'compact') {
            body.classList.add('sidebar-compact');
        } else if (mode === 'hidden') {
            body.classList.add('sidebar-hidden');
        }
        try {
            localStorage.setItem(STORAGE_KEY, mode);
        } catch (err) {
            // Abaikan jika penyimpanan lokal dibatasi browser
        }
    }

    function getCurrentMode() {
        try {
            return localStorage.getItem(STORAGE_KEY) || 'expanded';
        } catch (err) {
            return 'expanded';
        }
    }

    // Terapkan mode tersimpan saat halaman dimuat
    applySidebarMode(getCurrentMode());

    // Tombol toggle mobile
    const mobileToggleBtn = document.getElementById('btnMobileSidebarToggle');
    if (mobileToggleBtn) {
        mobileToggleBtn.addEventListener('click', function () {
            body.classList.toggle('mobile-sidebar-open');
        });
    }

    // Tombol mode sidebar desktop: perkecil, perbesar (normal), sembunyikan
    const btnCompact = document.getElementById('btnSidebarCompact');
    const btnExpand = document.getElementById('btnSidebarExpand');
    const btnHide = document.getElementById('btnSidebarHide');

    if (btnCompact) {
        btnCompact.addEventListener('click', function () {
            body.classList.remove('mobile-sidebar-open');
            applySidebarMode('compact');
        });
    }

    if (btnExpand) {
        btnExpand.addEventListener('click', function () {
            body.classList.remove('mobile-sidebar-open');
            applySidebarMode('expanded');
        });
    }

    if (btnHide) {
        btnHide.addEventListener('click', function () {
            body.classList.remove('mobile-sidebar-open');
            applySidebarMode('hidden');
        });
    }
});