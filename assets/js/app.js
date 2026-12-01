// assets/js/app.js
(function () {
    'use strict';

    const sidebar      = document.getElementById('sidebar');
    const overlay      = document.getElementById('overlay');
    const menuToggle   = document.getElementById('menuToggle');
    const sidebarClose = document.getElementById('sidebarClose');
    const refreshBtn   = document.getElementById('refreshBtn');
    const statusBadge  = document.getElementById('statusBadge');
    const DESKTOP_MIN  = 992;

    // ----- Sidebar (mobile / tablet) -----
    function openSidebar() {
        sidebar.classList.add('open');
        overlay.classList.add('show');
        menuToggle.setAttribute('aria-expanded', 'true');
        document.body.style.overflow = 'hidden';
    }

    function closeSidebar() {
        if (!sidebar || !overlay || !menuToggle) return;   // halaman tanpa sidebar (login, register)
        sidebar.classList.remove('open');
        overlay.classList.remove('show');
        menuToggle.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
    }

    menuToggle?.addEventListener('click', () =>
        sidebar.classList.contains('open') ? closeSidebar() : openSidebar()
    );
    sidebarClose?.addEventListener('click', closeSidebar);
    overlay?.addEventListener('click', closeSidebar);

    // Tutup dengan tombol Esc
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeSidebar();
    });

    // Tutup otomatis saat layar dibesarkan ke desktop
    window.addEventListener('resize', () => {
        if (window.innerWidth >= DESKTOP_MIN) closeSidebar();
    });

    // Tutup setelah klik menu (mobile)
    sidebar?.querySelectorAll('.nav-link').forEach((link) =>
        link.addEventListener('click', () => {
            if (window.innerWidth < DESKTOP_MIN) closeSidebar();
        })
    );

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

