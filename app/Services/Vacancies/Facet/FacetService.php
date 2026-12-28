<?php

namespace App\Services\Vacancies\Facet;

use App\Services\Vacancies\Query\QueryBuilder;
use Illuminate\Support\Facades\Cache;

class FacetService
{
    private const FACETS = [
        // TODO фасеты работодателя временно отключены, чтобы не грузить страницу миллионами значений
        //'employerId' => 'employer_id',
        'areaId' => 'area_id',
        'countryId' => 'country_id',
        'salaryCurrency' => 'salary_currency',
        'archived' => 'archived',
    ];

    public function __construct(
        private CompositeAggregationLoader $loader,
        private QueryBuilder $queryBuilder,
    ) {}

    public function load(array $filters): array
    {
        // Без фильтров набор вариантов не зависит от запроса, поэтому кэшируем сразу все фасеты одним значением
        // Cache::remember вернёт готовое значение, если оно есть, иначе выполнит loadFacets() и сохранит результат
        // Срок в один день ограничивает время, в течение которого новые вакансии могут не отражаться в filterOptions
        if ($filters === []) {
            return Cache::remember(
                'vacancies:facets:unfiltered:v1',
                now()->addDay(),
                fn () => $this->loadFacets($filters),
            );
        }

        return $this->loadFacets($filters);
    }

    private function loadFacets(array $filters): array
    {
        $result = [];

        // При фильтрованном запросе отдельный фасет может не зависеть от части фильтров
        // Сохраняем общий кэш, чтобы при таком случае можно было использовать уже вычисленный фасет без фильтров
        $unfilteredFacets = Cache::get('vacancies:facets:unfiltered:v1');

        foreach (self::FACETS as $facet => $field) {
            // Фасет не должен ограничивать сам себя: например, список регионов строится без выбранного areaId
            // Остальные фильтры оставляем, чтобы варианты соответствовали текущему поиску
            $facetFilters = $filters;
            unset($facetFilters[$facet]);

            $query = $this->queryBuilder->build($facetFilters);

            // Один и тот же фасет с одинаковыми влияющими фильтрами получает одинаковый ключ
            // Вместо длинного массива фильтров в ключ записываем короткий MD5-хэш; это форматирование ключа, не шифрование
            $cacheKey = 'vacancies:facet:v1:' . $field . ':' . md5(serialize($facetFilters));

            // Если cache hit (нужное значение найдено в кэше и ещё не устарело) - Elasticsearch не вызывается
            // Если cache miss (значения в кэше нет или срок хранения истёк) - результат загрузки сохранится на сутки
            $result[$facet] = Cache::remember(
                $cacheKey,
                now()->addDay(),
                function () use ($facet, $field, $facetFilters, $query, $unfilteredFacets) {
                    // Если после исключения текущего фасета фильтров не осталось,
                    // используем общий набор без фильтров, если он уже был собран
                    if ($facetFilters === [] && isset($unfilteredFacets[$facet])) {
                        return $unfilteredFacets[$facet];
                    }

                    // В остальных случаях строим фасет по оставшимся фильтрам через Elasticsearch
                    return $this->loader->load(
                        field: $field,
                        query: $query,
                    );
                },
            );
        }

        return $result;
    }
}
