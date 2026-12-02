@extends('layouts.librenmsv1')

@section('title', 'Access Point')

@push('styles')
    <link href="{{ asset('images/parigex-ap.css') }}?v=1" rel="stylesheet">
@endpush

@section('content')
<div class="pa">
  <div class="pa-head">
    <h1 class="pa-title"><i class="fas fa-wifi" aria-hidden="true"></i> Access Point</h1>
    <div class="pa-tools">
      <div class="pa-search">
        <i class="fas fa-search" aria-hidden="true"></i>
        <input type="search" id="uc-filter" placeholder="Cari AP atau IP" aria-label="Cari AP atau IP" autocomplete="off">
      </div>
      <label class="pa-refresh">Refresh
        <select id="uc-interval">
          <option value="5">5</option><option value="10">10</option>
          <option value="15">15</option><option value="20">20</option>
          <option value="25">25</option><option value="30">30</option>
          <option value="45">45</option><option value="60">60</option>
        </select> detik
      </label>
      <span class="pa-updated" id="uc-updated-wrap">Update: <span id="uc-updated">-</span></span>
      @can('admin')<a class="pa-link" href="{{ url('unifi-setup') }}"><i class="fas fa-cog" aria-hidden="true"></i> Pengaturan</a>@endcan
    </div>
  </div>

  <div class="pa-alert" id="uc-alert" hidden></div>

  <div class="pa-cards">
    <div class="pa-card">
      <div class="pa-card-label">Total AP</div>
      <div class="pa-card-value" id="uc-sum-aps">-</div>
      <div class="pa-card-sub" id="uc-sum-aps-sub">&nbsp;</div>
    </div>
    <div class="pa-card">
      <div class="pa-card-label">Total Client</div>
      <div class="pa-card-value" id="uc-sum-clients">-</div>
      <div class="pa-card-sub">&nbsp;</div>
    </div>
    <div class="pa-card">
      <div class="pa-card-label">Total Bandwidth</div>
      <div class="pa-card-value" id="uc-sum-bw">-</div>
      <div class="pa-card-sub">&nbsp;</div>
    </div>
    <div class="pa-card">
      <div class="pa-card-label">AP Tersibuk</div>
      <div class="pa-card-value is-name" id="uc-sum-busy">-</div>
      <div class="pa-card-sub" id="uc-sum-busy-bw">&nbsp;</div>
    </div>
  </div>

  <div class="pa-box">
    <div class="pa-scroll">
      <table class="pa-table" id="uc-ap-table">
        <thead><tr>
          <th class="pa-c-dot"></th><th>AP</th><th>IP</th><th class="num">Client</th>
          <th class="num">Download</th><th class="num">Upload</th><th class="num pa-c-total">Total</th>
        </tr></thead>
        <tbody></tbody>
      </table>
    </div>
  </div>

  <div class="pa-box" id="uc-client-panel" hidden>
    <div class="pa-detail-head">
      <h2>Client: <span id="uc-ap-name"></span></h2>
      <div class="pa-actions">
        <button type="button" class="pa-btn" id="uc-ping">Ping</button>
        <button type="button" class="pa-btn" id="uc-trace">Traceroute</button>
        <button type="button" class="pa-btn" id="uc-close"><i class="fas fa-times" aria-hidden="true"></i> Tutup</button>
      </div>
    </div>
    <div class="pa-detail-body" id="uc-detail-body">
      <div class="pa-term" id="uc-term" hidden>
        <div class="pa-term-head">Terminal<span id="uc-term-title"></span></div>
        <pre id="uc-tool-out"></pre>
      </div>
      <div id="uc-clients"></div>
    </div>
  </div>
</div>

