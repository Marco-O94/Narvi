<?php

namespace Narvi\Shop\Payments;

use RuntimeException;

/**
 * The provider did not answer, or nobody connected it. Nothing is known: ask again later.
 */
final class ProviderUnreachable extends RuntimeException {}
