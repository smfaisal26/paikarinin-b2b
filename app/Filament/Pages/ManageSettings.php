<?php

namespace App\Filament\Pages;

use App\Enums\PaymentMethod;
use App\Filament\Concerns\AdminOnly;
use App\Support\Settings;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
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
            Section::make('অর্ডার ও ডেলিভারি')->columns(2)->schema([
                CheckboxList::make('payment_methods')->label('কাস্টমারের জন্য চালু পেমেন্ট পদ্ধতি')->columnSpanFull()
                    ->options(PaymentMethod::options())->columns(3)->required(),
                TextInput::make('shipping_inside_dhaka')->label('ডেলিভারি চার্জ: ঢাকার ভেতরে (৳)')->numeric()->minValue(0)->required(),
                TextInput::make('shipping_outside_dhaka')->label('ডেলিভারি চার্জ: ঢাকার বাইরে (৳)')->numeric()->minValue(0)->required(),
                TextInput::make('min_order_amount')->label('সর্বনিম্ন অর্ডার মূল্য (৳)')->numeric()->minValue(0)->required(),
                TextInput::make('low_stock_threshold')->label('কম স্টক সতর্কতা (পরিমাণ)')->numeric()->integer()->minValue(0)->required(),
                Textarea::make('invoice_note')->label('ইনভয়েসের নিচের লেখা')->rows(2)->columnSpanFull(),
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
