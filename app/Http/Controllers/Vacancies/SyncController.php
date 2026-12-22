<?php

namespace App\Http\Controllers\Vacancies;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SyncController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'from_id' => 'required|integer|min:0',
            'limit' => 'integer|between:1,1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $params = $validator->validated();
        $vacancies = DB::table('vacancies')
            ->where('id', '>=', (int) $params['from_id'])
            ->orderBy('id')
            ->limit($params['limit'] ?? 1000)
            ->get();

        $employerIds = $vacancies
            ->pluck('employer_id')
            ->whereNotNull()
            ->unique();
        $employers = $employerIds->isEmpty() ? [] : DB::table('employers')
            ->whereIn('id', $employerIds)
            ->orderBy('id')
            ->get();

        return response()->json([
            'vacancies' => $vacancies,
            'employers' => $employers
        ]);
    }
}
