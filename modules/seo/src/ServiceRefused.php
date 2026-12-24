<?php

namespace Narvi\Seo;

use RuntimeException;

/**
 * Another service did not do what was asked. The message is in plain words, for the panel and without a secret.
 */
class ServiceRefused extends RuntimeException {}
