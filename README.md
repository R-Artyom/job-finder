# Job Finder

Job Finder - веб-приложение для сбора и поиска вакансий с [hh.ru](https://hh.ru/). В одном списке собраны актуальные и архивные объявления. В таблице можно сравнить зарплаты, посмотреть даты публикации и перейти к исходной вакансии или профилю работодателя на hh.ru.

## Возможности

- Поиск по названию вакансии и работодателя. Для названий вакансий поддерживается поиск по началу слова.
- Фильтры по региону, стране, валюте зарплаты, дате публикации и признаку «В архиве». Доступные варианты зависят от остальных выбранных фильтров.
- Сортировка по номеру вакансии, названию, нижней и верхней границам зарплаты или дате публикации.
- Автоматическая подгрузка результатов при прокрутке и переход ко всем вакансиям выбранного работодателя.

## Как устроен поиск

Laravel сохраняет вакансии, работодателей и справочник регионов в MySQL. Отдельная команда переносит данные в Elasticsearch. Когда пользователь меняет фильтры, Elasticsearch возвращает упорядоченный список идентификаторов и варианты фильтров. Laravel загружает соответствующие записи из MySQL и передаёт их интерфейсу на Vue.

**Новые вакансии появляются в поиске после индексации.** Сборщик пропускает уже сохранённые вакансии, поэтому зарплата и архивный статус отражают состояние объявления на момент загрузки. В базе хранятся первые 100 символов описания.

| Компонент | Технологии | Где смотреть |
| --- | --- | --- |
| Интерфейс | Vue 3, Vue Router, Axios, Tailwind CSS 4, Vite 6 | [Страница вакансий](frontend/src/pages/vacancies/index.vue) |
| Сервер и сбор данных | PHP 8.2, Laravel 10, Symfony DomCrawler | [Контроллеры](app/Http/Controllers), [команды Artisan](app/Console/Commands) |
| Хранение данных | MySQL 8.0 | [Модели](app/Models), [миграции](database/migrations) |
| Поиск | Elasticsearch 8.13.4 | [Настройки индекса](app/Elastic/Indexes/vacancies.php), [поисковые запросы и фильтры](app/Services/Vacancies) |

## Локальный запуск

Для запуска нужны Docker и Docker Compose. Выполняйте команды из корня репозитория. Инструкция рассчитана на новую локальную базу и пустой Elasticsearch.

### 1. Настройте окружение

Если файла `.env` ещё нет, скопируйте шаблон.

```bash
cp -n .env.example .env
```

В `.env` укажите `UID` и `GID` своего пользователя Linux (команды `id -u` и `id -g`). Значения `DB_USERNAME` и `DB_PASSWORD` возьмите из `MYSQL_USER` и `MYSQL_PASSWORD` сервиса `db` в [docker-compose.yml](docker-compose.yml).

В шаблоне активны настройки Elasticsearch для сервера. Замените их локальными и отключите отправку уведомлений. Оставьте по одной строке для каждой переменной.

```dotenv
APP_HTTP_PORT=8080
DB_HOST=db
DB_PORT=3306
DB_DATABASE=job_finder
ELASTICSEARCH_HOST=http://elasticsearch:9200
ELASTICSEARCH_USERNAME=
ELASTICSEARCH_PASSWORD=
ELASTICSEARCH_CA_BUNDLE=
ENABLE_EMAIL_NOTIFICATIONS=false
ENABLE_TELEGRAM_NOTIFICATIONS=false
ENABLE_HTML_PARSE=true
```

Локальный Elasticsearch работает по HTTP без авторизации. Не открывайте его порт во внешнюю сеть.

### 2. Запустите сервер и создайте индекс

Команду `key:generate` выполняйте только при первом запуске с пустым `APP_KEY`.

```bash
docker compose up -d --build db elasticsearch app nginx
docker compose exec app composer install
docker compose exec app php artisan key:generate
```

Дождитесь готовности MySQL и Elasticsearch, затем выполните миграции и создайте индекс.

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan elastic:create-vacancies-index
docker compose exec app php artisan elastic:switch-vacancies-alias
curl 'http://localhost:8080/api/vacancies?limit=1'
```

API обращается к индексу через псевдоним `vacancies`. Команда переключения связывает его с текущей версией `vacancies_v3`, заданной в [Index.php](app/Elastic/Index.php). На пустой базе ожидается JSON с `"data": []`.

### 3. Запустите интерфейс

Зависимости уже есть в репозитории. Если они несовместимы с вашей платформой, перед запуском переустановите их командой `docker compose run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp frontend npm ci`. Она пересоздаст отслеживаемый Git каталог `frontend/node_modules`.

```bash
docker compose up -d frontend
```

Откройте [список вакансий](http://localhost:5173/vacancies). Vite пересылает запросы `/api` на `http://172.17.0.1:8080`. Если этот адрес недоступен из контейнера, в [frontend/vite.config.js](frontend/vite.config.js) укажите `http://nginx` для прокси `/api`.

Если при запуске `frontend` возникает ошибка `groupadd` или `useradd`, выбранный идентификатор уже занят в образе Node.js. В таком случае запустите Vite в отдельном терминале от своего пользователя.

```bash
docker compose run --rm --service-ports --user "$(id -u):$(id -g)" -e HOME=/tmp frontend npm run dev -- --host
```

## Загрузка и обновление данных

Справочник регионов загружается из `job-finder-parser` через `GET /api/v1/sync/regions`. Укажите в `job-finder` переменную `SYNC_URL` с базовым адресом парсера, доступным из контейнера `app` (например, `https://parser.example.org`, без `/api`). В обоих приложениях задайте один и тот же секрет `SYNC_TOKEN`. Команда передаёт его в заголовке `Authorization: Bearer …`.

Сначала убедитесь, что в парсере заполнена таблица `areas` и есть счётчик `vacancyId`. Затем загрузите регионы и одну партию вакансий с работодателями.

```bash
docker compose exec app php artisan sync-areas:run
docker compose exec app php artisan sync-vacancies:run
```

Синхронизация добавляет и обновляет регионы по ID в одной транзакции. Локальные регионы, отсутствующие в ответе, сохраняются. Для ручной загрузки регионов напрямую с hh.ru доступна команда `php artisan parse-areas:run`.

Команда `sync-vacancies:run` получает `value` и `limit` через `GET /api/v1/sync/vacancy-counter`. Если локальный `counters.value` для `vacancyId` меньше, команда запрашивает до 1 000 вакансий через `GET /api/v1/sync/vacancies`, начиная с локального ID включительно. При отсутствии счётчика загрузка начинается с ID `1`. Работодатели добавляются только при отсутствии в базе, вакансии обновляются по ID.

Данные и счётчик сохраняются в одной транзакции. После полной партии следующая загрузка начинается с ID последней вакансии плюс один, максимум с позиции парсера. После неполной или пустой партии счётчик переходит на позицию парсера, пропуская отсутствующие номера. При равных позициях обновляется только изменившийся `limit`. Если локальный счётчик опережает парсер, команда ничего не меняет.

Для ручного сбора с hh.ru осталась команда `php artisan parse-vacancy:run`. Она использует тот же счётчик `vacancyId`, поэтому её запуск может привести к пропуску вакансий при синхронизации. Параметр `ENABLE_HTML_PARSE` управляет только этим сбором.

Чтобы добавить собранные вакансии в поиск, запустите пакетную индексацию. Команда читает все вакансии из MySQL порциями по 1 000 записей.

> **Важно.** При ошибке пакетной индексации команда может удалить текущий индекс. Если это произошло, создайте индекс заново, выполните полную индексацию и снова привяжите псевдоним. Используйте `--resume` только после штатной остановки, когда индекс и сохранённый прогресс остались на месте.

```bash
docker compose exec app php artisan elastic:batch-reindex-vacancies
```

Для регулярного сбора запустите планировщик в отдельном терминале.

```bash
docker compose exec app php artisan schedule:work
```

По [расписанию Laravel](app/Console/Kernel.php) синхронизация вакансий и работодателей запускается каждую минуту, регионов — ежедневно в 12:00 по Новосибирску (05:00 UTC). Индексация в расписание не входит.

## API поиска

`GET /api/vacancies` возвращает вакансии, варианты фильтров и справочники работодателей, регионов и стран. Например, так можно получить 20 неархивных вакансий со словом PHP в названии, начиная с последних публикаций.

```bash
curl -G 'http://localhost:8080/api/vacancies' \
  --data-urlencode 'filters[name]=PHP' \
  --data-urlencode 'filters[archived][]=0' \
  --data-urlencode 'sort[0][field]=publishedAt' \
  --data-urlencode 'sort[0][order]=desc' \
  --data-urlencode 'limit=20'
```

| Параметр | Назначение                                                                                                                     |
| --- |--------------------------------------------------------------------------------------------------------------------------------|
| `filters[name]`, `filters[employerName]`, `filters[description]` | Поиск по названию вакансии, работодателю или сохранённому фрагменту описания. Минимум 3 символа.                               |
| `filters[employerId][]`, `filters[areaId][]`, `filters[countryId][]` | Списки идентификаторов работодателей, регионов и стран.                                                                        |
| `filters[salaryCurrency][]`, `filters[archived][]` | Валюты и архивный статус (`0` - вне архива, `1` - в архиве).                                                                   |
| `filters[salaryFrom]`, `filters[salaryTo]` | Нижняя граница зарплаты не меньше указанной суммы, верхняя - не больше.                                                        |
| `filters[publishedAt][0]`, `filters[publishedAt][1]` | Начало и конец периода в UTC. Передайте оба значения, оставив ненужную границу пустой.                                         |
| `sort[0][field]`, `sort[0][order]` | Поле `id`, `name`, `salaryFrom`, `salaryTo` или `publishedAt` и направление `asc` или `desc`. По умолчанию - `id` по убыванию. |
| `limit` | Размер страницы от 1 до 200 записей. По умолчанию - 100.                                                                       |

Для первой страницы опустите `next`. Чтобы получить следующую, передайте элементы массива `pagination.next` как `next[]` в том же порядке, сохранив фильтры и сортировку. Когда `pagination.next` станет `null`, выборка закончена.
