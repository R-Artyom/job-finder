<?php

namespace App\Console\Commands\Areas;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use UnexpectedValueException;

class SyncCommand extends Command
{
    protected $signature = 'sync-areas:run';

    protected $description = 'Синхронизация регионов из job-finder-parser';

    public function handle(): int
    {
        $url = config('services.sync.url');
        $token = config('services.sync.token');

        if (blank($url) || blank($token)) {
            $this->error('Для синхронизации регионов укажите SYNC_URL и SYNC_TOKEN.');

            return self::FAILURE;
        }

        $response = Http::baseUrl($url)
            ->withToken($token)
            ->acceptJson()
            ->withoutRedirecting()
            ->connectTimeout(10)
            ->timeout(90)
            ->get(config('services.sync.endpoints.regions'));

        if (!$response->ok()) {
            $this->error("Не удалось получить регионы из job-finder-parser (HTTP {$response->status()}).");

            return self::FAILURE;
        }

        $areas = $this->prepareAreas($response->json());

        DB::transaction(function () use ($areas) {
            foreach (array_chunk($areas, 500) as $chunk) {
                DB::table('areas')->upsert($chunk, ['id'], [
                    'parent_id', 'country_id', 'name', 'utc_offset', 'updated_at',
                ]);
            }
        });

        $this->info('Синхронизировано регионов: ' . count($areas));

        return self::SUCCESS;
    }

    private function prepareAreas(mixed $rows): array
    {
        if (!is_array($rows) || !array_is_list($rows) || !$rows) {
            throw new UnexpectedValueException('Ожидался непустой список регионов.');
        }

        $children = [];
        $ids = [];
        foreach ($rows as $row) {
            $area = Validator::make((array) $row, [
                'id' => 'required|integer|min:1',
                'parent_id' => 'present|nullable|integer|min:1',
                'country_id' => 'present|nullable|integer|min:1',
                'name' => 'required|string|max:100',
                'utc_offset' => 'present|nullable|string|max:6',
                'created_at' => 'present|nullable|date_format:Y-m-d H:i:s',
                'updated_at' => 'present|nullable|date_format:Y-m-d H:i:s',
            ])->validate();

            if (isset($ids[$area['id']])) {
                throw new UnexpectedValueException("Повторяется ID региона {$area['id']}.");
            }

            $ids[$area['id']] = true;
            $children[$area['parent_id']][] = $area;
        }

        // API сортирует по ID. Для внешних ключей сначала нужны страны и родители.
        $areas = $children[null] ?? [];
        for ($i = 0; $i < count($areas); $i++) {
            foreach ($children[$areas[$i]['id']] ?? [] as $child) {
                $areas[] = $child;
            }
        }

        if (count($areas) !== count($rows)) {
            throw new UnexpectedValueException('В дереве регионов есть цикл или отсутствует родитель.');
        }

        return $areas;
    }
}
