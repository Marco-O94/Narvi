<?php

namespace App;

use RuntimeException;

/**
 * Why PublicFetch did not read an address, in words for the person who typed it. It never holds the address or what was answered.
 */
final class FetchRefused extends RuntimeException
{
    /** The code when the answer has more bytes than the caller takes. */
    public const int TOO_LARGE = 413;
}
