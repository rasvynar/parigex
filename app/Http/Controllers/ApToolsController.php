<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\Process\Process;

class ApToolsController extends Controller
{
    private const DATA_FILE = '/data/unifi_clients.json';

    public function run(Request $request, string $tool): Response
    {
        $ip = (string) $request->query('ip', '');
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            abort(422, 'IP tidak valid');
        }

        $json = is_readable(self::DATA_FILE)
            ? json_decode((string) file_get_contents(self::DATA_FILE), true)
            : null;

        $apName = null;
        foreach (($json['aps'] ?? []) as $ap) {
            if (($ap['ip'] ?? null) === $ip) {
                $apName = $ap['name'] ?? $ip;
                break;
            }
        }
        if ($apName === null) {
            abort(404, 'IP bukan AP yang terdaftar');
        }

        $cmd = $tool === 'ping'
            ? ['/bin/ping', '-c', '4', '-W', '2', $ip]
            : ['/usr/sbin/mtr', '-n', '-r', '-c', '1', '-m', '20', $ip];

        $text = 'AP: ' . $apName . ' (' . $ip . ")\n$ " . implode(' ', $cmd) . "\n\n";

        try {
            $p = new Process($cmd);
            $p->setTimeout(45);
            $p->run();
            $text .= $p->getOutput() . $p->getErrorOutput();
        } catch (\Throwable $e) {
            $text .= 'Gagal / timeout: ' . $e->getMessage();
        }

        return response($text, 200)->header('Content-Type', 'text/plain; charset=utf-8');
    }
}
