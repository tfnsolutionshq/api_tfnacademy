<?php

declare(strict_types=1);

namespace App\Actions\Home;

use App\Http\Resources\Blog\BlogPostCardResource;
use App\Http\Resources\Hub\HubAmenityResource;
use App\Http\Resources\Hub\HubSpaceResource;
use App\Http\Resources\Programmes\ProgrammeCardResource;
use App\Http\Resources\Testimonials\TestimonialResource;
use App\Models\BlogPost;
use App\Models\Certification;
use App\Models\HubAmenity;
use App\Models\HubSpace;
use App\Models\Programme;
use App\Models\Setting;
use App\Models\Testimonial;
use App\Support\Features;
use App\Support\HomeCache;
use App\Support\HubHours;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Builds and caches the aggregated homepage payload:
 * featured programmes, 3 latest blog posts, testimonials, hub teaser, and platform stats.
 */
final class GetHomeAggregate
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request): array
    {
        return HomeCache::remember(
            'aggregate',
            static function () use ($request): array {
                $featuredProgrammes = Programme::query()
                    ->published()
                    ->featured()
                    ->with(['category', 'levels', 'openCohorts'])
                    ->withCount('certifications')
                    ->orderBy('sort_order')
                    ->get();

                $latestBlogPosts = BlogPost::query()
                    ->published()
                    ->with('category')
                    ->orderByDesc('published_at')
                    ->orderByDesc('created_at')
                    ->limit(3)
                    ->get();

                $testimonials = Testimonial::query()
                    ->published()
                    ->with('programme')
                    ->orderBy('sort_order')
                    ->get();

                $hubSpaces = HubSpace::query()
                    ->active()
                    ->with('prices')
                    ->orderBy('sort_order')
                    ->get();

                $hubAmenities = HubAmenity::query()
                    ->active()
                    ->orderBy('sort_order')
                    ->get();

                $settings = Setting::query()
                    ->whereIn('key', ['hub_address', 'currency', 'features.hub'])
                    ->pluck('value', 'key');

                $hubAddress = is_string($settings->get('hub_address')) && trim((string) $settings->get('hub_address')) !== ''
                    ? trim((string) $settings->get('hub_address'))
                    : (string) config('tfn.hub.address', 'Awka, Nigeria');

                $currency = is_string($settings->get('currency')) && trim((string) $settings->get('currency')) !== ''
                    ? trim((string) $settings->get('currency'))
                    : (string) config('tfn.currency', 'NGN');

                $programmesCount = Programme::query()->published()->count();
                $certificationsCount = Certification::query()
                    ->whereHas('programmes', static function (Builder $query): void {
                        $query->where('is_published', true);
                    })
                    ->count();

                return [
                    'featured_programmes' => ProgrammeCardResource::collection($featuredProgrammes)->resolve($request),
                    'latest_blog_posts' => BlogPostCardResource::collection($latestBlogPosts)->resolve($request),
                    'testimonials' => TestimonialResource::collection($testimonials)->resolve($request),
                    'hub_teaser' => ! Features::isOn($settings->get('features.hub')) ? null : [
                        'address' => $hubAddress,
                        'closing_time' => HubHours::current()['closing_time'],
                        'currency' => $currency,
                        'spaces' => HubSpaceResource::collection($hubSpaces)->resolve($request),
                        'amenities' => HubAmenityResource::collection($hubAmenities)->resolve($request),
                    ],
                    'stats' => [
                        'programmes_count' => $programmesCount,
                        'certifications_count' => $certificationsCount,
                    ],
                ];
            },
        );
    }
}
