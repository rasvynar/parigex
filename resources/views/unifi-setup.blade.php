@extends('layouts.librenmsv1')

@section('title', 'Pengaturan Controller UniFi')

@section('content')
<div class="container-fluid">
  <div class="panel panel-default panel-condensed">
    <div class="panel-heading">
      <strong><i class="fa fa-cog"></i> Controller UniFi</strong>
      <a href="{{ url('unifi-clients') }}" class="pull-right">Kembali ke Access Point</a>
    </div>
    <div class="panel-body">
      @if ($readError)
        <div class="alert alert-danger">File konfigurasi controller tidak bisa dibaca (cek izin atau isinya). Tambah dan hapus dinonaktifkan sampai ini diperbaiki.</div>
      @endif
      <div class="table-responsive">
        <table class="table table-condensed table-hover">
          <thead>
            <tr><th>Nama</th><th>Alamat</th><th>User</th><th>Site</th><th>Status</th><th class="text-right">AP</th><th></th></tr>
          </thead>
          <tbody>
            @forelse ($rows as $r)
              <tr>
                <td>{{ $r['name'] }}</td>
                <td>{{ $r['url'] }}</td>
                <td>{{ $r['user'] }}</td>
                <td>{{ $r['site'] }}</td>
                <td>
                  @if ($r['state'] === 'ok')
                    <span class="label label-success">OK</span>
                  @elseif ($r['state'] === 'stale')
                    <span class="label label-warning">Error, memakai data lama</span> <small class="text-muted">{{ $r['error'] }}</small>
                  @elseif ($r['state'] === 'error')
                    <span class="label label-danger">Error</span> <small class="text-muted">{{ $r['error'] }}</small>
                  @elseif ($r['state'] === 'off')
                    <span class="label label-default">Nonaktif</span>
                  @else
                    <span class="label label-default">Menunggu collector</span>
                  @endif
                </td>
                <td class="text-right">{{ $r['aps'] ?? '-' }}</td>
                <td class="text-right">
                  <button type="button" class="btn btn-danger btn-xs us-del" data-id="{{ $r['id'] }}" data-name="{{ $r['name'] }}"><i class="fa fa-trash"></i> Hapus</button>
                </td>
              </tr>
            @empty
              <tr><td colspan="7" class="text-muted">Belum ada controller. Halaman Access Point kosong sampai ada yang ditambahkan.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      <p class="text-muted"><small>Status diperbarui collector sekitar tiap 15 detik. Muat ulang halaman untuk melihat yang terbaru.</small></p>

      <hr>
      <h4>Tambah controller</h4>
      <p class="text-muted">Isi alamat controller dan akun <strong>read-only</strong>. Password disimpan di server dan tidak pernah ditampilkan lagi.</p>
      <div class="form-horizontal" style="max-width:680px">
        <div class="form-group">
          <label class="col-sm-3 control-label" for="us-name">Nama</label>
          <div class="col-sm-9"><input type="text" class="form-control" id="us-name" autocomplete="off" maxlength="60" placeholder="misalnya Gedung A"></div>
        </div>
        <div class="form-group">
          <label class="col-sm-3 control-label" for="us-url">Alamat controller</label>
          <div class="col-sm-9"><input type="text" class="form-control" id="us-url" autocomplete="off" placeholder="192.168.1.10 atau https://unifi.contoh.com:8443"></div>
        </div>
        <div class="form-group">
          <label class="col-sm-3 control-label" for="us-user">User (read-only)</label>
          <div class="col-sm-9"><input type="text" class="form-control" id="us-user" autocomplete="off"></div>
        </div>
        <div class="form-group">
          <label class="col-sm-3 control-label" for="us-pass">Password</label>
          <div class="col-sm-9"><input type="password" class="form-control" id="us-pass" autocomplete="new-password" placeholder="kosongkan jika user dan alamat yang sama sudah tersimpan"></div>
        </div>
        <div class="form-group">
          <div class="col-sm-offset-3 col-sm-9">
            <label><input type="checkbox" id="us-verify"> Verifikasi sertifikat TLS (matikan jika controller memakai sertifikat self-signed)</label>
          </div>
        </div>
        <div class="form-group">
          <div class="col-sm-offset-3 col-sm-9">
            <button type="button" class="btn btn-primary" id="us-test">Tes Koneksi</button>
          </div>
        </div>
        <div class="form-group" id="us-site-box" style="display:none">
          <label class="col-sm-3 control-label" for="us-site">Site</label>
          <div class="col-sm-9">
            <select class="form-control" id="us-site"></select>
            <button type="button" class="btn btn-success" id="us-save" style="margin-top:8px">Simpan sebagai controller baru</button>
          </div>
        </div>
      </div>
      <div id="us-msg" class="alert" style="display:none;margin-top:10px"></div>
    </div>
  </div>
