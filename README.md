# Job Finder

Job Finder собирает вакансии и сведения о работодателях с hh.ru и сохраняет их в MySQL. Веб-интерфейс и API ищут вакансии в локальной базе. Доступ к hh.ru нужен для загрузки новых данных и перехода к исходным объявлениям.

В [таблице вакансий](frontend/src/pages/vacancies/index.vue) можно сравнить зарплаты, посмотреть регион и дату публикации, а также узнать, была ли вакансия в архиве на момент загрузки. Следующие строки загружаются при прокрутке.

- Для поиска введите не менее трёх символов в поле названия вакансии или работодателя и нажмите `Enter`. Период публикации можно ограничить по дате и времени.
- Нажмите на название компании, чтобы увидеть все её вакансии в локальной базе.
- Для чтения полного объявления нажмите кнопку **hh.ru** рядом с названием вакансии. В базе хранятся только первые 100 символов описания.

Серверная часть написана на **PHP 8.2 и Laravel 10**, клиентская - на **Vue 3** с Vue Router, Axios и Tailwind CSS. Интерфейс собирается через Vite. В [Docker Compose](docker-compose.yml) настроены Nginx, PHP-FPM, MySQL 8.0, phpMyAdmin и Node.js 20.

## Локальный запуск

Понадобятся Docker с Compose и командная оболочка Bash. Выполняйте команды из корня репозитория.

### 1. Настройте окружение

Создайте файл `.env` в корне проекта. Если он уже есть, сверьте настройки и сохраните существующий `APP_KEY`. Для новой установки достаточно следующих параметров.

```dotenv
APP_NAME=job-finder
APP_ENV=local
APP_KEY=
APP_URL=http://localhost:8080
APP_HTTP_PORT=8080
APP_HTTPS_PORT=8443
UID=1001
GID=1001

DB_CONNECTION=mysql
DB_HOST=db
DB_PORT=3306
DB_DATABASE=job_finder
DB_USERNAME=admin
DB_PASSWORD=replace_me

ENABLE_HTML_PARSE=true
ENABLE_EMAIL_NOTIFICATIONS=false
ENABLE_TELEGRAM_NOTIFICATIONS=false
```

- Укажите в `UID` и `GID` результаты команд `id -u` и `id -g`. Это позволит PHP записывать файлы в рабочий каталог от вашего имени.
- Замените `replace_me` на значение `MYSQL_PASSWORD` для пользователя `MYSQL_USER` из секции `db` в [docker-compose.yml](docker-compose.yml). MySQL применяет эти настройки при первом создании базы. Для существующей базы используйте её текущие учётные данные.
- В `.env.example` включены уведомления и заполнены поля с учётными данными. Для локального запуска оставьте отправку отключённой. Не добавляйте свои пароли и токены в Git.

### 2. Запустите сервер и создайте таблицы

```bash
docker compose up -d --build nginx phpmyadmin
docker compose exec app composer install
# Создайте ключ только для новой установки
if grep -qx 'APP_KEY=' .env; then
  docker compose exec app php artisan key:generate
fi
docker compose exec app php artisan migrate
```

Если при первой миграции MySQL ещё не принимает подключения, проверьте `docker compose logs db` и повторите команду миграции после запуска базы.

