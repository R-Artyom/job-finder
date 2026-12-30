<template>
    <div class="p-6">
        <!-- Спиннер -->
        <div v-if="loading" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
            <div class="flex items-center gap-3 bg-white px-6 py-4 rounded shadow">
                <svg class="animate-spin h-5 w-5 text-orange-700" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/>
                </svg>
                <span class="font-semibold">Загрузка...</span>
            </div>
        </div>

        <!-- Счётчики вакансий -->
        <div v-if="filteredElementsCount !== null || lastElementId" class="fixed top-4 right-4 z-40 flex flex-wrap justify-end gap-2">
            <!-- Показано вакансий из подходящих -->
            <div
                v-if="filteredElementsCount !== null"
                :title="`Загружено ${vacancies.length} из ${filteredElementsCount} вакансий, подходящих под текущий поиск`"
                class="bg-white/90 backdrop-blur border border-orange-700 rounded-lg px-4 py-2 shadow text-sm text-gray-700 flex items-center gap-2"
            >
                <span class="text-gray-400">Показано</span>
                <span class="font-semibold text-orange-700">{{ vacancies.length.toLocaleString('ru-RU') }}</span>
                <span class="text-gray-400">из</span>
                <span class="font-semibold text-orange-700">{{ filteredElementsCount.toLocaleString('ru-RU') }}</span>
            </div>

            <!-- № последней вакансии -->
            <div
                v-if="lastElementId"
                title="Максимальный ID вакансии в базе"
                class="bg-white/90 backdrop-blur border border-orange-700 rounded-lg px-4 py-2 shadow text-sm text-gray-700 flex items-center gap-2"
            >
                <span class="text-gray-400">№ последней вакансии:</span>
                <span class="font-semibold text-orange-700">
                    <a
                        :href="`https://hh.ru/vacancy/${lastElementId}`"
                        target="_blank"
                        class="hover:underline"
                        title="Открыть вакансию на hh.ru"
                    >
                        {{ lastElementId.toLocaleString('ru-RU') }}
                    </a>
                </span>
            </div>
        </div>

        <h1 class="mb-4">
            <template v-if="pageHeading.label">
                <span class="mb-1 block text-xs font-semibold uppercase tracking-wider text-gray-500">
                    {{ pageHeading.label }}
                </span>
                <span class="block text-2xl font-bold leading-tight text-gray-900">
                    {{ pageHeading.name }}
                </span>
            </template>
            <span v-else class="block text-2xl font-bold leading-tight text-gray-900">
                {{ pageHeading.name }}
            </span>
        </h1>

        <!-- Поиск запускается только при вставке ссылки hh.ru -->
        <div class="mb-4 flex flex-wrap items-center gap-3 text-sm">
            <div class="flex w-full flex-col justify-between gap-2 sm:flex-row">
                <input
                    v-model="hhLink"
                    type="text"
                    inputmode="url"
                    aria-label="Ссылка на вакансию или работодателя hh.ru"
                    placeholder="Вставьте ссылку на вакансию или работодателя hh.ru"
                    class="min-w-0 flex-1 rounded-none border border-gray-400 px-3 py-2 focus:border-orange-700 focus:outline-none sm:max-w-[500px]"
                    @input="hhLinkError = false"
                    @paste.prevent="openHhLink"
                />
                <button v-if="hasAppliedFilters" type="button" class="inline-flex items-center justify-center gap-2 rounded-none bg-orange-700 px-4 py-2 font-semibold text-white hover:bg-orange-800" @click="resetFilters">
                    <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 16 16" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <path d="M3 3l10 10M13 3L3 13"/>
                    </svg>
                    Сбросить фильтры
                </button>
            </div>
            <p v-if="hhLinkError" role="alert" class="w-full text-red-600">
                Проверьте ссылку. Подойдут ссылки вида hh.ru/vacancy/123 или hh.ru/employer/123.
            </p>
        </div>

        <table class="min-w-full border border-gray-400 border-collapse text-sm">
            <thead class="bg-gray-100">
                <tr class="whitespace-nowrap">
                    <th class="border border-gray-400 px-1 py-2 w-16" :aria-sort="sortAriaSort('id')">
                        <button type="button" class="inline-flex items-center justify-center gap-1 cursor-pointer select-none" :aria-label="sortAriaLabel('id', 'номеру вакансии')" @click="toggleSort('id')">
                            №
                            <!-- Иконки сортировки имеют одинаковые габариты, меняются цвет, стрелка и порядок полосок -->
                            <svg aria-hidden="true" class="h-4 w-4 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" :class="sortIconClass('id')">
                                <path v-if="sortDirection('id') === 'desc'" d="M9.5 2.5h5M9.5 6.2h3.5M9.5 9.8h2M9.5 13.5h1" />
                                <path v-else d="M9.5 2.5h1M9.5 6.2h2M9.5 9.8h3.5M9.5 13.5h5" />
                                <path v-if="sortDirection('id') === 'asc'" d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5" />
                                <path v-else-if="sortDirection('id') === 'desc'" d="M3.5 2.5v11m0 0L1 11M3.5 13.5L6 11" />
                                <path v-else d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5M3.5 13.5L1 11M3.5 13.5L6 11" />
                            </svg>
                        </button>
                    </th>
                    <th class="border border-gray-400 px-1 py-2 w-70" :aria-sort="sortAriaSort('name')">
                        <button type="button" class="inline-flex items-center justify-center gap-1 cursor-pointer select-none" :aria-label="sortAriaLabel('name', 'названию вакансии')" @click="toggleSort('name')">
                            Название
                            <svg aria-hidden="true" class="h-4 w-4 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" :class="sortIconClass('name')">
                                <path v-if="sortDirection('name') === 'desc'" d="M9.5 2.5h5M9.5 6.2h3.5M9.5 9.8h2M9.5 13.5h1" />
                                <path v-else d="M9.5 2.5h1M9.5 6.2h2M9.5 9.8h3.5M9.5 13.5h5" />
                                <path v-if="sortDirection('name') === 'asc'" d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5" />
                                <path v-else-if="sortDirection('name') === 'desc'" d="M3.5 2.5v11m0 0L1 11M3.5 13.5L6 11" />
                                <path v-else d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5M3.5 13.5L1 11M3.5 13.5L6 11" />
                            </svg>
                        </button>
                    </th>
                    <th class="border border-gray-400 px-1 py-2 w-56" :aria-sort="sortAriaSort('employerName')">
                        <button type="button" class="inline-flex items-center justify-center gap-1 cursor-pointer select-none" :aria-label="sortAriaLabel('employerName', 'работодателю')" @click="toggleSort('employerName')">
                            Работодатель
                            <svg aria-hidden="true" class="h-4 w-4 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" :class="sortIconClass('employerName')">
                                <path v-if="sortDirection('employerName') === 'desc'" d="M9.5 2.5h5M9.5 6.2h3.5M9.5 9.8h2M9.5 13.5h1" />
                                <path v-else d="M9.5 2.5h1M9.5 6.2h2M9.5 9.8h3.5M9.5 13.5h5" />
                                <path v-if="sortDirection('employerName') === 'asc'" d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5" />
                                <path v-else-if="sortDirection('employerName') === 'desc'" d="M3.5 2.5v11m0 0L1 11M3.5 13.5L6 11" />
                                <path v-else d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5M3.5 13.5L1 11M3.5 13.5L6 11" />
                            </svg>
                        </button>
                    </th>
                    <th class="border border-gray-400 px-1 py-2 w-56">Сайт</th>
                    <th class="border border-gray-400 px-1 py-2 w-26">Регион</th>
                    <th class="border border-gray-400 px-1 py-2 w-26">Страна</th>
                    <th class="border border-gray-400 px-1 py-2 w-72">Описание</th>
                    <th class="border border-gray-400 px-1 py-2 w-18" :aria-sort="sortAriaSort('salaryFrom')">
                        <button type="button" class="inline-flex items-center justify-center gap-1 cursor-pointer select-none" :aria-label="sortAriaLabel('salaryFrom', 'зарплате от')" @click="toggleSort('salaryFrom')">
                            ЗП от
                            <svg aria-hidden="true" class="h-4 w-4 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" :class="sortIconClass('salaryFrom')">
                                <path v-if="sortDirection('salaryFrom') === 'desc'" d="M9.5 2.5h5M9.5 6.2h3.5M9.5 9.8h2M9.5 13.5h1" />
                                <path v-else d="M9.5 2.5h1M9.5 6.2h2M9.5 9.8h3.5M9.5 13.5h5" />
                                <path v-if="sortDirection('salaryFrom') === 'asc'" d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5" />
                                <path v-else-if="sortDirection('salaryFrom') === 'desc'" d="M3.5 2.5v11m0 0L1 11M3.5 13.5L6 11" />
                                <path v-else d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5M3.5 13.5L1 11M3.5 13.5L6 11" />
                            </svg>
                        </button>
                    </th>
                    <th class="border border-gray-400 px-1 py-2 w-18" :aria-sort="sortAriaSort('salaryTo')">
                        <button type="button" class="inline-flex items-center justify-center gap-1 cursor-pointer select-none" :aria-label="sortAriaLabel('salaryTo', 'зарплате до')" @click="toggleSort('salaryTo')">
                            ЗП до
                            <svg aria-hidden="true" class="h-4 w-4 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" :class="sortIconClass('salaryTo')">
                                <path v-if="sortDirection('salaryTo') === 'desc'" d="M9.5 2.5h5M9.5 6.2h3.5M9.5 9.8h2M9.5 13.5h1" />
                                <path v-else d="M9.5 2.5h1M9.5 6.2h2M9.5 9.8h3.5M9.5 13.5h5" />
                                <path v-if="sortDirection('salaryTo') === 'asc'" d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5" />
                                <path v-else-if="sortDirection('salaryTo') === 'desc'" d="M3.5 2.5v11m0 0L1 11M3.5 13.5L6 11" />
                                <path v-else d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5M3.5 13.5L1 11M3.5 13.5L6 11" />
                            </svg>
                        </button>
                    </th>
                    <th class="border border-gray-400 px-1 py-2 w-18">Валюта</th>
                    <th class="border border-gray-400 px-1 py-2 w-22">В архиве</th>
                    <th class="border border-gray-400 px-1 py-2 w-32" :aria-sort="sortAriaSort('publishedAt')">
                        <button type="button" class="inline-flex items-center justify-center gap-1 cursor-pointer select-none" :aria-label="sortAriaLabel('publishedAt', 'дате публикации')" @click="toggleSort('publishedAt')">
                            Опубликовано
                            <svg aria-hidden="true" class="h-4 w-4 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" :class="sortIconClass('publishedAt')">
                                <path v-if="sortDirection('publishedAt') === 'desc'" d="M9.5 2.5h5M9.5 6.2h3.5M9.5 9.8h2M9.5 13.5h1" />
                                <path v-else d="M9.5 2.5h1M9.5 6.2h2M9.5 9.8h3.5M9.5 13.5h5" />
                                <path v-if="sortDirection('publishedAt') === 'asc'" d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5" />
                                <path v-else-if="sortDirection('publishedAt') === 'desc'" d="M3.5 2.5v11m0 0L1 11M3.5 13.5L6 11" />
                                <path v-else d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5M3.5 13.5L1 11M3.5 13.5L6 11" />
                            </svg>
                        </button>
                    </th>
                    <th class="border border-gray-400 px-1 py-2 w-32" :aria-sort="sortAriaSort('createdAt')">
                        <button type="button" class="inline-flex items-center justify-center gap-1 cursor-pointer select-none" :aria-label="sortAriaLabel('createdAt', 'дате создания')" @click="toggleSort('createdAt')">
                            Создано
                            <svg aria-hidden="true" class="h-4 w-4 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" :class="sortIconClass('createdAt')">
                                <path v-if="sortDirection('createdAt') === 'desc'" d="M9.5 2.5h5M9.5 6.2h3.5M9.5 9.8h2M9.5 13.5h1" />
                                <path v-else d="M9.5 2.5h1M9.5 6.2h2M9.5 9.8h3.5M9.5 13.5h5" />
                                <path v-if="sortDirection('createdAt') === 'asc'" d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5" />
                                <path v-else-if="sortDirection('createdAt') === 'desc'" d="M3.5 2.5v11m0 0L1 11M3.5 13.5L6 11" />
                                <path v-else d="M3.5 13.5V2.5m0 0L1 5M3.5 2.5L6 5M3.5 13.5L1 11M3.5 13.5L6 11" />
                            </svg>
                        </button>
                    </th>
                </tr>
                <tr>
                    <td class="border border-gray-400 px-1 py-2"></td>
                    <td class="border border-gray-400 px-1 py-2">
                        <input
                            type="text"
                            v-model="nameFilter"
                            @keyup.enter="getVacancies(true)"
                            placeholder="Поиск по названию"
                            aria-label="Фильтр по названию"
                            class="w-full min-w-0 text-xs text-orange-700 placeholder-gray-400 bg-white border border-transparent focus:border-orange-700 focus:outline-none px-1 py-0.5"
                        />
                    </td>
                    <td class="border border-gray-400 px-1 py-2">
                        <div class="flex flex-col gap-1">
                            <input
                                type="text"
                                v-model="employerNameFilter"
                                @keyup.enter="getVacancies(true)"
                                placeholder="Поиск по работодателю"
                                aria-label="Фильтр по работодателю"
                                class="w-full min-w-0 text-xs text-orange-700 placeholder-gray-400 bg-white border border-transparent focus:border-orange-700 focus:outline-none px-1 py-0.5"
                            />
                            <FacetDropdown
                                v-if="hasFacet('employerId')"
                                v-model="selectedFilters.employerId"
                                :options="filterOptions.employerId"
                                :dictionary="employers"
                                placeholder="Работодатель"
                                @change="applyFilters"
                            />
                        </div>
                    </td>
                    <td class="border border-gray-400 px-1 py-2"></td>
                    <td class="border border-gray-400 px-1 py-2">
                        <FacetDropdown
                            v-if="hasFacet('areaId')"
                            v-model="selectedFilters.areaId"
                            wide
                            :options="filterOptions.areaId"
                            :dictionary="areas"
                            placeholder="Регион"
                            @change="applyFilters"
                        />
                    </td>
                    <td class="border border-gray-400 px-1 py-2">
                        <FacetDropdown
                            v-if="hasFacet('countryId')"
                            v-model="selectedFilters.countryId"
                            wide
                            :options="filterOptions.countryId"
                            :dictionary="countries"
                            placeholder="Страна"
                            @change="applyFilters"
                        />
                    </td>
                    <td class="border border-gray-400 px-1 py-2"></td>
                    <td class="border border-gray-400 px-1 py-2"></td>
                    <td class="border border-gray-400 px-1 py-2"></td>
                    <td class="border border-gray-400 px-1 py-2">
                        <FacetDropdown
                            v-if="hasFacet('salaryCurrency')"
                            v-model="selectedFilters.salaryCurrency"
                            wide
                            :options="filterOptions.salaryCurrency"
                            placeholder="Валюта"
                            @change="applyFilters"
                        />
                    </td>
                    <td class="border border-gray-400 px-1 py-2">
                        <FacetDropdown
                            v-if="hasFacet('archived')"
                            v-model="selectedFilters.archived"
                            wide
                            :options="filterOptions.archived"
                            :label-map="{ 0: 'Нет', 1: 'Да' }"
                            null-label="Нет"
                            placeholder="В архиве"
                            @change="applyFilters"
                        />
                    </td>
                    <td class="border border-gray-400 px-0.5 py-2">
                        <div class="flex flex-col gap-1">
                            <div class="flex gap-0.5">
                                <input type="date" v-model="publishedFromDate" :class="['min-w-0 text-xs bg-white border px-0 py-0.5 focus:outline-none flex-1', publishedFromDate ? 'text-orange-700' : 'text-gray-400', publishedDateError ? 'border-red-600 focus:border-red-600' : 'border-transparent focus:border-orange-700']" aria-label="Опубликовано с: дата" @change="onPublishedFromChange" />
                                <input type="time" v-model="publishedFromTime" :class="['min-w-0 text-xs bg-white border px-0 py-0.5 focus:outline-none w-16', publishedFromDate ? 'text-orange-700' : 'text-gray-400', publishedDateError ? 'border-red-600 focus:border-red-600' : 'border-transparent focus:border-orange-700']" aria-label="Опубликовано с: время" @change="onPublishedFromTimeChange" />
                            </div>
                            <div class="flex gap-0.5">
                                <input type="date" v-model="publishedToDate" :class="['min-w-0 text-xs bg-white border px-0 py-0.5 focus:outline-none flex-1', publishedToDate ? 'text-orange-700' : 'text-gray-400', publishedDateError ? 'border-red-600 focus:border-red-600' : 'border-transparent focus:border-orange-700']" aria-label="Опубликовано по: дата" @change="onPublishedToChange" />
                                <input type="time" v-model="publishedToTime" :class="['min-w-0 text-xs bg-white border px-0 py-0.5 focus:outline-none w-16', publishedToDate ? 'text-orange-700' : 'text-gray-400', publishedDateError ? 'border-red-600 focus:border-red-600' : 'border-transparent focus:border-orange-700']" aria-label="Опубликовано по: время" @change="onPublishedToTimeChange" />
                            </div>
                            <p v-if="publishedDateError" class="text-xs text-red-600 leading-tight">{{ publishedDateError }}</p>
                        </div>
                    </td>
                    <td class="border border-gray-400 px-0.5 py-2">
                        <div class="flex flex-col gap-1">
                            <div class="flex gap-0.5">
                                <input type="date" v-model="createdFromDate" :class="['min-w-0 text-xs bg-white border px-0 py-0.5 focus:outline-none flex-1', createdFromDate ? 'text-orange-700' : 'text-gray-400', createdDateError ? 'border-red-600 focus:border-red-600' : 'border-transparent focus:border-orange-700']" aria-label="Создано с: дата" @change="onCreatedFromChange" />
                                <input type="time" v-model="createdFromTime" :class="['min-w-0 text-xs bg-white border px-0 py-0.5 focus:outline-none w-16', createdFromDate ? 'text-orange-700' : 'text-gray-400', createdDateError ? 'border-red-600 focus:border-red-600' : 'border-transparent focus:border-orange-700']" aria-label="Создано с: время" @change="onCreatedFromTimeChange" />
                            </div>
                            <div class="flex gap-0.5">
                                <input type="date" v-model="createdToDate" :class="['min-w-0 text-xs bg-white border px-0 py-0.5 focus:outline-none flex-1', createdToDate ? 'text-orange-700' : 'text-gray-400', createdDateError ? 'border-red-600 focus:border-red-600' : 'border-transparent focus:border-orange-700']" aria-label="Создано по: дата" @change="onCreatedToChange" />
                                <input type="time" v-model="createdToTime" :class="['min-w-0 text-xs bg-white border px-0 py-0.5 focus:outline-none w-16', createdToDate ? 'text-orange-700' : 'text-gray-400', createdDateError ? 'border-red-600 focus:border-red-600' : 'border-transparent focus:border-orange-700']" aria-label="Создано по: время" @change="onCreatedToTimeChange" />
                            </div>
                            <p v-if="createdDateError" class="text-xs text-red-600 leading-tight">{{ createdDateError }}</p>
                        </div>
                    </td>
                </tr>
            </thead>
            <tbody>
                <tr v-for="vacancy in vacancies" :key="vacancy.id" class="hover:bg-gray-50">
                    <td
                        class="border border-gray-400 px-1 py-2 text-center cursor-pointer"
                        title="Скопировать информацию о вакансии"
                        @click="copyVacancy(vacancy)"
                    >{{ vacancy.id.toLocaleString('ru-RU') }}</td>
                    <td class="border border-gray-400 px-1 py-2 max-w-48">
                        <div class="flex items-center gap-1 overflow-hidden">
                            <a
                                :href="`https://hh.ru/vacancy/${vacancy.id}`"
                                target="_blank"
                                class="flex-shrink-0 px-1.5 py-0.5 text-[10px] font-semibold rounded bg-[#c5222a] text-white visited:bg-gray-500"
                                title="Открыть вакансию на hh.ru"
                            >
                                hh.ru
                            </a>
                            <div class="truncate whitespace-nowrap overflow-hidden" v-html="cleanHtml(vacancy.name)" :title="cleanAllHtml(vacancy.name)"></div>
                        </div>
                    </td>
                    <td class="border border-gray-400 px-1 py-2 max-w-48">
                        <div class="flex items-center gap-1 overflow-hidden">
                            <a
                                v-if="vacancy.employerId"
                                :href="`https://hh.ru/employer/${vacancy.employerId}`"
                                target="_blank"
                                class="flex-shrink-0 px-1.5 py-0.5 text-[10px] font-semibold rounded"
                                style="background:#c5222a;color:#fff"
                                title="Открыть работодателя на hh.ru"
                            >
                                hh.ru
                            </a>
                            <a
                                v-if="vacancy.employerId"
                                :href="`/vacancies?filters[employerId][]=${vacancy.employerId}`"
                                target="_blank"
                                rel="noopener"
                                class="truncate whitespace-nowrap overflow-hidden text-orange-800 hover:underline"
                                :title="employers[vacancy.employerId]?.name ?? '—'"
                            >
                                {{ employers[vacancy.employerId]?.name ?? '—' }}
                            </a>

                            <span v-else>—</span>
                        </div>
                    </td>
                    <td class="border border-gray-400 px-1 py-0 max-w-48 align-middle overflow-visible">
                        <div class="flex items-center gap-1 h-full group">
                            <!-- Есть siteUrl -->
                            <template v-if="employers[vacancy.employerId]?.siteUrl">
                                <div class="flex items-center h-full w-[32px] min-w-[32px]">
                                    <!-- Логотип компании -->
                                    <img
                                        v-if="employers[vacancy.employerId]?.logoUrl"
                                        :src="employers[vacancy.employerId].logoUrl"
                                        class="h-full max-h-[32px] w-auto rounded-md object-contain flex-shrink-0 group-hover:scale-450 group-hover:z-50 group-hover:relative transition-transform duration-200 transform-gpu"
                                        loading="lazy"
                                        alt=""
                                        style="transform-origin: right center"
                                    />

                                    <!-- Логотип по умолчанию (пустой блок такого же размера) -->
                                    <div
                                        v-else
                                        class="h-[32px] w-[32px] flex-shrink-0"
                                        title="Логотип не указан"
                                    ></div>
                                </div>

                                <!-- siteUrl текстом -->
                                <a
                                    :href="employers[vacancy.employerId].siteUrl"
                                    target="_blank"
                                    rel="noopener"
                                    class="truncate whitespace-nowrap text-orange-800 hover:underline ml-1 group-hover:opacity-30 transition-opacity"
                                    :title="employers[vacancy.employerId].siteUrl"
                                >
                                    {{ employers[vacancy.employerId].siteUrl }}
                                </a>
                            </template>

                            <!-- Нет siteUrl -->
                            <span v-else class="flex-1 text-center">—</span>
                        </div>
                    </td>

                    <td class="border border-gray-400 px-1 py-2 max-w-32">
                        <div class="truncate whitespace-nowrap overflow-hidden" :title="areas[vacancy.areaId]?.name ?? '—' ">
                            {{ areas[vacancy.areaId]?.name ?? '—' }}
                        </div>
                    </td>
                    <td class="border border-gray-400 px-1 py-2 max-w-32">
                        <div class="truncate whitespace-nowrap overflow-hidden" :title="countries[vacancy.countryId]?.name ?? '—' ">
                            {{ countries[vacancy.countryId]?.name ?? '—' }}
                        </div>
                    </td>
                    <td class="border border-gray-400 px-1 py-2 max-w-32">
                        <div class="truncate whitespace-nowrap overflow-hidden" v-html="cleanHtml(vacancy.description)" :title="cleanAllHtml(vacancy.description)"></div>
                    </td>
                    <td class="border border-gray-400 px-1 py-2 text-center">{{ vacancy.salaryFrom ?? '—' }}</td>
                    <td class="border border-gray-400 px-1 py-2 text-center">{{ vacancy.salaryTo ?? '—' }}</td>
                    <td class="border border-gray-400 px-1 py-2 text-center">{{ vacancy.salaryCurrency ?? '—' }}</td>
                    <td class="border border-gray-400 px-1 py-2 text-center min-w-22">
                        <span :class="vacancy.archived ? 'text-orange-800' : 'text-green-600'"> {{ vacancy.archived ? 'Да' : 'Нет' }}</span>
                    </td>
                    <td class="border border-gray-400 px-1 py-2 text-center">
                        <div class="truncate whitespace-nowrap overflow-hidden"> {{ vacancy.publishedAt ? formatDate(vacancy.publishedAt) : '—' }}</div>
                    </td>
                    <td class="border border-gray-400 px-1 py-2 text-center">
                        <div class="truncate whitespace-nowrap overflow-hidden"> {{ vacancy.createdAt ? formatDate(vacancy.createdAt) : '—' }}</div>
                    </td>
                </tr>

                <!-- Индикатор догрузки страниц-->
                <tr v-if="isLoadingMore">
                    <td colspan="11" class="py-2">
                        <div class="flex justify-center items-center gap-2 text-gray-400">
                            <svg class="animate-spin h-4 w-4" viewBox="0 0 24 24">
                                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none" opacity="0.25"/>
                                <path d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" fill="currentColor" opacity="0.75"/>
                            </svg>
                            Загрузка ещё…
                        </div>
                    </td>
                </tr>

                <!-- Конец списка -->
                <tr v-if="next === null && vacancies.length && !loading && !isLoadingMore">
                    <td colspan="11" class="text-center py-2 text-gray-400">
                        Больше вакансий нет
                    </td>
                </tr>

                <!-- якорь для IntersectionObserver -->
                <tr ref="loadMoreTrigger">
                    <td colspan="11" class="h-1"></td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<script>
    import api from '../../axios.js';
    import FacetDropdown from '../../components/FacetDropdown.vue';

    export default {
        name: "index",

        components: {
            FacetDropdown
        },

        computed: {
            // * Computed-свойства для отображения названия вакансии или работодателя
            pageHeading() {
                // Сначала проверяем вакансию: её название приходит в строке списка после загрузки.
                const vacancyId = this.selectedFilters.vacancyId[0];
                if (vacancyId) {
                    const vacancy = this.vacancies.find(item => item.id === vacancyId);
                    return {
                        label: 'Вакансия',
                        // Пока ответ API не получен, показываем ID из ссылки.
                        name: vacancy ? this.cleanAllHtml(vacancy.name) : `№ ${vacancyId}`,
                    };
                }

                // Название работодателя загружается в словарь работодателей вместе с вакансиями.
                const employerId = this.selectedFilters.employerId[0];
                if (employerId) {
                    const employerName = this.employers[employerId]?.name;
                    return {
                        label: 'Работодатель',
                        name: employerName || `№ ${employerId}`,
                    };
                }

                return { label: null, name: 'Список вакансий' };
            },

        },

        data() {
            return {
                // Вакансии
                vacancies: [],
                // Работодатели
                employers: {},
                // Регионы
                areas: {},
                // Страны
                countries: {},
                // Вставленная ссылка hh.ru и признак ошибки при её разборе
                hhLink: '',
                hhLinkError: false,
                // Наличие фильтров в последнем успешном запросе
                hasAppliedFilters: false,
                // Фильтр по названию вакансии
                nameFilter: '',
                // Фильтр по названию работодателя
                employerNameFilter: '',
                // Спиннер загрузки
                loading: false,
                // Параметры пагинации
                next: null,
                isLoadingMore: false,
                observer: null,
                // Фасеты
                filterOptions: {},
                selectedFilters: {
                    // ID вакансии из ссылки hh.ru
                    vacancyId: [],
                    employerId: [],
                    areaId: [],
                    countryId: [],
                    salaryCurrency: [],
                    archived: [],
                },
                // Id последней вакансии
                lastElementId: null,
                // Общее число вакансий, подходящих под текущий поиск
                filteredElementsCount: null,
                // Опубликовано (разделено на дату и время)
                publishedFromDate: '',
                publishedFromTime: '00:00',
                publishedToDate: '',
                publishedToTime: '23:59',
                publishedDateError: null,
                // Создано (разделено на дату и время)
                createdFromDate: '',
                createdFromTime: '00:00',
                createdToDate: '',
                createdToTime: '23:59',
                createdDateError: null,
                // Сортировка (по умолчанию такая же, как на бэкенде - по id вакансии)
                sort: [
                    {
                        field: 'id',
                        order: 'desc'
                    }
                ]
            }
        },

        mounted() {
            const params = new URLSearchParams(window.location.search);
            // Восстанавливаем фильтры по ID из адреса страницы до загрузки списка
            for (const key of ['vacancyId', 'employerId']) {
                this.selectedFilters[key] = params.getAll(`filters[${key}][]`).map(id => Number(id));
            }

            this.getVacancies(true);

            // Объект, который следит за пересечением наблюдаемого элемента и области видимости (root) для запуска подгрузки новой страницы
            this.observer = new IntersectionObserver(
                entries => {
                    // Если элемент попал в зону наблюдения
                    if (entries[0].isIntersecting) {
                        this.getVacancies();
                    }
                },
                {
                    // viewport браузера, наблюдаем пересечение с окном страницы
                    root: null,
                    // Начинать грузить заранеена 200 пикс до скрытого элемента
                    rootMargin: '200px',
                    // Срабатывает, как только 1 пиксель элемента попал в зону
                    threshold: 0,
                }
            );

            // Браузер начинает следить за объектом после того, как Vue обновит DOM, при пересечении вызывает callback объекта
            this.$nextTick(() => {
                if (this.$refs.loadMoreTrigger) {
                    this.observer.observe(this.$refs.loadMoreTrigger);
                }
            });
        },

        beforeUnmount() {
            this.observer?.disconnect();
        },

        methods: {
            async copyVacancy(vacancy) {
                const employer = this.employers[vacancy.employerId] || {};
                const area = this.areas[vacancy.areaId]?.name;
                const country = this.countries[vacancy.countryId]?.name;
                const location = [area, country].filter(Boolean).join(', ') || '—';
                const employerId = vacancy.employerId
                    ? String(vacancy.employerId)
                    : '—';
                const escapeHtml = value => String(value).replace(/[&<>"']/g, character => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;',
                })[character]);
                const htmlLink = url => `<a href="${escapeHtml(url)}">${escapeHtml(url)}</a>`;
                const employerJobfinderUrl = `${window.location.origin}/vacancies?filters[employerId][]=${vacancy.employerId || ''}`;
                const vacancyJobfinderUrl = `${window.location.origin}/vacancies?filters[vacancyId][]=${vacancy.id}`;
                const salary = [
                    vacancy.salaryFrom !== null && vacancy.salaryFrom !== undefined ? `от ${vacancy.salaryFrom}` : null,
                    vacancy.salaryTo !== null && vacancy.salaryTo !== undefined ? `до ${vacancy.salaryTo}` : null,
                    vacancy.salaryCurrency,
                ].filter(Boolean).join(' ');
                const plainText = [
                    `## ${employerId} ${employer.name || '—'}`,
                    ` ${location}`,
                    ...(employer.siteUrl ? [` ${employer.siteUrl}`] : []),
                    ` https://hh.ru/employer/${vacancy.employerId || ''}`,
                    ` ${employerJobfinderUrl}`,
                    '',
                    `${this.cleanAllHtml(vacancy.name) || '—'}${salary ? `, ${salary}` : ''}, ${vacancy.createdAt ? this.formatDate(vacancy.createdAt) : '—'}`,
                    ` https://hh.ru/vacancy/${vacancy.id}`,
                    ` ${vacancyJobfinderUrl}`,
                ].join('\n');
                const html = [
                    `## ${escapeHtml(employerId)} ${escapeHtml(employer.name || '—')}`,
                    `&nbsp;${escapeHtml(location)}`,
                    ...(employer.siteUrl ? [`&nbsp;${htmlLink(employer.siteUrl)}`] : []),
                    `&nbsp;${htmlLink(`https://hh.ru/employer/${vacancy.employerId || ''}`)}`,
                    `&nbsp;${htmlLink(employerJobfinderUrl)}`,
                    '<br>',
                    `${escapeHtml(this.cleanAllHtml(vacancy.name) || '—')}${salary ? `, ${escapeHtml(salary)}` : ''}, ${escapeHtml(vacancy.createdAt ? this.formatDate(vacancy.createdAt) : '—')}`,
                    `&nbsp;${htmlLink(`https://hh.ru/vacancy/${vacancy.id}`)}`,
                    `&nbsp;${htmlLink(vacancyJobfinderUrl)}`,
                ].join('<br>');

                try {
                    const clipboardItem = new ClipboardItem({
                        'text/html': new Blob([html], { type: 'text/html' }),
                        'text/plain': new Blob([plainText], { type: 'text/plain' }),
                    });
                    await navigator.clipboard.write([clipboardItem]);
                } catch (error) {
                    const textarea = document.createElement('textarea');
                    textarea.value = plainText;
                    textarea.style.position = 'fixed';
                    textarea.style.opacity = '0';
                    document.body.appendChild(textarea);
                    textarea.select();
                    document.execCommand('copy');
                    textarea.remove();
                }
            },

            openHhLink(event) {
                this.hhLink = event.clipboardData.getData('text/plain');
                this.hhLinkError = false;
                // Извлекаем тип страницы и ID. Региональный поддомен и параметры ссылки необязательны.
                const match = this.hhLink.trim().match(/^(?:https?:\/\/)?(?:[a-z0-9-]+\.)*hh\.ru\/(vacancy|employer)\/([1-9]\d*)\/?(?:[?#].*)?$/i);
                if (!match || !Number.isSafeInteger(Number(match[2]))) {
                    this.hhLinkError = true;
                    return;
                }

                // Открываем список только с фильтром vacancyId или employerId
                const [, type, id] = match;
                window.location.assign(`/vacancies?filters[${type.toLowerCase()}Id][]=${id}`);
            },

            resetFilters() {
                // Переход без параметров URL также очищает поля фильтрации в таблице
                window.location.assign('/vacancies');
            },

            getVacancies(reset = false) {
                // Защиты от повторного вызова (IntersectionObserver может вызывать callback несколько раз, пока элемент в зоне)
                if (this.loading || this.isLoadingMore) {
                    return;
                }

                // Сброс фильтров и т.п.
                if (reset) {
                    this.vacancies = [];
                    this.next = null;
                    this.filteredElementsCount = null;
                // Если это непервый запрос и больше страниц нет — дальше грузить нельзя
                } else if (this.next === null) {
                    return;
                }

                // Отключаем observer на время запроса
                if (this.$refs.loadMoreTrigger) {
                    this.observer?.unobserve(this.$refs.loadMoreTrigger);
                }

                // Индикатор загрузки страницы с нуля
                this.loading = this.next === null;
                // Индикатор подгрузки новой страницы
                this.isLoadingMore = this.next !== null;

                // Полные даты публикации для API (конвертируем в UTC)
                const publishedFrom = this.publishedFromDate
                    ? this.convertLocalToUTC(`${this.publishedFromDate}T${this.publishedFromTime}:00`)
                    : '';

                const publishedTo = this.publishedToDate
                    ? this.convertLocalToUTC(`${this.publishedToDate}T${this.publishedToTime}:00`)
                    : '';

                // Полные даты создания для API (конвертируем в UTC)
                const createdFrom = this.createdFromDate
                    ? this.convertLocalToUTC(`${this.createdFromDate}T${this.createdFromTime}:00`)
                    : '';

                const createdTo = this.createdToDate
                    ? this.convertLocalToUTC(`${this.createdToDate}T${this.createdToTime}:00`)
                    : '';

                api.get('/vacancies', {
                    params: {
                        next: this.next ?? undefined,
                        filters: {
                            // Текстовые фильтры
                            name: this.nameFilter || undefined,
                            employerName: this.employerNameFilter || undefined,

                            // Фильтры по значению
                            vacancyId: this.selectedFilters.vacancyId.length
                                ? this.selectedFilters.vacancyId
                                : undefined,

                            employerId: this.selectedFilters.employerId.length
                                ? this.selectedFilters.employerId
                                : undefined,

                            areaId: this.selectedFilters.areaId.length
                                ? this.selectedFilters.areaId
                                : undefined,

                            countryId: this.selectedFilters.countryId.length
                                ? this.selectedFilters.countryId
                                : undefined,

                            salaryCurrency: this.selectedFilters.salaryCurrency.length
                                ? this.selectedFilters.salaryCurrency
                                : undefined,

                            archived: this.selectedFilters.archived.length
                                ? this.selectedFilters.archived
                                : undefined,

                            // Фильтры по дате
                            publishedAt: (this.publishedFromDate || this.publishedToDate)
                                ? [
                                    publishedFrom,
                                    publishedTo,
                                ]
                                : undefined,
                            createdAt: (this.createdFromDate || this.createdToDate)
                                ? [
                                    createdFrom,
                                    createdTo,
                                ]
                                : undefined,
                        },
                        sort: this.sort
                    }
                })
                .then(res => {
                    const data = res.data.data;
                    // Видимость кнопки основана на фильтрах последнего успешного запроса.
                    this.hasAppliedFilters = Object.values(res.config.params.filters).some(value => value !== undefined);

                    // Добавляем данные новой страницы, а не перезаписываем
                    this.vacancies.push(...data);
                    this.employers = {
                        ...this.employers,
                        ...(res.data.dictionaries?.employers || {})
                    };
                    this.areas = {
                        ...this.areas,
                        ...(res.data.dictionaries?.areas || {})
                    };
                    this.countries = {
                        ...this.countries,
                        ...(res.data.dictionaries?.countries || {})
                    };

                    // Флаг конца данных
                    this.next = res.data.pagination?.next ?? null;
                    this.filteredElementsCount = res.data.filteredElementsCount ?? 0;

                    // Если страницы ещё есть — снова включаем observer
                    if (this.next !== null) {
                        this.$nextTick(() => {
                            if (this.$refs.loadMoreTrigger) {
                                this.observer?.observe(this.$refs.loadMoreTrigger);
                            }
                        });
                    } else {
                        // Если страниц больше нет — отключаем навсегда
                        this.observer?.disconnect();
                    }

                    // Фасеты (опции фильтрации)
                    this.filterOptions = res.data.filterOptions || {};

                    // Id последней вакансии
                    this.lastElementId = res.data.lastElementId ?? null;
                })
                .catch(err => {
                    console.error('Ошибка загрузки вакансий', err);
                })
                .finally(() => {
                    this.loading = false;
                    this.isLoadingMore = false;
                });
            },

            // Очистка текста от тегов HTML, кроме тегов выделения текста
            cleanHtml(html) {
                if (!html) return '';

                let s = String(html).trim();

                // 1) Заменяем <br> на пробел
                s = s.replace(/<br\s*\/?>/gi, ' ');

                // 2) Заменяем блоковые теги (p, div, li, ul, ol, h1..h6, table, tr, td, th) на пробел
                s = s.replace(/<\/?(p|div|li|ul|ol|h[1-6]|table|tr|td|th)[^>]*>/gi, ' ');

                // // 3) Удаляем все оставшиеся теги (например <b>, <i> оставим текст, но удалим теги)
                // s = s.replace(/<[^>]+>/g, '');

                // 4) Убираем незакрытые обрывки в конце типа "<" или "</"
                s = s.replace(/(<\/?$|<\/?[^>]*$)/g, '');

                // 5) Сжимаем множественные пробелы в один и trim
                s = s.replace(/\s+/g, ' ').trim();

                // Возвращаем безопасный HTML (в данном случае — чистый текст)
                return s;
            },

            // Очиста текста от всех тегов HTML
            cleanAllHtml(html) {
                if (!html) return '';

                let s = String(html).trim();

                // 1) Заменяем <br> на пробел
                s = s.replace(/<br\s*\/?>/gi, ' ');

                // 2) Заменяем блоковые теги (p, div, li, ul, ol, h1..h6, table, tr, td, th) на пробел
                s = s.replace(/<\/?(p|div|li|ul|ol|h[1-6]|table|tr|td|th)[^>]*>/gi, ' ');

                // 3) Удаляем все оставшиеся теги (например <b>, <i> оставим текст, но удалим теги)
                s = s.replace(/<[^>]+>/g, '');

                // 4) Убираем незакрытые обрывки в конце типа "<" или "</"
                s = s.replace(/(<\/?$|<\/?[^>]*$)/g, '');

                // 5) Сжимаем множественные пробелы в один и trim
                s = s.replace(/\s+/g, ' ').trim();

                // Возвращаем безопасный HTML (в данном случае — чистый текст)
                return s;
            },

            formatDate(timestamp) {
                // Преобразуем Unix timestamp из секунд в миллисекунды
                const date = new Date(timestamp * 1000);

                // Проверяем, что дата валидна
                if (isNaN(date.getTime())) {
                    return '—';
                }

                return date.toLocaleDateString('ru-RU', {
                    year: 'numeric',
                    month: 'short',
                    day: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit'
                });
            },

            hasFacet(key) {
                return Array.isArray(this.filterOptions?.[key])
                    && this.filterOptions[key].length > 0;
            },

            // Действие, необходимое выполнить при изменении данных фильтрации
            applyFilters() {
                // Если дата "От" больше даты "До", то запрос на бэк отправлять не надо
                if (!this.validatePublishedRange()) {
                    return;
                }
                if (!this.validateCreatedRange()) {
                    return;
                }
                this.getVacancies(true);
            },

            // * Дата "Опубликовано"
            // Валидация значений даты "От" и "До" (с учетом временных зон)
            validatePublishedRange() {
                // Если обе даты пустые - валидно
                if (!this.publishedFromDate && !this.publishedToDate) {
                    this.publishedDateError = null;
                    return true;
                }

                // Создаем полные даты для сравнения (локальное время)
                let from, to;

                if (this.publishedFromDate) {
                    const fromTime = this.publishedFromTime || '00:00';
                    from = new Date(`${this.publishedFromDate}T${fromTime}`);
                }

                if (this.publishedToDate) {
                    const toTime = this.publishedToTime || '23:59';
                    to = new Date(`${this.publishedToDate}T${toTime}`);
                }

                // Проверяем валидность дат
                if (from && isNaN(from.getTime())) {
                    this.publishedDateError = 'Некорректная дата "От"';
                    return false;
                }

                if (to && isNaN(to.getTime())) {
                    this.publishedDateError = 'Некорректная дата "До"';
                    return false;
                }

                // Если есть обе даты, проверяем диапазон
                if (from && to && from > to) {
                    this.publishedDateError = 'Дата "От" не может быть больше даты "До"';
                    return false;
                }

                this.publishedDateError = null;
                return true;
            },

            // Обработчик изменения даты "От"
            onPublishedFromChange() {
                // Автоматически устанавливаем время 00:00 при выборе даты
                if (this.publishedFromDate && !this.publishedFromTime) {
                    this.publishedFromTime = '00:00';
                }
                this.applyFilters();
            },

            // Обработчик изменения даты "До"
            onPublishedToChange() {
                // Автоматически устанавливаем время 23:59 при выборе даты
                if (this.publishedToDate && !this.publishedToTime) {
                    this.publishedToTime = '23:59';
                }
                this.applyFilters();
            },

            // Обработчик изменения времени "От"
            onPublishedFromTimeChange() {
                // Отправляем запрос только если дата установлена
                if (this.publishedFromDate) {
                    this.applyFilters();
                }
                // Если дата не установлена - игнорируем изменение времени
            },

            // Обработчик изменения времени "До"
            onPublishedToTimeChange() {
                // Отправляем запрос только если дата установлена
                if (this.publishedToDate) {
                    this.applyFilters();
                }
                // Если дата не установлена - игнорируем изменение времени
            },

            // * Дата "Создано"
            // Валидация значений даты "От" и "До" (с учетом временных зон)
            validateCreatedRange() {
                // Если обе даты пустые - валидно
                if (!this.createdFromDate && !this.createdToDate) {
                    this.createdDateError = null;
                    return true;
                }

                // Создаем полные даты для сравнения (локальное время)
                const from = this.createdFromDate
                    ? new Date(`${this.createdFromDate}T${this.createdFromTime || '00:00'}`)
                    : null;
                const to = this.createdToDate
                    ? new Date(`${this.createdToDate}T${this.createdToTime || '23:59'}`)
                    : null;

                // Проверяем валидность дат
                if (from && isNaN(from.getTime())) {
                    this.createdDateError = 'Некорректная дата "От"';
                    return false;
                }
                if (to && isNaN(to.getTime())) {
                    this.createdDateError = 'Некорректная дата "До"';
                    return false;
                }
                // Если есть обе даты, проверяем диапазон
                if (from && to && from > to) {
                    this.createdDateError = 'Дата "От" не может быть больше даты "До"';
                    return false;
                }

                this.createdDateError = null;
                return true;
            },

            // Обработчик изменения даты "От"
            onCreatedFromChange() {
                // Автоматически устанавливаем время 00:00 при выборе даты
                if (this.createdFromDate && !this.createdFromTime) this.createdFromTime = '00:00';
                this.applyFilters();
            },

            // Обработчик изменения даты "До"
            onCreatedToChange() {
                // Автоматически устанавливаем время 23:59 при выборе даты
                if (this.createdToDate && !this.createdToTime) this.createdToTime = '23:59';
                this.applyFilters();
            },

            // Обработчик изменения времени "От"
            onCreatedFromTimeChange() {
                // Отправляем запрос только если дата установлена
                if (this.createdFromDate) this.applyFilters();
                // Если дата не установлена - игнорируем изменение времени
            },

            // Обработчик изменения времени "До"
            onCreatedToTimeChange() {
                // Отправляем запрос только если дата установлена
                if (this.createdToDate) this.applyFilters();
                // Если дата не установлена - игнорируем изменение времени
            },

            // Конвертация локального времени в UTC для отправки на бэкенд
            convertLocalToUTC(localDateTime) {
                // Если дата отсутствует совсем, то параметр в url всё равно надо отправить с пустым значением, на бэке это будет null
                if (!localDateTime) {
                    return '';
                }

                try {
                    // Создаем дату из локального времени
                    const localDate = new Date(localDateTime);

                    // Проверяем валидность даты
                    if (isNaN(localDate.getTime())) {
                        console.error('Некорректная дата:', localDateTime);
                        return '';
                    }

                    // Получаем UTC компоненты
                    const year = localDate.getUTCFullYear();
                    const month = String(localDate.getUTCMonth() + 1).padStart(2, '0');
                    const day = String(localDate.getUTCDate()).padStart(2, '0');
                    const hours = String(localDate.getUTCHours()).padStart(2, '0');
                    const minutes = String(localDate.getUTCMinutes()).padStart(2, '0');
                    const seconds = String(localDate.getUTCSeconds()).padStart(2, '0');

                    // Формат для бэкенда: 'YYYY-MM-DD HH:mm:ss'
                    return `${year}-${month}-${day} ${hours}:${minutes}:${seconds}`;
                } catch (error) {
                    console.error('Ошибка конвертации даты:', error);
                    return '';
                }
            },

            // * Методы для отображения состояния сортировки в заголовке таблицы
            sortDirection(field) {
                return this.sort.find(item => item.field === field)?.order || null;
            },

            sortIconClass(field) {
                return this.sortDirection(field) ? 'text-orange-700' : 'text-gray-400';
            },

            sortAriaSort(field) {
                const direction = this.sortDirection(field);
                return direction === 'asc' ? 'ascending' : direction === 'desc' ? 'descending' : null;
            },

            sortAriaLabel(field, label) {
                const direction = this.sortDirection(field);
                return direction
                    ? `Сортировка по ${label}, ${direction === 'asc' ? 'по возрастанию' : 'по убыванию'}. Нажмите, чтобы изменить порядок.`
                    : `Сортировать по ${label} по возрастанию`;
            },

            // Логика переключения сортировки при клике на заголовок колонки таблицы,
            // реализует одиночную сортировку (только по одному полю), старая сортировка удаляется
            toggleSort(field) {
                // Есть ли уже активная сортировка для поля в field массиве this.sort
                const currentSort = this.sort.find(s => s.field === field);
                let newOrder;

                // Определение нового направления сортировки
                if (currentSort) {
                    // Если для поля field уже есть сортировка, то переключение порядка сортировки на противоположный
                    newOrder = currentSort.order === 'asc' ? 'desc' : 'asc';
                } else {
                    // Если поле не сортировалось, то включение сортировки 'asc' (по возрастанию)
                    newOrder = 'asc';
                }

                // Обновление состояния сортировки
                this.sort = [
                    {
                        field,
                        order: newOrder
                    }
                ];

                // Перезагрузка данных (очистка текущего списка вакансий, сброс пагинации (курсор next становится null),
                // отправка нового запроса на сервер с обновленными параметрами сортировки)
                this.getVacancies(true);
            },
        },

    }
</script>

<style scoped>

</style>