// ===== Halaman Izin / Cuti (manager/izin_cuti/index.php) =====
(function () {
    'use strict';

    const panel = document.getElementById('izin-panel');
    if (!panel) return;                      // bukan halaman ini

    // Data dikirim dari PHP lewat atribut data-izin (JSON)
    const data = JSON.parse(panel.dataset.izin || '[]');

    const rows  = document.getElementById('izin-rows');
    const stats = document.getElementById('izin-stats');
    const tabs  = document.getElementById('izin-tabs');
    const dlg   = document.getElementById('izin-viewer');

    const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    let filter = 'semua', kata = '', aktif = null;

    // ----- Helper -----
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const cap = (s) => s.charAt(0).toUpperCase() + s.slice(1);
    const tgl = (s) => { const [y, m, d] = s.split('-'); return `${+d} ${BULAN[m - 1]} ${y}`; };
    const durasi  = (r) => Math.round((new Date(r.selesai) - new Date(r.mulai)) / 864e5) + 1;
    const periode = (r) => durasi(r) > 1 ? `${tgl(r.mulai)} - ${tgl(r.selesai)}` : tgl(r.mulai);

    // Gambar surat contoh (placeholder) sampai upload dari pegawai tersedia
    function suratContoh(r) {
        const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="595" height="760" viewBox="0 0 595 760">
            <rect width="595" height="760" fill="#fff"/>
            <text x="50" y="70" font-family="Arial" font-size="20" font-weight="bold">SURAT PERMOHONAN ${esc(r.jenis.toUpperCase())}</text>
            <line x1="50" y1="85" x2="545" y2="85" stroke="#111" stroke-width="2"/>
            <text x="50" y="130" font-family="Arial" font-size="14">Yang bertanda tangan di bawah ini:</text>
            <text x="50" y="165" font-family="Arial" font-size="14">Nama      : ${esc(r.nama)}</text>
            <text x="50" y="190" font-family="Arial" font-size="14">Jabatan  : ${esc(r.jabatan)}</text>
            <text x="50" y="235" font-family="Arial" font-size="14">Mengajukan ${esc(r.jenis.toLowerCase())} pada ${periode(r)}</text>
            <text x="50" y="260" font-family="Arial" font-size="14">dengan alasan:</text>
            <text x="50" y="285" font-family="Arial" font-size="14" fill="#374151">${esc(r.alasan.slice(0, 60))}</text>
            <text x="50" y="680" font-family="Arial" font-size="14">Hormat saya,</text>
            <text x="50" y="740" font-family="Arial" font-size="14">${esc(r.nama)}</text>
            <text x="297" y="400" font-family="Arial" font-size="12" fill="#9ca3af" text-anchor="middle">(contoh dokumen, ganti dengan foto/scan asli)</text>
        </svg>`;
        return 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
    }

    function toast(msg) {
        const t = document.getElementById('toast');
        t.textContent = msg;
        t.classList.add('show');
        clearTimeout(toast.timer);
        toast.timer = setTimeout(() => t.classList.remove('show'), 2400);
    }

    // ----- Keputusan setuju / tolak -----
    function putuskan(id, status) {
        const r = data.find((x) => x.id === id);
        if (!r || r.status !== 'menunggu') return false;
        if (!confirm(`${status === 'disetujui' ? 'Setujui' : 'Tolak'} pengajuan ${r.nama}?`)) return false;
        r.status = status;
        render();
        toast(`Pengajuan ${r.nama} ${status}.`);
        return true;
    }

    // ----- Tampilan -----
    function render() {
        const n = (s) => data.filter((r) => r.status === s).length;

        stats.innerHTML = [['Menunggu', n('menunggu')], ['Disetujui', n('disetujui')], ['Ditolak', n('ditolak')]]
            .map(([l, v]) => `<article class="card stat"><span class="stat-label">${l}</span><p class="stat-value">${v} <small>Pengajuan</small></p></article>`)
            .join('');

        tabs.querySelectorAll('button').forEach((b) => {
            const s = b.dataset.status;
            b.innerHTML = `${cap(s)} <span class="count">${s === 'semua' ? data.length : n(s)}</span>`;
            b.classList.toggle('active', s === filter);
        });

        const kw = kata.toLowerCase();
        const list = data
            .filter((r) => (filter === 'semua' || r.status === filter)
                && (r.nama.toLowerCase().includes(kw) || r.kode.toLowerCase().includes(kw)))
            .sort((a, b) => (b.status === 'menunggu') - (a.status === 'menunggu') || b.mulai.localeCompare(a.mulai));

        rows.innerHTML = list.map((r) => `
            <tr>
                <td data-label="Pegawai"><span class="strong">${esc(r.nama)}</span><br><small class="muted">${esc(r.kode)} &middot; ${esc(r.jabatan)}</small></td>
                <td data-label="Jenis">${esc(r.jenis)}</td>
                <td data-label="Periode">${periode(r)}</td>
                <td data-label="Durasi">${durasi(r)} hari</td>
                <td data-label="Dokumen">${r.surat ? `<button type="button" class="btn-doc" data-id="${r.id}">Lihat Surat</button>` : '<span class="muted">Belum ada</span>'}</td>
                <td data-label="Status"><span class="st st-${esc(r.status)}">${cap(r.status)}</span></td>
                <td data-label="Aksi">${r.status === 'menunggu'
                    ? `<div class="aksi"><button type="button" class="btn-aksi setuju" data-act="disetujui" data-id="${r.id}">Setujui</button><button type="button" class="btn-aksi tolak" data-act="ditolak" data-id="${r.id}">Tolak</button></div>`
                    : '<span class="muted">-</span>'}</td>
            </tr>`).join('') || '<tr><td colspan="7" class="empty">Tidak ada pengajuan yang sesuai.</td></tr>';
    }

    // ----- Pop-up dokumen -----
    function bukaSurat(id) {
        aktif = data.find((x) => x.id === id);
        document.getElementById('vNama').textContent   = aktif.nama;
        document.getElementById('vInfo').textContent   = `${aktif.jenis} \u00b7 ${periode(aktif)}`;
        document.getElementById('vAlasan').textContent = 'Alasan: ' + aktif.alasan;
        document.getElementById('vBody').innerHTML     = `<img src="${suratContoh(aktif)}" alt="Surat ${esc(aktif.nama)}">`;

        const menunggu = aktif.status === 'menunggu';
        document.getElementById('vSetuju').style.display = menunggu ? '' : 'none';
        document.getElementById('vTolak').style.display  = menunggu ? '' : 'none';
        document.getElementById('vStatus').textContent   = menunggu ? '' : 'Status: ' + cap(aktif.status);
        dlg.showModal();
    }

    // ----- Event -----
    tabs.addEventListener('click', (e) => {
        const b = e.target.closest('button');
        if (!b) return;
        filter = b.dataset.status;
        render();
    });

    document.getElementById('izin-q').addEventListener('input', (e) => {
        kata = e.target.value.trim();
        render();
    });

    rows.addEventListener('click', (e) => {
        const b = e.target.closest('button');
        if (!b) return;
        const id = +b.dataset.id;
        if (b.classList.contains('btn-doc')) bukaSurat(id);
        else if (b.dataset.act) putuskan(id, b.dataset.act);
    });

    document.getElementById('vSetuju').addEventListener('click', () => { if (putuskan(aktif.id, 'disetujui')) dlg.close(); });
    document.getElementById('vTolak').addEventListener('click',  () => { if (putuskan(aktif.id, 'ditolak'))   dlg.close(); });
    document.getElementById('vClose').addEventListener('click',  () => dlg.close());
    dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });

    render();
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
        const fileUrl = '/uploads/izin/' + encodeURIComponent(namaFile);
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

// ===== Halaman Tukar Shift (pegawai/tukar_shift.php) =====
(function () {
    var root = document.getElementById('ts-root');
    if (!root) return;                      // bukan halaman ini

    var jadwal = JSON.parse(root.dataset.jadwal || '[]');
    var rekan = JSON.parse(root.dataset.rekan || '[]');
    var data = JSON.parse(root.dataset.permintaan || '[]');

    var form = document.getElementById('ts-form');
    var selSaya = document.getElementById('ts-saya');
    var selRekan = document.getElementById('ts-rekan');
    var selShiftRekan = document.getElementById('ts-shift-rekan');
    var alasan = document.getElementById('ts-alasan');
    var preview = document.getElementById('ts-preview');
    var errBox = document.getElementById('ts-error');
    var listMasuk = document.getElementById('ts-masuk');
    var listRiwayat = document.getElementById('ts-riwayat');
    var counter = document.getElementById('ts-count');
    var toastEl = document.getElementById('toast');

    var STATUS = {
        menunggu_rekan:   ['Menunggu rekan',   'wait'],
        menunggu_manager: ['Menunggu manager', 'info'],
        disetujui:        ['Disetujui',        'ok'],
        ditolak_rekan:    ['Ditolak rekan',    'bad'],
        ditolak_manager:  ['Ditolak manager',  'bad']
    };
    var LANGKAH = {
        menunggu_rekan:   ['done', 'now',  'todo'],
        menunggu_manager: ['done', 'done', 'now'],
        disetujui:        ['done', 'done', 'done'],
        ditolak_rekan:    ['done', 'fail', 'todo'],
        ditolak_manager:  ['done', 'done', 'fail']
    };
    var NAMA_LANGKAH = ['Diajukan', 'Setuju rekan', 'Setuju manager'];

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function depan(nama) { return String(nama).split(' ')[0]; }
    function teksShift(s) { return s.label + ' \u00b7 ' + s.shift + ' (' + s.jam + ')'; }

    function toast(pesan) {
        toastEl.textContent = pesan;
        toastEl.classList.add('show');
        clearTimeout(toast.t);
        toast.t = setTimeout(function () { toastEl.classList.remove('show'); }, 2800);
    }

    // ----- Potongan tampilan -----
    var PANAH = '<svg class="ts-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7h13M16 3l4 4-4 4M17 17H4M8 13l-4 4 4 4"/></svg>';

    function kotak(judul, s) {
        return '<div class="ts-box"><small>' + esc(judul) + '</small><b>' + esc(s.label) + '</b><span>' + esc(s.shift) + ' (' + esc(s.jam) + ')</span></div>';
    }
    function tukar(saya, dia, namaRekan) {
        return '<div class="ts-swap">' + kotak('Shift kamu', saya) + PANAH + kotak('Shift ' + depan(namaRekan), dia) + '</div>';
    }
    function langkah(status) {
        var st = LANGKAH[status];
        return '<ol class="ts-steps">' + NAMA_LANGKAH.map(function (n, i) {
            return '<li class="' + st[i] + '"><i></i><span>' + esc(n) + '</span></li>';
        }).join('') + '</ol>';
    }
    function lencana(status) {
        return '<span class="ts-badge ts-' + STATUS[status][1] + '">' + STATUS[status][0] + '</span>';
    }

    // ----- Daftar -----
    function render() {
        var masuk = data.filter(function (p) { return p.arah === 'masuk' && p.status === 'menunggu_rekan'; });
        var riwayat = data.filter(function (p) { return !(p.arah === 'masuk' && p.status === 'menunggu_rekan'); });

        counter.textContent = masuk.length;
        counter.hidden = masuk.length === 0;

        listMasuk.innerHTML = masuk.map(function (p) {
            return '<section class="ts-item">' +
                '<div class="ts-top"><div><b>' + esc(p.rekan) + '</b><small>' + esc(p.rekan_jabatan) + ' &middot; mengajak tukar shift</small></div></div>' +
                tukar(p.shift_saya, p.shift_rekan, p.rekan) +
                '<p class="ts-alasan">Alasan: ' + esc(p.alasan) + '</p>' +
                '<div class="ts-actions">' +
                    '<button type="button" class="ts-btn ts-btn-no" data-aksi="tolak" data-id="' + p.id + '">Tolak</button>' +
                    '<button type="button" class="ts-btn ts-btn-yes" data-aksi="setuju" data-id="' + p.id + '">Setujui</button>' +
                '</div>' +
                '<p class="ts-hint">Jika kamu setuju, permintaan diteruskan ke manager.</p>' +
            '</section>';
        }).join('') || '<p class="ts-empty">Tidak ada permintaan yang menunggu persetujuanmu.</p>';

        listRiwayat.innerHTML = riwayat.map(function (p) {
            var arah = p.arah === 'keluar' ? 'Ke ' : 'Dari ';
            return '<section class="ts-item">' +
                '<div class="ts-top"><div><b>' + arah + esc(p.rekan) + '</b><small>' + esc(p.rekan_jabatan) + '</small></div>' + lencana(p.status) + '</div>' +
                tukar(p.shift_saya, p.shift_rekan, p.rekan) +
                '<p class="ts-alasan">Alasan: ' + esc(p.alasan) + '</p>' +
                langkah(p.status) +
                (p.catatan ? '<div class="ts-note ts-note-' + (p.status === 'disetujui' ? 'ok' : 'bad') + '">' + esc(p.catatan) + '</div>' : '') +
            '</section>';
        }).join('') || '<p class="ts-empty">Belum ada riwayat permintaan.</p>';
    }

    // ----- Setuju / tolak permintaan masuk -----
    listMasuk.addEventListener('click', function (e) {
        var b = e.target.closest('button[data-aksi]');
        if (!b) return;
        var p = data.filter(function (x) { return x.id === +b.dataset.id; })[0];
        if (!p) return;

        if (b.dataset.aksi === 'setuju') {
            if (!confirm('Setujui tukar shift dengan ' + p.rekan + '? Permintaan akan diteruskan ke manager.')) return;
            p.status = 'menunggu_manager';
            toast('Kamu menyetujui. Permintaan diteruskan ke manager.');
        } else {
            if (!confirm('Tolak permintaan tukar shift dari ' + p.rekan + '?')) return;
            p.status = 'ditolak_rekan';
            p.catatan = 'Kamu menolak permintaan ini.';
            toast('Permintaan ditolak.');
        }
        render();
    });

    // ----- Formulir -----
    jadwal.forEach(function (s) {
        selSaya.add(new Option(teksShift(s), s.id));
    });
    rekan.forEach(function (r) {
        selRekan.add(new Option(r.nama + ' (' + r.jabatan + ')', r.id));
    });

    function rekanTerpilih() {
        return rekan.filter(function (r) { return String(r.id) === selRekan.value; })[0];
    }
    function cariShift(daftar, id) {
        return daftar.filter(function (s) { return String(s.id) === String(id); })[0];
    }

    selRekan.addEventListener('change', function () {
        var r = rekanTerpilih();
        selShiftRekan.length = 0;
        if (!r) {
            selShiftRekan.add(new Option('Pilih rekan terlebih dahulu', ''));
            selShiftRekan.disabled = true;
        } else {
            selShiftRekan.add(new Option('Pilih shift ' + depan(r.nama) + '...', ''));
            r.jadwal.forEach(function (s) { selShiftRekan.add(new Option(teksShift(s), s.id)); });
            selShiftRekan.disabled = false;
        }
        perbaruiPratinjau();
    });

    function perbaruiPratinjau() {
        var r = rekanTerpilih();
        var saya = cariShift(jadwal, selSaya.value);
        var dia = r ? cariShift(r.jadwal, selShiftRekan.value) : null;
        if (saya && dia) {
            preview.innerHTML = tukar(saya, dia, r.nama);
            preview.hidden = false;
        } else {
            preview.hidden = true;
        }
    }
    selSaya.addEventListener('change', perbaruiPratinjau);
    selShiftRekan.addEventListener('change', perbaruiPratinjau);

    function tampilGalat(daftar) {
        errBox.innerHTML = daftar.map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('');
        errBox.hidden = daftar.length === 0;
        if (daftar.length) errBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    form.addEventListener('submit', function (e) {
        var r = rekanTerpilih();
        var saya = cariShift(jadwal, selSaya.value);
        var dia = r ? cariShift(r.jadwal, selShiftRekan.value) : null;
        var salah = [];

        if (!saya) salah.push('Pilih shift kamu yang ingin ditukar.');
        if (!r) salah.push('Pilih rekan yang akan diajak bertukar.');
        else if (!dia) salah.push('Pilih shift rekan yang diminta.');
        if (saya && dia && saya.tanggal === dia.tanggal && saya.shift === dia.shift) {
            salah.push('Kedua shift sama persis, tidak perlu ditukar.');
        }
        if (alasan.value.trim().length < 5) salah.push('Alasan wajib diisi (minimal 5 karakter).');

        if (salah.length) {
            e.preventDefault();
            tampilGalat(salah);
            return;
        }
        tampilGalat([]);

        // Mode contoh tampilan: belum ada backend, jadi permintaan hanya ditambahkan di layar
        if (form.hasAttribute('data-demo')) {
            e.preventDefault();
            data.unshift({
                id: Date.now(), arah: 'keluar', rekan: r.nama, rekan_jabatan: r.jabatan,
                shift_saya: saya, shift_rekan: dia, alasan: alasan.value.trim(),
                status: 'menunggu_rekan', catatan: null
            });
            form.reset();
            selRekan.dispatchEvent(new Event('change'));
            render();
            toast('Permintaan dikirim ke ' + depan(r.nama) + '. Menunggu persetujuan rekan.');
        }
    });

    render();
})();

// ===== Halaman Tukar Shift - Manager (manager/tukar_shift/index.php) =====
(function () {
    var panel = document.getElementById('mt-panel');
    if (!panel) return;                         // bukan halaman ini

    var data = [];
    try { data = JSON.parse(panel.dataset.permintaan || '[]'); } catch (e) { data = []; }

    var tabs    = document.querySelectorAll('#mt-tabs button');
    var rowsEl  = document.getElementById('mt-rows');
    var statsEl = document.getElementById('mt-stats');
    var qEl     = document.getElementById('mt-q');
    var dialog  = document.getElementById('mt-dialog');
    var dInfo   = document.getElementById('mt-d-info');
    var dAlasan = document.getElementById('mt-d-alasan');
    var dErr    = document.getElementById('mt-d-err');

    var STATUS = {
        menunggu_rekan:   ['Menunggu rekan',   'menunggu'],
        menunggu_manager: ['Perlu persetujuan', 'info'],
        disetujui:        ['Disetujui',        'disetujui'],
        ditolak_rekan:    ['Ditolak rekan',    'ditolak'],
        ditolak_manager:  ['Ditolak manager',  'ditolak']
    };
    var URUTAN = { menunggu_manager: 0, menunggu_rekan: 1, disetujui: 2, ditolak_manager: 3, ditolak_rekan: 3 };

    var filter = 'menunggu_manager';
    var kataKunci = '';
    var targetTolak = null;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function depan(nama) { return String(nama).split(' ')[0]; }

    function cocokTab(r, f) {
        if (f === 'semua') return true;
        if (f === 'ditolak') return r.status === 'ditolak_rekan' || r.status === 'ditolak_manager';
        return r.status === f;
    }
    function hitung(f) {
        return data.filter(function (r) { return cocokTab(r, f); }).length;
    }

    function toast(msg) {
        var t = document.getElementById('toast');
        if (!t) return;
        t.textContent = msg;
        t.classList.add('show');
        clearTimeout(toast.timer);
        toast.timer = setTimeout(function () { t.classList.remove('show'); }, 2400);
    }

    // ---------- Render ----------
    function renderStats() {
        var kartu = [
            ['Perlu persetujuan', hitung('menunggu_manager')],
            ['Menunggu rekan',    hitung('menunggu_rekan')],
            ['Disetujui',         hitung('disetujui')],
            ['Ditolak',           hitung('ditolak')]
        ];
        statsEl.innerHTML = kartu.map(function (k) {
            return '<article class="card stat"><span class="stat-label">' + k[0] + '</span>' +
                   '<p class="stat-value">' + k[1] + ' <small>Permintaan</small></p></article>';
        }).join('');
    }

    function renderTabs() {
        tabs.forEach(function (b) {
            if (!b.dataset.label) b.dataset.label = b.textContent.trim();
            var aktif = b.dataset.status === filter;
            b.classList.toggle('active', aktif);
            b.setAttribute('aria-pressed', aktif ? 'true' : 'false');
            b.innerHTML = esc(b.dataset.label) + ' <span class="count">' + hitung(b.dataset.status) + '</span>';
        });
    }

    function htmlShift(nama, s) {
        return '<div class="mt-shift"><span class="mt-shift-who">' + esc(depan(nama)) + ' memberi</span>' +
               '<span class="mt-shift-val">' + esc(s.label) + ' &middot; ' + esc(s.shift) +
               ' <small>(' + esc(s.jam) + ')</small></span></div>';
    }

    function htmlAksi(r) {
        if (r.status !== 'menunggu_manager') return '<span class="muted">&mdash;</span>';
        return '<div class="aksi">' +
               '<button type="button" class="btn-aksi setuju" data-act="setuju" data-id="' + esc(r.id) + '">Setujui</button>' +
               '<button type="button" class="btn-aksi tolak" data-act="tolak" data-id="' + esc(r.id) + '">Tolak</button>' +
               '</div>';
    }

    function renderRows() {
        var q = kataKunci.trim().toLowerCase();
        var list = data
            .filter(function (r) {
                if (!cocokTab(r, filter)) return false;
                if (!q) return true;
                return r.pemohon.nama.toLowerCase().indexOf(q) !== -1 ||
                       r.rekan.nama.toLowerCase().indexOf(q) !== -1;
            })
            .sort(function (a, b) {
                return (URUTAN[a.status] - URUTAN[b.status]) || (Number(b.id) - Number(a.id));
            });

        if (!list.length) {
            rowsEl.innerHTML = '<tr class="mt-empty"><td colspan="6">' +
                (q ? 'Tidak ada permintaan yang cocok dengan "' + esc(kataKunci.trim()) + '".'
                   : 'Belum ada permintaan pada kategori ini.') + '</td></tr>';
            return;
        }

        rowsEl.innerHTML = list.map(function (r) {
            var st = STATUS[r.status] || [r.status, 'menunggu'];
            var peringatan = (r.peringatan || []).map(function (p) {
                return '<div class="mt-warn">&#9888; ' + esc(p) + '</div>';
            }).join('');
            var catatan = r.catatan ? '<div class="mt-note">Catatan: ' + esc(r.catatan) + '</div>' : '';

            return '<tr data-id="' + esc(r.id) + '">' +
                '<td data-label="Pemohon"><strong>' + esc(r.pemohon.nama) + '</strong><div class="muted">' + esc(r.pemohon.jabatan) + '</div></td>' +
                '<td data-label="Rekan"><strong>' + esc(r.rekan.nama) + '</strong><div class="muted">' + esc(r.rekan.jabatan) + '</div></td>' +
                '<td data-label="Pertukaran Shift">' + htmlShift(r.pemohon.nama, r.shift_pemohon) +
                    htmlShift(r.rekan.nama, r.shift_rekan) + peringatan + '</td>' +
                '<td data-label="Alasan">' + esc(r.alasan) + catatan + '<div class="muted">' + esc(r.diajukan) + '</div></td>' +
                '<td data-label="Status"><span class="st st-' + st[1] + '">' + esc(st[0]) + '</span></td>' +
                '<td data-label="Aksi">' + htmlAksi(r) + '</td>' +
                '</tr>';
        }).join('');
    }

    function render() {
        renderStats();
        renderTabs();
        renderRows();
    }

    function cari(id) {
        for (var i = 0; i < data.length; i++) if (String(data[i].id) === String(id)) return data[i];
        return null;
    }

    // ---------- Tab & pencarian ----------
    tabs.forEach(function (b) {
        b.addEventListener('click', function () {
            filter = b.dataset.status;
            render();
        });
    });

    qEl.addEventListener('input', function () {
        kataKunci = qEl.value;
        renderRows();
    });

    // ---------- Aksi Setujui / Tolak ----------
    rowsEl.addEventListener('click', function (e) {
        var btn = e.target.closest('button[data-act]');
        if (!btn) return;
        var r = cari(btn.dataset.id);
        if (!r || r.status !== 'menunggu_manager') return;

        if (btn.dataset.act === 'setuju') {
            if (!confirm('Setujui tukar shift ' + r.pemohon.nama + ' dan ' + r.rekan.nama + '?')) return;
            r.status = 'disetujui';
            r.catatan = 'Disetujui oleh manager.';
            render();
            toast('Tukar shift ' + depan(r.pemohon.nama) + ' & ' + depan(r.rekan.nama) + ' disetujui.');
        } else {
            targetTolak = r;
            dInfo.textContent = r.pemohon.nama + ' \u21C4 ' + r.rekan.nama;
            dAlasan.value = '';
            dErr.hidden = true;
            dialog.showModal();
            dAlasan.focus();
        }
    });

    // ---------- Dialog penolakan ----------
    function tutupDialog() {
        targetTolak = null;
        if (dialog.open) dialog.close();
    }
    document.getElementById('mt-d-close').addEventListener('click', tutupDialog);
    document.getElementById('mt-d-batal').addEventListener('click', tutupDialog);
    dialog.addEventListener('click', function (e) { if (e.target === dialog) tutupDialog(); });
    dialog.addEventListener('close', function () { targetTolak = null; });

    document.getElementById('mt-d-kirim').addEventListener('click', function () {
        var teks = dAlasan.value.trim();
        if (teks.length < 5) {
            dErr.textContent = 'Alasan penolakan wajib diisi (minimal 5 karakter).';
            dErr.hidden = false;
            dAlasan.focus();
            return;
        }
        var r = targetTolak;
        if (!r) return;
        r.status = 'ditolak_manager';
        r.catatan = teks;
        tutupDialog();
        render();
        toast('Permintaan ' + depan(r.pemohon.nama) + ' ditolak.');
    });
    dAlasan.addEventListener('input', function () { dErr.hidden = true; });

    render();
})();