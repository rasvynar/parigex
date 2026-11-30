<?php

use App\Models\Device;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

if (PHP_SAPI !== 'cli' || ! isset($argv[1]) || preg_match('/^[a-f0-9]{16}$/', $argv[1]) !== 1) {
    exit(1);
}

chdir('/opt/librenms');
require '/opt/librenms/vendor/autoload.php';
$app = require '/opt/librenms/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$file = storage_path('app/bulk-add/' . $argv[1] . '.json');
$job = json_decode((string) file_get_contents($file), true);
$skipped = $job['rows'];
$list = [];

$save = function () use (&$job, &$list, &$skipped, $file): void {
    $job['rows'] = array_merge($skipped, $list);
    $tmp = $file . '.tmp';
    file_put_contents($tmp, json_encode($job));
    chmod($tmp, 0600);
    rename($tmp, $file);
};

try {
    $job['state'] = 'running';
    $save();

    $exist = [];
    $names = [];
    foreach (Device::all(['device_id', 'hostname', 'overwrite_ip', 'sysName']) as $d) {
        foreach ([$d->hostname, $d->overwrite_ip] as $k) {
            if ($k) {
                $exist[strtolower($k)] = $d->device_id;
            }
        }
        if ($d->sysName) {
            $names[strtolower($d->sysName)] = true;
        }
    }

    $comms = $job['communities'];
    $queue = [];
    foreach ($job['targets'] as $ip) {
        $row = ['ip' => $ip, 'status' => 'menunggu', 'community' => '', 'sysName' => '', 'device_id' => null, 'message' => ''];
        if (isset($exist[strtolower($ip)])) {
            $row['status'] = 'sudah ada';
            $row['device_id'] = $exist[strtolower($ip)];
            $row['message'] = 'Sudah terdaftar di LibreNMS, dilewati';
            $job['done']++;
        } else {
            $queue[] = count($list);
        }
        $list[] = $row;
    }
    $save();

    // Tahap 1: tes SNMP paralel, coba community satu per satu
    $snmpget = (new ExecutableFinder())->find('snmpget', 'snmpget', ['/usr/bin', '/usr/local/bin', '/bin']);
    $probe = function (string $ip, string $comm) use ($snmpget): Process {
        $p = new Process([$snmpget, '-v2c', '-t', '2', '-r', '0', '-c', $comm, '-Oqv', $ip, '1.3.6.1.2.1.1.5.0']);
        $p->setTimeout(15);
        $p->start();

        return $p;
    };

    $running = [];
    $lastSave = time();
    while ($queue || $running) {
        while ($queue && count($running) < 20) {
            $i = array_shift($queue);
            $running[$i] = ['ci' => 0, 'p' => $probe($list[$i]['ip'], $comms[0])];
        }
        foreach ($running as $i => $r) {
            try {
                $r['p']->checkTimeout();
            } catch (Throwable $e) {
                // proses sudah dihentikan karena timeout
            }
            if ($r['p']->isRunning()) {
                continue;
            }
            $out = trim($r['p']->getOutput());
            $bad = $r['p']->getExitCode() !== 0 || $out === ''
                || stripos($out, 'No Such') !== false
                || stripos($out . $r['p']->getErrorOutput(), 'Timeout') !== false;
            if (! $bad) {
                $list[$i]['status'] = 'cocok';
                $list[$i]['community'] = $comms[$r['ci']];
                $list[$i]['sysName'] = trim($out, "\" \n");
                unset($running[$i]);
            } elseif ($r['ci'] + 1 < count($comms)) {
                $running[$i]['ci']++;
                $running[$i]['p'] = $probe($list[$i]['ip'], $comms[$running[$i]['ci']]);
            } else {
                $list[$i]['status'] = 'gagal';
                $list[$i]['message'] = 'SNMP tidak menjawab dengan semua community (community salah, SNMP mati, atau tidak terjangkau)';
                $job['done']++;
                unset($running[$i]);
            }
        }
        if (time() !== $lastSave) {
            $save();
            $lastSave = time();
        }
        usleep(100000);
    }
    $save();

    // Tahap 2: tambahkan yang cocok, satu per satu
    foreach ($list as $i => $r) {
        if ($r['status'] !== 'cocok') {
            continue;
        }
        $name = strtolower($r['sysName']);
        $dup = $name !== '' && isset($names[$name]);
        $cmd = [PHP_BINARY, '/opt/librenms/lnms', 'device:add', '-2', '-c', $r['community'], '-n'];
        if ($dup && $job['force']) {
            $cmd[] = '--force';
        }
        if (! empty($job['names'][$r['ip']])) {
            $cmd[] = '-d';
            $cmd[] = $job['names'][$r['ip']];
        }
        $cmd[] = $r['ip'];
        $p = new Process($cmd, '/opt/librenms');
        $p->setTimeout(300);
        $p->run();
        $msg = trim((string) preg_replace('/\s+/', ' ', $p->getOutput() . ' ' . $p->getErrorOutput()));

        $dev = Device::where('hostname', $r['ip'])->first();
        if ($dev) {
            $list[$i]['status'] = 'berhasil';
            $list[$i]['device_id'] = $dev->device_id;
            $list[$i]['message'] = $dup ? 'Berhasil (sysName kembar, di-force)' : 'Perangkat berhasil ditambahkan';
            if ($name !== '') {
                $names[$name] = true;
            }
        } else {
            $list[$i]['status'] = 'gagal';
            $list[$i]['message'] = mb_substr($msg, -200) ?: 'Gagal ditambahkan';
        }
        $job['done']++;
        $save();
    }

    $job['state'] = 'done';
} catch (Throwable $e) {
    $job['state'] = 'error';
    $job['error'] = $e->getMessage();
}
$job['finished'] = time();
unset($job['communities'], $job['targets']);
$save();
