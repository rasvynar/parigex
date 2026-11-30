<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class BulkAddController extends Controller
{
    private const MAX_TARGETS = 1024;
    private const MAX_COMMUNITIES = 10;

    private function guard(Request $request): void
    {
        $u = $request->user();
        $admin = $u && (method_exists($u, 'isAdmin') ? $u->isAdmin() : $u->can('admin'));
        abort_unless($admin, 403);
    }

    private function jobFile(string $job): string
    {
        abort_unless(preg_match('/^[a-f0-9]{16}$/', $job) === 1, 404);
        $dir = storage_path('app/bulk-add');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        return $dir . '/' . $job . '.json';
    }

    private function read(string $job): array
    {
        $file = $this->jobFile($job);
        abort_unless(is_file($file), 404);

        return json_decode((string) file_get_contents($file), true) ?: [];
    }

    public function index(Request $request)
    {
        $this->guard($request);

        return view('bulk-add');
    }

    public function start(Request $request): JsonResponse
    {
        $this->guard($request);

        $targets = [];
        $rows = [];
        foreach (preg_split('/[\s,;]+/', (string) $request->input('targets', ''), -1, PREG_SPLIT_NO_EMPTY) as $item) {
            if (str_contains($item, '/')) {
                [$ip, $bits] = array_pad(explode('/', $item, 2), 2, '');
                if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || ! ctype_digit($bits) || (int) $bits < 22 || (int) $bits > 32) {
                    $rows[] = $this->skipRow($item, 'CIDR tidak valid (IPv4, /22 sampai /32)');
                    continue;
                }
                $bits = (int) $bits;
                $mask = (-1 << (32 - $bits)) & 0xFFFFFFFF;
                $net = ip2long($ip) & $mask;
                $last = $net | (~$mask & 0xFFFFFFFF);
                $from = $bits >= 31 ? $net : $net + 1;
                $to = $bits >= 31 ? $last : $last - 1;
                for ($n = $from; $n <= $to; $n++) {
                    $targets[] = long2ip($n);
                }
            } elseif (filter_var($item, FILTER_VALIDATE_IP) || preg_match('/^[A-Za-z0-9][A-Za-z0-9.\-]{0,251}$/', $item)) {
                $targets[] = $item;
            } else {
                $rows[] = $this->skipRow($item, 'bukan IP atau hostname yang valid');
            }
        }
        $targets = array_values(array_unique($targets));

        $comms = [];
        foreach ((array) $request->input('communities', []) as $c) {
            $c = trim((string) $c);
            if (preg_match('/^\S{1,64}$/', $c) === 1 && $c[0] !== '-') {
                $comms[] = $c;
            }
        }
        $comms = array_slice(array_values(array_unique($comms)), 0, self::MAX_COMMUNITIES);

        if (count($targets) > self::MAX_TARGETS) {
            return response()->json(['message' => 'Maksimal ' . self::MAX_TARGETS . ' alamat per proses'], 422);
        }
        if (! $targets || ! $comms) {
            return response()->json(['message' => 'Isi daftar IP yang valid dan minimal satu community'], 422);
        }

        $names = [];
        foreach ((array) $request->input('names', []) as $nip => $nname) {
            if (in_array((string) $nip, $targets, true) && is_string($nname)) {
                $nname = ltrim(trim((string) preg_replace('/[\x00-\x1F\x7F{}]/', '', $nname)), '-');
                if ($nname !== '') {
                    $names[(string) $nip] = mb_substr($nname, 0, 100);
                }
            }
        }

        $job = bin2hex(random_bytes(8));
        $file = $this->jobFile($job);
        file_put_contents($file, json_encode([
            'state' => 'queued',
            'total' => count($targets) + count($rows),
            'done' => count($rows),
            'force' => $request->boolean('force'),
            'targets' => $targets,
            'communities' => $comms,
            'names' => $names,
            'rows' => $rows,
            'started' => time(),
        ]));
        chmod($file, 0600);

        $php = (new ExecutableFinder())->find('php', 'php', ['/usr/bin', '/usr/local/bin']);
        Process::fromShellCommandline('nohup "${:PHP}" "${:WORKER}" "${:JOB}" >/dev/null 2>&1 &')
            ->run(null, ['PHP' => $php, 'WORKER' => base_path('scripts/bulk_worker.php'), 'JOB' => $job]);

        return response()->json(['job' => $job]);
    }

    public function controllerAps(Request $request): JsonResponse
    {
        $this->guard($request);

        $file = '/data/unifi_clients.json';
        $data = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        $exist = [];
        foreach (\App\Models\Device::all(['hostname', 'overwrite_ip']) as $d) {
            foreach ([$d->hostname, $d->overwrite_ip] as $k) {
                if ($k) {
                    $exist[strtolower($k)] = true;
                }
            }
        }
        $aps = [];
        foreach (($data['aps'] ?? []) as $ap) {
            $ip = (string) ($ap['ip'] ?? '');
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                $aps[] = ['ip' => $ip, 'name' => (string) ($ap['name'] ?? ''), 'exists' => isset($exist[strtolower($ip)])];
            }
        }

        return response()->json(['aps' => $aps]);
    }

    public function status(Request $request, string $job): JsonResponse
    {
        $this->guard($request);
        $d = $this->read($job);
        unset($d['communities'], $d['targets']);
        foreach ($d['rows'] as &$r) {
            if (! empty($r['device_id'])) {
                $r['url'] = route('device', ['device' => $r['device_id']]);
            }
        }

        return response()->json($d);
    }

    public function report(Request $request, string $job): Response
    {
        $this->guard($request);
        $d = $this->read($job);
        $safe = fn ($v) => is_string($v) && $v !== '' && strpbrk($v[0], '=+-@') !== false ? "'" . $v : $v;

        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, ['ip', 'status', 'community', 'sysName', 'device_id', 'message']);
        foreach ($d['rows'] ?? [] as $r) {
            fputcsv($fh, [$safe($r['ip'] ?? ''), $r['status'] ?? '', $safe($r['community'] ?? ''), $safe($r['sysName'] ?? ''), $r['device_id'] ?? '', $safe($r['message'] ?? '')]);
        }
        rewind($fh);

        return response((string) stream_get_contents($fh), 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="bulk-add-' . $job . '.csv"',
        ]);
    }

    private function skipRow(string $ip, string $why): array
    {
        return ['ip' => $ip, 'status' => 'dilewati', 'community' => '', 'sysName' => '', 'device_id' => null, 'message' => $why];
    }
}