<script>
(function () {
  var dataUrl = "{{ url('unifi-clients/data') }}";
  var toolsUrl = "{{ url('unifi-clients/tools') }}";
  var STALE_SEC = 120;
  var BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  var selectedAp = null, timer = null, filterText = '', loadErr = null, serverNow = Date.now();
  var onlineMode = false, toolMac = null, toolSeq = 0;
  var last = {aps: [], clients: [], controllers: [], updated: null};

  function byId(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
    });
  }
  function fmt(bps) {
    bps = bps || 0;
    if (bps >= 1e9) return (bps / 1e9).toFixed(2) + ' Gbps';
    if (bps >= 1e6) return (bps / 1e6).toFixed(2) + ' Mbps';
    return Math.round(bps / 1e3) + ' kbps';
  }
  function bigBw(bps) {
    var p = fmt(bps).split(' ');
    return esc(p[0]) + '<small>' + esc(p[1]) + '</small>';
  }
  function pad(n) { return n < 10 ? '0' + n : '' + n; }
  function fmtTime(iso) {
    var d = new Date(iso);
    if (!iso || isNaN(d.getTime())) { return '-'; }
    return d.getDate() + ' ' + BULAN[d.getMonth()] + ' ' + d.getFullYear() + ' ' +
      pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
  }
  function humanAge(s) {
    if (s < 3600) { return Math.round(s / 60) + ' menit'; }
    if (s < 86400) { return Math.round(s / 3600) + ' jam'; }
    return Math.round(s / 86400) + ' hari';
  }
  function ageSec() {
    var t = Date.parse(last.updated || '');
    return isNaN(t) ? null : (serverNow - t) / 1000;
  }
  function byTotal(a, b) { return (b.total_bps || 0) - (a.total_bps || 0); }

  // 'online' adalah field opsional dari collector baru. Tanpa itu: aktif = ada client atau trafik.
  function apState(a) {
    if (typeof a.online === 'boolean') { return a.online ? 'on' : 'off'; }
    return ((a.clients || 0) > 0 || (a.total_bps || 0) > 0) ? 'on' : 'idle';
  }
  function stLabel(st) {
    if (onlineMode) { return st === 'on' ? 'Online' : 'Offline'; }
    return st === 'on' ? 'Aktif' : 'Idle';
  }

  function renderAlert() {
    var msgs = [], box = byId('uc-alert');
    if (loadErr === 'HTTP 404') {
      msgs.push('Belum ada data dari collector. Pastikan service collector berjalan dan controller sudah diisi di halaman Pengaturan.');
    } else if (loadErr) {
      msgs.push('Gagal mengambil data dari server (' + esc(loadErr) + ').');
    } else if (!last.updated) {
      msgs.push('Belum ada data dari collector. Pastikan service collector berjalan dan controller sudah diisi di halaman Pengaturan.');
    } else {
      var age = ageSec();
      if (age !== null && age > STALE_SEC) {
        msgs.push('Data terakhir diperbarui ' + humanAge(age) + ' lalu, collector mungkin berhenti.');
      }
    }
    (last.controllers || []).forEach(function (c) {
      if (c && c.ok === false) {
        msgs.push('Controller "' + esc(c.name) + '": ' + (c.stale ? 'gagal di putaran terakhir, menampilkan data lama.' : 'tidak bisa dihubungi.'));
      }
    });
    box.hidden = !msgs.length;
    box.innerHTML = msgs.join('<br>');
  }

  function renderCards() {
    var aps = last.aps, tb = 0, cl = 0, on = 0, busy = null;
    aps.forEach(function (a) {
      tb += a.total_bps || 0;
      cl += a.clients || 0;
      if (apState(a) === 'on') { on++; }
      if (!busy || (a.total_bps || 0) > (busy.total_bps || 0)) { busy = a; }
    });
    var off = aps.length - on;
    byId('uc-sum-aps').textContent = aps.length ? aps.length : '-';
    byId('uc-sum-aps-sub').innerHTML = aps.length
      ? '<span class="pa-good">' + on + (onlineMode ? ' online' : ' aktif') + '</span>, <span class="' +
        (onlineMode ? 'pa-bad' : 'pa-dim') + '">' + off + (onlineMode ? ' offline' : ' idle') + '</span>'
      : '&nbsp;';
    byId('uc-sum-clients').textContent = aps.length ? cl : '-';
    byId('uc-sum-bw').innerHTML = aps.length ? bigBw(tb) : '-';
    var bn = byId('uc-sum-busy');
    if (busy && (busy.total_bps || 0) > 0) {
      bn.textContent = busy.name || busy.mac;
      bn.title = busy.name || busy.mac;
      byId('uc-sum-busy-bw').textContent = fmt(busy.total_bps);
    } else {
      bn.textContent = '-';
      bn.title = '';
      byId('uc-sum-busy-bw').innerHTML = '&nbsp;';
    }
  }

  function renderAps() {
    var body = document.querySelector('#uc-ap-table tbody');
    var aps = last.aps.slice().sort(byTotal);
    var max = aps.length ? (aps[0].total_bps || 0) : 0;
    var q = filterText;
    var shown = aps.filter(function (a) {
      return !q || String(a.name || '').toLowerCase().indexOf(q) > -1 || String(a.ip || '').toLowerCase().indexOf(q) > -1;
    });
    if (!shown.length) {
      var msg = loadErr ? 'Data belum tersedia' : (!last.updated ? 'Belum ada data' : (q ? 'Tidak ada AP yang cocok' : 'Tidak ada AP'));
      body.innerHTML = '<tr><td colspan="7" class="pa-empty">' + msg + '</td></tr>';
      return;
    }
    body.innerHTML = shown.map(function (a) {
      var st = apState(a), t = a.total_bps || 0;
      var pct = max ? Math.max(t > 0 ? 3 : 0, Math.round(t / max * 100)) : 0;
      return '<tr class="pa-row st-' + st + (a.mac === selectedAp ? ' is-sel' : '') + '" tabindex="0" data-mac="' + esc(a.mac) + '">' +
        '<td class="pa-c-dot"><span class="pa-dot" title="' + stLabel(st) + '"></span></td>' +
        '<td>' + esc(a.name) + '</td><td>' + esc(a.ip) + '</td>' +
        '<td class="num">' + esc(a.clients) + '</td>' +
        '<td class="num">' + fmt(a.download_bps) + '</td><td class="num">' + fmt(a.upload_bps) + '</td>' +
        '<td class="pa-c-total"><span class="pa-total-v">' + fmt(t) + '</span><span class="pa-bar"><i style="width:' + pct + '%"></i></span></td></tr>';
    }).join('');
  }

  function renderDetail() {
    var panel = byId('uc-client-panel');
    if (!selectedAp) { panel.hidden = true; return; }
    var ap = last.aps.filter(function (a) { return a.mac === selectedAp; })[0];
    byId('uc-ap-name').textContent = ap ? ap.name : selectedAp;
    var cl = last.clients.filter(function (c) { return c.ap_mac === selectedAp; }).sort(byTotal);
    var sso = cl.some(function (c) { return c.user; });
    var html = '<div class="pa-scroll"><table class="pa-table"><thead><tr><th>Hostname</th><th>IP</th><th>MAC</th>' +
      (sso ? '<th>User SSO</th>' : '') +
      '<th class="num">Download</th><th class="num">Upload</th><th class="num">Total</th></tr></thead><tbody>' +
      cl.map(function (c) {
        return '<tr><td>' + esc(c.hostname) + '</td><td>' + esc(c.ip) + '</td><td>' + esc(c.mac) + '</td>' +
          (sso ? '<td>' + esc(c.user || '-') + '</td>' : '') +
          '<td class="num">' + fmt(c.download_bps) + '</td><td class="num">' + fmt(c.upload_bps) +
          '</td><td class="num">' + fmt(c.total_bps) + '</td></tr>';
      }).join('') + '</tbody></table></div>';
    byId('uc-clients').innerHTML = cl.length ? html : '<div class="pa-empty">Tidak ada client terhubung</div>';
    panel.hidden = false;
  }

  function render() {
    onlineMode = last.aps.some(function (a) { return typeof a.online === 'boolean'; });
    renderAlert();
    renderCards();
    renderAps();
    renderDetail();
    byId('uc-updated').textContent = fmtTime(last.updated);
    var age = ageSec();
    byId('uc-updated-wrap').classList.toggle('is-stale', age !== null && age > STALE_SEC);
  }

  function load() {
    fetch(dataUrl, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
      .then(function (r) {
        if (!r.ok) { throw new Error('HTTP ' + r.status); }
        var sd = Date.parse(r.headers.get('Date') || '');
        serverNow = isNaN(sd) ? Date.now() : sd;
        return r.json();
      })
      .then(function (d) {
        last = {aps: d.aps || [], clients: d.clients || [], controllers: d.controllers || [], updated: d.updated || null};
        loadErr = null;
      })
      .catch(function (e) { loadErr = String((e && e.message) || e); })
      .then(function () { render(); schedule(); });
  }
  function schedule() {
    clearTimeout(timer);
    var s = parseInt(byId('uc-interval').value, 10) || 10;
    timer = setTimeout(load, s * 1000);
  }

  // --- Ping / Traceroute AP ---
  function showOut(text) {
    var h = esc(text).replace(/(\d+(?:\.\d+)?)% packet loss/g, function (m, n) {
      var v = parseFloat(n);
      return '<span class="' + (v >= 100 ? 'pa-hl-bad' : (v > 0 ? 'pa-hl-warn' : 'pa-hl-good')) + '">' + m + '</span>';
    });
    byId('uc-tool-out').innerHTML = h;
  }
  function clearTool() {
    toolSeq++; toolMac = null;
    byId('uc-term').hidden = true;
    byId('uc-detail-body').classList.remove('has-term');
    byId('uc-tool-out').textContent = '';
  }
  function runTool(tool) {
    var ap = last.aps.filter(function (a) { return a.mac === selectedAp; })[0];
    if (!ap || !ap.ip) { return; }
    var seq = ++toolSeq;
    toolMac = ap.mac;
    byId('uc-term').hidden = false;
    byId('uc-detail-body').classList.add('has-term');
    byId('uc-term-title').textContent = ' \u00b7 ' + tool + ' ' + ap.ip;
    showOut('Menjalankan ' + tool + ' ke ' + ap.ip + ' ...');
    fetch(toolsUrl + '/' + tool + '?ip=' + encodeURIComponent(ap.ip), {credentials: 'same-origin'})
      .then(function (r) { return r.text().then(function (t) { return r.ok ? t : 'Error HTTP ' + r.status; }); })
      .catch(function (err) { return 'Gagal: ' + err; })
      .then(function (t) { if (seq === toolSeq) { showOut(t); } });
  }

  // --- Event ---
  var sel = byId('uc-interval');
  try { sel.value = localStorage.getItem('uc-interval') || '10'; } catch (e) { sel.value = '10'; }
  sel.addEventListener('change', function () {
    try { localStorage.setItem('uc-interval', sel.value); } catch (e) {}
    schedule();
  });
  byId('uc-filter').addEventListener('input', function () {
    filterText = this.value.trim().toLowerCase();
    renderAps();
  });
  function pick(tr) {
    var mac = tr.getAttribute('data-mac');
    if (mac !== toolMac) { clearTool(); }
    selectedAp = mac;
    renderAps();
    renderDetail();
    byId('uc-client-panel').scrollIntoView({behavior: 'smooth', block: 'nearest'});
  }
  var apBody = document.querySelector('#uc-ap-table tbody');
  apBody.addEventListener('click', function (e) {
    var tr = e.target.closest('tr[data-mac]');
    if (tr) { pick(tr); }
  });
  apBody.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' || e.key === ' ') {
      var tr = e.target.closest('tr[data-mac]');
      if (tr) { e.preventDefault(); pick(tr); }
    }
  });
  byId('uc-close').addEventListener('click', function () {
    selectedAp = null; clearTool(); renderAps(); renderDetail();
  });
  byId('uc-ping').addEventListener('click', function () { runTool('ping'); });
  byId('uc-trace').addEventListener('click', function () { runTool('traceroute'); });
  load();
})();
</script>
@endsection
