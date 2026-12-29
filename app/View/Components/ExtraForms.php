<?php

namespace App\View\Components;

use App\Models\ExtraForm;
use App\Services\ExtraForms as Forms;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\View\Component;

/** The own forms of the institution on the page of a record, with what was filled in. */
class ExtraForms extends Component
{
    /** @var Collection<int, ExtraForm> */
    public Collection $forms;

    public bool $canFill;

    public function __construct(public string $kind, public Model $record)
    {
        $this->forms = app(Forms::class)->of($kind, $record);
        $this->canFill = (bool) auth()->user()?->can(Forms::ABILITIES[$kind]);
    }

    public function shouldRender(): bool
    {
        return $this->forms->isNotEmpty();
    }

    public function render(): View|Closure|string
    {
        return view('components.extra-forms');
    }
}
