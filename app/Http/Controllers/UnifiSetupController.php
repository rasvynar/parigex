<?php

namespace App\Http\Controllers;

use GuzzleHttp\Client;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UnifiSetupController extends Controller
{
    private const CONF_FILE = '/data/unifi_config.json';
    private const DATA_FILE = '/data/unifi_clients.json';
    private const MAX_CONTROLLERS = 20;

    public function index(): View
    {
        Gate::authorize('admin');
        $d = json_decode((string) @file_get_contents(self::DATA_FILE), true);
        $status = [];
        foreach ((is_array($d) ? ($d['controllers'] ?? []) : []) as $s) {
            if (is_array($s) && isset($s['id'])) {
                $status[(string) $s['id']] = $s;
            }
        }

        $list = $this->readList();
        $rows = [];
        foreach (($list ?? []) as $c) {
            $s = $status[$c['id']] ?? null;
            if (($c['enabled'] ?? true) === false) {
                $state = 'off';
            } elseif ($s === null) {
                $state = 'wait';
            } elseif (! empty($s['ok'])) {
                $state = 'ok';
            } else {
                $state = ! empty($s['stale']) ? 'stale' : 'error';
            }
            $rows[] = [
                'id' => $c['id'],
                'name' => (string) ($c['name'] ?? $c['id']),
                'url' => (string) ($c['url'] ?? ''),
                'user' => (string) ($c['user'] ?? ''),
                'site' => (string) ($c['site'] ?? ''),
                'state' => $state,
                'aps' => $s['aps'] ?? null,
                'error' => $this->friendly($s['error'] ?? null),
            ];
        }

        return view('unifi-setup', ['rows' => $rows, 'readError' => $list === null]);
    }

    public function test(Request $request): JsonResponse
    {
        Gate::authorize('admin');
        $in = $this->input($request);
        if (isset($in['error'])) {
            return $this->fail($in['error']);
        }

        $client = new Client(['verify' => $in['verify_tls'], 'cookies' => true, 'timeout' => 10, 'http_errors' => false]);

        $base = null;
        $version = null;
        $lastErr = 'respons bukan dari controller UniFi klasik';
        foreach ($this->candidates($in['url']) as $cand) {
            try {
                $r = $client->get($cand . '/status');
                $j = json_decode((string) $r->getBody(), true);
                if ($r->getStatusCode() === 200 && ! empty($j['meta']['server_version'])) {
                    $base = $cand;
                    $version = $j['meta']['server_version'];
                    break;
                }
            } catch (\Throwable $e) {
                $lastErr = substr($e->getMessage(), 0, 200);
            }
        }
        if ($base === null) {
            return $this->fail('Controller UniFi klasik tidak ditemukan: ' . $lastErr);
        }

        try {
            $r = $client->post($base . '/api/login', ['json' => ['username' => $in['user'], 'password' => $in['pass']]]);
            if ($r->getStatusCode() !== 200) {
                return $this->fail('Login gagal: user atau password salah');
            }
            $r = $client->get($base . '/api/self/sites');
            $j = json_decode((string) $r->getBody(), true);
        } catch (\Throwable $e) {
            return $this->fail('Gagal: ' . substr($e->getMessage(), 0, 200));
        }
        if (! is_array($j['data'] ?? null)) {
            return $this->fail('Daftar site tidak bisa dibaca dari controller');
        }

        $sites = [];
        $notReadonly = false;
        foreach ($j['data'] as $s) {
            $sites[] = [
                'name' => (string) ($s['name'] ?? ''),
                'desc' => (string) ($s['desc'] ?? ''),
                'devices' => (int) ($s['device_count'] ?? 0),
                'role' => (string) ($s['role'] ?? ''),
            ];
            $notReadonly = $notReadonly || (($s['role'] ?? '') !== 'readonly');
        }

        return response()->json([
            'ok' => true,
            'url' => $base,
            'version' => $version,
            'sites' => $sites,
            'warning' => $notReadonly ? 'Akun ini bukan read-only. Disarankan memakai akun read-only.' : null,
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        Gate::authorize('admin');
        $in = $this->input($request);
        if (isset($in['error'])) {
            return $this->fail($in['error']);
        }
        $name = trim((string) preg_replace('/\s+/', ' ', (string) $request->input('name', '')));
        if ($name === '' || mb_strlen($name) > 60) {
            return $this->fail('Nama wajib diisi (maksimal 60 karakter)');
        }
        $site = trim((string) $request->input('site', ''));
        if (! preg_match('/^[A-Za-z0-9_-]{1,64}$/', $site)) {
            return $this->fail('Site tidak valid');
        }

        $err = $this->mutate(function (array $list) use ($in, $name, $site) {
            if (count($list) >= self::MAX_CONTROLLERS) {
                return 'Jumlah controller sudah mencapai batas (' . self::MAX_CONTROLLERS . ')';
            }
            foreach ($list as $c) {
                if (strcasecmp((string) ($c['name'] ?? ''), $name) === 0) {
                    return 'Nama sudah dipakai controller lain';
                }
                if (strcasecmp((string) ($c['url'] ?? ''), $in['url']) === 0
                    && ($c['user'] ?? '') === $in['user'] && ($c['site'] ?? '') === $site) {
                    return 'Controller dengan alamat, user, dan site yang sama sudah ada';
                }
            }
            $ids = array_column($list, 'id');
            do {
                $id = 'c' . bin2hex(random_bytes(3));
            } while (in_array($id, $ids, true));
            $list[] = [
                'id' => $id, 'name' => $name, 'url' => $in['url'], 'user' => $in['user'],
                'pass' => $in['pass'], 'site' => $site, 'verify_tls' => $in['verify_tls'], 'enabled' => true,
            ];

            return $list;
        });
        if ($err !== null) {
            return $this->fail($err);
        }

        return response()->json(['ok' => true]);
    }

    public function delete(Request $request): JsonResponse
    {
        Gate::authorize('admin');
        $id = (string) $request->input('id', '');
        $err = $this->mutate(function (array $list) use ($id) {
            $new = array_values(array_filter($list, fn ($c) => $c['id'] !== $id));
            if (count($new) === count($list)) {
                return 'Controller tidak ditemukan';
            }

            return $new;
        });
        if ($err !== null) {
            return $this->fail($err);
        }

        return response()->json(['ok' => true]);
    }

    private function fail(string $msg): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $msg]);
    }

    private function friendly(?string $e): ?string
    {
        if ($e === null || $e === '') {
            return null;
        }
        if (preg_match('/HTTPError (400|401|403)/', $e)) {
            return 'Login gagal (user atau password salah)';
        }
        if (preg_match('/timed out|timeout/i', $e)) {
            return 'Tidak bisa terhubung (waktu habis)';
        }
        if (preg_match('/URLError|urlopen error|Connection|refused|unreachable|Name or service/i', $e)) {
            return 'Tidak bisa terhubung ke controller';
        }

        return substr($e, 0, 120);
    }

    // Daftar controller. [] kalau file belum ada, null kalau ada tapi tidak terbaca/rusak.
    private function readList(): ?array
    {
        if (! file_exists(self::CONF_FILE)) {
            return [];
        }
        if (! is_readable(self::CONF_FILE)) {
            return null;
        }
        $c = json_decode((string) file_get_contents(self::CONF_FILE), true);
        if (! is_array($c)) {
            return null;
        }
        if (! isset($c['controllers'])) {
            if (empty($c['url'])) {
                return [];
            }
            $c = ['controllers' => [array_merge($c, ['id' => 'c1', 'name' => $c['name'] ?? 'Controller 1'])]];
        }
        $out = [];
        foreach ($c['controllers'] as $x) {
            if (is_array($x) && isset($x['id'])) {
                $x['id'] = (string) $x['id'];
                $out[] = $x;
            }
        }

        return $out;
    }

    // Baca, ubah lewat $fn (balik array baru atau string error), tulis atomik di bawah kunci.
    private function mutate(callable $fn): ?string
    {
        $lock = @fopen(self::CONF_FILE . '.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX)) {
            return 'Gagal mengunci file konfigurasi';
        }
        try {
            $list = $this->readList();
            if ($list === null) {
                return 'File konfigurasi tidak bisa dibaca (cek izin atau isinya)';
            }
            $res = $fn($list);
            if (is_string($res)) {
                return $res;
            }
            $json = json_encode(['controllers' => array_values($res)],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $tmp = self::CONF_FILE . '.tmp';
            if (! touch($tmp) || ! chmod($tmp, 0600) || file_put_contents($tmp, $json) === false || ! rename($tmp, self::CONF_FILE)) {
                return 'Gagal menulis file konfigurasi';
            }

            return null;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function sameHost(string $a, string $b): bool
    {
        $ha = parse_url($a, PHP_URL_HOST);
        $hb = parse_url($b, PHP_URL_HOST);

        return is_string($ha) && is_string($hb) && strcasecmp($ha, $hb) === 0;
    }

    private function candidates(string $url): array
    {
        $p = parse_url($url);
        if (isset($p['port'])) {
            return [$url];
        }
        $h = $p['scheme'] . '://' . $p['host'];

        return [$h . ':8443', $h];
    }

    private function input(Request $request): array
    {
        $url = trim((string) $request->input('url', ''));
        $user = trim((string) $request->input('user', ''));
        $pass = (string) $request->input('pass', '');
        $verify = filter_var($request->input('verify_tls', false), FILTER_VALIDATE_BOOLEAN);
        if ($url === '' || $user === '') {
            return ['error' => 'URL dan user wajib diisi'];
        }
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        $p = parse_url($url);
        if (! $p || empty($p['host']) || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9.\-]{0,252}$/', $p['host'])) {
            return ['error' => 'Alamat controller tidak valid'];
        }
        if (! empty($p['path']) && $p['path'] !== '/') {
            return ['error' => 'Isi alamat saja (IP atau domain, boleh dengan port), tanpa path'];
        }
        $url = strtolower($p['scheme']) . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');

        if ($pass === '') {
            // Password kosong: pakai password controller tersimpan dengan host dan user yang sama
            foreach (($this->readList() ?? []) as $c) {
                if (! empty($c['pass']) && ($c['user'] ?? '') === $user && $this->sameHost($c['url'] ?? '', $url)) {
                    $pass = $c['pass'];
                    break;
                }
            }
            if ($pass === '') {
                return ['error' => 'Password wajib diisi'];
            }
        }

        return ['url' => $url, 'user' => $user, 'pass' => $pass, 'verify_tls' => $verify];
    }
}
