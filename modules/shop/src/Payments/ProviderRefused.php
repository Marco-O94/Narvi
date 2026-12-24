<?php

namespace Narvi\Shop\Payments;

use RuntimeException;

/**
 * The provider said no. The message is for the panel, in plain words and without a secret.
 */
final class ProviderRefused extends RuntimeException {}
