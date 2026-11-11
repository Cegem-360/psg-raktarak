<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Livewire\Concerns\ProvidesOfficeSearchForm;
use App\Livewire\Concerns\RendersAsPage;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class OfficesForRent extends Component
{
    use ProvidesOfficeSearchForm;
    use RendersAsPage;

    public function render(): View
    {
        return $this->asPage(view('pages.offices-for-rent'), [['name' => __('Warehouses for rent'), 'url' => localized_route('kiado-raktarak')]]);
    }
}
