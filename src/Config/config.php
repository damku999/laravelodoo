<?php

return [
    'api-suffix' => 'xmlrpc',     // 'xmlrpc' from version 7.0 and earlier, 'xmlrpc/2' from version 8.0 and above.

    //Credentials
    'host'       => 'https://my-host.com',  // should contain 'http://' or 'https://'
    'db'         => 'my-db',
    'username'   => 'my-username',
    'password'   => 'my-password',

    // More Odoo servers. Use one with Odoo::connection('shop').
    // Values you leave out are taken from the main settings above.
    'connections' => [
        // 'shop' => ['host' => 'https://shop.example.com', 'db' => 'shop', 'username' => '', 'password' => ''],
    ],
];