<?php

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;

/** One page of a list, with what the tools above its table need to know. */
class ListPage extends LengthAwarePaginator
{
    /** @var array<string, string> value of the "sort" field => words shown */
    public array $sorts = [];

    /** Whether the tools carry a search box; false when the page has its own. */
    public bool $searches = false;

    /** The start of the names of the fields, so that two lists on one page stay apart. */
    public function prefix(): string
    {
        return $this->pageName === 'page' ? '' : $this->pageName.'_';
    }
}
