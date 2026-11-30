@extends('layouts.librenmsv1')

@section('title', 'Bulk Add Devices')

@section('content')
<div class="container-fluid">
  <div class="panel panel-default">
    <div class="panel-heading">
      <strong><i class="fa fa-plus-square"></i> Bulk Add SNMP Devices</strong>
      <span class="text-muted" style="margin-left:10px">Tambahkan banyak perangkat SNMP dalam satu langkah.</span>
    </div>
    <div class="panel-body">
      <div class="row">
        <div class="col-md-6">
          <label for="uc-targets">IP Addresses / Hostnames</label>
          <button type="button" id="uc-ap" class="btn btn-xs btn-default pull-right"><i class="fa fa-wifi"></i> Ambil AP dari Controller</button>
          <textarea id="uc-targets" class="form-control" rows="9" placeholder="Satu per baris, contoh: 192.168.1.1&#10;Bisa juga CIDR (maks 1024 alamat): 192.168.1.0/24"></textarea>
          <span id="uc-ap-msg" class="help-block"></span>
        </div>
        <div class="col-md-6">
          <label for="uc-comm-input">SNMP Community Strings</label>
          <div id="uc-chips" class="form-control" style="height:auto;min-height:34px">
            <input id="uc-comm-input" type="text" autocomplete="off" placeholder="ketik community lalu Enter" style="border:0;outline:0;background:transparent;color:inherit;min-width:180px">
          </div>
          <p class="help-block">Dicoba berurutan untuk tiap IP sampai ada yang dijawab (maks 10).</p>
          <div class="checkbox"><label><input type="checkbox" id="uc-force" checked> Force Add (tetap tambahkan jika sysName kembar)</label></div>
          <p class="help-block">IP yang sudah terdaftar tetap dilewati, tidak ditambahkan dua kali.</p>
        </div>
      </div>
      <div class="text-right" style="margin-top:10px">
        <button type="button" id="uc-reset" class="btn btn-default"><i class="fa fa-undo"></i> Reset</button>
        <button type="button" id="uc-start" class="btn btn-primary"><i class="fa fa-play"></i> Start Bulk Add</button>
      </div>
    </div>
  </div>

  <div class="panel panel-default" id="uc-report" style="display:none">
    <div class="panel-heading">
      <strong><i class="fa fa-list"></i> Laporan Hasil Penambahan</strong>
      <span id="uc-state" class="text-muted" style="margin-left:10px"></span>
      <a id="uc-dl" class="btn btn-xs btn-default pull-right" href="#"><i class="fa fa-download"></i> Download Report</a>
    </div>
    <div class="panel-body">
      <div class="progress"><div class="progress-bar" id="uc-bar" style="width:0%"></div></div>
      <div class="row text-center">
        <div class="col-sm-3"><h2 class="text-success" id="uc-ok">0</h2><div>Berhasil</div></div>
        <div class="col-sm-3"><h2 class="text-danger" id="uc-fail">0</h2><div>Gagal</div></div>
        <div class="col-sm-3"><h2 class="text-warning" id="uc-ex">0</h2><div>Sudah ada</div></div>
        <div class="col-sm-3"><h2 id="uc-total">0</h2><div>Total</div></div>
      </div>
      <div class="table-responsive">
        <table class="table table-condensed table-hover">
          <thead><tr><th>IP Address</th><th>Community</th><th>Hostname (sysName)</th><th>Status</th><th>Pesan</th></tr></thead>
          <tbody id="uc-rows"></tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="panel panel-default" id="uc-dev" style="display:none">
    <div class="panel-heading">
      <strong><i class="fa fa-server"></i> Hasil di Daftar Perangkat</strong>
      <a class="pull-right" href="{{ route('devices') }}">Lihat semua perangkat</a>
    </div>
    <div class="table-responsive">
      <table class="table table-condensed table-hover">
        <thead><tr><th>Perangkat</th><th>IP Address</th><th>Community</th></tr></thead>
        <tbody id="uc-devrows"></tbody>
      </table>
    </div>
  </div>
</div>

