# Website — бэкенд SITC

HTTP API Самарского IT-сообщества на Yii 3 и PostgreSQL. Отдельное приложение Next.js находится в репозитории [SamaraITCommunity/website-front](https://github.com/SamaraITCommunity/website-front).

Текущее состояние и план бэкенда — в [документе MVP](docs/backend-mvp.md). Сценарии локальной проверки собраны в [руководстве по проверке бэкенда](docs/backend-testing.md).

## Локальный запуск

Нужны Docker с Compose и Make.

```sh
make init
make migrate
curl --fail http://127.0.0.1:8080/api/v1/health
```

Compose-проект называется `website` и запускает Nginx, PHP-FPM, PostgreSQL и MailHog. Порты и параметры базы задаются в `.env`. PostgreSQL доступен на `127.0.0.1:5432` с хоста и на `db:5432` внутри Compose. Данные хранятся в томе `website_postgres_data`. Конфигурация предназначена для локальной разработки.

```sh
make up                         # запустить контейнеры
make down                       # остановить контейнеры, сохранив данные
make logs ARGS="app nginx"      # логи выбранных сервисов
make shell                      # shell приложения
make yii ARGS="--help"          # команды Yii
make test                       # тесты Codeception
```

## Подключение фронтенда

Локальный Next.js может проксировать относительные запросы `/api/v1/*` на `http://127.0.0.1:8080`. Для проверки связи доступен `GET /api/v1/health`, который возвращает `{"status":"ok"}`. API аккаунтов описан в [документации Identity](src/Modules/Identity/README.md).

Правила публикации и параметры API событий описаны в [документации Events](src/Modules/Events/README.md).
