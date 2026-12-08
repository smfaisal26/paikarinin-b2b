<?php

namespace App\View\Components;

use App\Support\SkillSite;
use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    public function __construct(public ?string $title = null, public ?string $description = null) {}

    public function render(): View
    {
        return view(SkillSite::isCurrent() ? 'layouts.skill' : 'layouts.app');
    }
}
