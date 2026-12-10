<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (CORS)
|--------------------------------------------------------------------------
|
| The framework's global CORS handling is turned off on purpose (no paths). The public API (`/api/v1/public/*`)
| answers CORS itself in `ResolveHotelFromPublicApiKey`, because each hotel decides which websites may use it.
|
*/

return [

    'paths' => [],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
