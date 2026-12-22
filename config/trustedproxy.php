<?php

return [

    // Whose X-Forwarded-* headers are believed: addresses and ranges separated by commas, or "*" for whoever connects.
    // Null is nobody: a visitor could otherwise choose the scheme, the host and the address the site sees.
    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
