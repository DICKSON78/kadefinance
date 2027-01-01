<?php

namespace App\Services;

use App\Models\OfficePaper;

/** Somebody else saved the paper meanwhile. */
class PaperChanged extends \DomainException
{
    public function __construct(public readonly OfficePaper $paper)
    {
        parent::__construct('Somebody else saved this paper after you opened it.');
    }
}
