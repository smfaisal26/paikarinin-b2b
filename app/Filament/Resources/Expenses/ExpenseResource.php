<?php

namespace App\Filament\Resources\Expenses;

use App\Filament\Concerns\StaffCannotDelete;
use App\Models\Expense;
use App\Support\Uploads;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ExpenseResource extends Resource
{
    use StaffCannotDelete;

    protected static ?string $model = Expense::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'হিসাব';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'এক্সপেন্স (খরচ)';

    protected static ?string $modelLabel = 'খরচ';

    protected static ?string $pluralModelLabel = 'এক্সপেন্স (খরচ)';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('expenses.manage');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            DatePicker::make('expense_date')->label('তারিখ')->required()->default(today())->native(false)->displayFormat('d/m/Y'),
            TextInput::make('amount')->label('টাকা')->prefix('৳')->numeric()->minValue(0.01)->required(),
            TextInput::make('category')->label('খরচের ধরন')->required()->maxLength(100)
                ->datalist(fn () => Expense::categoryOptions())
                ->helperText('তালিকা থেকে বাছাই করুন বা নতুন লিখুন'),
            TextInput::make('title')->label('খরচের বিবরণ')->required()->maxLength(255)->placeholder('যেমন: ডিসেম্বরের দোকান ভাড়া'),
            Select::make('payment_method')->label('কিভাবে দেওয়া হয়েছে')->options(Expense::PAYMENT_METHODS)->default('cash'),
            FileUpload::make('receipt')->label('রসিদের ছবি (ঐচ্ছিক)')->image()->acceptedFileTypes(Uploads::IMAGE_TYPES)
                ->disk('public')->directory('expenses')->visibility('public'),
            Textarea::make('note')->label('নোট')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('expense_date', 'desc')
            ->columns([
                TextColumn::make('expense_date')->label('তারিখ')->date('d/m/Y')->sortable(),
                TextColumn::make('category')->label('ধরন')->badge()->color('gray')->searchable(),
                TextColumn::make('title')->label('বিবরণ')->searchable()->limit(40),
                TextColumn::make('amount')->label('টাকা')->money('BDT')->sortable()
                    ->summarize(Sum::make()->label('মোট')->money('BDT')),
                TextColumn::make('payment_method')->label('মাধ্যম')->formatStateUsing(fn (?string $state) => Expense::PAYMENT_METHODS[$state] ?? $state)->toggleable(),
                TextColumn::make('creator.name')->label('এন্ট্রি করেছেন')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('date')->label('তারিখ')
                    ->schema([
                        DatePicker::make('from')->label('শুরু')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('until')->label('শেষ')->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->query(fn (Builder $q, array $data) => $q
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('expense_date', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('expense_date', '<=', $d))),
                SelectFilter::make('category')->label('ধরন')->options(fn () => array_combine(Expense::categoryOptions(), Expense::categoryOptions())),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])->visible(fn () => auth()->user()?->isAdmin())]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageExpenses::route('/')];
    }
}
