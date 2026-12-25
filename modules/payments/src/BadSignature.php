<?php

namespace Narvi\Payments;

use RuntimeException;

/**
 * The message is not surely from the provider.
 */
final class BadSignature extends RuntimeException {}
