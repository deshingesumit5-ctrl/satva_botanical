<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\LocationType;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LocationTypeController extends Controller
{
    public function index(Request $request)
    {
        $query = LocationType::with('parentType');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('code', "%{$search}%")
                    ->orWhereLike('name', "%{$search}%")
                    ->orWhereLike('description', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($request->filled('parent_filter')) {
            $pf = $request->input('parent_filter');
            if ($pf === 'root') {
                $query->whereNull('parent_location_type_id');
            } else {
                $query->where('parent_location_type_id', $pf);
            }
        }

        $sortField = in_array($request->input('sort'), ['code', 'name', 'hierarchy_sequence', 'status', 'created_at'], true)
            ? $request->input('sort')
            : 'hierarchy_sequence';
        $sortDir = $request->input('dir') === 'desc' ? 'desc' : 'asc';

        $locationTypes = $query->orderBy($sortField, $sortDir)->orderBy('name')->paginate(15)->withQueryString();
        $parentOptions = $request->header('X-Sattva-Master-Fragment') === '1'
            ? collect()
            : LocationType::orderBy('hierarchy_sequence')->orderBy('name')->get();

        return view('masters.location-types.index', compact('locationTypes', 'parentOptions'));
    }

    public function create()
    {
        $locationType = new LocationType([
            'code'                     => LocationType::generateNextCode(),
            'hierarchy_sequence'       => 1,
            'can_have_children'        => true,
            'allow_multiple_children'  => true,
            'allow_inventory_storage'  => false,
            'default_numbering_format' => 'NUMERIC_PADDED',
            'default_digits'           => 2,
            'default_separator'        => '-',
            'status'                   => 'Active',
        ]);

        $parentCandidates = LocationType::where('status', 'Active')
            ->where('can_have_children', true)
            ->orderBy('hierarchy_sequence')
            ->orderBy('name')
            ->get();

        return view('masters.location-types.create', compact('locationType', 'parentCandidates'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateLocationType($request);

        $locationType = LocationType::create([
            'code'                     => strtoupper(trim($validated['code'])),
            'name'                     => trim($validated['name']),
            'description'              => $validated['description'] ?? null,
            'parent_location_type_id'  => $validated['parent_location_type_id'] ?? null,
            'hierarchy_sequence'       => (int) $validated['hierarchy_sequence'],
            'can_have_children'        => (bool) $validated['can_have_children'],
            'allow_multiple_children'  => (bool) $validated['allow_multiple_children'],
            'allow_inventory_storage'  => (bool) $validated['allow_inventory_storage'],
            'default_numbering_prefix' => $validated['default_numbering_prefix'] ?? null,
            'default_numbering_format' => $validated['default_numbering_format'] ?? 'NUMERIC_PADDED',
            'default_digits'           => (int) ($validated['default_digits'] ?? 2),
            'default_separator'        => $validated['default_separator'] ?? '-',
            'remarks'                  => $validated['remarks'] ?? null,
            'status'                   => $validated['status'] ?? 'Active',
            'created_by'               => auth()->id(),
            'updated_by'               => auth()->id(),
        ]);

        AuditService::log('masters', $locationType->code, 'create', null, $locationType->toArray(), 'Created location type');

        $msg = "Location Type '{$locationType->name}' created successfully.";
        if ($request->expectsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => $msg,
                'redirect' => route('masters.location-types.index'),
            ]);
        }

        return redirect()->route('masters.location-types.index')->with('success', $msg);
    }

    public function show(LocationType $locationType)
    {
        $locationType->load(['parentType', 'childTypes', 'createdByUser', 'updatedByUser']);
        $dependencies = $locationType->dependencyBlockers();

        return view('masters.location-types.show', compact('locationType', 'dependencies'));
    }

    public function edit(LocationType $locationType)
    {
        $parentCandidates = LocationType::where('id', '!=', $locationType->id)
            ->where('can_have_children', true)
            ->where(function ($q) use ($locationType) {
                $q->where('status', 'Active');
                if ($locationType->parent_location_type_id) {
                    $q->orWhere('id', $locationType->parent_location_type_id);
                }
            })
            ->orderBy('hierarchy_sequence')
            ->orderBy('name')
            ->get();

        return view('masters.location-types.edit', compact('locationType', 'parentCandidates'));
    }

    public function update(Request $request, LocationType $locationType)
    {
        $validated = $this->validateLocationType($request, $locationType);

        if ($locationType->can_have_children && !(bool) $validated['can_have_children']) {
            if ($locationType->childTypes()->where('status', 'Active')->exists()) {
                throw ValidationException::withMessages([
                    'can_have_children' => ['Cannot disable Can Have Child Locations while active child Location Types depend on it.'],
                ]);
            }
        }

        if ($locationType->status === 'Active' && ($validated['status'] ?? 'Active') === 'Inactive') {
            $blockers = $locationType->dependencyBlockers();
            if (!empty($blockers)) {
                throw ValidationException::withMessages([
                    'status' => ['Cannot deactivate Location Type: ' . implode(' ', $blockers)],
                ]);
            }
        }

        $old = $locationType->toArray();
        $locationType->update([
            'code'                     => strtoupper(trim($validated['code'])),
            'name'                     => trim($validated['name']),
            'description'              => $validated['description'] ?? null,
            'parent_location_type_id'  => $validated['parent_location_type_id'] ?? null,
            'hierarchy_sequence'       => (int) $validated['hierarchy_sequence'],
            'can_have_children'        => (bool) $validated['can_have_children'],
            'allow_multiple_children'  => (bool) $validated['allow_multiple_children'],
            'allow_inventory_storage'  => (bool) $validated['allow_inventory_storage'],
            'default_numbering_prefix' => $validated['default_numbering_prefix'] ?? null,
            'default_numbering_format' => $validated['default_numbering_format'] ?? 'NUMERIC_PADDED',
            'default_digits'           => (int) ($validated['default_digits'] ?? 2),
            'default_separator'        => $validated['default_separator'] ?? '-',
            'remarks'                  => $validated['remarks'] ?? null,
            'status'                   => $validated['status'] ?? 'Active',
            'updated_by'               => auth()->id(),
        ]);

        AuditService::log('masters', $locationType->code, 'update', $old, $locationType->fresh()->toArray(), 'Updated location type');

        $msg = "Location Type '{$locationType->name}' updated successfully.";
        if ($request->expectsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => $msg,
                'redirect' => route('masters.location-types.index'),
            ]);
        }

        return redirect()->route('masters.location-types.index')->with('success', $msg);
    }

    public function toggleStatus(LocationType $locationType)
    {
        $old = $locationType->status;
        $target = $old === 'Active' ? 'Inactive' : 'Active';

        if ($target === 'Inactive') {
            $blockers = $locationType->dependencyBlockers();
            if (!empty($blockers)) {
                return redirect()->back()->with('error', 'Cannot deactivate Location Type: ' . implode(' ', $blockers));
            }
        }

        $locationType->status = $target;
        $locationType->updated_by = auth()->id();
        $locationType->save();

        AuditService::log('masters', $locationType->code, 'status_change', ['status' => $old], ['status' => $target], 'Toggled location type status');

        return redirect()->back()->with('success', "Location Type '{$locationType->name}' is now {$target}.");
    }

    public function destroy(LocationType $locationType)
    {
        $blockers = $locationType->dependencyBlockers();
        if (!empty($blockers) || $locationType->childTypes()->exists()) {
            return redirect()->back()->with('error', 'This Location Type has dependencies and cannot be deleted. Deactivate it instead.');
        }

        $old = $locationType->toArray();
        $locationType->delete();
        AuditService::log('masters', $locationType->code, 'delete', $old, null, 'Deleted location type');

        return redirect()->route('masters.location-types.index')->with('success', "Location Type deleted successfully.");
    }

    private function validateLocationType(Request $request, ?LocationType $existing = null): array
    {
        $id = $existing?->id;

        $request->merge([
            'code'                    => strtoupper(trim((string) $request->input('code', ''))),
            'name'                    => trim((string) $request->input('name', '')),
            'parent_location_type_id' => $request->filled('parent_location_type_id') ? $request->input('parent_location_type_id') : null,
        ]);

        $validated = $request->validate([
            'code'                     => ['required', 'string', 'max:30'],
            'name'                     => ['required', 'string', 'max:100'],
            'description'              => 'nullable|string|max:1000',
            'parent_location_type_id'  => 'nullable|integer|exists:location_types,id',
            'hierarchy_sequence'       => 'required|integer|min:1|max:50',
            'can_have_children'        => 'required|boolean',
            'allow_multiple_children'  => 'required|boolean',
            'allow_inventory_storage'  => 'required|boolean',
            'default_numbering_prefix' => 'nullable|string|max:20',
            'default_numbering_format' => 'nullable|in:NUMERIC_PADDED,NUMERIC,ALPHA',
            'default_digits'           => 'nullable|integer|min:1|max:6',
            'default_separator'        => 'nullable|string|max:5',
            'remarks'                  => 'nullable|string|max:1000',
            'status'                   => 'required|in:Active,Inactive',
        ]);

        $upperCode = strtoupper(trim($validated['code']));
        $trimmedName = trim($validated['name']);
        $upperName = strtoupper($trimmedName);
        if ($upperCode === 'WAREHOUSE' || $upperName === 'WAREHOUSE') {
            throw ValidationException::withMessages([
                'name' => ['Warehouse is the root entity and cannot be created as a Location Type.'],
            ]);
        }

        $uniqueErrors = [];
        $codeExists = LocationType::withTrashed()
            ->whereRaw('LOWER(TRIM(code)) = ?', [mb_strtolower($upperCode)])
            ->when($id, fn ($q) => $q->where('id', '!=', $id))
            ->exists();
        if ($codeExists) {
            $uniqueErrors['code'] = ['The Location Type Code has already been taken.'];
        }

        $nameExists = LocationType::withTrashed()
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($trimmedName)])
            ->when($id, fn ($q) => $q->where('id', '!=', $id))
            ->exists();
        if ($nameExists) {
            $uniqueErrors['name'] = ['The Location Type Name has already been taken.'];
        }

        if (!empty($uniqueErrors)) {
            throw ValidationException::withMessages($uniqueErrors);
        }

        $parentId = isset($validated['parent_location_type_id']) && $validated['parent_location_type_id'] !== ''
            ? (int) $validated['parent_location_type_id']
            : null;

        if ($parentId) {
            $parent = LocationType::find($parentId);
            if (!$parent) {
                throw ValidationException::withMessages([
                    'parent_location_type_id' => ['Selected Parent Location Type does not exist.'],
                ]);
            }
            $parentChangedOrNew = !$existing || (int) $existing->parent_location_type_id !== $parentId;
            if ($parentChangedOrNew && $parent->status !== 'Active') {
                throw ValidationException::withMessages([
                    'parent_location_type_id' => ["Selected Parent Location Type '{$parent->name}' is Inactive and must be Active."],
                ]);
            }
            if (!$parent->can_have_children) {
                throw ValidationException::withMessages([
                    'parent_location_type_id' => ["'{$parent->name}' cannot have child locations and cannot be chosen as a parent."],
                ]);
            }
            $probe = $existing ?? new LocationType();
            if ($probe->wouldCreateCycle($parentId)) {
                throw ValidationException::withMessages([
                    'parent_location_type_id' => ['Circular parent-child hierarchy is not allowed.'],
                ]);
            }
        }

        return $validated;
    }
}
