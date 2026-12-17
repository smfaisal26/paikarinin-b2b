<?php

namespace App\Console\Commands;

use App\Services\Blog\AutoBlogPublisher;
use Illuminate\Console\Command;

class BlogAutoPost extends Command
{
    protected $signature = 'blog:auto-post {--force : Write one now even if today\'s post is done}';

    protected $description = 'Write and publish the daily AI blog post when it is due';

    public function handle(AutoBlogPublisher $publisher): int
    {
        if (! $this->option('force') && ! $publisher->isDue()) {
            $this->info('Not due.');

            return self::SUCCESS;
        }

        try {
            $post = $publisher->run();
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Saved: '.$post->title.' ('.route('blog.show', $post).')');

        return self::SUCCESS;
    }
}
