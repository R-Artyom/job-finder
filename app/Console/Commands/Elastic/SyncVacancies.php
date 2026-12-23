<?php

namespace App\Console\Commands\Elastic;

use App\Elastic\Index;
use App\Elastic\Services\VacancyIndexer;
use App\Models\Counter;
use App\Models\Vacancy;
use Illuminate\Console\Command;
use Throwable;

class SyncVacancies extends Command
{
    // Название команды
    protected $signature = 'elastic:sync-vacancies';
    // Описание команды
    protected $description = 'Индексация новых вакансий в Elasticsearch';

    // Максимальное количество индексируемых вакансий за один запуск
    private const BATCH_SIZE = 2000;

    public function handle(VacancyIndexer $indexer): int
    {
        // Получение счётчика индексации вакансий в Elasticsearch
        $counter = Counter::query()->firstWhere('name', 'elasticVacancyId');
        if (!$counter) {
            // Счётчик появится при первой синхронизации новых вакансий
            return self::SUCCESS;
        }

        // Значение локального счётчика вакансий
        $vacancyId = (int) Counter::query()
            ->where('name', 'vacancyId')
            ->value('value');

        // Счётчик индексации опережает локальный счётчик вакансий
        // ИЛИ
        // Значения счётчиков совпадают
        if ($counter->value >= $vacancyId) {
            return self::SUCCESS;
        }

        // Получение новых вакансий для индексации
        $vacancies = Vacancy::query()->forIndexing()
            // ID, с которого нужно продолжить индексацию
            ->where('vacancies.id', '>=', $counter->value)
            // vacancyId - следующий ID для синхронизации, поэтому его не включаем в выборку
            ->where('vacancies.id', '<', $vacancyId)
            ->orderBy('vacancies.id')
            ->limit(self::BATCH_SIZE)
            ->get();

        // Индексация вакансий в Elasticsearch через Bulk API
        if ($vacancies->isNotEmpty()) {
            try {
                $indexer->bulkIndex($vacancies, Index::VACANCIES);
            } catch (Throwable $e) {
                // При ошибке оставляем счётчик без изменений для повторной индексации этой партии
                report($e);
                $this->error($e->getMessage());
                return self::FAILURE;
            }
        }

        // При полной выборке продолжаем с ID последней проиндексированной вакансии плюс один
        // При неполной или пустой выборке до локального счётчика остались только пропуски
        $counter->value = $vacancies->count() === self::BATCH_SIZE
            ? $vacancies->last()->id + 1
            : $vacancyId;
        $counter->save();

        return self::SUCCESS;
    }
}
