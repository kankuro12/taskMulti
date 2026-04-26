<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class PwaController extends Controller
{
    public function manifest(): JsonResponse
    {
        return response()->json([
            'name' => config('app.name'),
            'short_name' => 'Tasks',
            'start_url' => route('dashboard'),
            'display' => 'standalone',
            'background_color' => '#f5f1e8',
            'theme_color' => '#143642',
            'icons' => [],
        ])->header('Content-Type', 'application/manifest+json');
    }

    public function offline(): View
    {
        return view('pwa.offline');
    }
}
