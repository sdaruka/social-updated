# Bhumis Social

Bhumis Social is a social media management platform built with Laravel. It provides workflows for managing posts and media, inbox and chat features, live interactions, billing, and administrative AI configuration.

## Features

- Create and manage posts, media, and publishing workflows.
- Use inbox, chat, and live interaction APIs.
- Manage authentication, billing, and administrative AI settings.
- Integrate social accounts through the platform's provider services.
- Monitor service health through health-check endpoints.

The public and administrative API contract is documented in [`openapi/openapi.yaml`](openapi/openapi.yaml).

## Technology

- PHP 8.2+
- Laravel 12
- MySQL or another database supported by Laravel
- Node.js and npm
- Vite, Vue 3, and Tailwind CSS for frontend assets

## Getting started

1. Install PHP dependencies:

   ```sh
   composer install
   ```

   On Windows, if Composer reports missing `pcntl` or `posix` extensions, use the provided script:

   ```sh
   composer run install:win
   ```

2. Create the local environment file:

   ```sh
   cp .env.example .env
   ```

   In PowerShell, use `Copy-Item .env.example .env`.

3. Configure the database and application settings in `.env`, then generate the application key and run migrations:

   ```sh
   php artisan key:generate
   php artisan migrate
   ```

4. Install frontend dependencies and build assets:

   ```sh
   npm install
   npm run build
   ```

5. Start the application:

   ```sh
   php artisan serve
   ```

Configure any required social provider, broadcasting, payment, and other third-party credentials in `.env`. Never commit real credentials.

## Development

Run the local server, queue listener, application logs, and Vite development server together:

```sh
composer run dev
```

Run the test suite:

```sh
composer test
```

Useful repository checks:

```sh
composer check:migrations
composer check:routes
composer check:openapi
```

## Documentation

- [OpenAPI contract](openapi/openapi.yaml)
- [Token operations runbook](docs/ops/token-operations-runbook.md)
- [Migration governance](docs/adr/ADR-002-migration-governance.md)
- [API contract canonicalization](docs/adr/ADR-001-api-contract-canonicalization.md)
- [Route baseline](docs/baselines/routes-baseline.md)
- [Schema baseline](docs/baselines/schema-baseline.md)

## Local and runtime data

Environment files, local databases, generated caches, credentials, private files, and uploaded media are intentionally excluded from Git. Provision or restore these separately for each environment.
