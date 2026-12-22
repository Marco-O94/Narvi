<?php

return [

    // No guard to try first: only a token authenticates, never the session of the panel.
    'guard' => [],

    // The panel is not a separate front end, so nothing asks for the CSRF cookie route of the package.
    'routes' => false,

];
