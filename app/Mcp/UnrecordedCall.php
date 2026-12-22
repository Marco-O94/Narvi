<?php

namespace App\Mcp;

use RuntimeException;

/**
 * A write over HTTP left no line in the audit log, so it must not happen. The previous exception says why.
 */
final class UnrecordedCall extends RuntimeException {}
