<?php

namespace Narvi\Core\Modules;

/**
 * Why a tool measures the visits, which decides whether a visitor must agree first.
 */
enum Purpose: string
{
    case Necessary = 'necessary';
    case Statistics = 'statistics';
    case Marketing = 'marketing';
}
