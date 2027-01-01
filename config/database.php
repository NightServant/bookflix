<?php

use Illuminate\Support\Str;
use Pdo\Mysql;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'sqlite'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'DEFERRED',
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
            // Each query is sent with its values in one round trip instead of a prepare, a run and a clean-up: a database far away (Neon) answers
            // every trip, so this cuts a catalogue import's trips by about two thirds. pgsql_owner must match (AppRoleTest). PHP 8.4 names the
            // constant on Pdo\Pgsql and PHP 8.5 deprecates the old name.
            'options' => extension_loaded('pdo_pgsql') ? [
                (defined('Pdo\Pgsql::ATTR_DISABLE_PREPARES') ? constant('Pdo\Pgsql::ATTR_DISABLE_PREPARES') : PDO::PGSQL_ATTR_DISABLE_PREPARES) => true,
            ] : [],
        ],

        // The same database as `pgsql`, connected as its OWNER: for migrations only (`php artisan migrate --force --database=pgsql_owner`), because the web app's
        // own role (`pgsql`) cannot change the schema (database/sql/app-role.sql, docs/SECURITY.md). Every DB_OWNER_* setting falls back to its `pgsql` value, so
        // local development and CI, which use one role for everything, change nothing. In production DB_OWNER_HOST is Neon's direct (unpooled) host.
        // A URL overrides the separate host and user settings, so when DB_URL is set, set DB_OWNER_URL too (or the owner connection inherits the app's URL).
        // The harvester's own database (D2-2): sources, raw records, files and licence evidence, never joined with the app's tables. Local-first on the same
        // server (database `bookflix_harvest`); moving it to its own Neon project is a change of these HARVEST_DB_* values only. Its migrations live in
        // database/migrations/harvest and run with `php artisan migrate --database=harvest --path=database/migrations/harvest`.
        'harvest' => [
            'driver' => 'pgsql',
            'url' => env('HARVEST_DB_URL'),
            'host' => env('HARVEST_DB_HOST', env('DB_HOST', '127.0.0.1')),
            'port' => env('HARVEST_DB_PORT', env('DB_PORT', '5432')),
            'database' => env('HARVEST_DB_DATABASE', 'bookflix_harvest'),
            'username' => env('HARVEST_DB_USERNAME', env('DB_USERNAME', 'root')),
            'password' => env('HARVEST_DB_PASSWORD', env('DB_PASSWORD', '')),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('HARVEST_DB_SSLMODE', env('DB_SSLMODE', 'prefer')),
        ],

        'pgsql_owner' => [
            'driver' => 'pgsql',
            'url' => env('DB_OWNER_URL', env('DB_URL')),
            'host' => env('DB_OWNER_HOST', env('DB_HOST', '127.0.0.1')),
            'port' => env('DB_OWNER_PORT', env('DB_PORT', '5432')),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_OWNER_USERNAME', env('DB_USERNAME', 'root')),
            'password' => env('DB_OWNER_PASSWORD', env('DB_PASSWORD', '')),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
            // Each query is sent with its values in one round trip instead of a prepare, a run and a clean-up: a database far away (Neon) answers
            // every trip, so this cuts a catalogue import's trips by about two thirds. pgsql_owner must match (AppRoleTest). PHP 8.4 names the
            // constant on Pdo\Pgsql and PHP 8.5 deprecates the old name.
            'options' => extension_loaded('pdo_pgsql') ? [
                (defined('Pdo\Pgsql::ATTR_DISABLE_PREPARES') ? constant('Pdo\Pgsql::ATTR_DISABLE_PREPARES') : PDO::PGSQL_ATTR_DISABLE_PREPARES) => true,
            ] : [],
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];
