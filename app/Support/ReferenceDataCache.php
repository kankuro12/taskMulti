<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\TaskStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class ReferenceDataCache
{
    public const ORGANIZATIONS_KEY = 'reference.organizations.active';

    public const STATUSES_KEY = 'reference.statuses.all';

    public function organizations(): Collection
    {
        $data = Cache::remember(
            self::ORGANIZATIONS_KEY,
            now()->addDay(),
            fn (): array => Organization::query()->where('is_active', true)->orderBy('name')->get()->toArray(),
        );

        return collect($data);
    }

    public function statuses(): Collection
    {
        $data = Cache::remember(
            self::STATUSES_KEY,
            now()->addDay(),
            fn (): array => TaskStatus::query()->orderBy('sort_order')->get()->toArray(),
        );

        return collect($data);
    }

    public function forgetOrganizations(): void
    {
        Cache::forget(self::ORGANIZATIONS_KEY);
    }

    public function forgetStatuses(): void
    {
        Cache::forget(self::STATUSES_KEY);
    }
}
