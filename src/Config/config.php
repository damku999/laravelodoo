<?php

return [
    'host'       => env('ODOO_HOST', 'https://my-host.com'),  // should contain 'http://' or 'https://'
    'db'         => env('ODOO_DB', 'my-db'),

    // Odoo 19 and later: set an API key to use the JSON-2 API. Username and password are not needed then.
    'api-key'    => env('ODOO_API_KEY'),
    'timeout'    => env('ODOO_TIMEOUT', 30), // seconds, JSON-2 only

    // Odoo 18 and older: XML-RPC. Odoo removes it in version 22.
    'username'   => env('ODOO_USERNAME', 'my-username'),
    'password'   => env('ODOO_PASSWORD', 'my-password'),
    'api-suffix' => env('ODOO_API_SUFFIX', 'xmlrpc'), // 'xmlrpc' for version 7.0 and earlier, 'xmlrpc/2' from version 8.0

    // More Odoo servers. Use one with Odoo::connection('shop').
    // Values you leave out are taken from the main settings above.
    'connections' => [
        // 'shop' => ['host' => 'https://shop.example.com', 'db' => 'shop', 'api-key' => ''],
    ],
];