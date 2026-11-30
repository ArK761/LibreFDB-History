<?php

return [
    // Separate MariaDB/MySQL database where the FDB history is stored.
    // Survives device deletion and LibreNMS reinstallation.
    'database' => env('LIBREFDB_DB_DATABASE', 'librefdb_history'),
];
