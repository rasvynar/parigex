<?php

namespace App\Http\Controllers;

use App\Models\Device;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\Process\Process;

class DeviceToolsController extends Controller
{
    public function run(string $device, string $tool): Response
    {
        $dev = Device::find((int) $device);
        if (! $dev || Gate::denies('view', $dev)) {
            abort(404);
        }

        $target = $dev->overwrite_ip ?: $dev->hostname;
        if (! is_string($target) || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9.\-:]{0,252}$/', $target)) {
            abort(422, 'Target tidak valid');
        }

        $cmd = $tool === 'ping'
            ? ['/bin/ping', '-c', '4', '-W', '2', $target]
            : ['/usr/sbin/mtr', '-n', '-r', '-c', '1', '-m', '20', $target];

        $text = 'Device: ' . $dev->displayName() . ' (' . $target . ")\n$ " . implode(' ', $cmd) . "\n\n";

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
