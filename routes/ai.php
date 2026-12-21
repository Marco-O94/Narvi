<?php

use App\Mcp\Servers\NarviServer;
use Laravel\Mcp\Facades\Mcp;

// Local only: a web server needs token authentication, which does not exist yet.
Mcp::local('narvi', NarviServer::class);
