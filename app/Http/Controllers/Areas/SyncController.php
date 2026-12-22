<?php

namespace App\Http\Controllers\Areas;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SyncController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(
            DB::table('areas')
            ->orderBy('id')
            ->get()
        );
    }
}
