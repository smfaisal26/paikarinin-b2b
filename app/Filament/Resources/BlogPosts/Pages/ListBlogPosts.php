<?php

namespace App\Filament\Resources\BlogPosts\Pages;

use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Services\Ai\AutoBlogWriter;
use App\Services\Blog\AutoBlogPublisher;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListBlogPosts extends ListRecords
{
    protected static string $resource = BlogPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('autoPost')->label('AI দিয়ে এখনই একটা লেখা')->icon(Heroicon::OutlinedSparkles)->color('gray')
                ->visible(fn () => app(AutoBlogWriter::class)->isEnabled())
                ->requiresConfirmation()
                ->modalHeading('AI দিয়ে নতুন ব্লগ লেখা')
                ->modalDescription('AI নতুন একটা বিষয় বেছে রিসার্চ করে SEO-সহ পুরো লেখা আর ছবি দেবে। ২-৪ মিনিট লাগতে পারে, পেজ বন্ধ করবেন না। এটা আজকের অটো পোস্ট হিসেবে গণ্য হবে।')
                ->modalSubmitActionLabel('লিখুন')
                ->action(function () {
                    @set_time_limit(900);
                    try {
                        $post = app(AutoBlogPublisher::class)->run();
                    } catch (\RuntimeException $e) {
                        Notification::make()->title('লেখা হয়নি')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }
                    Notification::make()->title('নতুন লেখা তৈরি ✔')->body($post->title)->success()->send();
                    $this->redirect(BlogPostResource::getUrl('edit', ['record' => $post]));
                }),
            CreateAction::make(),
        ];
    }
}
