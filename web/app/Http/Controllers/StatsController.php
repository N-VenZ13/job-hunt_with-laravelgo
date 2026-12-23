<?php

namespace App\Http\Controllers;

use App\Models\Tag;
use App\Queries\JobStats;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StatsController extends Controller
{
    public function __invoke(Request $request, JobStats $stats): View
    {
        // An unknown ?category= simply shows every category.
        $category = $request->string('category')->toString();
        $category = array_key_exists($category, Tag::CATEGORIES) ? $category : null;

        $tags = $stats->topTags($category);

        return view('stats.index', [
            'summary' => $stats->summary(),
            'tags' => $tags,
            // Named in the heading only when nothing shares first place with it.
            'leader' => $tags->where('companies', $tags->max('companies'))->count() === 1 ? $tags->first() : null,
            'category' => $category,
            'cities' => $stats->cities(),
            'weeks' => $stats->weeklyNew(),
        ]);
    }
}