<script>
(function () {
  var $ = function (id) { return document.getElementById(id); };
  var comms = [], timer = null;
  var base = "{{ url('bulk-add') }}";
  var csrf = "{{ csrf_token() }}";
  var cls = {'berhasil': 'success', 'gagal': 'danger', 'sudah ada': 'warning', 'dilewati': 'default', 'cocok': 'info', 'menunggu': 'default'};

  function addChip(v) {
    v = (v || '').trim();
    if (!v || comms.indexOf(v) >= 0 || comms.length >= 10) { return; }
    comms.push(v);
    var chip = document.createElement('span');
    chip.className = 'label label-primary';
    chip.style.cssText = 'display:inline-block;margin:2px 4px 2px 0;padding:5px 8px;font-size:12px';
    chip.appendChild(document.createTextNode(v + ' '));
    var x = document.createElement('a');
    x.href = '#';
    x.textContent = '\u00d7';
    x.style.color = 'inherit';
    x.addEventListener('click', function (e) {
      e.preventDefault();
      comms.splice(comms.indexOf(v), 1);
      chip.remove();
    });
    chip.appendChild(x);
    $('uc-chips').insertBefore(chip, $('uc-comm-input'));
  }

  function cell(tr, text) {
    var td = document.createElement('td');
    td.textContent = text == null ? '' : text;
    tr.appendChild(td);
  }

  function render(d) {
    var rows = d.rows || [], c = {};
    rows.forEach(function (r) { c[r.status] = (c[r.status] || 0) + 1; });
    $('uc-ok').textContent = c['berhasil'] || 0;
    $('uc-fail').textContent = (c['gagal'] || 0) + (c['dilewati'] || 0);
    $('uc-ex').textContent = c['sudah ada'] || 0;
    $('uc-total').textContent = d.total || rows.length;
    var pct = d.total ? Math.round(100 * (d.done || 0) / d.total) : 0;
    $('uc-bar').style.width = (d.state === 'done' ? 100 : pct) + '%';
    $('uc-state').textContent = d.state === 'done' ? 'Selesai' : (d.state === 'error' ? 'Error: ' + (d.error || '') : 'Berjalan ' + pct + '%');

    var body = $('uc-rows');
    body.innerHTML = '';
    rows.forEach(function (r) {
      var tr = document.createElement('tr');
      cell(tr, r.ip);
      cell(tr, r.community || '-');
      cell(tr, r.sysName || '-');
      var st = document.createElement('td'), lb = document.createElement('span');
      lb.className = 'label label-' + (cls[r.status] || 'default');
      lb.textContent = r.status;
      st.appendChild(lb);
      tr.appendChild(st);
      cell(tr, r.message);
      body.appendChild(tr);
    });

    var ok = rows.filter(function (r) { return r.status === 'berhasil' && r.url; });
    $('uc-dev').style.display = ok.length ? '' : 'none';
    var db = $('uc-devrows');
    db.innerHTML = '';
    ok.forEach(function (r) {
      var tr = document.createElement('tr'), td = document.createElement('td'), a = document.createElement('a');
      a.href = r.url;
      a.textContent = r.sysName || r.ip;
      td.appendChild(a);
      tr.appendChild(td);
      cell(tr, r.ip);
      cell(tr, r.community);
      db.appendChild(tr);
    });
  }

  function poll(job) {
    fetch(base + '/status/' + job, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
      .then(function (r) { return r.json(); })
      .then(function (d) {
        render(d);
        if (d.state === 'done' || d.state === 'error') {
          $('uc-start').disabled = false;
        } else {
          timer = setTimeout(function () { poll(job); }, 2000);
        }
      })
      .catch(function () { timer = setTimeout(function () { poll(job); }, 4000); });
  }

  function start() {
    addChip($('uc-comm-input').value);
    $('uc-comm-input').value = '';
    var targets = $('uc-targets').value.trim();
    if (!targets || !comms.length) {
      alert('Isi daftar IP dan minimal satu community.');
      return;
    }
    $('uc-start').disabled = true;
    fetch(base + '/start', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf},
      body: JSON.stringify({targets: targets, communities: comms, force: $('uc-force').checked, names: nameMap})
    })
      .then(function (r) { return r.json().then(function (j) { return {ok: r.ok, j: j}; }); })
      .then(function (res) {
        if (!res.ok) { throw new Error(res.j.message || 'Gagal memulai proses'); }
        $('uc-report').style.display = '';
        $('uc-dl').href = base + '/report/' + res.j.job;
        poll(res.j.job);
      })
      .catch(function (e) {
        alert(e.message);
        $('uc-start').disabled = false;
      });
  }

  $('uc-comm-input').addEventListener('keydown', function (e) {
    if (e.key === 'Enter' || e.key === ',') {
      e.preventDefault();
      addChip(this.value);
      this.value = '';
    }
  });
  $('uc-comm-input').addEventListener('blur', function () {
    addChip(this.value);
    this.value = '';
  });
  var nameMap = {};
  $('uc-ap').addEventListener('click', function () {
    var btn = this;
    btn.disabled = true;
    fetch(base + '/controller-aps', {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
      .then(function (r) { return r.json(); })
      .then(function (d) {
        var aps = d.aps || [];
        var todo = aps.filter(function (a) { return !a.exists; });
        nameMap = {};
        todo.forEach(function (a) { if (a.name) { nameMap[a.ip] = a.name; } });
        $('uc-targets').value = todo.map(function (a) { return a.ip; }).join('\n');
        $('uc-ap-msg').textContent = aps.length
          ? todo.length + ' AP belum terdaftar diisi ke daftar (' + (aps.length - todo.length) + ' sudah ada di LibreNMS). Nama AP dari controller dipakai sebagai nama tampilan.'
          : 'Belum ada data AP dari controller.';
      })
      .catch(function () { $('uc-ap-msg').textContent = 'Gagal mengambil daftar AP dari controller.'; })
      .then(function () { btn.disabled = false; });
  });
  $('uc-start').addEventListener('click', start);
  $('uc-reset').addEventListener('click', function () {
    clearTimeout(timer);
    $('uc-targets').value = '';
    comms = [];
    document.querySelectorAll('#uc-chips .label').forEach(function (n) { n.remove(); });
    $('uc-report').style.display = 'none';
    $('uc-dev').style.display = 'none';
    $('uc-start').disabled = false;
  });
})();
</script>
@endsection
