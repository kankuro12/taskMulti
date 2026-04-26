<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrganizationRequest;
use App\Http\Requests\UpdateOrganizationRequest;
use App\Models\Organization;
use App\Support\ReferenceDataCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OrganizationController extends Controller
{
    public function index(): View
    {
        return view('admin.organizations.index', [
            'organizations' => Organization::query()->orderBy('name')->get(),
        ]);
    }

    public function store(StoreOrganizationRequest $request, ReferenceDataCache $referenceDataCache): RedirectResponse
    {
        $name = $request->validated('name');

        Organization::query()->create([
            'name' => $name,
            'slug' => $this->uniqueSlug($name),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $referenceDataCache->forgetOrganizations();

        return back()->with('status', 'Organization created.');
    }

    public function update(UpdateOrganizationRequest $request, Organization $organization, ReferenceDataCache $referenceDataCache): RedirectResponse
    {
        $name = $request->validated('name');

        $organization->update([
            'name' => $name,
            'slug' => $this->uniqueSlug($name, $organization->id),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $referenceDataCache->forgetOrganizations();

        return back()->with('status', 'Organization updated.');
    }

    public function destroy(Organization $organization, ReferenceDataCache $referenceDataCache): RedirectResponse
    {
        $organization->delete();
        $referenceDataCache->forgetOrganizations();

        return back()->with('status', 'Organization deleted.');
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $counter = 2;

        while (
            Organization::query()
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
