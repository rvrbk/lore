<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Redirect Domains
    |--------------------------------------------------------------------------
    |
    | Anyone can register an OAuth client, so this is what decides where a
    | sign-in may be sent back to: only Claude's own apps. Add a domain here to
    | let another service connect through the browser.
    |
    */

    'redirect_domains' => [
        'https://claude.ai',
        'https://claude.com',
    ],

];
