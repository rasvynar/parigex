<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

class UnifiClientsController extends Controller
{
    private const DATA_FILE = '/data/unifi_clients.json';

    public function index(): View
    {
        return view('unifi-clients');
    }

    public function data(): JsonResponse
    {
        $empty = ['updated' => null, 'aps' => [], 'clients' => []];

        if (! is_readable(self::DATA_FILE)) {
            return response()->json($empty + ['error' => 'data file not found']);
        }

        $json = json_decode((string) file_get_contents(self::DATA_FILE), true);

        return response()->json($json ?: $empty + ['error' => 'invalid json']);
    }
}
