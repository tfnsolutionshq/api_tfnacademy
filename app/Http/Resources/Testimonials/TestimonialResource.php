<?php

declare(strict_types=1);

namespace App\Http\Resources\Testimonials;

use App\Models\Testimonial;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Testimonial
 */
class TestimonialResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_name' => $this->student_name,
            'programme_slug' => $this->programme?->slug,
            'programme_label' => $this->programme_label,
            'quote' => $this->quote,
            'sort_order' => $this->sort_order,
            'photo_url' => $this->photoUrl(),
        ];
    }
}
