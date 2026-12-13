<?php

namespace App\Filament\Resources\Books\Schemas;

use App\Models\Book;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BookForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Book Information')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('author')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('publisher')
                            ->maxLength(255),
                        TextInput::make('publication_year')
                            ->numeric()
                            ->minValue(1000)
                            ->maxValue((int) date('Y') + 1),
                        TextInput::make('page_count')
                            ->numeric()
                            ->minValue(1),
                        Select::make('status')
                            ->options([
                                Book::STATUS_ACTIVE => 'Active',
                                Book::STATUS_DRAFT => 'Draft',
                                Book::STATUS_INACTIVE => 'Inactive',
                            ])
                            ->default(Book::STATUS_ACTIVE)
                            ->required(),
                        Select::make('categories')
                            ->relationship('categories', 'name')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->columnSpanFull(),
                        Textarea::make('description')
                            ->rows(4)
                            ->columnSpanFull(),
                    ]),
                Section::make('Files')
                    ->columns(2)
                    ->schema([
                        FileUpload::make('cover_path')
                            ->label('Book Cover')
                            ->disk(fn (): string => Book::coversDisk())
                            ->directory('covers')
                            ->visibility('public')
                            ->image()
                            ->imageEditor()
                            ->maxSize(5120),
                        FileUpload::make('file_path')
                            ->label('PDF File')
                            ->disk(fn (): string => Book::booksDisk())
                            ->directory('books')
                            ->visibility('private')
                            ->acceptedFileTypes(['application/pdf'])
                            ->maxSize(307200)
                            ->required(),
                    ]),
            ]);
    }
}
