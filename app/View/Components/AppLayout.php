<?php

namespace App\View\Components;

use App\Support\SkillSite;
use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    /** @param  array  $seo  Search tags from App\Support\Seo (title, description, canonical, image, robots, schema). */
    public function __construct(public ?string $title = null, public ?string $description = null, public array $seo = []) {}

    public function render(): View
    {
        return view(SkillSite::isCurrent() ? 'layouts.skill' : 'layouts.app');
    }
}
