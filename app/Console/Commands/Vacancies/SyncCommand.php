<?php

namespace App\Console\Commands\Vacancies;

use App\Models\Counter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use UnexpectedValueException;

class SyncCommand extends Command
{
    // Максимальное количество запрашиваемых вакансий за один запуск
    private const BATCH_SIZE = 1000;
    // Название команды
    protected $signature = 'sync-vacancies:run';
    // Описание команды
    protected $description = 'Синхронизация вакансий и работодателей из job-finder-parser';

    public function handle(): int
    {
        $url = config('services.sync.url');
        $token = config('services.sync.token');
        if (blank($url) || blank($token)) {
            $this->error('Для синхронизации вакансий укажите SYNC_URL и SYNC_TOKEN.');

            return self::FAILURE;
        }

        $client = Http::baseUrl($url)
            ->withToken($token)
            ->acceptJson()
            ->withoutRedirecting()
            ->connectTimeout(10)
            ->timeout(90);

        $response = $client->get(config('services.sync.endpoints.vacancy_counter'));
        if (!$response->ok()) {
            $this->error("Не удалось получить счётчик вакансий (HTTP {$response->status()}).");
            return self::FAILURE;
        }

        $remote = Validator::make((array) $response->json(), [
            // ID следующей вакансии, которую должен проверить парсер
            'value' => 'required|integer|min:0',
            // Максимальный ID, до которого парсер может продолжать сбор
            'limit' => 'required|integer|min:0',
        ])->validate();

        // Получение локального счётчика
        $counter = Counter::query()
            ->firstWhere('name', 'vacancyId');
        // Значение локального счетчтка вакансий
        $fromId = (int) ($counter->value ?? 1);
        // Значение счетчика вакансий парсера
        $nextId = (int) $remote['value'];
        // Значение лимита счетчика вакансий парсера
        $limit = (int) $remote['limit'];

        // Локальный счётчик опережает счётчик парсера
        // ИЛИ
        // Значения счётчиков совпадают И
        // Локальный счётчик существует И
        // Лимиты совпадают
        if ($fromId > $nextId || ($fromId === $nextId && $counter && (int) $counter->limit === $limit)) {
            return self::SUCCESS;
        }

        // Получение вакансий и работодателей парсера
        $vacancies = [];
        $employers = [];
        if ($fromId < $nextId) {
            $response = $client->get(config('services.sync.endpoints.vacancies'), [
                'from_id' => $fromId,
                'limit' => self::BATCH_SIZE,
            ]);
            if (!$response->ok()) {
                $this->error("Не удалось получить вакансии (HTTP {$response->status()}).");
                return self::FAILURE;
            }

            [$vacancies, $employers] = $this->prepareBatch($response->json(), $fromId);

            // При неполной выборке парсер уже проверил все пропуски до своего счётчика
            if (count($vacancies) === self::BATCH_SIZE) {
                $nextId = min($nextId, end($vacancies)['id'] + 1);
            }
        }

        DB::transaction(function () use ($fromId, $nextId, $limit, $vacancies, $employers) {
            $counter = Counter::query()
                ->lockForUpdate()
                ->firstOrNew(['name' => 'vacancyId']);
            // За время HTTP-запроса другой запуск мог уже сохранить эту партию
            if ((int) ($counter->value ?? 1) !== $fromId) {
                return;
            }

            if ($employers) {
                $existing = DB::table('employers')
                    ->whereIn('id', array_keys($employers))
                    ->pluck('id', 'id');
                DB::table('employers')
                    ->insert(array_diff_key($employers, $existing->all()));
            }
            if ($vacancies) {
                DB::table('vacancies')
                    ->upsert($vacancies, ['id']);

                // Начинаем индексацию с первой новой партии, сохраняя позицию до сдвига vacancyId.
                Counter::query()->firstOrCreate(
                    ['name' => 'elasticVacancyId'],
                    ['value' => $fromId]
                );
            }

            $counter->value = $nextId;
            $counter->limit = $limit;
            $counter->save();
        });

        $this->info('Получено вакансий: ' . count($vacancies));

        return self::SUCCESS;
    }

    /**
     * Подготовка к записи в базу полученных по API данных о работодателях и вакансиях
     */
    private function prepareBatch(mixed $data, int $fromId): array
    {
        // Проверяем, что оба массива:
        // - присутствуют в ответе
        // - являются последовательными списками
        // - содержат не более 1000 записей
        // Пустые массивы разрешены, поскольку в определённом диапазоне ID вакансии могут отсутствовать
        foreach (['vacancies', 'employers'] as $key) {
            if (!is_array($data[$key] ?? null) || !array_is_list($data[$key]) || count($data[$key]) > self::BATCH_SIZE) {
                throw new UnexpectedValueException("Некорректный список {$key} в ответе парсера.");
            }
        }

        // Проверенные вакансии
        $vacancies = [];
        // Уникальные идентификаторы работодателей полученных вакансий
        $employerIds = [];
        // ID предыдущей обработанной вакансии
        $previousId = $fromId - 1;
        foreach ($data['vacancies'] as $row) {
            // Валидация вакансии
            $vacancy = Validator::make((array) $row, [
                'id' => 'required|integer|min:1',
                'name' => 'present|nullable|string|max:255',
                'area_id' => 'present|nullable|integer|min:0',
                'description' => 'present|nullable|string|max:100',
                'employer_id' => 'present|nullable|integer|min:1',
                'salary_from' => 'present|nullable|integer|min:0',
                'salary_to' => 'present|nullable|integer|min:0',
                'salary_currency' => 'present|nullable|string|max:20',
                'archived' => 'present|nullable|boolean',
                'published_at' => 'present|nullable|date_format:Y-m-d H:i:s',
                'created_at' => 'present|nullable|date_format:Y-m-d H:i:s',
                'updated_at' => 'present|nullable|date_format:Y-m-d H:i:s',
            ])->validate();

            // Проверяем, что ID каждой следующей вакансии строго больше предыдущего
            if ($vacancy['id'] <= $previousId) {
                throw new UnexpectedValueException('Нарушен порядок ID вакансий в ответе парсера.');
            }
            // Формирование списка работодателей
            $previousId = $vacancy['id'];
            $vacancies[] = $vacancy;
            if ($vacancy['employer_id'] !== null) {
                $employerIds[$vacancy['employer_id']] = true;
            }
        }

        // Валидация работодателей
        $employers = [];
        foreach ($data['employers'] as $row) {
            $employer = Validator::make((array) $row, [
                'id' => 'required|integer|min:1',
                'name' => 'present|nullable|string|max:255',
                'area_id' => 'present|nullable|integer|min:0',
                'site_url' => 'present|nullable|string|max:255',
                'logo_path' => 'present|nullable|string|max:255',
                'created_at' => 'present|nullable|date_format:Y-m-d H:i:s',
                'updated_at' => 'present|nullable|date_format:Y-m-d H:i:s',
            ])->validate();

            if (isset($employerIds[$employer['id']])) {
                $employers[$employer['id']] = $employer;
            }
        }

        return [$vacancies, $employers];
    }
}
