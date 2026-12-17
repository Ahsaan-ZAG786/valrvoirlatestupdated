<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

class PlaceholderController extends Controller
{
    public const SECTIONS = [
        'collections' => ['title' => 'Collections', 'stage' => 'a later stage'],
        'customers' => ['title' => 'Customers', 'stage' => 'Stage 4'],
        'discounts' => ['title' => 'Discounts', 'stage' => 'Stage 4'],
        'pages' => ['title' => 'Content & Pages', 'stage' => 'Stage 5'],
        'blog' => ['title' => 'Blog', 'stage' => 'Stage 5'],
        'theme' => ['title' => 'Theme Editor', 'stage' => 'Stage 5'],
        'media' => ['title' => 'Media Library', 'stage' => 'a later stage'],
        'analytics' => ['title' => 'Analytics', 'stage' => 'Stage 4'],
    ];

    public function section(string $section)
    {
        abort_unless(isset(self::SECTIONS[$section]), 404);

        return view('admin.section', [
            'title' => self::SECTIONS[$section]['title'],
            'stage' => self::SECTIONS[$section]['stage'],
        ]);
    }
}
