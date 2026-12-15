<?php

namespace App\Http\Controllers\Retail;

use App\Http\Controllers\Controller;
use App\Http\Requests\RetailSaleRequest;
use App\Models\RetailSale;
use App\Models\User;
use App\Services\RetailPosService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PosController extends Controller
{
    public function __construct(
        private readonly RetailPosService $posService
    ) {}

    public function index(): View
    {
        $initialProducts = $this->posService->searchSellableVariants(null, 24);
        $todaySalesCount = RetailSale::whereDate('sold_at', today())
            ->where('status', 'completed')
            ->count();
        $todayRevenue = (float) RetailSale::whereDate('sold_at', today())
            ->where('status', 'completed')
            ->sum('total_amount');

        return view('retail.pos.index', compact('initialProducts', 'todaySalesCount', 'todayRevenue'));
    }

    public function searchItems(Request $request): JsonResponse
    {
        $products = $this->posService->searchSellableVariants($request->input('q'), 30);

        return response()->json($products);
    }

    public function checkout(RetailSaleRequest $request): RedirectResponse
    {
        $cashier = $request->user();
        abort_unless($cashier instanceof User, 403);

        try {
            $sale = $this->posService->checkout($request->validated(), $cashier);
        } catch (QueryException $e) {
            report($e);

            return redirect()->back()
                ->withInput()
                ->with('error', 'Terjadi kesalahan basis data saat memproses transaksi.');
        } catch (\DomainException|\RuntimeException|\InvalidArgumentException $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Transaksi gagal: '.$e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return redirect()->back()
                ->withInput()
                ->with('error', 'Terjadi kesalahan tak terduga saat memproses transaksi. Silakan coba lagi.');
        }

        return redirect()
            ->route('retail.pos.receipt', $sale)
            ->with('success', "Transaksi {$sale->invoice_number} berhasil diproses.");
    }

    public function receipt(RetailSale $retailSale): View
    {
        $retailSale->load(['items', 'cashier']);

        return view('retail.pos.receipt', ['sale' => $retailSale]);
    }

    public function history(Request $request): View
    {
        $search = $request->input('q');
        $paymentMethod = $request->input('payment_method');
        $canViewFinance = (bool) $request->user()?->hasAnyRole(['super_admin', 'admin']);

        $query = RetailSale::with(['cashier', 'items'])
            ->when(filled($search), function ($q) use ($search) {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $search);
                $q->where(function ($sub) use ($escaped) {
                    $sub->where('invoice_number', 'like', "%{$escaped}%")
                        ->orWhere('customer_name', 'like', "%{$escaped}%");
                });
            })
            ->when(filled($paymentMethod), fn ($q) => $q->where('payment_method', $paymentMethod));

        $summaryQuery = clone $query;
        $totalRevenue = (float) $summaryQuery->where('status', 'completed')->sum('total_amount');
        $totalHpp = $canViewFinance
            ? (float) (clone $query)->where('status', 'completed')->sum('total_hpp')
            : null;
        $totalGrossProfit = $canViewFinance && $totalHpp !== null
            ? round($totalRevenue - $totalHpp, 2)
            : null;

        $sales = $query->latest('sold_at')->paginate(20)->withQueryString();

        return view('retail.pos.history', compact(
            'sales',
            'search',
            'paymentMethod',
            'canViewFinance',
            'totalRevenue',
            'totalHpp',
            'totalGrossProfit'
        ));
    }
}
