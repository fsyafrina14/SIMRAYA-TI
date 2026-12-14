'use strict';

// Data aplikasi dimuat dari PHP. Data yang boleh diterima ditentukan server.
let data = null;
let currentPage = 'dashboard';
// State tampilan (bukan data bisnis): filter/pagination di halaman Transaksi
// dan Menu. Direset saat pindah halaman atau ganti outlet agar tidak nyangkut
// di halaman kosong setelah data berubah.
let txPage = 1, txSearch = '', txPayment = '', menuSearch = '';
let currentRecipeMenu = null;
const element = id => document.getElementById(id);
const rupiah = value => 'Rp ' + Number(value || 0).toLocaleString('id-ID');
const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, character => ({
  '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
}[character]));

function localDate(date = new Date()) {
  return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
}
function displayDate(value) {
  return new Date(value + 'T12:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
}
function scoped(items) {
  const outlet = element('outlet-select').value;
  return outlet === 'Semua outlet' ? items : items.filter(item => item.outlet === outlet);
}
async function request(route, payload) {
  const options = payload === undefined ? {} : {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': data?.user.csrf || '' },
    body: JSON.stringify(payload)
  };
  const response = await fetch('api.php?route=' + route, options);
  let result;
  try { result = await response.json(); }
  catch { throw new Error('Respons server tidak valid. Pastikan Apache dan PHP berjalan.'); }
  if (!response.ok) {
    const error = new Error(result.error || 'Permintaan gagal.');
    error.status = response.status;
    throw error;
  }
  return result;
}
async function saveAction(action, fields) {
  data = await request('action', { action, ...fields });
  setOutletOptions();
  render();
  // Dialog resep berdiri di luar #view sehingga tidak ikut ter-render ulang;
  // segarkan daftarnya secara eksplisit bila dialog sedang terbuka.
  if (element('recipe-dialog').open) renderRecipeList();
}
function showError(message) {
  const box = element('app-error');
  box.textContent = message;
  box.hidden = !message;
}
function enterApp(result) {
  data = result;
  element('login-screen').hidden = true;
  element('app').hidden = false;
  element('account-name').textContent = data.user.name;
  element('account-role').textContent = data.user.role === 'owner' ? 'Owner' : 'Pegawai Outlet';
  setOutletOptions();
  render();
}
function setOutletOptions() {
  const selector = element('outlet-select');
  const previous = selector.value;
  const options = data.user.role === 'owner' ? ['Semua outlet', ...data.outlets] : data.outlets;
  selector.innerHTML = options.map(name => `<option value="${escapeHtml(name)}">${escapeHtml(name)}</option>`).join('');
  selector.value = options.includes(previous) ? previous : (options[0] || '');
}

const navigation = [
  ['dashboard', '⌂', 'Beranda'], ['transaksi', '▤', 'Transaksi'],
  ['menu', '☰', 'Menu'], ['stok', '▣', 'Stok bahan'],
  ['keuangan', '◈', 'Keuangan'], ['kebutuhan', '▱', 'Kebutuhan'],
  ['laporan', '▥', 'Laporan'], ['pengguna', '◉', 'Pengguna'],
  ['riwayat', '↺', 'Riwayat'], 
];
function renderNavigation() {
  // Halaman admin (Pengguna, Riwayat) hanya untuk Owner; pegawai tidak
  // melihatnya di navigasi, dan server juga menolak datanya (lihat fetch_data).
  // Menampilkan profil pengguna di sidebar
const userName = data.user.name || 'Pengguna';
const userRole = data.user.role === 'owner' ? 'Owner' : 'Pegawai Outlet';

element('sidebar-profile-name').textContent = userName;
element('sidebar-profile-role').textContent = userRole;
element('sidebar-avatar').textContent = userName.charAt(0).toUpperCase();
  const visible = navigation.filter(([id]) => data.user.role === 'owner' || (id !== 'pengguna' && id !== 'riwayat'));
  element('sidebar-nav').innerHTML = visible.map(([id, icon, label]) =>
    `<button class="nav-button ${id === currentPage ? 'active' : ''}" data-page="${id}" ${id === currentPage ? 'aria-current="page"' : ''}><span class="nav-icon" aria-hidden="true">${icon}</span>${label}</button>`
  ).join('');
  const fourth = data.user.role === 'owner' ? 'laporan' : 'menu';
 element('mobile-nav').innerHTML = ['dashboard', 'transaksi', 'stok', fourth].map(id => {
    const item = navigation.find(entry => entry[0] === id);
    const label = id === 'stok' ? 'Stok' : item[2];
    return `<button class="${id === currentPage ? 'active' : ''}" data-page="${id}" ${id === currentPage ? 'aria-current="page"' : ''}><span aria-hidden="true">${item[1]}</span>${label}</button>`;
  }).join('');
}
function pageHeading(title, subtitle) {
  element('page-title').textContent = title;
  element('page-subtitle').textContent = subtitle;
  element('breadcrumb').textContent = title;
}
function metric(label, value, caption) {
  return `<div class="metric"><span>${label}</span><strong>${value}</strong><small>${caption}</small></div>`;
}
function badge(status) {
  // Menipis kini merah (bad), bukan warna default: stok yang perlu tindakan
  // harus terlihat sebagai peringatan, bukan sekadar label netral.
  const className = ['Tersedia', 'Disetujui'].includes(status) ? 'good' : ['Habis', 'Ditolak', 'Menipis'].includes(status) ? 'bad' : '';
  return `<span class="status ${className}">${escapeHtml(status)}</span>`;
}
function panel(title, description, content) {
  return `<section class="panel"><div class="panel-header"><div><h2>${title}</h2><p>${description}</p></div></div>${content}</section>`;
}
function table(headings, rows) {
  return `<div class="table-scroll"><table><thead><tr>${headings.map(heading => `<th scope="col">${heading}</th>`).join('')}</tr></thead><tbody>${rows.length ? rows.join('') : `<tr><td class="empty" colspan="${headings.length}">Belum ada data.</td></tr>`}</tbody></table></div>`;
}
function pageButton(page, label) {
  return `<button class="text-button" data-page="${page}">${label} &rsaquo;</button>`;
}
function actionButton(action, label, id, extra = '') {
  return `<button class="button button-secondary button-small ${extra}" data-action="${action}" data-id="${escapeHtml(id)}">${label}</button>`;
}
function sectionHead(title, page, label = 'Lihat semua') {
  return `<div class="section-head"><h2>${title}</h2>${page ? pageButton(page, label) : ''}</div>`;
}
function transactionsTable(items) {
  return table(
    ['Tanggal', 'Outlet', 'Menu', 'Jumlah', 'Total', 'Bayar', 'Tindakan'],
    items.map(item =>
      `<tr>
        <td>${displayDate(item.date)}</td>
        <td>${escapeHtml(item.outlet)}</td>
        <td>${escapeHtml(item.name)}</td>
        <td>${item.qty}</td>
        <td><strong>${rupiah(item.qty * item.price)}</strong></td>
        <td>${escapeHtml(item.payment || 'Tunai')}</td>
        <td>
          ${data.user.role === 'owner'
            ? `<div class="actions">
                ${actionButton('edittransaction', 'Ubah', item.id)}
                ${actionButton('deletetransaction', 'Hapus', item.id, 'button-danger')}
              </div>`
            : '-'
          }
        </td>
      </tr>`
    )
  );
}
function formatDetail(detail) {
  // Detail audit disimpan sebagai JSON string di database.
  try {
    const obj = JSON.parse(detail);
    return Object.entries(obj).map(([key, value]) => `${key}: ${value}`).join(' · ');
  } catch { return detail || ''; }
}
function dashboard() {
  const owner = data.user.role === 'owner';
  const outlet = element('outlet-select').value;
  const transactions = scoped(data.transactions);
  const menus = scoped(data.menus);
  const stocks = scoped(data.stocks);
  const requests = scoped(data.requests);
  const todayItems = transactions.filter(item => item.date === localDate());
  const todayTotal = todayItems.reduce((sum, item) => sum + item.qty * item.price, 0);
  const lowStock = stocks.filter(item => item.qty <= item.min);
  const waiting = requests.filter(item => item.status === 'Menunggu');
  const unavailable = menus.filter(item => !item.available);
  pageHeading(`Halo, ${data.user.name}!`, owner ? 'Pantau kegiatan seluruh outlet dari satu tempat.' : 'Semangat bekerja. Berikut ringkasan outlet kamu hari ini.');
  const hero = `<section class="hero"><div><span class="hero-label">TOTAL PENJUALAN HARI INI</span><strong>${rupiah(todayTotal)}</strong><small>${todayItems.length} transaksi · ${escapeHtml(outlet)}</small></div><span class="hero-mark" aria-hidden="true">◈</span></section>`;
  if (!owner) {
    const recent = transactions.slice().reverse().slice(0, 4);
    return `${hero}<div class="quick-actions"><button data-open="transaction">Transaksi baru</button><button data-page="menu">Update menu</button><button data-page="stok">Stok bahan</button><button data-open="request">Ajukan kebutuhan</button></div>
      ${sectionHead('Status Menu Hari Ini', 'menu')}<div class="metrics">${metric('Menu tersedia', menus.length - unavailable.length, 'Siap dijual')}${metric('Menu habis', unavailable.length, 'Perlu diperbarui')}${metric('Stok menipis', lowStock.length, 'Bahan perlu dicek')}${metric('Pengajuan menunggu', waiting.length, 'Belum ditinjau')}</div>
      ${sectionHead('Transaksi Terbaru', 'transaksi', 'Selengkapnya')}${panel('Riwayat transaksi', 'Transaksi terakhir pada outlet ini.', transactionsTable(recent))}`;
  }
  const days = Array.from({ length: 7 }, (_, index) => {
    const date = new Date(); date.setDate(date.getDate() - 6 + index);
    return { label: date.toLocaleDateString('id-ID', { weekday: 'short' }), date: localDate(date) };
  });
  days.forEach(day => { day.total = transactions.filter(item => item.date === day.date).reduce((sum, item) => sum + item.qty * item.price, 0); });
  const maximum = Math.max(1, ...days.map(day => day.total));
  const chart = `<div class="chart" aria-label="Grafik penjualan selama tujuh hari">${days.map(day => `<div class="chart-day"><div class="chart-bar" title="${escapeHtml(day.label)}: ${rupiah(day.total)}" style="height:${Math.max(3, 150 * day.total / maximum)}px"></div><small>${escapeHtml(day.label)}</small></div>`).join('')}</div>`;
  const outletRows = data.outlets.filter(name => outlet === 'Semua outlet' || name === outlet).map(name => {
    const total = transactions.filter(item => item.outlet === name).reduce((sum, item) => sum + item.qty * item.price, 0);
    return `<div class="list-row"><strong>${escapeHtml(name)}</strong><strong>${rupiah(total)}</strong></div>`;
  }).join('');
  const totals = new Map();
  transactions.forEach(item => totals.set(item.name, (totals.get(item.name) || 0) + item.qty));
  const popular = [...totals].sort((a, b) => b[1] - a[1]).slice(0, 3).map(([name, qty]) => `<div class="list-row"><strong>${escapeHtml(name)}</strong><span>${qty} terjual</span></div>`).join('');
  return `${hero}${sectionHead('Ringkasan Operasional')}<div class="metrics">${metric('Transaksi hari ini', todayItems.length, 'Transaksi tercatat')}${metric('Outlet', outlet === 'Semua outlet' ? data.outlets.length : 1, 'Outlet yang ditampilkan')}${metric('Menu tersedia', menus.length - unavailable.length, 'Pada outlet terpilih')}${metric('Menu habis', unavailable.length, 'Pada outlet terpilih')}</div>
    <div class="dashboard-grid"><div>${sectionHead('Grafik Penjualan')}${panel('7 hari terakhir', 'Nilai penjualan per hari.', chart)}${sectionHead('Penjualan per Outlet')}${panel('Rekap outlet', 'Total dari seluruh transaksi tercatat.', outletRows || '<p class="empty">Belum ada outlet.</p>')}</div>
    <div>${sectionHead('Pengajuan Kebutuhan', 'kebutuhan')}${panel('Menunggu keputusan', 'Periksa kebutuhan yang diajukan pegawai.', `<div class="list-row"><strong>${waiting.length} pengajuan</strong>${badge('Menunggu')}</div>`)}${sectionHead('Menu Terlaris')}${panel('Berdasarkan jumlah terjual', 'Data pada outlet terpilih.', popular || '<p class="empty">Belum ada transaksi.</p>')}${sectionHead('Stok Bahan Baku', 'stok')}${panel('Perlu diperhatikan', 'Stok mencapai batas minimum.', `<div class="list-row"><strong>Stok menipis</strong><span>${lowStock.length} bahan</span></div>`)}</div></div>`;
}
function renderTransactions() {
  pageHeading('Transaksi', 'Catat dan lihat riwayat penjualan outlet.');
  // Cari + filter diterapkan SEBELUM pagination, supaya pencarian menjangkau
  // seluruh riwayat, bukan hanya halaman yang sedang tampil.
  const all = scoped(data.transactions).slice().reverse();
  const filtered = all.filter(item => {
    const hay = (item.name + ' ' + item.outlet).toLowerCase();
    return hay.includes(txSearch) && (!txPayment || (item.payment || 'Tunai') === txPayment);
  });
  const perPage = 10;
  const totalPages = Math.max(1, Math.ceil(filtered.length / perPage));
  if (txPage > totalPages) txPage = totalPages;
  const pageItems = filtered.slice((txPage - 1) * perPage, txPage * perPage);
  const pager = `<div class="pager"><button class="button button-secondary button-small" data-tx-page="prev" ${txPage <= 1 ? 'disabled' : ''}>‹ Sebelumnya</button><span>Halaman ${txPage} dari ${totalPages} · ${filtered.length} transaksi</span><button class="button button-secondary button-small" data-tx-page="next" ${txPage >= totalPages ? 'disabled' : ''}>Berikutnya ›</button></div>`;
  const createButton = data.user.role === 'owner' ? '' : '<button class="button button-primary" data-open="cart">+ Catat transaksi</button>';
  return `<div class="toolbar"><label>Cari menu/outlet<input id="search-filter" type="search" placeholder="Nama menu atau outlet" value="${escapeHtml(txSearch)}"></label><label>Metode bayar<select id="status-filter"><option value="">Semua</option><option ${txPayment === 'Tunai' ? 'selected' : ''}>Tunai</option><option ${txPayment === 'QRIS' ? 'selected' : ''}>QRIS</option><option ${txPayment === 'Transfer' ? 'selected' : ''}>Transfer</option></select></label>${createButton}</div>${panel('Riwayat transaksi', 'Satu catatan berisi satu menu. Keranjang multi-menu tetap tersimpan per menu agar laporan per menu tetap akurat.', transactionsTable(pageItems))}${pager}`;
}
function renderMenus() {
  pageHeading('Menu', 'Kelola menu, harga, dan ketersediaan per outlet.');
  const filtered = scoped(data.menus).filter(item => (item.name + ' ' + item.outlet).toLowerCase().includes(menuSearch));
  const rows = filtered.map(item => `<tr><td><strong>${escapeHtml(item.name)}</strong></td><td>${escapeHtml(item.outlet)}</td><td>${rupiah(item.price)}</td><td>${badge(item.available ? 'Tersedia' : 'Habis')}</td><td><div class="actions">${actionButton('toggle_menu', item.available ? 'Tandai habis' : 'Tandai tersedia', item.id)}${actionButton('editmenu', 'Ubah', item.id)}${actionButton('recipemenu', 'Resep', item.id)}${actionButton('deletemenu', 'Hapus', item.id, 'button-danger')}</div></td></tr>`);
  return `<div class="toolbar"><label>Cari menu<input id="menu-search" type="search" placeholder="Nama menu atau outlet" value="${escapeHtml(menuSearch)}"></label><button class="button button-primary" data-open="menu">+ Tambah menu</button></div>${panel('Daftar menu', 'Tombol Resep mengatur bahan per porsi; setiap penjualan menu otomatis mengurangi stok bahan tersebut.', table(['Menu', 'Outlet', 'Harga', 'Status', 'Tindakan'], rows))}`;
}
function renderStocks() {
  pageHeading('Stok Bahan Baku', 'Pantau persediaan dan batas minimum bahan.');
  const items = scoped(data.stocks).map(item => {
    const status = item.qty <= item.min ? 'Menipis' : 'Tersedia';
    return `<div class="item-card filter-item" data-search="${escapeHtml((item.name + ' ' + item.outlet).toLowerCase())}" data-status="${status}"><div class="list-row"><div><strong>${escapeHtml(item.name)}</strong><small>${escapeHtml(item.outlet)} · minimum ${item.min} ${escapeHtml(item.unit)}</small></div><div><strong>${item.qty} ${escapeHtml(item.unit)}</strong><small>${badge(status)}</small></div></div><div class="actions">${actionButton('editstock', 'Ubah stok', item.id)}${actionButton('deletestock', 'Hapus', item.id, 'button-danger')}</div></div>`;
  });
  return `<div class="toolbar"><label>Cari bahan<input id="search-filter" type="search" placeholder="Nama bahan atau outlet"></label><label>Status<select id="status-filter"><option value="">Semua status</option><option>Menipis</option><option>Tersedia</option></select></label><button class="button button-primary" data-open="stock">+ Tambah bahan</button></div>${items.join('') || '<div class="panel empty">Belum ada data stok.</div>'}`;
}
function renderFinance() {
  pageHeading('Keuangan', 'Lihat pemasukan dan catat pengeluaran operasional.');

  const transactions = scoped(data.transactions), expenses = scoped(data.expenses);

  const sales = transactions.reduce((sum, item) => sum + item.qty * item.price, 0);
  const cost = expenses.reduce((sum, item) => sum + item.amount, 0);

  const rows = expenses.slice().reverse().map(item =>
    `<tr>
      <td>${displayDate(item.date)}</td>
      <td>${escapeHtml(item.outlet)}</td>
      <td>${escapeHtml(item.name)}</td>
      <td>${rupiah(item.amount)}</td>
      <td>-</td>
    </tr>`
  );

  return `<div class="metrics report-metrics">
    ${metric('Penjualan', rupiah(sales), 'Total tercatat')}
    ${metric('Pengeluaran', rupiah(cost), 'Total tercatat')}
    ${metric('Selisih', rupiah(sales-cost), 'Penjualan dikurangi pengeluaran')}
  </div>
  <div class="toolbar">
    <button class="button button-primary" data-open="expense">+ Catat pengeluaran</button>
  </div>
  ${panel('Pengeluaran', 'Daftar biaya operasional.', table(['Tanggal', 'Outlet', 'Keterangan', 'Jumlah', 'Tindakan'], rows))}`;
}
function renderRequests() {
  const owner = data.user.role === 'owner';

  pageHeading(
    'Pengajuan Kebutuhan',
    owner
      ? 'Periksa dan tinjau pengajuan kebutuhan dari pegawai outlet.'
      : 'Ajukan kebutuhan dan pantau keputusan Owner.'
  );

  const items = scoped(data.requests)
    .slice()
    .reverse()
    .map(item => {
      const cancel = item.status === 'Menunggu'
        ? actionButton(
            'deleterequest',
            'Batalkan',
            item.id,
            'button-danger'
          )
        : '';

      let controls = '';

      // OWNER: hanya dapat menyetujui atau menolak pengajuan
      if (owner && item.status === 'Menunggu') {
        controls = `
          <div class="actions">
            ${actionButton('approve', 'Setujui', item.id)}
            ${actionButton('reject', 'Tolak', item.id)}
          </div>
        `;
      }

      // PEGAWAI: hanya dapat membatalkan pengajuan miliknya
      else if (!owner && cancel) {
        controls = `
          <div class="actions">
            ${cancel}
          </div>
        `;
      }

      return `
        <div
          class="item-card filter-item"
          data-search="${escapeHtml(
            (item.name + ' ' + item.outlet).toLowerCase()
          )}"
          data-status="${escapeHtml(item.status)}"
        >
          <div class="list-row">
            <div>
              <strong>${escapeHtml(item.outlet)}</strong>
              <small>${displayDate(item.date)}</small>
            </div>

            ${badge(item.status)}
          </div>

          <div class="list-row" style="margin-top:15px">
            <div>
              <strong>${escapeHtml(item.name)}</strong>
              <small>${item.qty} ${escapeHtml(item.unit)}</small>
            </div>

            ${controls}
          </div>
        </div>
      `;
    });

  // Tombol pengajuan hanya ditampilkan kepada pegawai
  const requestButton = owner
    ? ''
    : `
      <button
        class="button button-primary"
        data-open="request"
      >
        + Ajukan kebutuhan
      </button>
    `;

  return `
    <div class="toolbar">
      <label>
        Cari pengajuan
        <input
          id="search-filter"
          type="search"
          placeholder="Nama bahan atau outlet"
        >
      </label>

      <label>
        Status
        <select id="status-filter">
          <option value="">Semua status</option>
          <option>Menunggu</option>
          <option>Disetujui</option>
          <option>Ditolak</option>
        </select>
      </label>

      ${requestButton}
    </div>

    ${
      items.join('')
      || '<div class="panel empty">Belum ada pengajuan.</div>'
    }
  `;
}
function renderReports() {
  pageHeading('Laporan', 'Lihat ringkasan berdasarkan periode dan outlet.');
  const date = new Date(); date.setDate(1);
  return `<section class="panel"><div class="panel-header"><div><h2>Filter periode</h2><p>Pilih tanggal awal dan akhir.</p></div></div><form id="report-form" class="toolbar"><label>Dari<input type="date" name="from" value="${localDate(date)}" required></label><label>Sampai<input type="date" name="to" value="${localDate()}" required></label><button class="button button-primary" type="submit">Tampilkan</button><button class="button button-secondary" type="button" data-export="csv">Unduh CSV</button></form></section><div id="report-content"></div>`;
}
function updateReport() {
  const form = element('report-form'); const from = form.elements.from.value; const to = form.elements.to.value;
  if (!from || !to || from > to) { element('report-content').innerHTML = '<p class="alert error">Rentang tanggal tidak valid.</p>'; return; }
  const transactions = scoped(data.transactions).filter(item => item.date >= from && item.date <= to);
  const expenses = scoped(data.expenses).filter(item => item.date >= from && item.date <= to);
  const sales = transactions.reduce((sum, item) => sum + item.qty * item.price, 0);
  const cost = expenses.reduce((sum, item) => sum + item.amount, 0);
  const rows = expenses.map(item => `<tr><td>${displayDate(item.date)}</td><td>${escapeHtml(item.outlet)}</td><td>${escapeHtml(item.name)}</td><td>${rupiah(item.amount)}</td></tr>`);
  element('report-content').innerHTML = `<div class="section-head"><h2>Ringkasan periode</h2></div><div class="metrics report-metrics">${metric('Penjualan', rupiah(sales), `${transactions.length} transaksi`)}${metric('Pengeluaran', rupiah(cost), `${expenses.length} catatan`)}${metric('Selisih', rupiah(sales-cost), 'Penjualan dikurangi pengeluaran')}</div>${panel('Penjualan', 'Transaksi pada periode terpilih.', transactionsTable(transactions))}<div class="section-head"><h2>Rincian pengeluaran</h2></div>${panel('Pengeluaran', 'Biaya pada periode terpilih.', table(['Tanggal', 'Outlet', 'Keterangan', 'Jumlah'], rows))}`;
}
function renderProfile() {
  pageHeading('Profil', 'Informasi akun dan akses fitur lainnya.');

  return panel(
    escapeHtml(data.user.name),
    `${escapeHtml(data.user.username)} · ${data.user.role === 'owner' ? 'Owner' : 'Pegawai Outlet'}`,
    ''
  );
}
function renderUsers() {
  pageHeading('Pengguna & Outlet', 'Hanya Owner. Pengguna baru dibuat dari sini, tidak lagi lewat terminal.');
  if (data.user.role !== 'owner') return panel('Akses ditolak', 'Halaman ini hanya untuk Owner.', '<p class="empty">Silakan kembali ke Beranda.</p>');
  const outletRows = (data.outlet_list || []).map(item => `<tr><td><strong>${escapeHtml(item.name)}</strong></td><td><div class="actions">${actionButton('editoutlet', 'Ubah nama', item.id)}${actionButton('deleteoutlet', 'Hapus', item.id, 'button-danger')}</div></td></tr>`);
  const rows = data.users.map(item => `<tr><td><strong>${escapeHtml(item.username)}</strong></td><td>${escapeHtml(item.name)}</td><td>${item.role === 'owner' ? 'Owner' : 'Pegawai'}</td><td>${escapeHtml(item.outlet || '—')}</td><td>${item.username === data.user.username ? '<small>Akun sendiri</small>' : `<div class="actions">${actionButton('deleteuser', 'Hapus', item.id, 'button-danger')}</div>`}</td></tr>`);
  return `${panel('Daftar outlet', 'Outlet yang masih punya menu, stok, transaksi, atau pengguna tidak bisa dihapus — kosongkan dulu datanya.', table(['Outlet', 'Tindakan'], outletRows))}
  ${panel('Daftar pengguna', 'Pegawai terikat ke satu outlet; Owner melihat semua outlet.', table(['Username', 'Nama', 'Peran', 'Outlet', 'Tindakan'], rows))}
  <section class="panel"><div class="panel-header"><div><h2>Tambah outlet</h2><p>Nama outlet harus unik.</p></div></div><form id="outlet-form" class="toolbar"><label>Nama outlet<input name="name" required></label><button class="button button-primary" type="submit">Tambah outlet</button><p id="outlet-error" class="form-error" role="alert"></p></form></section>
  <section class="panel"><div class="panel-header"><div><h2>Tambah pengguna</h2><p>Password minimal 8 karakter dan hanya disimpan sebagai hash di server.</p></div></div><form id="user-form" class="form-grid"><label>Username<input name="username" required></label><label>Nama<input name="name" required></label><label>Peran<select name="role"><option value="pegawai">Pegawai</option><option value="owner">Owner</option></select></label><label>Outlet (wajib untuk pegawai)<select name="outlet"><option value="">—</option>${data.outlets.map(name => `<option value="${escapeHtml(name)}">${escapeHtml(name)}</option>`).join('')}</select></label><label>Password<input name="password" type="password" required></label><p id="user-error" class="form-error" role="alert"></p><div class="dialog-actions"><button class="button button-primary" type="submit">Tambah pengguna</button></div></form></section>`;
}
function renderAudit() {
  pageHeading('Riwayat Aktivitas', 'Jejak audit: siapa mengubah apa dan kapan. Hanya Owner.');
  if (data.user.role !== 'owner') return panel('Akses ditolak', 'Halaman ini hanya untuk Owner.', '<p class="empty">Silakan kembali ke Beranda.</p>');
  const rows = data.audit.map(item => `<tr><td>${escapeHtml(item.created_at)}</td><td>${escapeHtml(item.username)}</td><td>${escapeHtml(item.action)}</td><td>${escapeHtml(item.table_name)}</td><td>${item.record_id || ''}</td><td><small>${escapeHtml(formatDetail(item.detail))}</small></td></tr>`);
  return panel('100 aktivitas terakhir', 'Termasuk login, tambah, ubah, setujui/tolak, dan hapus. Hapus yang tercatat di sini tidak bisa dibatalkan, tapi isinya masih bisa dilihat.', table(['Waktu', 'Pengguna', 'Aksi', 'Tabel', 'ID', 'Detail'], rows));
}
function exportReportCsv() {
  // Ekspor dibuat di browser dari data yang sudah dimuat, tanpa endpoint
  // baru: formatnya CSV sederhana yang bisa dibuka di spreadsheet.
  const form = element('report-form');
  if (!form) return;
  const from = form.elements.from.value, to = form.elements.to.value;
  if (!from || !to || from > to) { showError('Rentang tanggal tidak valid.'); return; }
  const transactions = scoped(data.transactions).filter(item => item.date >= from && item.date <= to);
  const expenses = scoped(data.expenses).filter(item => item.date >= from && item.date <= to);
  const esc = value => `"${String(value).replace(/"/g, '""')}"`;
  const lines = [['Jenis', 'Tanggal', 'Outlet', 'Keterangan', 'Jumlah', 'Total'].join(',')];
  transactions.forEach(item => lines.push([esc('Penjualan'), item.date, esc(item.outlet), esc(item.name), item.qty, item.qty * item.price].join(',')));
  expenses.forEach(item => lines.push([esc('Pengeluaran'), item.date, esc(item.outlet), esc(item.name), '', item.amount].join(',')));
  const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8' });
  const link = document.createElement('a');
  link.href = URL.createObjectURL(blob);
  link.download = `laporan-simraya-${from}-sd-${to}.csv`;
  link.click();
  URL.revokeObjectURL(link.href);
}
const pages = { dashboard, transaksi: renderTransactions, menu: renderMenus, stok: renderStocks, keuangan: renderFinance, kebutuhan: renderRequests, laporan: renderReports, pengguna: renderUsers, riwayat: renderAudit, profil: renderProfile };
function render() {
  showError('');
  renderNavigation();
  element('view').innerHTML = pages[currentPage]();
  if (currentPage === 'laporan') {
    element('report-form').addEventListener('submit', event => { event.preventDefault(); updateReport(); });
    updateReport();
  }
  if (currentPage === 'transaksi') {
    element('search-filter').addEventListener('input', event => {
      txSearch = event.target.value.toLowerCase().trim(); txPage = 1; render();
      // Render ulang membuat ulang elemen input, jadi kembalikan fokus dan
      // kursor ke akhir agar pengguna bisa mengetik huruf berikutnya.
      const input = element('search-filter');
      input.focus();
      input.setSelectionRange(input.value.length, input.value.length);
    });
    element('status-filter').addEventListener('change', event => { txPayment = event.target.value; txPage = 1; render(); });
  }
  if (currentPage === 'menu') {
    element('menu-search').addEventListener('input', event => {
      menuSearch = event.target.value.toLowerCase().trim(); render();
      const input = element('menu-search');
      input.focus();
      input.setSelectionRange(input.value.length, input.value.length);
    });
  }
  if (currentPage === 'pengguna') {
    element('outlet-form').addEventListener('submit', async event => {
      event.preventDefault();
      const values = Object.fromEntries(new FormData(event.target));
      try { await saveAction('addoutlet', values); } catch (error) { element('outlet-error').textContent = error.message; }
    });
    element('user-form').addEventListener('submit', async event => {
      event.preventDefault();
      const values = Object.fromEntries(new FormData(event.target));
      if (values.role === 'pegawai' && !values.outlet) { element('user-error').textContent = 'Pegawai wajib memilih outlet.'; return; }
      try { await saveAction('adduser', values); } catch (error) { element('user-error').textContent = error.message; }
    });
  }
  if (currentPage === 'stok' || currentPage === 'kebutuhan') {
    const filter = () => {
      const search = element('search-filter').value.toLowerCase().trim();
      const status = element('status-filter').value;
      document.querySelectorAll('.filter-item').forEach(item => { item.hidden = !item.dataset.search.includes(search) || (!!status && item.dataset.status !== status); });
    };
    element('search-filter').addEventListener('input', filter);
    element('status-filter').addEventListener('change', filter);
  }
}

function input(name, label, type = 'text', attributes = '') {
  return `<label>${label}<input name="${name}" type="${type}" required ${attributes}></label>`;
}
function select(name, label, options) {
  return `<label>${label}<select name="${name}" required>${options.map(([value, text]) => `<option value="${escapeHtml(value)}">${escapeHtml(text)}</option>`).join('')}</select></label>`;
}
function menuOptions(outlet) {
  const available = data.menus.filter(menu => menu.outlet === outlet && menu.available);
  return available.length ? available.map(menu => [menu.id, `${menu.name} — ${rupiah(menu.price)}`]) : [['', 'Tidak ada menu tersedia']];
}
function openEditor(kind, id) {
  if (kind === 'transaction' && data.user.role === 'owner') {
    alert('Owner hanya dapat melihat riwayat transaksi. Pencatatan dilakukan oleh Pegawai Outlet.');
    return;
  }
   if (
    kind === 'request' &&
    data.user.role === 'owner'
  ) {
    alert('Owner tidak dapat mengajukan kebutuhan. Pengajuan dilakukan oleh Pegawai Outlet.');
    return;
  }


  const selected = element('outlet-select').value;
  const outlet = selected === 'Semua outlet' ? data.outlets[0] : selected;
  const outletField = select('outlet', 'Outlet', data.outlets.map(name => [name, name]));
  let title = '';
  let fields = '';
  if (kind === 'transaction') {
    title = 'Catat transaksi';
    fields = outletField + select('menu', 'Menu', menuOptions(outlet)) + input('qty', 'Jumlah', 'number', 'min="1" step="1" value="1"') + input('date', 'Tanggal', 'date', `value="${localDate()}"`) + select('payment', 'Metode bayar', [['Tunai', 'Tunai'], ['QRIS', 'QRIS'], ['Transfer', 'Transfer']]);
  } else if (kind === 'menu') {
    title = 'Tambah menu'; fields = outletField + input('name', 'Nama menu') + input('price', 'Harga (Rp)', 'number', 'min="0" step="1"');
  } else if (kind === 'editmenu') {
    const item = data.menus.find(menu => menu.id === id);
    if (!item) return;
    title = 'Ubah menu'; fields = input('name', 'Nama menu', 'text', `value="${escapeHtml(item.name)}"`) + input('price', 'Harga (Rp)', 'number', `min="0" step="1" value="${item.price}"`);
  } else if (kind === 'stock') {
    title = 'Tambah bahan'; fields = outletField + input('name', 'Nama bahan') + input('qty', 'Jumlah stok', 'number', 'min="0" step="0.01"') + input('unit', 'Satuan', 'text', 'placeholder="kg, liter, atau pcs"') + input('min', 'Batas minimum', 'number', 'min="0" step="0.01"');
  } else if (kind === 'editstock') {
    const item = data.stocks.find(stock => stock.id === id);
    if (!item) return;
    // v2: nama dan satuan kini bisa dikoreksi, bukan cuma jumlah.
    title = 'Ubah stok'; fields = input('name', 'Nama bahan', 'text', `value="${escapeHtml(item.name)}"`) + input('qty', 'Jumlah stok', 'number', `min="0" step="0.01" value="${item.qty}"`) + input('unit', 'Satuan', 'text', `value="${escapeHtml(item.unit)}"`) + input('min', 'Batas minimum', 'number', `min="0" step="0.01" value="${item.min}"`);
  } else if (kind === 'edittransaction') {
    const item = data.transactions.find(tx => tx.id === id);
    if (!item) return;
    title = 'Ubah transaksi'; fields = `<p style="grid-column:1/-1">Menu: <strong>${escapeHtml(item.name)}</strong> · harga per porsi tetap ${rupiah(item.price)} (harga saat transaksi dicatat). Mengubah jumlah ikut menyesuaikan stok lewat resep.</p>` + input('qty', 'Jumlah', 'number', `min="1" step="1" value="${item.qty}"`) + input('date', 'Tanggal', 'date', `value="${item.date}"`) + select('payment', 'Metode bayar', [['Tunai', 'Tunai'], ['QRIS', 'QRIS'], ['Transfer', 'Transfer']]);
  } else if (kind === 'expense') {
    title = 'Catat pengeluaran'; fields = outletField + input('name', 'Keterangan') + input('amount', 'Jumlah (Rp)', 'number', 'min="1" step="1"') + input('date', 'Tanggal', 'date', `value="${localDate()}"`);
  } else if (kind === 'editexpense') {
    const item = data.expenses.find(expense => expense.id === id);
    if (!item) return;
    title = 'Ubah pengeluaran'; fields = input('name', 'Keterangan', 'text', `value="${escapeHtml(item.name)}"`) + input('amount', 'Jumlah (Rp)', 'number', `min="1" step="1" value="${item.amount}"`) + input('date', 'Tanggal', 'date', `value="${item.date}"`);
  } else if (kind === 'editoutlet') {
    const item = (data.outlet_list || []).find(outlet => outlet.id === id);
    if (!item) return;
    title = 'Ubah nama outlet'; fields = input('name', 'Nama outlet', 'text', `value="${escapeHtml(item.name)}"`);
  } else if (kind === 'changepassword') {
    title = 'Ganti password';
    fields = input('old_password', 'Password lama', 'password') + input('new_password', 'Password baru (min 8 karakter)', 'password') + input('confirm_password', 'Ulangi password baru', 'password');
  } else if (kind === 'request') {
    title = 'Ajukan kebutuhan'; fields = outletField + input('name', 'Bahan atau perlengkapan') + input('qty', 'Jumlah', 'number', 'min="0.01" step="0.01"') + input('unit', 'Satuan', 'text', 'placeholder="kg, liter, atau pcs"') + input('date', 'Tanggal', 'date', `value="${localDate()}" min="${localDate()}"`);
  } else return;
  element('editor-title').textContent = title;
  element('editor-fields').innerHTML = fields;
  element('editor-error').textContent = '';
  const form = element('editor-form');
  if (form.elements.outlet) form.elements.outlet.value = outlet;
  if (kind === 'edittransaction' && form.elements.payment) {
    const item = data.transactions.find(tx => tx.id === id);
    if (item) form.elements.payment.value = item.payment || 'Tunai';
  }
  if (kind === 'transaction') {
    form.elements.outlet.addEventListener('change', () => {
      form.elements.menu.innerHTML = menuOptions(form.elements.outlet.value).map(([value, text]) => `<option value="${escapeHtml(value)}">${escapeHtml(text)}</option>`).join('');
    });
  }
  form.onsubmit = async event => {
    event.preventDefault();
    const values = Object.fromEntries(new FormData(form));
    if (Object.values(values).some(value => !String(value).trim())) {
      element('editor-error').textContent = 'Lengkapi semua kolom.'; return;
    }
    if (kind === 'changepassword' && values.new_password !== values.confirm_password) {
      element('editor-error').textContent = 'Password baru tidak cocok dengan ulangannya.'; return;
    }
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true; element('editor-error').textContent = '';
    try { await saveAction(kind, { ...values, id }); element('editor-dialog').close(); }
    catch (error) { element('editor-error').textContent = error.message; }
    finally { submit.disabled = false; }
  };
  element('editor-dialog').showModal();
}

// --- Resep: daftar bahan per porsi untuk satu menu ---
function renderRecipeList() {
  const menu = data.menus.find(item => item.id === currentRecipeMenu);
  if (!menu) return;
  element('recipe-title').textContent = `Resep: ${menu.name}`;
  const items = data.recipes.filter(recipe => recipe.menu_id === currentRecipeMenu);
  element('recipe-list').innerHTML = items.length ? items.map(recipe =>
    `<div class="list-row"><div><strong>${escapeHtml(recipe.stock)}</strong><small>${recipe.qty_per} ${escapeHtml(recipe.unit)} per porsi</small></div><div class="actions">${actionButton('deleterecipe', 'Hapus', recipe.id, 'button-danger')}</div></div>`
  ).join('') : '<p class="empty">Belum ada bahan. Menu tanpa resep tidak mengurangi stok saat terjual.</p>';
  const stocks = data.stocks.filter(stock => stock.outlet === menu.outlet);
  element('recipe-fields').innerHTML = select('stock', 'Bahan', stocks.map(stock => [stock.id, `${stock.name} (${stock.unit})`])) + input('qty_per', 'Jumlah per porsi', 'number', 'min="0.01" step="0.01"');
}
function openRecipe(id) {
  currentRecipeMenu = id;
  renderRecipeList();
  element('recipe-error').textContent = '';
  element('recipe-dialog').showModal();
}

// --- Keranjang multi-menu: beberapa menu dalam satu pengiriman ---
function cartMenuOptions(outlet) {
  return menuOptions(outlet);
}
function updateCartTotal() {
  let total = 0;
  document.querySelectorAll('#cart-rows .cart-row').forEach(row => {
    const menu = data.menus.find(item => item.id === row.querySelector('.cart-menu').value);
    const qty = Number(row.querySelector('.cart-qty').value || 0);
    if (menu) total += menu.price * qty;
  });
  element('cart-total').innerHTML = `<strong>Total: ${rupiah(total)}</strong>`;
}
function addCartRow() {
  const outlet = element('cart-outlet').value;
  const row = document.createElement('div');
  row.className = 'cart-row';
  row.innerHTML = `<label>Menu<select class="cart-menu">${cartMenuOptions(outlet).map(([value, text]) => `<option value="${escapeHtml(value)}">${escapeHtml(text)}</option>`).join('')}</select></label><label>Jumlah<input class="cart-qty" type="number" min="1" step="1" value="1" required></label><button type="button" class="button button-secondary button-small cart-remove">Hapus</button>`;
  element('cart-rows').appendChild(row);
  updateCartTotal();
}
function openCart() {
  const selected = element('outlet-select').value;
  const outlet = selected === 'Semua outlet' ? data.outlets[0] : selected;
  const form = element('cart-form');
  form.elements.outlet.innerHTML = data.outlets.map(name => `<option value="${escapeHtml(name)}">${escapeHtml(name)}</option>`).join('');
  form.elements.outlet.value = outlet;
  form.elements.date.value = localDate();
  element('cart-rows').innerHTML = '';
  element('cart-error').textContent = '';
  addCartRow();
  element('cart-dialog').showModal();
}

document.addEventListener('click', async event => {
  const button = event.target.closest('button');
  if (!button) return;

  if (button.dataset.page) {
    // Filter halaman ikut direset supaya tidak membuka halaman kosong.
    if (button.dataset.page === 'transaksi') {
      txPage = 1;
      txSearch = '';
      txPayment = '';
    }

    if (button.dataset.page === 'menu') menuSearch = '';

    // Tutup dropdown profil saat berpindah halaman
    const profileMenu = element('sidebar-profile-menu');
    if (profileMenu) profileMenu.hidden = true;

    currentPage = button.dataset.page;
    render();
    window.scrollTo(0, 0);

  } else if (button.dataset.open) {
    // Tutup dropdown profil saat membuka form
    const profileMenu = element('sidebar-profile-menu');
    if (profileMenu) profileMenu.hidden = true;

    if (button.dataset.open === 'cart' && data.user.role === 'owner') {
      alert('Owner hanya dapat melihat riwayat transaksi. Pencatatan dilakukan oleh Pegawai Outlet.');
      return;
    }
    if (button.dataset.open === 'cart') {
      openCart();
    } else {
      openEditor(button.dataset.open);
    }

  } else if (button.dataset.action === 'sidebarprofiletoggle') {
    // Toggle dropdown profil
    const menu = element('sidebar-profile-menu');

    if (menu) {
      menu.hidden = !menu.hidden;
    }

  } else if (button.dataset.txPage) {
    if (button.dataset.txPage === 'next') txPage += 1;
    if (button.dataset.txPage === 'prev') txPage -= 1;
    render();

  } else if (button.dataset.export === 'csv') {
    exportReportCsv();

  } else if (button.dataset.action) {
    const action = button.dataset.action;

    if (action === 'recipemenu') {
      openRecipe(button.dataset.id);
      return;
    }

    if (
      action === 'editmenu' ||
      action === 'editstock' ||
      action === 'edittransaction' ||
      action === 'editexpense' ||
      action === 'editoutlet'
    ) {
      openEditor(action, button.dataset.id);
      return;
    }

    if (
      action.startsWith('delete') &&
      !confirm('Hapus data ini? Tindakan ini tidak bisa dibatalkan.')
    ) {
      return;
    }

    button.disabled = true;

    try {
      if (action === 'logout') {
        await request('logout', {});
        window.location.reload();
      } else {
        await saveAction(action, { id: button.dataset.id });
      }
    } catch (error) {
      showError(error.message);
      button.disabled = false;
    }
  }
});
element('close-dialog').addEventListener('click', () => element('editor-dialog').close());
element('cancel-dialog').addEventListener('click', () => element('editor-dialog').close());
element('close-recipe').addEventListener('click', () => element('recipe-dialog').close());
element('cancel-recipe').addEventListener('click', () => element('recipe-dialog').close());
element('close-cart').addEventListener('click', () => element('cart-dialog').close());
element('cancel-cart').addEventListener('click', () => element('cart-dialog').close());
element('cart-add-row').addEventListener('click', addCartRow);
element('cart-rows').addEventListener('click', event => {
  const remove = event.target.closest('.cart-remove');
  if (remove) { remove.closest('.cart-row').remove(); updateCartTotal(); }
});
element('cart-rows').addEventListener('input', updateCartTotal);
element('cart-rows').addEventListener('change', updateCartTotal);
element('cart-outlet').addEventListener('change', event => {
  const outlet = event.target.value;
  document.querySelectorAll('#cart-rows .cart-menu').forEach(selectEl => {
    const previous = selectEl.value;
    selectEl.innerHTML = cartMenuOptions(outlet).map(([value, text]) => `<option value="${escapeHtml(value)}">${escapeHtml(text)}</option>`).join('');
    if ([...selectEl.options].some(option => option.value === previous)) selectEl.value = previous;
  });
  updateCartTotal();
});
element('recipe-form').addEventListener('submit', async event => {
  event.preventDefault();
  const values = Object.fromEntries(new FormData(event.target));
  try { await saveAction('recipe', { menu: currentRecipeMenu, stock: values.stock, qty_per: values.qty_per }); }
  catch (error) { element('recipe-error').textContent = error.message; }
});
element('cart-form').addEventListener('submit', async event => {
  event.preventDefault();
  const form = event.target;
  const values = Object.fromEntries(new FormData(form));
  const items = [...document.querySelectorAll('#cart-rows .cart-row')].map(row => ({
    menu: row.querySelector('.cart-menu').value,
    qty: row.querySelector('.cart-qty').value
  }));
  if (!items.length || items.some(item => !item.menu || Number(item.qty) < 1)) {
    element('cart-error').textContent = 'Lengkapi semua baris keranjang.'; return;
  }
  if (new Set(items.map(item => item.menu)).size !== items.length) {
    element('cart-error').textContent = 'Menu tidak boleh duplikat dalam satu keranjang.'; return;
  }
  try {
    await saveAction('transaction_batch', { outlet: values.outlet, date: values.date, payment: values.payment, items });
    element('cart-dialog').close();
  } catch (error) { element('cart-error').textContent = error.message; }
});
element('outlet-select').addEventListener('change', () => { txPage = 1; render(); });
element('login-form').addEventListener('submit', async event => {
  event.preventDefault();
  const form = event.currentTarget, submit = form.querySelector('[type="submit"]');
  submit.disabled = true; element('login-error').textContent = '';
  try { enterApp(await request('login', Object.fromEntries(new FormData(form)))); }
  catch (error) { element('login-error').textContent = error.message; }
  finally { submit.disabled = false; }
});
request('session').then(enterApp).catch(error => {
  if (error.status !== 401) element('login-error').textContent = error.message;
});
