<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\BatchMaterialConsumption;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\StockLot;
use App\Models\Warehouse;
use Illuminate\Http\Request;

class MaterialReportController extends Controller
{
    public function index(Request $request)
    {
        $query = StockLot::with(['material.baseUom', 'material.category.parent', 'warehouse', 'storageLocation'])
            ->whereNotNull('material_id');

        if ($materialId = $request->input('material_id')) {
            $query->where('material_id', $materialId);
        }

        if ($categoryId = $request->input('category_id')) {
            $query->whereHas('material', fn($q) => $q->where('category_id', $categoryId));
        }

        if ($warehouseId = $request->input('warehouse_id')) {
            $query->where('warehouse_id', $warehouseId);
        }

        $matchingLots = (clone $query)->get();
        $categorySubtotals = $matchingLots
            ->groupBy(fn($lot) => $lot->material?->category?->full_path ?? 'Uncategorized')
            ->map(function ($group, $catName) {
                return [
                    'category_name' => $catName,
                    'lot_count'     => $group->count(),
                    'initial_qty'   => round((float) $group->sum('initial_quantity'), 4),
                    'available_qty' => round((float) $group->sum('current_quantity'), 4),
                ];
            })
            ->sortKeys()
            ->values();

        // Consumption summary subtotals by material category
        $consQuery = BatchMaterialConsumption::with(['material.category.parent'])
            ->whereNotNull('material_id');
        if ($materialId) {
            $consQuery->where('material_id', $materialId);
        }
        if ($categoryId) {
            $consQuery->whereHas('material', fn($q) => $q->where('category_id', $categoryId));
        }
        $consumptionSubtotals = $consQuery->get()
            ->groupBy(fn($c) => $c->material?->category?->full_path ?? 'Uncategorized')
            ->map(function ($group, $catName) {
                return [
                    'category_name' => $catName,
                    'entries'       => $group->count(),
                    'consumed_qty'  => round((float) $group->sum('actual_consumed_qty'), 4),
                ];
            })
            ->sortKeys()
            ->values();

        $lots = $query->latest()->paginate(25)->withQueryString();
        $materials = Material::where('status', 'Active')->orderBy('name')->get();
        $categories = MaterialCategory::dropdownOptions();
        $warehouses = Warehouse::where('status', 'Active')->get();

        return view('reports.material', compact(
            'lots',
            'materials',
            'categories',
            'warehouses',
            'categorySubtotals',
            'consumptionSubtotals'
        ));
    }

    public function export(Request $request)
    {
        $query = StockLot::with(['material.category', 'warehouse'])->whereNotNull('material_id');
        if ($materialId = $request->input('material_id')) {
            $query->where('material_id', $materialId);
        }
        if ($categoryId = $request->input('category_id')) {
            $query->whereHas('material', fn($q) => $q->where('category_id', $categoryId));
        }
        if ($warehouseId = $request->input('warehouse_id')) {
            $query->where('warehouse_id', $warehouseId);
        }
        $lots = $query->get();

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="material_stock_' . date('Y-m-d') . '.csv"',
        ];

        $callback = function () use ($lots) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Lot Number', 'Category', 'Material Code', 'Material Name', 'Warehouse', 'Available Qty', 'Unit Cost', 'QC Status', 'Expiry Date']);
            foreach ($lots as $l) {
                fputcsv($file, [
                    $l->lot_number,
                    $l->material?->category?->full_path ?? '',
                    $l->material ? $l->material->material_code : '',
                    $l->material ? $l->material->name : '',
                    $l->warehouse ? $l->warehouse->name : '',
                    $l->available_qty,
                    $l->unit_cost,
                    $l->qc_status,
                    $l->expiry_date,
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
