<?php

namespace App\Filament\Widgets;

use App\Models\Book;
use App\Models\Category;
use App\Models\Download;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class LibraryStatsOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $activeBooks = Book::query()->active()->count();
        $totalBooks = Book::query()->count();
        $totalCategories = Category::query()->count();
        $activeUsers = User::query()->where('is_active', true)->count();
        $totalDownloads = Download::query()->count();

        return [
            Stat::make('Active Books', $activeBooks)
                ->description("{$totalBooks} total catalog records")
                ->color('success'),
            Stat::make('Categories', $totalCategories)
                ->description('Organized book topics')
                ->color('info'),
            Stat::make('Active Users', $activeUsers)
                ->description('Registered readers & admins')
                ->color('primary'),
            Stat::make('Total Downloads', $totalDownloads)
                ->description('Server PDF downloads')
                ->color('warning'),
        ];
    }
}
