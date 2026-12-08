<?php

namespace App\Http\Controllers;

use App\Queries\SourceHealth;
use App\Queries\SourceStatus;
use Illuminate\View\View;

class StatusController extends Controller
{
    public function __invoke(SourceHealth $health): View
    {
        $sources = $health->all();
        $active = $sources->where('state', '!=', SourceStatus::INACTIVE);

        return view('status.index', [
            'sources' => $sources,
            'activeCount' => $active->count(),
            'healthyCount' => $active->where('state', SourceStatus::HEALTHY)->count(),
        ]);
    }
}
