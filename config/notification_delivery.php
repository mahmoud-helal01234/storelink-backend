<?php

// Keep notification credentials in a dedicated cached config file. The
// production deploy preserves existing local config/services.php.
return [
    'client' => ['app_id' => env('CLIENT_OS_APP_ID'), 'token' => env('CLIENT_OS_TOKEN')],
    'store' => ['app_id' => env('STORE_OS_APP_ID'), 'token' => env('STORE_OS_TOKEN')],
];
