<?php

namespace App\Console\Commands\Elastic;

use App\Elastic\Index;
use App\Elastic\Services\VacancyIndexer;
use App\Models\Counter;
use App\Models\Vacancy;
use Illuminate\Console\Command;
use Throwable;

class SyncMissingVacancies extends Command
{
    // Название команды
    protected $signature = 'elastic:sync-missing-vacancies';
    // Описание команды
    protected $description = 'Индексация всех вакансий от elasticVacancyId до vacancyId в Elasticsearch';

    // Максимальное количество вакансий в одном Bulk-запросе
    private const BATCH_SIZE = 2000;

    public function handle(VacancyIndexer $indexer): int
    {
        // Получение обоих счётчиков на момент запуска команды
        $counters = Counter::query()
            ->whereIn('name', ['vacancyId', 'elasticVacancyId'])
            ->get()
            ->keyBy('name');

        foreach (['vacancyId', 'elasticVacancyId'] as $name) {
            if (!$counters->has($name)) {
                $this->error("В таблице counters отсутствует счётчик $name.");
                return self::FAILURE;
            }
        }

        $counter = $counters->get('elasticVacancyId');
        $vacancyId = (int) $counters->get('vacancyId')->value;
        if ($counter->value >= $vacancyId) {
            $this->info('Нет новых вакансий для индексации.');
            return self::SUCCESS;
        }

        // При нажатии Ctrl+C завершаем текущую партию и сохраняем прогресс
        $shouldStop = false;
        $this->trap(fn () => [SIGINT, SIGTERM], function () use (&$shouldStop) {
            $shouldStop = true;
            $this->warn('Ожидаем завершения текущей партии...');
        });

        $count = 0;
        $this->info("Индексация вакансий с ID {$counter->value} по ID " . ($vacancyId - 1) . " включительно.");

        while ($counter->value < $vacancyId && !$shouldStop) {
            // Получение следующей партии вакансий для индексации
            $vacancies = Vacancy::query()->forIndexing()
                ->where('vacancies.id', '>=', $counter->value)
                ->where('vacancies.id', '<', $vacancyId)
                ->orderBy('vacancies.id')
                ->limit(self::BATCH_SIZE)
                ->get();

            try {
                $indexer->bulkIndex($vacancies, Index::VACANCIES);
            } catch (Throwable $e) {
                report($e);
                $this->error($e->getMessage());
                $this->warn("Повторите запуск для продолжения с ID {$counter->value}.");
                return self::FAILURE;
            }

            // При неполной или пустой выборке до локального счётчика остались только пропуски
            $counter->value = $vacancies->count() === self::BATCH_SIZE
                ? $vacancies->last()->id + 1
                : $vacancyId;
            $counter->save();

            $count += $vacancies->count();
            $this->info("Проиндексировано вакансий: $count. Следующий ID: {$counter->value}.");
        }

        if ($counter->value < $vacancyId) {
            $this->warn('Индексация остановлена. Для продолжения запустите команду повторно.');
            return self::SUCCESS;
        }

        $this->info("Индексация завершена. Всего проиндексировано вакансий: $count.");
        return self::SUCCESS;
    }
}
