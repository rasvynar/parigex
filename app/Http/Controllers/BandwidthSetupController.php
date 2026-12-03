<?php

namespace App\Http\Controllers;

use App\Facades\LibrenmsConfig;
use App\Models\Port;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BandwidthSetupController extends Controller
{
    private const KEY = 'parigex.bandwidth_port_ids';
    private const MAX_PORTS = 50;
    private const MAX_RESULTS = 40;

    public function index(Request $request): View
    {
        Gate::authorize('admin');

        $ids = $this->currentIds();
        $selected = [];
        if ($ids) {
            $selected = Port::hasAccess($request->user())
                ->with('device')
                ->whereIn('ports.port_id', $ids)
                ->get()
                ->map(fn (Port $p) => $this->row($p))
                ->sortBy(fn (array $r) => $r['device'] . ' ' . $r['name'])
                ->values()
                ->all();
        }

        return view('bandwidth-setup', ['selected' => $selected, 'max' => self::MAX_PORTS]);
    }

    public function ports(Request $request): JsonResponse
    {
        Gate::authorize('admin');

        $q = mb_substr(trim((string) $request->query('q', '')), 0, 64);

        $query = Port::hasAccess($request->user())
            ->with('device')
            ->where('ports.deleted', 0);

        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(function ($w) use ($like) {
                $w->where('ports.ifName', 'like', $like)
                    ->orWhere('ports.ifAlias', 'like', $like)
                    ->orWhere('ports.ifDescr', 'like', $like)
                    ->orWhereHas('device', function ($d) use ($like) {
                        $d->where('devices.hostname', 'like', $like)
                            ->orWhere('devices.sysName', 'like', $like);
                    });
            });
        }

        $rows = $query->orderBy('ports.device_id')->orderBy('ports.ifIndex')
            ->limit(self::MAX_RESULTS + 1)->get();

        return response()->json([
            'ports' => $rows->take(self::MAX_RESULTS)->map(fn (Port $p) => $this->row($p))->values(),
            'more' => $rows->count() > self::MAX_RESULTS,
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        Gate::authorize('admin');

        $data = $request->validate([
            'port_ids' => ['present', 'array', 'max:' . self::MAX_PORTS],
            'port_ids.*' => ['integer', 'min:1', 'distinct'],
        ]);

        $ids = array_values(array_map('intval', $data['port_ids']));

        if ($ids) {
            $found = Port::hasAccess($request->user())
                ->whereIn('ports.port_id', $ids)
                ->where('ports.deleted', 0)
                ->pluck('ports.port_id')
                ->map(fn ($i) => (int) $i)
                ->all();
            $missing = array_values(array_diff($ids, $found));
            if ($missing) {
                return response()->json(['message' => 'Port tidak ditemukan: ' . implode(', ', $missing)], 422);
            }
        }

        if (! LibrenmsConfig::persist(self::KEY, $ids)) {
            return response()->json(['message' => 'Gagal menyimpan ke database.'], 500);
        }

        return response()->json(['ok' => true, 'count' => count($ids)]);
    }

    private function currentIds(): array
    {
        $raw = (array) LibrenmsConfig::get(self::KEY, []);

        return array_values(array_unique(array_filter(array_map('intval', $raw))));
    }

    private function row(Port $p): array
    {
        $dev = $p->device;

        return [
            'id' => (int) $p->port_id,
            'device' => $dev ? (string) ($dev->sysName ?: $dev->hostname) : '-',
            'hostname' => $dev ? (string) $dev->hostname : '',
            'name' => (string) ($p->ifName ?: $p->ifDescr),
            'alias' => (string) $p->ifAlias,
            'status' => $this->statusText($p->ifOperStatus),
            'speed' => (int) $p->ifSpeed,
        ];
    }

    private function statusText(mixed $st): string
    {
        if ($st instanceof \BackedEnum) {
            return strtolower((string) $st->value);
        }
        if ($st instanceof \UnitEnum) {
            return strtolower($st->name);
        }

        return strtolower((string) $st);
    }
}
