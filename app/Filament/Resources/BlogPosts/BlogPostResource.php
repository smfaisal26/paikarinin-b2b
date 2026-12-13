<?php

namespace App\Filament\Resources\BlogPosts;

use App\Filament\Concerns\ManagesBlog;
use App\Filament\Support\BlogSeoSection;
use App\Models\BlogPost;
use App\Support\Uploads;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class BlogPostResource extends Resource
{
    use ManagesBlog;

    protected static ?string $model = BlogPost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|UnitEnum|null $navigationGroup = 'ব্লগ';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'ব্লগ পোস্ট';

    protected static ?string $pluralModelLabel = 'ব্লগ পোস্ট';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('লেখা')->columnSpan(2)->schema([
                TextInput::make('title')->label('শিরোনাম')->required()->maxLength(255)->live(onBlur: true),
                TextInput::make('slug')->label('লিংক (ইংরেজিতে, খালি = অটো)')->unique(ignoreRecord: true)->maxLength(255)
                    ->helperText('যেমন where-to-buy-wholesale-products। পাবলিশের পর বদলালে পুরনো শেয়ার করা লিংক কাজ করবে না।'),
                Textarea::make('excerpt')->label('সারসংক্ষেপ (তালিকায় দেখাবে)')->rows(2)->maxLength(500)->live(onBlur: true)
                    ->helperText('খালি = লেখার শুরু থেকে অটো'),
                RichEditor::make('content')->label('মূল লেখা')->required()
                    ->fileAttachmentsDisk('public')->fileAttachmentsDirectory('blog/content')->fileAttachmentsVisibility('public')
                    ->fileAttachmentsAcceptedFileTypes(Uploads::IMAGE_TYPES)->fileAttachmentsMaxSize(4096)
                    ->toolbarButtons([
                        ['bold', 'italic', 'underline', 'link'],
                        ['h2', 'h3'],
                        ['blockquote', 'bulletList', 'orderedList', 'table', 'attachFiles'],
                        ['undo', 'redo'],
                    ])
                    ->helperText('বড় অংশের জন্য H2, ছোট অংশের জন্য H3 ব্যবহার করুন। ছবি যোগ করতে 📎 চাপুন।'),
            ]),
            Section::make('পাবলিশ')->columnSpan(1)->schema([
                Select::make('status')->label('অবস্থা')->options(BlogPost::STATUSES)->default('draft')->required()->native(false),
                DateTimePicker::make('published_at')->label('পাবলিশের সময়')->seconds(false)
                    ->helperText('খালি = এখনই। ভবিষ্যতের সময় দিলে সেই সময়ে নিজে থেকে প্রকাশ হবে।'),
                Select::make('blog_category_id')->label('ক্যাটাগরি')->relationship('category', 'name')->searchable()->preload()
                    ->createOptionForm([TextInput::make('name')->label('নাম')->required()->maxLength(255)]),
                TagsInput::make('tags')->label('ট্যাগ')->placeholder('লিখে Enter চাপুন'),
                FileUpload::make('cover_image')->label('কভার ছবি')->image()->acceptedFileTypes(Uploads::IMAGE_TYPES)
                    ->disk('public')->directory('blog')->maxSize(4096)->imageEditor()->helperText('ভালো মাপ 1200×630'),
                Toggle::make('is_featured')->label('উপরে দেখাবে (ফিচার্ড)'),
            ]),
            BlogSeoSection::make(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                ImageColumn::make('cover_image')->label('')->disk('public')->square(),
                TextColumn::make('title')->label('শিরোনাম')->searchable()->limit(60)->wrap(),
                TextColumn::make('category.name')->label('ক্যাটাগরি')->placeholder('—'),
                TextColumn::make('status')->label('অবস্থা')->badge()
                    ->formatStateUsing(fn (string $state, BlogPost $record) => $state === 'published' && ! $record->isPublished()
                        ? 'শিডিউলড' : (BlogPost::STATUSES[$state] ?? $state))
                    ->color(fn (string $state, BlogPost $record) => $record->isPublished() ? 'success' : ($state === 'published' ? 'info' : 'gray')),
                TextColumn::make('published_at')->label('পাবলিশ')->dateTime('d M Y, h:i A')->sortable()->placeholder('—'),
                TextColumn::make('views')->label('ভিউ')->numeric()->sortable(),
                IconColumn::make('is_featured')->label('ফিচার্ড')->boolean(),
            ])
            ->filters([
                SelectFilter::make('status')->label('অবস্থা')->options(BlogPost::STATUSES),
                SelectFilter::make('blog_category_id')->label('ক্যাটাগরি')->relationship('category', 'name'),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBlogPosts::route('/'),
            'create' => Pages\CreateBlogPost::route('/create'),
            'edit' => Pages\EditBlogPost::route('/{record}/edit'),
        ];
    }
}
