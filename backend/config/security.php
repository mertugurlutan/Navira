<?php

return [
    /*
     * Content-Security-Policy for every response. Web pages use only same-origin
     * scripts (no inline code) and Google Fonts. The same value must be set on the
     * web server for static files (see deploy/nginx-security-headers.conf).
     */
    'csp' => env('CONTENT_SECURITY_POLICY', implode('; ', [
        "default-src 'self'",
        "script-src 'self'",
        "style-src 'self' https://fonts.googleapis.com",
        "font-src 'self' https://fonts.gstatic.com",
        "img-src 'self' data:",
        "connect-src 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'none'",
    ])),
];
