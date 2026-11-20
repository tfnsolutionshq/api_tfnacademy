<?php

declare(strict_types=1);

namespace App\Actions\Testimonials;

use App\Models\Testimonial;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lists published testimonials ordered by sort_order.
 */
final class ListPublicTestimonials
{
    /**
     * @return Collection<int, Testimonial>
     */
    public function handle(): Collection
    {
        return Testimonial::query()
            ->published()
            ->with('programme')
            ->orderBy('sort_order')
            ->get();
    }
}
