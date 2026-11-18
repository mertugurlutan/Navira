<?php

return [
    // API tokens expire after 30 days; users can sign in again to obtain a new token.
    'expiration' => (int) env('SANCTUM_EXPIRATION', 43200),
];
