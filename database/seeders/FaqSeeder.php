<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Faq;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Idempotently seeds FAQs from docs/specs/lookups.json.
 */
class FaqSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('docs/specs/lookups.json');
        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Unable to read spec file: {$path}");
        }

        /** @var array{faqs: list<array{question: string, answer: string, sort_order: int}>} $spec */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        foreach ($spec['faqs'] as $faqData) {
            Faq::query()->firstOrCreate(
                ['question' => $faqData['question']],
                [
                    'answer' => $faqData['answer'],
                    'sort_order' => (int) $faqData['sort_order'],
                    'is_published' => true,
                ],
            );
        }
    }
}
