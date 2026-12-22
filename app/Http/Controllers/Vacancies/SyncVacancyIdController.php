<?php

namespace App\Http\Controllers\Vacancies;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SyncVacancyIdController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $counter = DB::table('counters')
            ->where('name', 'vacancyId')
            ->first(['value', 'limit']);

        if ($counter === null) {
            return response()->json(['message' => 'Vacancy counter not found'], 404);
        }

        return response()->json($counter);
    }
}
