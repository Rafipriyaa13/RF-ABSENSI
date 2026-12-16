// assets/js/app.js
(function () {
    'use strict';

    const body        = document.body;
    const mobile      = window.matchMedia('(max-width: 900px)');   // sama dengan breakpoint di style.css
    const refreshBtn  = document.getElementById('refreshBtn');
    const statusBadge = document.getElementById('statusBadge');

    // ----- Sidebar -----
    // Mobile / tablet : sidebar meluncur masuk (body.nav-open)
    // Desktop         : sidebar dilipat       (body.nav-collapsed)
    const PEMICU = '[data-nav-toggle], #menuToggle, #sidebarClose';

    function sedangBuka() {
        return mobile.matches ? body.classList.contains('nav-open') : !body.classList.contains('nav-collapsed');
    }

    function setBuka(buka) {
        if (mobile.matches) {
            body.classList.toggle('nav-open', buka);
            body.style.overflow = buka ? 'hidden' : '';
        } else {
            body.classList.toggle('nav-collapsed', !buka);
        }
        document.querySelectorAll('#menuToggle, [data-nav-toggle][aria-expanded]')
            .forEach((el) => el.setAttribute('aria-expanded', String(buka)));
    }

    // Satu pendengar di fase capture supaya tidak bentrok dengan penangan lain pada tombol yang sama
    document.addEventListener('click', (e) => {
        const pemicu = e.target.closest(PEMICU);
        if (!pemicu) return;
        e.preventDefault();
        e.stopPropagation();

        // overlay dan tombol "x" selalu menutup; tombol menu (garis tiga) membuka / menutup
        const hanyaTutup = pemicu.classList.contains('overlay')
            || pemicu.classList.contains('nav-close')
            || pemicu.id === 'sidebarClose';
        setBuka(hanyaTutup ? false : !sedangBuka());
    }, true);

    // Tutup dengan tombol Esc (mobile)
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && mobile.matches) setBuka(false);
    });

    // Bersihkan keadaan terbuka saat layar berubah ukuran (mis. HP diputar)
    const bersihkan = () => {
        body.classList.remove('nav-open');
        body.style.overflow = '';
    };
    if (mobile.addEventListener) mobile.addEventListener('change', bersihkan);
    else if (mobile.addListener) mobile.addListener(bersihkan);

    // ----- Tombol refresh -----
    refreshBtn?.addEventListener('click', () => {
        refreshBtn.classList.add('spin');
        setTimeout(() => window.location.reload(), 300);
    });

    // ----- Status online / offline -----
    function updateStatus() {
        if (!statusBadge) return;
        const online = navigator.onLine;
        statusBadge.classList.toggle('offline', !online);
        statusBadge.querySelector('span:last-child').textContent = online ? 'Online' : 'Offline';
    }
    window.addEventListener('online', updateStatus);
    window.addEventListener('offline', updateStatus);
    updateStatus();
})();

(function () {
    // --- Isi cepat durasi kontrak ---
    var mulai = document.getElementById('kontrak_mulai');
    var selesai = document.getElementById('kontrak_selesai');
    function fmt(d) {
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }
    document.querySelectorAll('[data-bulan]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var awal = mulai.value ? new Date(mulai.value + 'T00:00:00') : new Date();
            if (!mulai.value) mulai.value = fmt(awal);
            var akhir = new Date(awal.getFullYear(), awal.getMonth() + parseInt(btn.dataset.bulan, 10), awal.getDate());
            selesai.value = fmt(akhir);
        });
    });

    // --- Kolom RFID: reader USB mengetik UID lalu menekan Enter ---
    var rfid = document.getElementById('rfid_uid');
    var wrap = document.getElementById('rfid-wrap');
    var state = document.getElementById('rfid-state');
    if (!rfid || !wrap || !state) return;   // bukan halaman form pegawai
    function tampil() {
        wrap.classList.toggle('filled', rfid.value !== '');
        if (rfid.value !== '' && document.activeElement !== rfid) state.textContent = 'Kartu terbaca.';
    }
    rfid.addEventListener('focus', function () {
        wrap.classList.add('ready');
        state.textContent = 'Siap membaca. Tempelkan kartu pada reader.';
    });
    rfid.addEventListener('blur', function () {
        wrap.classList.remove('ready');
        state.textContent = rfid.value ? 'Kartu terbaca.' : 'Klik kolom untuk mulai membaca kartu.';
        tampil();
    });
    rfid.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {          // Enter dari reader jangan mengirim form
            e.preventDefault();
            rfid.value = rfid.value.trim().toUpperCase();
            state.textContent = 'Kartu terbaca: ' + rfid.value;
            tampil();
        }
    });
    rfid.addEventListener('input', tampil);
    tampil();
})();

