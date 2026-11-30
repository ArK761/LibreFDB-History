<?php

/*
 * LibreFDB-History configuration.
 *
 * The plugin only READS from the LibreNMS database.
 * Everything it writes goes to its own database (default: librefdb_history).
 *
 * By default the same MariaDB server and credentials as LibreNMS are used.
 * Any value can be overridden in /opt/librenms/.env with LIBREFDB_DB_* variables.
 */
return [
    'connection' => [
        'host' => env('LIBREFDB_DB_HOST', env('DB_HOST', 'localhost')),
        'port' => env('LIBREFDB_DB_PORT', env('DB_PORT', '3306')),
        'database' => env('LIBREFDB_DB_DATABASE', 'librefdb_history'),
        'username' => env('LIBREFDB_DB_USERNAME', env('DB_USERNAME', 'librenms')),
        'password' => env('LIBREFDB_DB_PASSWORD', env('DB_PASSWORD', '')),
        'unix_socket' => env('LIBREFDB_DB_SOCKET', env('DB_SOCKET', '')),
    ],
];
