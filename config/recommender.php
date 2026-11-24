<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Programme Recommender Mapping (rules.md section 15)
    |--------------------------------------------------------------------------
    |
    | Note: Since the original HTML prototype (INT_MAP, TECH) is outside this
    | repository, this mapping is derived from the 5 categories and 19 slugs
    | in docs/specs/programmes.json and can be tuned via config without code edits.
    |
    */
    'interest_map' => [
        'software' => ['fullstack', 'frontend', 'backend', 'mobile'],
        'infra' => ['cloud', 'cyber', 'network', 'itsupport'],
        'data' => ['data', 'ai', 'backend', 'product'],
        'creative' => ['graphics', 'video', 'marketing', 'branding'],
        'business' => ['product', 'project', 'business', 'va'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Programme Technical Levels (0 = creative/people, 1 = mixed, 2 = very technical)
    |--------------------------------------------------------------------------
    */
    'tech_levels' => [
        'frontend' => 2,
        'backend' => 2,
        'fullstack' => 2,
        'mobile' => 2,
        'cloud' => 2,
        'cyber' => 2,
        'network' => 2,
        'itsupport' => 1,
        'data' => 1,
        'ai' => 1,
        'marketing' => 1,
        'product' => 1,
        'project' => 1,
        'social' => 0,
        'graphics' => 0,
        'video' => 0,
        'branding' => 0,
        'business' => 0,
        'va' => 0,
    ],
];
