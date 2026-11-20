<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Blog\PublishScheduledBlogPosts;
use Illuminate\Console\Command;

class PublishScheduledBlogPostsCommand extends Command
{
    protected $signature = 'blog:publish-scheduled';

    protected $description = 'Publish scheduled blog posts whose published_at timestamp has arrived';

    public function handle(PublishScheduledBlogPosts $action): int
    {
        $publishedCount = $action->handle();

        $this->info(sprintf('Published %d scheduled blog post(s).', $publishedCount));

        return self::SUCCESS;
    }
}
