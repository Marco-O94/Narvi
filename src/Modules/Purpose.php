<?php

namespace Narvi\Core\Modules;

/**
 * Why a tool measures the visits. A visitor agrees to each purpose, but not to what is necessary: what the owner of the site exempted.
 */
enum Purpose: string
{
    case Necessary = 'necessary';
    case Statistics = 'statistics';
    case Marketing = 'marketing';
}
