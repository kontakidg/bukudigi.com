<?php

namespace App\Filament\Support;

use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

class TableTools
{
    public static function dateRange(string $column, string $label): Filter
    {
        return Filter::make($column)
            ->form([
                DatePicker::make('from')->label("$label dari"),
                DatePicker::make('until')->label("$label sampai"),
            ])
            ->columns(2)->columnSpanFull()
            ->query(fn (Builder $query, array $data) => $query
                ->when($data['from'] ?? null, fn ($q, $d) => $q->where($column, '>=', CarbonImmutable::parse($d)->startOfDay()))
                ->when($data['until'] ?? null, fn ($q, $d) => $q->where($column, '<=', CarbonImmutable::parse($d)->endOfDay())));
    }

    public static function report(string $done, int $count, int $total, string $why): void
    {
        $skipped = $total - $count;
        Notification::make()->title("$count $done")
            ->body($skipped ? "$skipped dilewati: $why" : null)
            ->{$count ? 'success' : 'warning'}()->send();
    }
}
