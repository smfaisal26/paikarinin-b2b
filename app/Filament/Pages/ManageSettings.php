<?php

namespace App\Filament\Pages;

use App\Enums\PaymentMethod;
use App\Filament\Concerns\AdminOnly;
use App\Services\Ai\ProductDescriptionWriter;
use App\Services\Courier\SteadfastService;
use App\Services\Sms\SmsService;
use App\Services\WalletService;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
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
        // Secrets are never sent to the browser; blank = keep the saved value.
        $this->form->fill(collect(Settings::all())->except(Settings::SECRETS)->all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('সাধারণ')->columns(2)->schema([
                TextInput::make('site_name')->label('সাইটের নাম')->required(),
                TextInput::make('currency_symbol')->label('মুদ্রা চিহ্ন')->required()->maxLength(5),
                TextInput::make('site_phone')->label('ওয়েবসাইটে দেখানোর ফোন'),
                TextInput::make('site_email')->label('ওয়েবসাইটে দেখানোর ইমেইল')->email()
                    ->autocomplete('off')
                    ->helperText('কাস্টমাররা এই ইমেইল দেখবে (ফুটার, ইনভয়েস)। অ্যাডমিন লগইনের ইমেইল এখানে দেবেন না।'),
                TextInput::make('site_address')->label('ঠিকানা')->columnSpanFull(),
                TagsInput::make('product_units')->label('পণ্যের একক')->columnSpanFull()->required()
                    ->helperText('নতুন একক লিখে Enter চাপুন। পণ্য যোগ করার সময় এখান থেকে বেছে নেওয়া যাবে।'),
            ]),
            Section::make('হোম পেইজ')->schema([
                Toggle::make('home_latest_enabled')->label('হোম পেইজে "নতুন পণ্য" দেখাবে'),
                Toggle::make('home_categories_enabled')->label('হোম পেইজে ক্যাটাগরি অনুযায়ী পণ্য দেখাবে')
                    ->helperText('"নতুন পণ্য"-এর পরে প্রতি ক্যাটাগরির আলাদা সেকশন, প্রতিটায় ৮টি পণ্য। যে ক্যাটাগরিতে পণ্য নেই সেটা আসে না। শুধু একটা-দুইটা ক্যাটাগরি লুকাতে চাইলে ক্যাটালগ › ক্যাটাগরি তালিকায় "হোম পেইজে" সুইচ ব্যবহার করুন।'),
            ]),
            Section::make('অ্যাকাউন্ট ভেরিফিকেশন ও SMS')->columns(2)
                ->description('নতুন কাস্টমার কীভাবে অ্যাকাউন্ট ভেরিফাই করবে বেছে নিন। মোবাইল OTP চালু করলে নিচে আপনার SMS কোম্পানির API তথ্য বসিয়ে সেভ করুন, তারপর উপরের "SMS টেস্ট" বাটনে চেক করুন।')
                ->schema([
                    Radio::make('verification_method')->label('ভেরিফিকেশন পদ্ধতি')->columnSpanFull()->inline()->required()
                        ->options(['email' => 'ইমেইলে লিংক', 'sms' => 'মোবাইলে OTP (SMS)']),
                    TextInput::make('sms_api_url')->label('SMS API URL')->columnSpanFull()->maxLength(1000)
                        ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                            if (filled($value) && (! str_contains($value, '{number}') || ! str_contains($value, '{message}'))) {
                                $fail('লিংকে নাম্বারের জায়গায় {number} আর মেসেজের জায়গায় {message} লিখতে হবে (যেমন (CONTACT NUMBER) মুছে {number})।');
                            }
                        })
                        ->placeholder('https://example.com/api/smsapi?api_key={api_key}&senderid={sender_id}&number={number}&message={message}')
                        ->helperText('SMS কোম্পানির দেওয়া লিংকটা বসান। নাম্বার, মেসেজ, API Key আর Sender ID-এর জায়গায় লিখুন {number}, {message}, {api_key}, {sender_id}।'),
                    TextInput::make('sms_api_key')->label('API Key')->password()->revealable()->autocomplete('new-password')
                        ->placeholder(fn () => filled(Settings::get('sms_api_key')) ? '•••••• সেভ করা আছে (বদলাতে নতুন দিন)' : 'API Key দিন'),
                    TextInput::make('sms_sender_id')->label('Sender ID')->maxLength(100),
                    Select::make('sms_method')->label('পাঠানোর ধরন')->options(['GET' => 'GET (সাধারণত এটাই)', 'POST' => 'POST'])->required(),
                    Select::make('sms_number_format')->label('নাম্বারের ফরম্যাট')->required()
                        ->options(['880' => '8801XXXXXXXXX', '01' => '01XXXXXXXXX']),
                    TextInput::make('sms_success_text')->label('সফল হলে উত্তরে যে লেখা থাকে (ঐচ্ছিক)')
                        ->helperText('যেমন: success বা 202। খালি রাখলে শুধু সার্ভারের উত্তর ঠিক আছে কিনা দেখা হবে।'),
                    Textarea::make('sms_otp_message')->label('OTP মেসেজ')->rows(2)->required()->columnSpanFull()
                        ->helperText('{code} এর জায়গায় ৬ সংখ্যার কোড বসবে।'),
                ]),
            Section::make('AI প্রোডাক্ট বিবরণ')->columns(2)
                ->description('চালু করলে পণ্য যোগ/এডিটের সময় "বিস্তারিত" ঘরের পাশে "AI দিয়ে লিখুন" বাটন আসবে। নাম আর সংক্ষিপ্ত বিবরণ থেকে বাংলায় বিস্তারিত লিখে দেবে। Claude API Key পাবেন platform.claude.com থেকে । খরচ আনুমানিক: Opus-এ প্রতি বিবরণে ৫-৭ টাকা, Sonnet-এ ৩ টাকার মতো, Haiku-তে ১ টাকারও কম।')
                ->schema([
                    Toggle::make('ai_enabled')->label('AI দিয়ে বিবরণ লেখা চালু')->columnSpanFull(),
                    TextInput::make('ai_api_key')->label('Claude API Key')->password()->revealable()->autocomplete('new-password')
                        ->placeholder(fn () => filled(Settings::get('ai_api_key')) ? '•••••• সেভ করা আছে (বদলাতে নতুন দিন)' : 'sk-ant-... দিন'),
                    Select::make('ai_model')->label('মডেল')->required()->options(ProductDescriptionWriter::MODELS),
                ]),
            Section::make('SEO (গুগল সার্চ)')->columns(2)
                ->description('হোমপেজ আর পণ্যের গুগল টাইটেল/ডেসক্রিপশন। প্রতিটি পণ্যের নিজস্ব SEO পণ্য এডিট পেজে "SEO" অংশে দেওয়া যায়।')
                ->schema([
                    TextInput::make('seo_home_title')->label('হোমপেজ টাইটেল')->maxLength(255)->columnSpanFull(),
                    Textarea::make('seo_home_description')->label('হোমপেজ ডেসক্রিপশন')->rows(2)->maxLength(500)->columnSpanFull(),
                    TextInput::make('seo_blog_title')->label('ব্লগ পেজ টাইটেল')->maxLength(255)->columnSpanFull(),
                    Textarea::make('seo_blog_description')->label('ব্লগ পেজ ডেসক্রিপশন')->rows(2)->maxLength(500)->columnSpanFull(),
                    TextInput::make('seo_product_title_template')->label('পণ্যের অটো টাইটেল')->maxLength(255)->required()
                        ->helperText('{name} = পণ্যের নাম, {category} = ক্যাটাগরি, {site} = সাইটের নাম। পণ্যে নিজের SEO টাইটেল না দিলে এটা ব্যবহার হবে।'),
                    TextInput::make('google_site_verification')->label('Google Search Console কোড')->maxLength(500)
                        ->helperText('Search Console › HTML tag থেকে পুরো <meta ...> লাইন বা শুধু content কোডটা বসান।'),
                    Toggle::make('seo_schema_mrp')->label('গুগলে MRP (খুচরা দাম) দেখাবে')->columnSpanFull()
                        ->helperText('চালু করলে যেসব পণ্যে MRP দেওয়া আছে, গুগল সার্চে দাম আর স্টক দেখাতে পারে। পাইকারি দাম কখনো দেখানো হয় না।'),
                    TextEntry::make('sitemap_url')->label('Sitemap (Search Console-এ জমা দিন)')
                        ->state(fn () => route('sitemap'))->copyable(),
                ]),
            Section::make('দাম দেখার নিয়ম')->schema([
                Toggle::make('customer_approval_required')->label('অ্যাকাউন্ট ভেরিফাইয়ের পর অ্যাডমিন অনুমোদনও লাগবে')
                    ->helperText('চালু করলে নতুন কাস্টমার শুধু ভেরিফাই করে দাম দেখতে পারবে না, অ্যাডমিনকে "অনুমোদন" দিতে হবে।'),
                TextInput::make('guest_price_message')->label('গেস্টদের জন্য মেসেজ')->required(),
                TextInput::make('unverified_price_message')->label('ভেরিফাই না করাদের জন্য মেসেজ')->required(),
                TextInput::make('pending_approval_message')->label('অনুমোদনের অপেক্ষায় থাকাদের জন্য মেসেজ')->required(),
            ]),
            Section::make('অর্ডার ও ডেলিভারি')->columns(2)->schema([
                Toggle::make('allow_backorder')->label('স্টক ০ হলেও অর্ডার নেওয়া হবে')->columnSpanFull()
                    ->helperText('চালু থাকলে স্টক শেষ হলেও কাস্টমার অর্ডার করতে পারবে, স্টক মাইনাসে যাবে। বন্ধ করলে স্টকের বেশি অর্ডার নেওয়া যাবে না।'),
                CheckboxList::make('payment_methods')->label('কাস্টমারের জন্য চালু পেমেন্ট পদ্ধতি')->columnSpanFull()
                    ->options(PaymentMethod::options())->columns(3)->required(),
                TextInput::make('shipping_inside_dhaka')->label('ডেলিভারি চার্জ: ঢাকার ভেতরে (৳)')->numeric()->minValue(0)->required(),
                TextInput::make('shipping_outside_dhaka')->label('ডেলিভারি চার্জ: ঢাকার বাইরে (৳)')->numeric()->minValue(0)->required(),
                TextInput::make('min_order_amount')->label('সর্বনিম্ন অর্ডার মূল্য (৳)')->numeric()->minValue(0)->required(),
                TextInput::make('low_stock_threshold')->label('কম স্টক সতর্কতা (পরিমাণ)')->numeric()->integer()->minValue(0)->required(),
                Textarea::make('invoice_note')->label('ইনভয়েসের নিচের লেখা')->rows(2)->columnSpanFull(),
                TextInput::make('invoice_shipping_note')->label('ডেলিভারি চার্জ নিয়ে নোট (ইনভয়েস, চেকআউট ও অর্ডার পেজে)')->columnSpanFull(),
            ]),
            Section::make('রেফারেল ওয়ালেট')->columns(3)
                ->description('কেউ রেফারেন্স নাম্বার দিয়ে রেজিস্ট্রেশন করলে, তার প্রতিটি ডেলিভারি সম্পন্ন অর্ডারের পণ্যের দামের (ডেলিভারি চার্জ বাদে) উপর ৫ ধাপে কমিশন ওয়ালেটে জমা হয়।')
                ->schema([
                    Toggle::make('referral_enabled')->label('রেফারেল চালু')->columnSpanFull(),
                    TextInput::make('referral_level_1')->label('ধাপ A: সরাসরি রেফারকারী')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required(),
                    TextInput::make('referral_level_2')->label('ধাপ B: A-কে যিনি রেফার করেছেন')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required(),
                    TextInput::make('referral_level_3')->label('ধাপ C: B-কে যিনি রেফার করেছেন')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required(),
                    TextInput::make('referral_level_4')->label('ধাপ D: C-কে যিনি রেফার করেছেন')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required(),
                    TextInput::make('referral_level_5')->label('ধাপ E: D-কে যিনি রেফার করেছেন')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required()
                        ->helperText('B থেকে E ধাপ কাস্টমারের অ্যাকাউন্টে দেখানো হয় না।'),
                ]),
            Section::make('কোর্স ও পার্টনার')->columns(3)
                ->description('কোর্স ফি অনুমোদন হলে ফি-র এই % রেফারকারীদের ওয়ালেটে যায়। শুধু পার্টনাররা (কোর্সে ভর্তি) ধাপ B থেকে E পায়, অর্ডার ও কোর্স দুটোতেই; সাধারণ কাস্টমার শুধু ধাপ A।')
                ->schema([
                    Toggle::make('courses_enabled')->label('কোর্স সিস্টেম চালু')->columnSpanFull(),
                    TextInput::make('course_referral_level_1')->label('কোর্স ফি: ধাপ A')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required(),
                    TextInput::make('course_referral_level_2')->label('কোর্স ফি: ধাপ B (শুধু পার্টনার)')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required(),
                    TextInput::make('course_referral_level_3')->label('কোর্স ফি: ধাপ C (শুধু পার্টনার)')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required(),
                    TextInput::make('course_referral_level_4')->label('কোর্স ফি: ধাপ D (শুধু পার্টনার)')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required(),
                    TextInput::make('course_referral_level_5')->label('কোর্স ফি: ধাপ E (শুধু পার্টনার)')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required(),
                    TextInput::make('club_commission_percent')->label('ক্লাব কমিশন')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required()
                        ->helperText('প্রতিটি কোর্স বিক্রির ফি থেকে এই % ক্লাব ফান্ডে জমবে। মাসে একবার সব ক্লাব মেম্বারের মধ্যে সমান ভাগ হবে (কোর্স › ক্লাব কমিশন)।'),
                    TextInput::make('club_referral_target')->label('ক্লাব মেম্বার হতে সরাসরি রেফার')->suffix('জন')->numeric()->integer()->minValue(1)->required()
                        ->helperText('যাদের কোর্স ফি অনুমোদন হয়েছে শুধু তাদের ধরা হয়।'),
                    TextInput::make('course_complete_percent')->label('ভিডিও কত % দেখলে সম্পন্ন')->suffix('%')->numeric()->integer()->minValue(1)->maxValue(100)->required(),
                    Textarea::make('course_payment_numbers')->label('পেমেন্ট নম্বর (কোর্স পেজে দেখাবে)')->rows(3)->columnSpan(2),
                    Textarea::make('course_payment_instructions')->label('পেমেন্টের নির্দেশনা')->rows(3)->columnSpanFull(),
                ]),
            Section::make('ভেন্ডর')->columns(3)->schema([
                TextInput::make('vendor_commission_default')->label('ডিফল্ট কমিশন')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required()
                    ->helperText('ডেলিভারি হওয়া ভেন্ডর পণ্যের দাম থেকে এই % Paikarinin রাখবে। প্রতিটি ভেন্ডরের জন্য আলাদা % দেওয়া যায়।'),
            ]),
            Section::make('পয়েন্ট ও গিফট')->columns(2)->schema([
                Toggle::make('points_enabled')->label('পয়েন্ট সিস্টেম চালু')->columnSpanFull(),
                TextInput::make('points_per_amount')->label('কত টাকার কেনাকাটায় ১ পয়েন্ট')->prefix('৳')
                    ->numeric()->integer()->minValue(1)->required()
                    ->helperText('অর্ডার "ডেলিভারি সম্পন্ন" হলে পণ্যের দামের (ডেলিভারি চার্জ বাদে) উপর পয়েন্ট যোগ হয়।'),
            ]),
            Section::make('Facebook Pixel')->columns(2)
                ->description('Events Manager থেকে Pixel ID আর Conversions API-র Access Token বসান। টোকেন এনক্রিপ্ট করে সেভ হয়, আর দেখানো হয় না।')
                ->schema([
                    TextInput::make('fb_pixel_id')->label('Pixel ID')->regex('/^\d{6,20}$/')
                        ->validationMessages(['regex' => 'Pixel ID শুধু সংখ্যা হবে।'])->autocomplete('off'),
                    TextInput::make('fb_capi_token')->label('Access Token (Conversions API)')->password()->revealable()
                        ->autocomplete('new-password')
                        ->placeholder(fn () => filled(Settings::get('fb_capi_token')) ? '•••••• সেভ করা আছে (বদলাতে নতুন দিন)' : 'Access Token দিন'),
                    TextInput::make('fb_test_event_code')->label('Test Event Code (ঐচ্ছিক)')
                        ->helperText('শুধু Events Manager-এ টেস্ট করার সময় দিন, পরে খালি করে দিন।'),
                ]),
            Section::make('কুরিয়ার: Steadfast')->columns(2)
                ->description('Steadfast মার্চেন্ট প্যানেল › API থেকে API Key ও Secret Key কপি করে এখানে বসান। কী-গুলো এনক্রিপ্ট করে সেভ হয় এবং আর দেখানো হয় না।')
                ->schema([
                    Toggle::make('steadfast_enabled')->label('Steadfast চালু')->columnSpanFull(),
                    TextInput::make('steadfast_api_key')->label('API Key')->password()->revealable()
                        ->placeholder(fn () => filled(Settings::get('steadfast_api_key')) ? '•••••• সেভ করা আছে (বদলাতে নতুন দিন)' : 'API Key দিন'),
                    TextInput::make('steadfast_secret_key')->label('Secret Key')->password()->revealable()
                        ->placeholder(fn () => filled(Settings::get('steadfast_secret_key')) ? '•••••• সেভ করা আছে (বদলাতে নতুন দিন)' : 'Secret Key দিন'),
                    TextInput::make('steadfast_base_url')->label('API Base URL')->url()->required()->columnSpanFull(),
                    Toggle::make('steadfast_auto_cod_payment')->label('ডেলিভারি হলে COD টাকা অটো পেমেন্ট হিসেবে যোগ হবে')->columnSpanFull(),
                    TextEntry::make('webhook_url')->label('Webhook URL (Steadfast প্যানেলে বসান)')
                        ->state(fn () => route('webhooks.steadfast'))->copyable(),
                    TextEntry::make('webhook_token')->label('Webhook Bearer Token')
                        ->state(fn () => Settings::get('steadfast_webhook_token') ?: 'নিচের "নতুন Webhook টোকেন" বাটনে তৈরি করুন')->copyable(),
                ]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        if ($error = $this->commissionOverLimit($state)) {
            Notification::make()->title('সেভ হয়নি')->body($error)->danger()->persistent()->send();

            return;
        }

        foreach ($state as $key => $value) {
            if (in_array($key, Settings::SECRETS, true) && blank($value)) {
                continue; // keep the saved secret
            }
            if (array_key_exists($key, Settings::DEFAULTS)) {
                Settings::set($key, $value);
            }
        }

        $this->form->fill(collect(Settings::all())->except(Settings::SECRETS)->all());
        Notification::make()->title('সেটিংস সেভ হয়েছে')->success()->send();
    }

    /** All commissions on one sale together can't be more than the sale itself. */
    private function commissionOverLimit(array $state): ?string
    {
        $sum = fn (string $prefix) => collect(range(1, WalletService::LEVELS))->sum(fn ($l) => (float) ($state["{$prefix}{$l}"] ?? 0));
        $order = round($sum('referral_level_'), 2);
        $course = round($sum('course_referral_level_') + (float) ($state['club_commission_percent'] ?? 0), 2);

        return match (true) {
            $order > 100 => "অর্ডারের রেফারেল কমিশন (A থেকে E) মোট {$order}% হয়েছে, ১০০%-এর বেশি দেওয়া যাবে না।",
            $course > 100 => "কোর্সের কমিশন (A থেকে E আর ক্লাব কমিশন) মোট {$course}% হয়েছে, ১০০%-এর বেশি দেওয়া যাবে না।",
            default => null,
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testSteadfast')->label('Steadfast কানেকশন টেস্ট')->icon(Heroicon::OutlinedSignal)->color('gray')
                ->action(function () {
                    try {
                        $balance = app(SteadfastService::class)->balance();
                        Notification::make()->title('Steadfast কানেক্টেড ✔')->body('ব্যালেন্স: ৳'.number_format($balance, 2))->success()->send();
                    } catch (\RuntimeException $e) {
                        Notification::make()->title('কানেক্ট হয়নি')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('testSms')->label('SMS টেস্ট')->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)->color('gray')
                ->schema([TextInput::make('phone')->label('কোন নাম্বারে টেস্ট SMS যাবে')->tel()->required()->regex('/^(\+?88)?01[3-9]\d{8}$/')])
                ->modalDescription('আগে SMS তথ্য সেভ করুন, তারপর টেস্ট করুন।')
                ->action(function (array $data) {
                    try {
                        $reply = app(SmsService::class)->send($data['phone'], 'Paikarinin টেস্ট SMS: SMS সেটআপ ঠিক আছে।');
                        Notification::make()->title('SMS পাঠানো হয়েছে ✔')->body('গেটওয়ের উত্তর: '.Str::limit($reply, 200))->success()->send();
                    } catch (\RuntimeException $e) {
                        Notification::make()->title('SMS যায়নি')->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
            Action::make('newWebhookToken')->label('নতুন Webhook টোকেন')->icon(Heroicon::OutlinedKey)->color('gray')
                ->requiresConfirmation()
                ->modalDescription('নতুন টোকেন তৈরি হলে Steadfast প্যানেলেও নতুনটা বসাতে হবে।')
                ->action(function () {
                    Settings::set('steadfast_webhook_token', Str::random(48));
                    Notification::make()->title('নতুন টোকেন তৈরি হয়েছে, নিচে কপি করুন')->success()->send();
                }),
        ];
    }
}
