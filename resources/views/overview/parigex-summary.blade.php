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
    // Single source of truth: computeForUser also used by JSON endpoint
    $pxBw = \App\Http\Controllers\BandwidthSummaryController::computeForUser($pxUser);
    $pxAp = null;
    if ($pxUser->can('admin') && is_readable('/data/unifi_clients.json')) {
        $pxJson = json_decode((string) file_get_contents('/data/unifi_clients.json'), true);
        if (is_array($pxJson) && ! empty($pxJson['controllers'])) {
            $pxAp = ['ap' => count($pxJson['aps'] ?? []), 'client' => count($pxJson['clients'] ?? [])];
        }
    }
@endphp
<link href="{{ asset('images/parigex-dashboard.css') }}?v=4" rel="stylesheet">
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
        @if($pxBw['in'] > 0 || $pxBw['out'] > 0)
            <div id="px-bw-in" class="px-sum-value px-sum-small {{ $pxBw['stale'] ? 'px-stale' : '' }}">&darr; {{ $pxFmt($pxBw['in']) }}</div>
            <div id="px-bw-out" class="px-sum-sub {{ $pxBw['stale'] ? 'px-stale' : '' }}">&uarr; {{ $pxFmt($pxBw['out']) }}</div>
            @if($pxBw['stale'])
                <div class="px-sum-sub px-stale">Data lama (>15 menit)</div>
            @endif
        @else
            <div class="px-sum-value px-sum-small">Belum diatur</div>
            <div class="px-sum-sub">port belum dipilih @if($pxUser->can('admin'))&middot; <a href="{{ url('bandwidth-setup') }}">atur sekarang</a>@endif</div>
        @endif
    </div>
</div>

<script>
(function () {
    const inEl = document.getElementById('px-bw-in');
    const outEl = document.getElementById('px-bw-out');
    if (! inEl || ! outEl) return;

    const BASE_INTERVAL = 60000; // 60 seconds
    const MIN_INTERVAL = 30000; // 30 seconds minimum
    const MAX_BACKOFF = 300000; // 5 minutes max backoff
    let interval = BASE_INTERVAL;
    let timer = null;
    let lastData = { in: {{ $pxBw['in'] }}, out: {{ $pxBw['out'] }}, poll_time: {{ $pxBw['poll_time'] }}, stale: {{ $pxBw['stale'] ? 'true' : 'false' }} };
    let backoffMultiplier = 1;

    function fmt(bps) {
        if (bps >= 1e9) return (bps / 1e9).toFixed(2) + ' Gbps';
        if (bps >= 1e6) return (bps / 1e6).toFixed(1) + ' Mbps';
        if (bps >= 1e3) return (bps / 1e3).toFixed(0) + ' Kbps';
        return Math.round(bps) + ' bps';
    }

    function updateDom(data) {
        inEl.textContent = '↓ ' + fmt(data.in);
        outEl.textContent = '↑ ' + fmt(data.out);
        if (data.stale) {
            inEl.classList.add('px-stale');
            outEl.classList.add('px-stale');
            // Ensure stale label exists
            let staleLabel = document.querySelector('.px-stale-label');
            if (! staleLabel) {
                staleLabel = document.createElement('div');
                staleLabel.className = 'px-sum-sub px-stale px-stale-label';
                staleLabel.textContent = 'Data lama (>15 menit)';
                outEl.parentNode.insertBefore(staleLabel, outEl.nextSibling);
            }
        } else {
            inEl.classList.remove('px-stale');
            outEl.classList.remove('px-stale');
            const staleLabel = document.querySelector('.px-stale-label');
            if (staleLabel) staleLabel.remove();
        }
        lastData = data;
    }

    async function fetchData() {
        try {
            const resp = await fetch('{{ url('bandwidth-summary/data') }}', {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (! resp.ok) throw new Error('HTTP ' + resp.status);
            const data = await resp.json();
            // Backoff reset on success
            backoffMultiplier = 1;
            interval = BASE_INTERVAL;
            updateDom(data);
        } catch (e) {
            // Exponential backoff on failure
            backoffMultiplier = Math.min(backoffMultiplier * 2, MAX_BACKOFF / BASE_INTERVAL);
            interval = Math.min(BASE_INTERVAL * backoffMultiplier, MAX_BACKOFF);
            // Show stale indicator using last known data
            updateDom({ ...lastData, stale: true });
            console.warn('[Bandwidth] Poll failed:', e.message, 'Next try in', interval / 1000, 's');
        }
        schedule();
    }

    function schedule() {
        if (timer) clearTimeout(timer);
        timer = setTimeout(fetchData, interval);
    }

    function onVisibilityChange() {
        if (document.visibilityState === 'hidden') {
            if (timer) { clearTimeout(timer); timer = null; }
        } else {
            // Tab became visible: fetch immediately then resume
            fetchData();
        }
    }

    document.addEventListener('visibilitychange', onVisibilityChange);
    // Start polling
    schedule();
})();
</script>