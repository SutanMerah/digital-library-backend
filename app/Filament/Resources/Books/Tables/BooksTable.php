<?php

namespace App\Filament\Resources\Books\Tables;

use App\Models\Book;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class BooksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('cover_path')
                    ->label('Cover')
                    ->disk(fn (Book $record): string => $record->resolveCoverDisk())
                    ->visibility('public')
                    ->square(),
                TextColumn::make('title')
                    ->searchable()
                    ->sortable()
                    ->limit(40),
                TextColumn::make('author')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('categories.name')
                    ->badge()
                    ->separator(','),
                TextColumn::make('publication_year')
                    ->label('Year')
                    ->sortable(),
                TextColumn::make('page_count')
                    ->label('Pages')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        Book::STATUS_ACTIVE => 'success',
                        Book::STATUS_DRAFT => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('downloads_count')
                    ->counts('downloads')
                    ->label('Downloads')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        Book::STATUS_ACTIVE => 'Active',
                        Book::STATUS_DRAFT => 'Draft',
                        Book::STATUS_INACTIVE => 'Inactive',
                    ]),
                SelectFilter::make('categories')
                    ->relationship('categories', 'name'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
