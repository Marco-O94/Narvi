<?php

use App\Mcp\Servers\NarviServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::local('narvi', NarviServer::class);

Mcp::web('/mcp', NarviServer::class)->middleware(['auth:sanctum', 'throttle:mcp']);
