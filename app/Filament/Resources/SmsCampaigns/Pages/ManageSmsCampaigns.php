<?php

namespace App\Filament\Resources\SmsCampaigns\Pages;

use App\Filament\Resources\SmsCampaigns\SmsCampaignResource;
use App\Models\SmsCampaign;
use App\Services\Sms\SmsService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSmsCampaigns extends ManageRecords
{
    protected static string $resource = SmsCampaignResource::class;

    public function getSubheading(): ?string
    {
        return app(SmsService::class)->isConfigured() ? null
            : 'SMS API এখনো সেট করা নেই। সেটিংস › সাইট সেটিংস › "অ্যাকাউন্ট ভেরিফিকেশন ও SMS" অংশে API তথ্য বসান।';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('নতুন SMS')->modalHeading('নতুন SMS')->modalSubmitActionLabel('পাঠান')->createAnother(false)
                ->mutateDataUsing(fn (array $data) => SmsCampaignResource::normalize($data) + ['created_by' => auth()->id()])
                ->after(fn (SmsCampaign $record) => SmsCampaignResource::logCreated($record))
                ->successNotificationTitle('SMS তালিকায় যোগ হয়েছে, সময় হলে নিজে থেকে যাবে'),
        ];
    }
}