Откройте [API вакансий](http://localhost:8080/api/vacancies) для проверки. До первого импорта в ответе будет `"data": []`. База доступна через [phpMyAdmin](http://localhost:8082) или с хоста по адресу `127.0.0.1:8081`.

### 3. Запустите интерфейс

В [frontend/vite.config.js](frontend/vite.config.js) проверьте адрес прокси для `/api`. В репозитории указан `http://172.17.0.1:8080`. Для прямого подключения к Nginx внутри сети Compose можно заменить его на `http://nginx`.

```bash
docker compose run --rm --service-ports --user "$(id -u):$(id -g)" \
  -e HOME=/tmp frontend sh -c 'npm ci && npm run dev -- --host'
```

Откройте [список вакансий](http://localhost:5173/vacancies). Оставьте Vite запущенным и выполняйте следующие команды в другом терминале. При повторном запуске можно убрать `npm ci &&`, если зависимости не менялись.

Чтобы остановить приложение, нажмите `Ctrl+C` в терминале Vite, затем выполните `docker compose down`. Файлы MySQL сохранятся в `_docker/volumes/db`.

## Загрузка данных

Сначала загрузите справочник стран и регионов, затем запустите сбор вакансий. Обе команды обращаются к hh.ru.

```bash
docker compose exec app php artisan parse-areas:run
docker compose exec app php artisan parse-vacancy:run
```

При `ENABLE_HTML_PARSE=true` сборщик читает HTML-страницы вакансий и работодателей, при `false` использует API hh.ru. Справочник регионов всегда загружается через API.

Сборщик последовательно проверяет ID вакансий и пропускает уже сохранённые записи. Один проход занимает около 55 секунд или завершается раньше, если достигнута верхняя граница. Прогресс хранится в таблице `counters` в строке с именем `vacancyId`.

- `value` - следующий ID для проверки. Новый счётчик начинается с `1`, поэтому свежие вакансии могут появиться далеко не сразу. Чтобы начать с конкретной вакансии, между запусками установите в `value` её числовой ID из ссылки на hh.ru.
- `limit` - верхняя граница обхода. Именно её интерфейс показывает как «№ последней вакансии». Это значение может быть больше максимального ID в локальной таблице.
- `status` - состояние счётчика. При `run` сборщик готов к запуску, при `busy` идёт обработка, при `error` проверьте журнал в `storage/logs/`.

Для отдельного прохода можно передать имя другого счётчика, например `docker compose exec app php artisan parse-vacancy:run secondVacancyId`. Команда `docker compose exec app php artisan update-logo-path:run` заполняет недостающие пути к логотипам работодателей.

### Автоматическое обновление

По [расписанию Laravel](app/Console/Kernel.php) сбор вакансий запускается каждую минуту, а справочник регионов обновляется ежедневно в 00:00 UTC. Compose не запускает планировщик автоматически. Запустите его в отдельном терминале и оставьте процесс работать.

```bash
docker compose exec app php artisan schedule:work
```

### Уведомления

Сборщик может отправлять отчёты и сообщения об ошибках по двум каналам.

- **Электронная почта.** Настройте `MAIL_*` и `DEFAULT_NOTIFICATION_EMAIL`, затем задайте `ENABLE_EMAIL_NOTIFICATIONS=true`.
- **Telegram.** Укажите `TELEGRAM_BOT_TOKEN` и `TELEGRAM_CHANNEL_ID`. Перед установкой `ENABLE_TELEGRAM_NOTIFICATIONS=true` проверьте получателей в [HTML-парсере](app/Http/Controllers/Vacancies/RunHtmlParseController.php).

## API вакансий

`GET /api/vacancies` возвращает сохранённые вакансии в формате JSON. Запрос ниже выбирает до 20 вакансий с PHP в названии и минимальной зарплатой не менее 100 000 рублей.

```bash
curl -G 'http://localhost:8080/api/vacancies' \
  --data-urlencode 'filters[name]=PHP' \
  --data-urlencode 'filters[salaryCurrency][]=RUR' \
  --data-urlencode 'filters[salaryFrom]=100000' \
  --data-urlencode 'limit=20'
```

| Параметр | Как использовать                                                                                                                                                  |
| --- |-------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `filters[name]`, `filters[employerName]`, `filters[description]` | Поиск по части строки от трёх символов. Поиск по описанию ограничен сохранённым фрагментом.                                                                       |
| `filters[employerId][]`, `filters[areaId][]`, `filters[countryId][]` | ID работодателей, регионов и стран. Для нескольких значений повторите параметр.                                                                                   |
| `filters[salaryFrom]`, `filters[salaryTo]` | Нижняя граница зарплаты должна быть не меньше заданной, верхняя - не больше.                                                                                      |
| `filters[salaryCurrency][]`, `filters[archived][]` | Валюта зарплаты и признак архива. Для архивных вакансий передайте `1`.                                                                                            |
| `filters[publishedAt][0]`, `filters[publishedAt][1]` | Начало и конец периода в UTC, например `2026-01-01 00:00:00`. Передайте обе границы, ненужную оставьте пустой.                                                    |
| `sort[0][field]`, `sort[0][order]` | Поля `id`, `publishedAt`, `name`. Направление `asc` или `desc`. По умолчанию записи идут по убыванию ID. Для устойчивой сортировки добавьте `id` последним полем. |
| `limit`, `next` | Размер страницы от 1 до 200, по умолчанию 100. В первом запросе опустите `next`.                                                                                  |

В ответе `data` содержит вакансии, а `dictionaries` - сведения о работодателях, регионах и странах по их ID. Для следующей страницы передайте значение `pagination.next` в параметре `next`, сохранив фильтры и сортировку. Значение `null` означает конец списка.

Расчёт вариантов для выпадающих фильтров отключён в [контроллере списка](app/Http/Controllers/Vacancies/IndexController.php). Поэтому `filterOptions` возвращает пустой массив, а интерфейс скрывает эти списки. Через API фильтры работают независимо от `filterOptions`.
