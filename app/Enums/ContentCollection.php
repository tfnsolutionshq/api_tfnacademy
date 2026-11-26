<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The website content collections managed through /api/v1/admin/content (admin spec section 10).
 */
enum ContentCollection: string
{
    case Blog = 'blog';
    case Stories = 'stories';
    case Talent = 'talent';
    case Careers = 'careers';
    case Faqs = 'faqs';
    case Videos = 'videos';

    /**
     * Route parameter holding the record id.
     */
    public function parameter(): string
    {
        return match ($this) {
            self::Blog => 'post',
            self::Stories => 'story',
            self::Talent => 'talentProfile',
            self::Careers => 'careerRole',
            self::Faqs => 'faq',
            self::Videos => 'video',
        };
    }

    /**
     * Permission for one of: view-any, view, create, update, delete, publish.
     */
    public function permission(string $ability): string
    {
        $resource = $this === self::Stories ? 'testimonials' : $this->value;

        // Only talent has a separate `view`, and the catalogue has no `careers.publish`.
        if ($ability === 'view' && $this !== self::Talent) {
            $ability = 'view-any';
        }

        if ($ability === 'publish' && $this === self::Careers) {
            $ability = 'update';
        }

        return "{$resource}.{$ability}";
    }

    /**
     * Feature flag that switches this collection off, if any.
     */
    public function featureFlag(): ?string
    {
        return match ($this) {
            self::Talent => 'talent',
            self::Careers => 'careers',
            default => null,
        };
    }

    /**
     * `image`, `video`, or null when the collection takes no upload.
     */
    public function mediaKind(): ?string
    {
        return match ($this) {
            self::Blog, self::Stories, self::Talent => 'image',
            self::Videos => 'video',
            self::Careers, self::Faqs => null,
        };
    }
}
