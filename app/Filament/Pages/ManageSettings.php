<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminOnly;
use App\Support\Settings;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Business rules the owner can change without code. New settings: add a field here
 * and a default in App\Support\Settings::DEFAULTS.
 */
class ManageSettings extends Page
{
    use AdminOnly;

    protected string $view = 'filament.pages.manage-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'সেটিংস';

    protected static ?string $title = 'সাইট সেটিংস';

    protected static ?string $navigationLabel = 'সাইট সেটিংস';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(Settings::all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('সাধারণ')->columns(2)->schema([
                TextInput::make('site_name')->label('সাইটের নাম')->required(),
                TextInput::make('currency_symbol')->label('মুদ্রা চিহ্ন')->required()->maxLength(5),
                TextInput::make('site_phone')->label('ফোন'),
                TextInput::make('site_email')->label('ইমেইল')->email(),
                TextInput::make('site_address')->label('ঠিকানা')->columnSpanFull(),
            ]),
            Section::make('দাম দেখার নিয়ম')->schema([
                Toggle::make('customer_approval_required')->label('ইমেইল ভেরিফাইয়ের পর অ্যাডমিন অনুমোদনও লাগবে')
                    ->helperText('চালু করলে নতুন কাস্টমার শুধু ইমেইল ভেরিফাই করে দাম দেখতে পারবে না, অ্যাডমিনকে "অনুমোদন" দিতে হবে।'),
                TextInput::make('guest_price_message')->label('গেস্টদের জন্য মেসেজ')->required(),
                TextInput::make('unverified_price_message')->label('ইমেইল ভেরিফাই না করাদের জন্য মেসেজ')->required(),
                TextInput::make('pending_approval_message')->label('অনুমোদনের অপেক্ষায় থাকাদের জন্য মেসেজ')->required(),
            ]),
        ]);
    }

    public function save(): void
    {
        foreach ($this->form->getState() as $key => $value) {
            if (array_key_exists($key, Settings::DEFAULTS)) {
                Settings::set($key, $value);
            }
        }

        Notification::make()->title('সেটিংস সেভ হয়েছে')->success()->send();
    }
}
