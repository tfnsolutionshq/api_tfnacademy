<?php

declare(strict_types=1);

namespace App\Actions\Faqs;

use App\Models\Faq;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lists published FAQs ordered by sort_order.
 */
final class ListPublicFaqs
{
    /**
     * @return Collection<int, Faq>
     */
    public function handle(): Collection
    {
        return Faq::query()
            ->published()
            ->orderBy('sort_order')
            ->get();
    }
}
