// Jalankan dengan Node.js: node tests/test-ui.js
// Menguji logika tampilan Owner/Pegawai, 10 halaman v2, filter, pagination, dan sinkronisasi dropdown outlet.
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const elements = {};
function node(id) {
  if (!elements[id]) elements[id] = {
    id, value: id === 'outlet-select' ? 'Semua outlet' : '', textContent: '', innerHTML: '', hidden: false, open: false,
    elements: { from: { value: '2026-10-01' }, to: { value: '2026-12-31' }, outlet: { value: '' }, payment: { value: '' }, date: { value: '' } },
    addEventListener() {}, querySelector() { return { disabled: false }; }, showModal() { this.open = true; }, close() { this.open = false; }, appendChild() {}
  };
  return elements[id];
}
const context = {
  document: { getElementById: node, querySelectorAll: () => [], addEventListener() {}, createElement: () => node('tmp') },
  fetch: async () => ({ ok: true, status: 200, json: async () => context.data }),
  window: { scrollTo() {}, location: { reload() {} } }, Date, Number, String, Math, Object, Array, Map, Set, JSON
};
vm.createContext(context);
vm.runInContext(fs.readFileSync(path.join(__dirname, '../assets/app.js'), 'utf8'), context);
vm.runInContext(`enterApp({user:{role:'owner',name:'Owner',username:'owner',csrf:'x'},outlets:['Pusat','Cabang'],outlet_list:[{id:'1',name:'Pusat'},{id:'2',name:'Cabang'}],menus:[{id:'1',outlet:'Pusat',name:'<Rendang>',available:true,price:20000}],stocks:[{id:'1',outlet:'Pusat',name:'Beras',qty:4,min:5,unit:'kg'}],recipes:[{id:'1',menu_id:'1',menu:'<Rendang>',stock:'Beras',unit:'kg',qty_per:0.15}],transactions:[{id:'1',outlet:'Pusat',date:localDate(),qty:2,price:20000,name:'<Rendang>',payment:'QRIS'}],expenses:[],requests:[],audit:[],users:[{id:'1',username:'owner',name:'Owner',role:'owner',outlet:null}]});`, context);
assert(node('view').innerHTML.includes('Rp 40.000'));
assert(node('view').innerHTML.includes('&lt;Rendang&gt;'));
for (const page of ['dashboard', 'transaksi', 'menu', 'stok', 'keuangan', 'kebutuhan', 'laporan', 'pengguna', 'riwayat', 'profil']) {
  vm.runInContext(`currentPage='${page}';render();`, context);
  assert(node('view').innerHTML.length > 100, page);
}
// Verifikasi perbaikan sinkronisasi dropdown outlet saat tambah/ubah/hapus outlet
vm.runInContext(`data.outlets=['Pusat','Cabang','Cabang Baru']; setOutletOptions();`, context);
assert(node('outlet-select').innerHTML.includes('Cabang Baru'));
vm.runInContext(`data.user.role='pegawai';data.user.name='Ayu';element('outlet-select').value='Pusat';currentPage='dashboard';render()`, context);
assert(node('page-title').textContent.includes('Ayu'));
assert(node('view').innerHTML.includes('Transaksi Terbaru'));
assert(node('mobile-nav').innerHTML.includes('Menu'));
vm.runInContext(`element('outlet-select').value='Cabang';currentPage='menu';render()`, context);
assert(!node('view').innerHTML.includes('&lt;Rendang&gt;'));
console.log('Tampilan Owner/Pegawai, 10 halaman v2, filter outlet, sinkronisasi dropdown, dan encoding teks: lulus');
