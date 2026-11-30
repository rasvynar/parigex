<?php

namespace App\Http\Controllers;

use App\Facades\LibrenmsConfig;
use App\Models\Port;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\Process\Process;

class PortTrafficController extends Controller
{
    public function data(Request $request, string $port): JsonResponse
    {
        $p = Port::hasAccess($request->user())->with('device')->find((int) $port);
        if (! $p || ! $p->device) {
            abort(404);
        }

        $to = (int) $request->query('to', time());
        $from = (int) $request->query('from', $to - 86400);
        if ($from <= 0 || $to <= $from) {
            abort(422);
        }
        $from = max($from, $to - 366 * 86400);

        $empty = ['t' => [], 'rx' => [], 'tx' => []];
        $file = rtrim((string) LibrenmsConfig::get('rrd_dir', '/opt/librenms/rrd'), '/')
            . '/' . $p->device->hostname . '/port-id' . $p->port_id . '.rrd';
        if (! is_file($file)) {
            return response()->json($empty + ['error' => 'rrd not found']);
        }

        $proc = new Process(['rrdtool', 'fetch', $file, 'AVERAGE', '-s', (string) $from, '-e', (string) $to]);
        $proc->setTimeout(20);
        $proc->run();

        $lines = preg_split('/\r?\n/', trim($proc->getOutput()));
        $header = preg_split('/\s+/', trim((string) array_shift($lines)));
        $iRx = array_search('INOCTETS', $header, true);
        $iTx = array_search('OUTOCTETS', $header, true);
        if ($iRx === false || $iTx === false) {
            return response()->json($empty + ['error' => 'rrd read failed']);
        }

        $t = $rx = $tx = [];
        foreach ($lines as $line) {
            if (! str_contains($line, ':')) {
                continue;
            }
            [$ts, $vals] = explode(':', $line, 2);
            $cols = preg_split('/\s+/', trim($vals));
            $a = $cols[$iRx] ?? 'nan';
            $b = $cols[$iTx] ?? 'nan';
            $t[] = (int) $ts;
            $rx[] = is_numeric($a) ? round((float) $a * 8) : null;
            $tx[] = is_numeric($b) ? round((float) $b * 8) : null;
        }

        return response()->json(['t' => $t, 'rx' => $rx, 'tx' => $tx]);
    }
}
