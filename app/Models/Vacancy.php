<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Vacancy extends Model
{
    use HasFactory;
    // Явное название таблицы
    protected $table = 'vacancies';
    // Снять защиту массового заполнения модели
    protected $guarded = false;

    // Общий блок построителя для индексации Elasticsearch
    public function scopeForIndexing(Builder $query): Builder
    {
        return $query
            ->leftJoin('employers', 'employers.id', 'vacancies.employer_id')
            ->leftJoin('areas', 'areas.id', 'vacancies.area_id')
            ->select(
                // № вакансии
                'vacancies.id',

                // * "in" - фильтр по значению
                // Id работодателя
                'vacancies.employer_id',
                // Id региона
                'vacancies.area_id',
                // Валюта
                'vacancies.salary_currency',
                // В архиве
                'vacancies.archived',
                // Id страны
                'areas.country_id as countryId',

                // * "like" - фильтр по шаблону
                // Название вакансии
                'vacancies.name',
                // Описание вакансии
                'vacancies.description',
                // Название работодателя
                'employers.name as employerName',

                // * "from" - фильтр "От"
                // ЗП от
                'vacancies.salary_from',

                // * "to" - фильтр "До"
                // ЗП до
                'vacancies.salary_to',

                // * "date" - фильтр по дате
                // Опубликовано
                'vacancies.published_at',
                // Создано
                'vacancies.created_at',
                // Обновлено
                'vacancies.updated_at',
            );
    }

    // Мутатор для обрезки description
    public function setDescriptionAttribute($value)
    {
        $this->attributes['description'] = mb_substr($value, 0, 100);
    }

    // Работодатель
    public function employer(): BelongsTo
    {
        // Связь вакансий с работодателем - принадлежит одному (обратная связь "Один ко многим")
        return $this->belongsTo(Employer::class, 'employer_id', 'id');
    }

    // Регион
    public function area(): BelongsTo
    {
        // Связь вакансий с регионом - принадлежит одному (обратная связь "Один ко многим")
        return $this->belongsTo(Area::class, 'area_id', 'id');
    }

}
