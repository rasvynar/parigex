@php
    $pxUser = auth()->user();
    $pxIds = \App\Models\Device::hasAccess($pxUser)->pluck('devices.device_id');
    $pxUp = \App\Models\Device::hasAccess($pxUser)->isUp()->count();
    $pxDown = \App\Models\Device::hasAccess($pxUser)->isDown()->count();
    $pxTotal = \App\Models\Device::hasAccess($pxUser)->isActive()->count();
    $pxAlerts = \App\Models\Alert::active()->whereIn('device_id', $pxIds)->count();
    $pxFmt = function ($bps) {
        if ($bps >= 1e9) { return round($bps / 1e9, 2) . ' Gbps'; }
        if ($bps >= 1e6) { return round($bps / 1e6, 1) . ' Mbps'; }
        if ($bps >= 1e3) { return round($bps / 1e3) . ' Kbps'; }
        return round($bps) . ' bps';
    };
    $pxPortIds = array_filter((array) \App\Facades\LibrenmsConfig::get('parigex.bandwidth_port_ids', []));
    $pxBw = null;
    if ($pxPortIds) {
        $pxPorts = \App\Models\Port::hasAccess($pxUser)->whereIn('ports.port_id', $pxPortIds)->get(['ports.ifInOctets_rate', 'ports.ifOutOctets_rate']);
        $pxBw = ['in' => $pxPorts->sum('ifInOctets_rate') * 8, 'out' => $pxPorts->sum('ifOutOctets_rate') * 8];
    }
    $pxAp = null;
    if ($pxUser->can('admin') && is_readable('/data/unifi_clients.json')) {
        $pxJson = json_decode((string) file_get_contents('/data/unifi_clients.json'), true);
        if (is_array($pxJson) && ! empty($pxJson['controllers'])) {
            $pxAp = ['ap' => count($pxJson['aps'] ?? []), 'client' => count($pxJson['clients'] ?? [])];
        }
    }
@endphp
<link href="{{ asset('images/parigex-dashboard.css') }}?v=2" rel="stylesheet">
<div class="px-sum">
    <div class="px-sum-card px-ok">
        <div class="px-sum-label">Device up</div>
        <div class="px-sum-value">{{ $pxUp }}</div>
        <div class="px-sum-sub">dari {{ $pxTotal }} aktif</div>
    </div>
    <div class="px-sum-card {{ $pxDown > 0 ? 'px-bad' : 'px-ok' }}">
        <div class="px-sum-label">Device down</div>
        <div class="px-sum-value">{{ $pxDown }}</div>
        <div class="px-sum-sub">{{ $pxDown > 0 ? 'perlu dicek' : 'semua normal' }}</div>
    </div>
    <div class="px-sum-card {{ $pxAlerts > 0 ? 'px-warn' : 'px-ok' }}">
        <div class="px-sum-label">Alert aktif</div>
        <div class="px-sum-value">{{ $pxAlerts }}</div>
        <div class="px-sum-sub">{{ $pxAlerts > 0 ? 'belum selesai' : 'tidak ada' }}</div>
    </div>
    @if($pxAp)
    <a class="px-sum-card px-info" href="{{ url('unifi-clients') }}">
        <div class="px-sum-label">Access Point</div>
        <div class="px-sum-value">{{ $pxAp['ap'] }}</div>
        <div class="px-sum-sub">{{ $pxAp['client'] }} client</div>
    </a>
    @endif
    <div class="px-sum-card px-neutral">
        <div class="px-sum-label">Bandwidth @if($pxUser->can('admin'))<a href="{{ url('bandwidth-setup') }}" title="Atur port bandwidth" aria-label="Atur port bandwidth" style="float:right;color:inherit;opacity:.65"><i class="fas fa-cog" aria-hidden="true"></i></a>@endif</div>
        @if($pxBw)
            <div class="px-sum-value px-sum-small">&darr; {{ $pxFmt($pxBw['in']) }}</div>
            <div class="px-sum-sub">&uarr; {{ $pxFmt($pxBw['out']) }}</div>
        @else
            <div class="px-sum-value px-sum-small">Belum diatur</div>
            <div class="px-sum-sub">port belum dipilih @if($pxUser->can('admin'))&middot; <a href="{{ url('bandwidth-setup') }}">atur sekarang</a>@endif</div>
        @endif
    </div>
</div>