</div>

<script>
(function () {
  var csrf = "{{ csrf_token() }}";
  var testUrl = "{{ url('unifi-setup/test') }}";
  var saveUrl = "{{ url('unifi-setup/save') }}";
  var delUrl = "{{ url('unifi-setup/delete') }}";
  function el(id) { return document.getElementById(id); }

  function msg(text, cls) {
    var m = el('us-msg');
    m.className = 'alert alert-' + cls;
    m.textContent = text;
    m.style.display = '';
  }
  function body(site) {
    var f = new URLSearchParams();
    f.set('name', el('us-name').value);
    f.set('url', el('us-url').value);
    f.set('user', el('us-user').value);
    f.set('pass', el('us-pass').value);
    f.set('verify_tls', el('us-verify').checked ? '1' : '0');
    if (site) { f.set('site', site); }
    return f;
  }
  function post(url, params) {
    return fetch(url, {method: 'POST', credentials: 'same-origin',
      headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'}, body: params})
      .then(function (r) { return r.json(); });
  }

  el('us-test').addEventListener('click', function () {
    el('us-site-box').style.display = 'none';
    msg('Menguji koneksi ...', 'info');
    post(testUrl, body()).then(function (d) {
      if (!d.ok) { msg(d.error || d.message || 'Gagal', 'danger'); return; }
      var sel = el('us-site');
      sel.textContent = '';
      d.sites.forEach(function (s) {
        var o = document.createElement('option');
        o.value = s.name;
        o.textContent = (s.desc || s.name) + ' (' + s.devices + ' perangkat, ' + s.role + ')';
        sel.appendChild(o);
      });
      el('us-url').value = d.url;
      el('us-site-box').style.display = '';
      msg('Terhubung. UniFi Controller versi ' + d.version + '. Isi nama, pilih site, lalu simpan.' +
        (d.warning ? ' PERINGATAN: ' + d.warning : ''), d.warning ? 'warning' : 'success');
    }).catch(function (err) { msg('Gagal: ' + err, 'danger'); });
  });

  el('us-save').addEventListener('click', function () {
    var site = el('us-site').value;
    if (!site) { msg('Pilih site dulu (jalankan Tes Koneksi).', 'warning'); return; }
    post(saveUrl, body(site)).then(function (d) {
      if (!d.ok) { msg(d.error || d.message || 'Gagal', 'danger'); return; }
      msg('Tersimpan. Collector mengambil data controller ini pada putaran berikutnya (sekitar 15 detik).', 'success');
      setTimeout(function () { location.reload(); }, 1500);
    }).catch(function (err) { msg('Gagal: ' + err, 'danger'); });
  });

  document.querySelectorAll('.us-del').forEach(function (b) {
    b.addEventListener('click', function () {
      var name = b.getAttribute('data-name');
      if (!confirm('Hapus controller "' + name + '"? AP dan client dari controller ini akan hilang dari halaman Access Point.')) { return; }
      var f = new URLSearchParams();
      f.set('id', b.getAttribute('data-id'));
      post(delUrl, f).then(function (d) {
        if (!d.ok) { msg(d.error || 'Gagal menghapus', 'danger'); return; }
        location.reload();
      }).catch(function (err) { msg('Gagal: ' + err, 'danger'); });
    });
  });
})();
</script>
@endsection