// ===== Halaman Login & Registrasi (auth/login.php, auth/register.php) =====
(function () {
    'use strict';

    const form = document.querySelector('.login-form');
    if (!form) return;                       // bukan halaman login/registrasi

    const btn   = form.querySelector('.login-btn');
    const label = btn ? btn.textContent : '';

    // Tiap kolom password punya tombol tampil/sembunyi dan peringatan Caps Lock sendiri
    form.querySelectorAll('.field').forEach((field) => {
        const input  = field.querySelector('input[type="password"]');
        const toggle = field.querySelector('.pw-toggle');
        const caps   = field.querySelector('.caps');
        if (!input) return;

        toggle?.addEventListener('click', () => {
            const tampil = input.type === 'password';
            input.type = tampil ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', tampil ? 'true' : 'false');
            toggle.setAttribute('aria-label', tampil ? 'Sembunyikan password' : 'Tampilkan password');
            input.focus();
        });

        if (caps) {
            const cekCaps = (e) => { if (e.getModifierState) caps.hidden = !e.getModifierState('CapsLock'); };
            input.addEventListener('keydown', cekCaps);
            input.addEventListener('keyup', cekCaps);
            input.addEventListener('blur', () => { caps.hidden = true; });
        }
    });

    // Cegah klik ganda saat form dikirim
    form.addEventListener('submit', () => {
        if (!btn) return;
        btn.disabled = true;
        btn.textContent = 'Memproses...';
    });
    window.addEventListener('pageshow', () => {   // tombol Back di browser
        if (!btn) return;
        btn.disabled = false;
        btn.textContent = label;
    });
})();

function bukaModalTolak(btn) {
    document.getElementById('tolak-id').value = btn.dataset.id;
    document.getElementById('tolak-nama').textContent = btn.dataset.nama;

    const alasanInput = document.getElementById('tolak-alasan');
    alasanInput.value = '';

    document.getElementById('modal-tolak').showModal();
    alasanInput.focus();
}

function bukaModalDokumen(btn) {
    const namaFile = btn.dataset.file;
    const fileUrl = '/manager/izin_cuti/file.php?file=' + encodeURIComponent(namaFile);
    const ekstensi = namaFile.split('.').pop().toLowerCase();

    const modal = document.getElementById('modal-dokumen');
    const imgEl = document.getElementById('doc-img');
    const pdfEl = document.getElementById('doc-pdf');
    const linkEl = document.getElementById('doc-download');

    document.getElementById('doc-nama').textContent = btn.dataset.nama;
    document.getElementById('doc-jenis').textContent = btn.dataset.jenis;
    linkEl.href = fileUrl;

    // Reset tampilan sebelumnya
    imgEl.style.display = 'none';
    imgEl.src = '';
    pdfEl.style.display = 'none';
    pdfEl.removeAttribute('data');

    modal.showModal();

    if (ekstensi === 'pdf') {
        pdfEl.setAttribute('data', fileUrl);
        pdfEl.style.display = 'block';
    } else {
        imgEl.src = fileUrl;
        imgEl.style.display = 'block';
    }
}

function tutupModalDokumen() {
    const modal = document.getElementById('modal-dokumen');
    document.getElementById('doc-img').src = '';
    document.getElementById('doc-pdf').removeAttribute('data');
    modal.close();
}

// Tutup modal dokumen jika klik area backdrop di luar kotak dialog
const modalDokumen = document.getElementById('modal-dokumen');
if (modalDokumen) {
    modalDokumen.addEventListener('click', function (e) {
        if (e.target === this) {
            tutupModalDokumen();
        }
    });
}

document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('izin-filter-form');
    const searchInput = document.getElementById('izin-q');
    if (!form || !searchInput) return;   // bukan halaman izin

    if (searchInput.value.trim() !== '') {
        searchInput.focus();
        const len = searchInput.value.length;
        searchInput.setSelectionRange(len, len);
    }

    let timer;
    searchInput.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(() => form.submit(), 600);
    });
});

// ===== Form pegawai: jabatan mengikuti role (manager/pegawai/tambah.php & edit.php) =====
(function () {
    'use strict';

    const role = document.getElementById('role');
    const jabatan = document.getElementById('jabatan');
    if (!role || !jabatan || jabatan.tagName !== 'SELECT') return;   // bukan halaman ini

    const semua      = JSON.parse(jabatan.dataset.opsi || '[]');
    const khusus     = JSON.parse(jabatan.dataset.khususManager || '[]');   // hanya untuk role manager
    const jabManager = jabatan.dataset.jabatanManager || 'Store Manager';   // otomatis untuk role manager
    const lama       = jabatan.dataset.lama || '';                          // nilai lama di luar daftar (halaman edit)

    function isiJabatan() {
        const isManager = role.value === 'manager';
        const dipilih = jabatan.value;
        const boleh = semua.filter((j) => isManager || khusus.indexOf(j) === -1);

        jabatan.innerHTML = '';
        jabatan.add(new Option('Pilih jabatan...', ''));
        boleh.forEach((j) => jabatan.add(new Option(j, j)));
        if (lama && semua.indexOf(lama) === -1) jabatan.add(new Option(lama + ' (data lama)', lama));

        if (isManager) {
            // Role manager: jabatan otomatis Store Manager dan dikunci
            jabatan.value = jabManager;
            jabatan.disabled = true;
        } else {
            jabatan.disabled = false;
            // pertahankan pilihan bila masih diperbolehkan, kalau tidak kosongkan
            jabatan.value = (boleh.indexOf(dipilih) !== -1 || (lama && semua.indexOf(lama) === -1 && dipilih === lama)) ? dipilih : '';
        }
    }

    role.addEventListener('change', isiJabatan);
    isiJabatan();
})();