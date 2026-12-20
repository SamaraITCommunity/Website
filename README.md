# Website — бэкенд SITC

HTTP API Самарского IT-сообщества на Yii 3 и PostgreSQL. Отдельное приложение Next.js находится в репозитории [SamaraITCommunity/website-front](https://github.com/SamaraITCommunity/website-front).

Текущее состояние и план бэкенда — в [документе MVP](docs/backend-mvp.md). Сценарии локальной проверки собраны в [руководстве по проверке бэкенда](docs/backend-testing.md).

## Локальный запуск

Нужны Docker с Compose и Make. Локальная проверка использует Bash и список TCP-портов из `ss`, `lsof` или `netstat`.

```sh
make init
make migrate
curl --fail http://127.0.0.1:8080/api/v1/health
```

Compose-проект называется `website` и запускает Nginx, PHP-FPM, PostgreSQL, MailHog и фоновый сервис `worker`. После миграций сервис обрабатывает почтовые очереди и очищает временные аватары. Порты и параметры базы задаются в `.env`. PostgreSQL доступен на `127.0.0.1:5432` с хоста и на `db:5432` внутри Compose. Данные хранятся в томе `website_postgres_data`. Конфигурация предназначена для локальной разработки.

```sh
make up                         # запустить контейнеры
make check-ports                # проверить локальные порты перед запуском
make down                       # остановить контейнеры, сохранив данные
make logs ARGS="app nginx"      # логи выбранных сервисов
make shell                      # shell приложения
make yii ARGS="--help"          # команды Yii
make test                       # тесты Codeception
```

Для проверки фоновых задач используйте `docker compose logs --tail=30 worker`. На сервере можно запускать один цикл командой `sh docker/php/maintenance.sh --once` из корня проекта в окружении приложения. Для автоматической обработки настройте запуск по расписанию с доступом к БД, SMTP и тому с файлами.

`make init` и `make up` сверяют опубликованные адреса API, PostgreSQL и MailHog из конфигурации Compose. Порты контейнеров этого проекта учитываются при повторном запуске. Если порт занят другой службой, выберите свободное значение `WEB_PORT`, `DB_PORT` или `MAILHOG_PORT` в `.env`. Проверка предназначена для локального Docker и не участвует в развёртывании production.

## Подключение фронтенда

Локальный Next.js может проксировать относительные запросы `/api/v1/*` на `http://127.0.0.1:8080`. Для проверки связи доступен `GET /api/v1/health`, который возвращает `{"status":"ok"}`. API аккаунтов описан в [документации Identity](src/Modules/Identity/README.md).

Правила публикации и параметры API событий описаны в [документации Events](src/Modules/Events/README.md).

## Swagger и OpenAPI

- [Swagger UI](http://127.0.0.1:8080/api/docs) для просмотра и вызова ручек запущенного бэкенда. Доступны светлая и тёмная темы SITC.
- [OpenAPI JSON](http://127.0.0.1:8080/api/openapi.json) для импорта в API-клиент. Исходник хранится в [docs/openapi.json](docs/openapi.json).

Для закрытых ручек выполните `POST /auth/login` на странице Swagger с локальным тестовым аккаунтом. Браузер сохранит сессию, а Swagger автоматически запросит CSRF-токен для POST, PATCH и DELETE. Интерфейс загружает закреплённую версию Swagger UI с CDN.
