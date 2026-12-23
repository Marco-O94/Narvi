<?php

namespace App\Updates;

use RuntimeException;

/**
 * An update that did not begin: nothing has changed.
 */
final class Refused extends RuntimeException {}
