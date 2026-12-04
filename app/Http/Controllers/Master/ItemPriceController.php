<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\ItemPriceRequest;
use App\Models\Item;
use App\Models\ItemPrice;
use App\Services\Master\ItemPriceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ItemPriceController extends Controller
{
    public function __construct(
        protected ItemPriceService $itemPriceService
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $query = ItemPrice::with('item');

        if ($search = $request->input('q')) {
            $search = $this->escapeLike($search);
            $query->where(function ($q) use ($search) {
                $q->whereRelation('item', 'name', 'like', "%{$search}%")
                    ->orWhereRelation('item', 'code', 'like', "%{$search}%")
                    ->orWhere('academic_year', 'like', "%{$search}%");
            });
        }

        if ($academicYear = $request->input('academic_year')) {
            $query->where('academic_year', $academicYear);
        }

        $itemPrices = $query->latest('effective_date')->latest('id')->paginate(20)->withQueryString();
        $academicYears = $this->itemPriceService->academicYearOptions();

        if ($request->ajax()) {
            return response()->json([
                'html' => view('master.item-price._table', compact('itemPrices'))->render(),
                'pagination' => view('components.alpine-pagination', ['paginator' => $itemPrices])->render(),
            ]);
        }

        return view('master.item-price.index', compact('itemPrices', 'academicYears'));
    }

    public function create(): View
    {
        $items = Item::with('category')->orderBy('code')->get();
        $academicYears = $this->itemPriceService->academicYearOptions();

        return view('master.item-price.create', compact('items', 'academicYears'));
    }

    public function store(ItemPriceRequest $request): RedirectResponse
    {
        $this->itemPriceService->store($request->validated());

        return redirect()->route('master-data.item-price.index')->with('success', 'Harga jual item berhasil ditambahkan.');
    }

    public function show(ItemPrice $itemPrice): View
    {
        $itemPrice->load('item');

        return view('master.item-price.show', compact('itemPrice'));
    }

    public function edit(ItemPrice $itemPrice): View
    {
        $items = Item::with('category')->orderBy('code')->get();
        $academicYears = $this->itemPriceService->academicYearOptions();

        return view('master.item-price.edit', compact('itemPrice', 'items', 'academicYears'));
    }

    public function update(ItemPriceRequest $request, ItemPrice $itemPrice): RedirectResponse
    {
        $this->itemPriceService->update($itemPrice, $request->validated());

        return redirect()->route('master-data.item-price.index')->with('success', 'Harga jual item berhasil diperbarui.');
    }

    public function destroy(ItemPrice $itemPrice): RedirectResponse
    {
        $this->itemPriceService->destroy($itemPrice);

        return redirect()->route('master-data.item-price.index')->with('success', 'Harga jual item berhasil dihapus.');
    }
}
