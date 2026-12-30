<?php

namespace App\View\Components\Site;

use App\Models\Cinema;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\Component;

class Footer extends Component
{
    /** @var Collection<int, Cinema> */
    public Collection $cinemas;

    public function __construct()
    {
        $this->cinemas = Cinema::query()->where('is_active', true)->orderBy('name')->get();
    }

    public function render(): View
    {
        return view('components.site.footer');
    }
}
