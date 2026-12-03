@extends('layouts.librenmsv1')

@section('title', 'Bandwidth Dashboard')

@push('styles')
    <link href="{{ asset('images/parigex-bw.css') }}?v=1" rel="stylesheet">
@endpush

@section('content')
<div class="pb">
  <div class="pb-head">
    <h1 class="pb-title">Bandwidth dashboard</h1>
    <a class="pb-back" href="{{ url('/') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Kembali ke dashboard</a>
  </div>
  <p class="pb-lead">Pilih port yang dijumlahkan di kartu Bandwidth pada dashboard (trafik masuk dan keluar). Maksimal {{ $max }} port.</p>

  <div class="pb-grid">
    <div class="pb-box">
      <div class="pb-box-head">Cari port <span id="pb-found"></span></div>
      <div class="pb-search">
        <i class="fas fa-search" aria-hidden="true"></i>
        <input type="search" id="pb-q" placeholder="Nama device, nama port, atau alias" aria-label="Cari port" autocomplete="off">
      </div>
      <div class="pb-list" id="pb-results"><div class="pb-empty">Memuat ...</div></div>
    </div>
    <div class="pb-box">
      <div class="pb-box-head">Port terpilih <span id="pb-count">0</span></div>
      <div class="pb-list" id="pb-selected"></div>
    </div>
  </div>

  <div class="pb-foot">
    <button type="button" class="pb-btn" id="pb-save">Simpan</button>
    <button type="button" class="pb-btn alt" id="pb-reset">Kembalikan</button>
    <span class="pb-msg" id="pb-msg" role="status"></span>
  </div>
</div>

<script>
(function () {
  var dataUrl = "{{ route('bandwidth-setup.ports') }}";
  var saveUrl = "{{ route('bandwidth-setup.save') }}";
  var MAX = {{ (int) $max }};
  var initial = {{ \Illuminate\Support\Js::from($selected) }};
  var selected = {}, savedRows = {}, results = {}, lastRows = [], savedIds = [], timer = null, seq = 0;

  function byId(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
    });
  }
  function fmtSpeed(bps) {
    if (!bps) { return ''; }
    if (bps >= 1e9) { return (bps / 1e9) + ' Gbps'; }
    if (bps >= 1e6) { return (bps / 1e6) + ' Mbps'; }
    return Math.round(bps / 1e3) + ' kbps';
  }
  function idsOf(map) { return Object.keys(map).map(Number).sort(function (a, b) { return a - b; }); }
  function msg(text, cls) {
    var m = byId('pb-msg');
    m.textContent = text || '';
    m.className = 'pb-msg' + (cls ? ' ' + cls : '');
  }
  function item(p) {
    var sub = [p.alias, (p.hostname && p.hostname !== p.device) ? p.hostname : ''].filter(Boolean).map(esc).join(' \u00b7 ');
    return '<label class="pb-item"><input type="checkbox" data-id="' + p.id + '"' + (selected[p.id] ? ' checked' : '') + '>' +
      '<span class="pb-dot ' + (p.status === 'up' ? 'up' : (p.status === 'down' ? 'down' : '')) + '" title="' + esc(p.status || '-') + '"></span>' +
      '<span class="pb-main"><span class="pb-name">' + esc(p.device) + ' \u00b7 ' + esc(p.name) + '</span>' +
      (sub ? '<span class="pb-sub">' + sub + '</span>' : '') + '</span>' +
      '<span class="pb-speed">' + esc(fmtSpeed(p.speed)) + '</span></label>';
  }
  function renderSelected() {
    var rows = idsOf(selected).map(function (id) { return selected[id]; });
    byId('pb-selected').innerHTML = rows.length ? rows.map(item).join('') : '<div class="pb-empty">Belum ada port dipilih.</div>';
    byId('pb-count').textContent = rows.length + ' / ' + MAX;
  }
  function renderResults() {
    byId('pb-results').innerHTML = lastRows.length ? lastRows.map(item).join('') : '<div class="pb-empty">Tidak ada port yang cocok.</div>';
  }
  function syncResults() {
    var cbs = byId('pb-results').querySelectorAll('input[data-id]');
    for (var i = 0; i < cbs.length; i++) { cbs[i].checked = !!selected[cbs[i].getAttribute('data-id')]; }
  }
  function dirty() {
    var m = byId('pb-msg');
    if (idsOf(selected).join(',') !== savedIds.join(',')) { msg('Ada perubahan yang belum disimpan.', 'dirty'); }
    else if (m.className.indexOf('dirty') > -1) { msg(''); }
  }
  function onChange(e) {
    var cb = e.target;
    if (!cb.matches || !cb.matches('input[type=checkbox][data-id]')) { return; }
    var id = parseInt(cb.getAttribute('data-id'), 10);
    if (cb.checked) {
      if (Object.keys(selected).length >= MAX) { cb.checked = false; msg('Maksimal ' + MAX + ' port.', 'err'); return; }
      var row = results[id] || selected[id];
      if (row) { selected[id] = row; }
    } else {
      delete selected[id];
    }
    renderSelected(); syncResults(); dirty();
  }
  function search() {
    var q = byId('pb-q').value.trim(), my = ++seq;
    fetch(dataUrl + '?q=' + encodeURIComponent(q), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
      .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
      .then(function (d) {
        if (my !== seq) { return; }
        lastRows = d.ports || []; results = {};
        lastRows.forEach(function (p) { results[p.id] = p; });
        renderResults();
        byId('pb-found').textContent = d.more ? 'menampilkan ' + lastRows.length + ' pertama, persempit pencarian' : lastRows.length + ' port';
      })
      .catch(function (err) {
        if (my === seq) { byId('pb-results').innerHTML = '<div class="pb-empty">Gagal memuat port (' + esc(err.message) + ')</div>'; }
      });
  }
  function save() {
    var btn = byId('pb-save'), tok = document.querySelector('meta[name="csrf-token"]');
    btn.disabled = true; msg('Menyimpan ...');
    fetch(saveUrl, {
      method: 'POST', credentials: 'same-origin',
      headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': tok ? tok.content : ''},
      body: JSON.stringify({port_ids: idsOf(selected)})
    })
      .then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (d) { return {ok: r.ok, d: d, s: r.status}; });
      })
      .then(function (x) {
        if (x.ok) {
          savedRows = Object.assign({}, selected); savedIds = idsOf(savedRows);
          msg('Tersimpan: ' + savedIds.length + ' port. Kartu Bandwidth di dashboard ikut diperbarui.', 'ok');
        } else {
          msg((x.d && x.d.message) || ('Gagal menyimpan (HTTP ' + x.s + ').'), 'err');
        }
      })
      .catch(function (err) { msg('Gagal: ' + err, 'err'); })
      .then(function () { btn.disabled = false; });
  }
  function reset() {
    selected = Object.assign({}, savedRows);
    renderSelected(); syncResults(); msg('');
  }

  initial.forEach(function (p) { selected[p.id] = p; savedRows[p.id] = p; });
  savedIds = idsOf(savedRows);
  byId('pb-results').addEventListener('change', onChange);
  byId('pb-selected').addEventListener('change', onChange);
  byId('pb-q').addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 300); });
  byId('pb-save').addEventListener('click', save);
  byId('pb-reset').addEventListener('click', reset);
  renderSelected();
  search();
})();
</script>
@endsection
