<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BandwidthSummaryController extends Controller
{
    /** Stale threshold in seconds (15 minutes) */
    private const STALE_SECONDS = 900;

    /**
     * Single source of truth for bandwidth card computation.
     * Used by both the initial blade render and the JSON endpoint.
     */
    public static function computeForUser(User $user): array
    {
        $portIds = array_filter((array) \App\Facades\LibrenmsConfig::get('parigex.bandwidth_port_ids', []));

        if (! $portIds) {
            return ['in' => 0, 'out' => 0, 'poll_time' => 0, 'stale' => true];
        }

        $ports = \App\Models\Port::hasAccess($user)
            ->whereIn('ports.port_id', $portIds)
            ->get(['ports.ifInOctets_rate', 'ports.ifOutOctets_rate', 'ports.poll_time']);

        $in = (int) $ports->sum('ifInOctets_rate') * 8;
        $out = (int) $ports->sum('ifOutOctets_rate') * 8;
        $pollTime = (int) ($ports->max('poll_time') ?? 0);
        $stale = ($pollTime > 0) ? (time() - $pollTime > self::STALE_SECONDS) : true;

        return [
            'in' => $in,
            'out' => $out,
            'poll_time' => $pollTime,
            'stale' => $stale,
        ];
    }

    /**
     * JSON endpoint for browser polling.
     * GET /bandwidth-summary/data
     */
    public function data(Request $request): JsonResponse
    {
        return response()->json(self::computeForUser($request->user()));
    }
}