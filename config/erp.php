<?php

/*
 * Optional read-only lookup of a document (παραστατικό) in the company's ERP database, so the
 * inspection form can fill in the customer, carrier, site… as soon as the number is typed.
 * Nothing is ever written to the ERP. Credentials live only in .env; the query and the column
 * mapping live in a YAML file on the server (see docs/ERP.md and docs/erp.example.yaml).
 */
return [
    'enabled' => (bool) env('ERP_ENABLED', false),

    // dblib (SQL Server through FreeTDS: sudo apt install php-sybase), sqlsrv (SQL Server with Microsoft's
    // driver), mysql, mariadb or pgsql. SQLite is only used by the tests.
    'driver' => env('ERP_DRIVER', 'dblib'),
    'host' => env('ERP_HOST', env('ERP_IP')),
    'port' => env('ERP_PORT'),
    'database' => env('ERP_DATABASE'),
    'username' => env('ERP_USERNAME'),
    'password' => env('ERP_PASSWORD'),

    // Seconds to wait for the ERP before giving up (the form then just stays manual).
    'timeout' => (int) env('ERP_TIMEOUT', 5),

    // Set when the ERP stores text in a legacy code page, e.g. Windows-1253 for Greek.
    'encoding' => env('ERP_ENCODING'),

    // Where the query and the column mapping are kept (not in git).
    'mapping_file' => env('ERP_MAPPING_FILE', storage_path('app/erp.yaml')),
];
