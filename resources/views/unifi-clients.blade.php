@extends('layouts.librenmsv1')

@section('title', 'Access Point')

@section('content')
<div class="container-fluid">
  <div class="panel panel-default panel-condensed">
    <div class="panel-heading">
      <strong><i class="fa fa-wifi"></i> Access Point</strong>
      <span class="pull-right">
        @can('admin')<a href="{{ url('unifi-setup') }}"><i class="fa fa-cog"></i> Pengaturan</a> &nbsp;|&nbsp; @endcan
        Refresh:
        <select id="uc-interval">
          <option value="5">5</option><option value="10">10</option>
          <option value="15">15</option><option value="20">20</option>
          <option value="25">25</option><option value="30">30</option>
          <option value="45">45</option><option value="60">60</option>
        </select> detik &nbsp;|&nbsp; Last update: <span id="uc-updated">-</span>
      </span>
    </div>
    <div class="table-responsive">
      <table class="table table-condensed table-hover" id="uc-ap-table">
        <thead><tr>
          <th>#</th><th>AP</th><th>IP</th><th>Client</th>
          <th>Download</th><th>Upload</th><th>Total</th>
        </tr></thead>
        <tbody></tbody>
      </table>
    </div>
  </div>

  <div class="panel panel-default panel-condensed" id="uc-client-panel" style="display:none">
    <div class="panel-heading">
      <strong>Client di <span id="uc-ap-name"></span></strong>
      <a href="#" id="uc-close" class="pull-right">Tutup</a>
      <span class="pull-right" style="margin-right:12px"><button type="button" class="btn btn-xs btn-default" id="uc-ping">Ping</button> <button type="button" class="btn btn-xs btn-default" id="uc-trace">Traceroute</button></span>
      <pre id="uc-tool-out" style="display:none;clear:both;margin:8px 0 0;max-height:320px;overflow:auto"></pre>
    </div>
    <div class="table-responsive">
      <table class="table table-condensed table-hover">
        <thead><tr>
          <th>#</th><th>Hostname</th><th>IP</th><th>MAC</th><th>User SSO</th>
          <th>Download</th><th>Upload</th><th>Total</th>
        </tr></thead>
        <tbody id="uc-client-body"></tbody>
      </table>
    </div>
  </div>
</div>

<script>
(function () {
  var dataUrl = "{{ url('unifi-clients/data') }}";
  var selectedAp = null, timer = null, last = {aps: [], clients: []};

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
  function byTotal(a, b) { return (b.total_bps || 0) - (a.total_bps || 0); }

  function render() {
    var apBody = document.querySelector('#uc-ap-table tbody');
    var rows = last.aps.slice().sort(byTotal).map(function (a, i) {
      return '<tr style="cursor:pointer" data-mac="' + esc(a.mac) + '"><td>' + (i + 1) + '</td><td>' +
        esc(a.name) + '</td><td>' + esc(a.ip) + '</td><td>' + a.clients + '</td><td>' +
        fmt(a.download_bps) + '</td><td>' + fmt(a.upload_bps) + '</td><td>' + fmt(a.total_bps) + '</td></tr>';
    });
    apBody.innerHTML = rows.join('') || '<tr><td colspan="7">Belum ada data</td></tr>';

    var panel = document.getElementById('uc-client-panel');
    if (!selectedAp) { panel.style.display = 'none'; return; }
    var ap = last.aps.filter(function (a) { return a.mac === selectedAp; })[0];
    document.getElementById('uc-ap-name').textContent = ap ? ap.name : selectedAp;
    var cl = last.clients.filter(function (c) { return c.ap_mac === selectedAp; }).sort(byTotal);
    document.getElementById('uc-client-body').innerHTML = cl.map(function (c, i) {
      return '<tr><td>' + (i + 1) + '</td><td>' + esc(c.hostname) + '</td><td>' + esc(c.ip) +
        '</td><td>' + esc(c.mac) + '</td><td>' + esc(c.user || '-') + '</td><td>' +
        fmt(c.download_bps) + '</td><td>' + fmt(c.upload_bps) + '</td><td>' + fmt(c.total_bps) + '</td></tr>';
    }).join('') || '<tr><td colspan="8">Tidak ada client</td></tr>';
    panel.style.display = '';
  }

  function load() {
    fetch(dataUrl, {credentials: 'same-origin'})
      .then(function (r) { return r.json(); })
      .then(function (d) {
        last = d;
        document.getElementById('uc-updated').textContent = d.updated || '-';
        render();
      })
      .catch(function () {})
      .then(schedule);
  }
  function schedule() {
    clearTimeout(timer);
    var s = parseInt(document.getElementById('uc-interval').value, 10) || 10;
    timer = setTimeout(load, s * 1000);
  }

  var sel = document.getElementById('uc-interval');
  try { sel.value = localStorage.getItem('uc-interval') || '10'; } catch (e) { sel.value = '10'; }
  sel.addEventListener('change', function () {
    try { localStorage.setItem('uc-interval', sel.value); } catch (e) {}
    schedule();
  });
  document.querySelector('#uc-ap-table tbody').addEventListener('click', function (e) {
    var tr = e.target.closest('tr[data-mac]');
    if (tr) { selectedAp = tr.getAttribute('data-mac'); render(); }
  });
  document.getElementById('uc-close').addEventListener('click', function (e) {
    e.preventDefault(); selectedAp = null; render();
  });
  // --- Ping / Traceroute AP ---
  var toolsUrl = "{{ url('unifi-clients/tools') }}";
  var toolOut = document.getElementById('uc-tool-out');
  var toolMac = null, toolSeq = 0;
  function clearTool() {
    toolSeq++; toolMac = null;
    toolOut.style.display = 'none'; toolOut.textContent = '';
  }
  function runTool(tool) {
    var ap = last.aps.filter(function (a) { return a.mac === selectedAp; })[0];
    if (!ap || !ap.ip) { return; }
    var seq = ++toolSeq;
    toolMac = ap.mac;
    toolOut.style.display = '';
    toolOut.textContent = 'Menjalankan ' + tool + ' ke ' + ap.ip + ' ...';
    fetch(toolsUrl + '/' + tool + '?ip=' + encodeURIComponent(ap.ip), {credentials: 'same-origin'})
      .then(function (r) { return r.text().then(function (t) { return r.ok ? t : 'Error HTTP ' + r.status; }); })
      .catch(function (err) { return 'Gagal: ' + err; })
      .then(function (t) { if (seq === toolSeq) { toolOut.textContent = t; } });
  }
  document.getElementById('uc-ping').addEventListener('click', function () { runTool('ping'); });
  document.getElementById('uc-trace').addEventListener('click', function () { runTool('traceroute'); });
  document.querySelector('#uc-ap-table tbody').addEventListener('click', function (e) {
    var tr = e.target.closest('tr[data-mac]');
    if (tr && tr.getAttribute('data-mac') !== toolMac) { clearTool(); }
  });
  document.getElementById('uc-close').addEventListener('click', clearTool);
  load();
})();
</script>
@endsection
