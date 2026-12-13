<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Account Details')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->email()
                            ->required()
                            ->unique(User::class, 'email', ignoreRecord: true)
                            ->maxLength(255),
                        TextInput::make('firebase_uid')
                            ->label('Firebase UID')
                            ->maxLength(255)
                            ->unique(User::class, 'firebase_uid', ignoreRecord: true),
                        TextInput::make('password')
                            ->password()
                            ->revealable()
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->minLength(8),
                        Select::make('role')
                            ->options([
                                User::ROLE_USER => 'User',
                                User::ROLE_ADMIN => 'Admin',
                            ])
                            ->default(User::ROLE_USER)
                            ->required(),
                        Toggle::make('is_active')
                            ->label('Active Account')
                            ->default(true),
                    ]),
            ]);
    }
}
