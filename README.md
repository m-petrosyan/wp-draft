# wp-draft

Создание черновика поста в WordPress через REST API.

Авторизация — через **Application Password** (WP 5.6+, *Профиль → Application Passwords*).
Обычный пароль учётки REST API не принимает без сторонних плагинов.

## Установка

```bash
composer install
cp .env.example .env
```

Заполнить `.env`:

```
WP_BASE_URL=https://your-site.tld
WP_USERNAME=admin
WP_PASSWORD=xxxx xxxx xxxx xxxx xxxx xxxx
```

## Запуск

```bash
./bin/wp-draft
# или с аргументами, без .env:
./bin/wp-draft https://your-site.tld admin 'xxxx xxxx xxxx xxxx xxxx xxxx'
```

## Тесты

```bash
vendor/bin/phpunit
```
