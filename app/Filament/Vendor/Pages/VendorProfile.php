<?php

namespace App\Filament\Vendor\Pages;

use Filament\Auth\Pages\EditProfile;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/** Vendor's own profile: shop info, default commission (read-only) and password change. */
class VendorProfile extends EditProfile
{
    public static function getLabel(): string
    {
        return 'ভেন্ডর প্রোফাইল';
    }

    public function form(Schema $schema): Schema
    {
        $vendor = auth()->user()->vendor;

        return $schema->components([
            Section::make('দোকানের তথ্য')->schema([
                TextEntry::make('shop')->label('দোকান')->state($vendor?->name),
                TextEntry::make('default_commission')->label('ডিফল্ট কমিশন')
                    ->state(($vendor?->commissionPercent() ?? 0).'%')
                    ->helperText('পণ্যে আলাদা কমিশন না দিলে এই % প্রযোজ্য। ডেলিভারি হওয়া বিক্রির উপর কাটা হয়।'),
                TextEntry::make('pickup')->label('পিকআপ ঠিকানা')->state($vendor?->pickup_address)->placeholder('—'),
            ]),
            Section::make('আমার অ্যাকাউন্ট')->schema([
                $this->getNameFormComponent(),
                TextInput::make('phone')->label('মোবাইল')->tel()->maxLength(30),
                $this->getEmailFormComponent()->disabled()->dehydrated(false)->helperText('ইমেইল বদলাতে অ্যাডমিনকে বলুন।'),
            ]),
            Section::make('পাসওয়ার্ড পরিবর্তন')->description('বদলাতে না চাইলে খালি রাখুন।')->schema([
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]),
        ]);
    }
}
