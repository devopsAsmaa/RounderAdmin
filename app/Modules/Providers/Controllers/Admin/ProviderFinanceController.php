<?php

namespace App\Modules\Providers\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Providers\Requests\AdminStoreProviderTransferRequest;
use App\Modules\Providers\Services\AdminProviderFinanceService;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProviderFinanceController extends Controller
{
    public function __construct(
        private readonly AdminProviderFinanceService $financeService
    ) {}

    /**
   
     */
    public function index(Request $request): View
    {
        $data = $this->financeService->balances($request->query());

        return view('admin.providers.finance.index', $data);
    }

    /**
     * تصدير محافظ وأرصدة المزودين إلى ملف Excel (.xlsx) مع سطر الإجمالي.
     */
    public function exportBalances(Request $request): BinaryFileResponse
    {
        return $this->financeService->exportBalances($request->query());
    }

    /**
     * عرض محفظة الأدمن والمركز المالي للمنصة.
     */
    public function adminWallet(): RedirectResponse
    {
        return redirect()->route('admin.providers.finance.index');
    }

    /**
     * عرض سجل التحويلات المالية والحوالات البنكية المنفذة.
     */
    public function transfers(Request $request): View
    {
        $data = $this->financeService->transfers($request->query());

        return view('admin.providers.finance.transfers', $data);
    }

    /**
     * تصدير سجل التحويلات المالية إلى ملف Excel (.xlsx) مع سطر الإجمالي.
     */
    public function exportTransfers(Request $request): BinaryFileResponse
    {
        return $this->financeService->exportTransfers($request->query());
    }

    /**
     * تسجيل تحويل مالي جديد لمزود خدمة مع صورة الإيصال.
     */
    public function storeTransfer(AdminStoreProviderTransferRequest $request): RedirectResponse
    {
        $this->financeService->storeTransfer(
            $request->validated(),
            $request->user(),
            $request->file('receipt_photo')
        );

        return back()->with('status', __('Transfer recorded successfully.'));
    }

    /**
     * حذف قيد تحويل مالي.
     */
    public function destroyTransfer(int $id): RedirectResponse
    {
        $this->financeService->destroyTransfer($id);

        return back()->with('status', __('Transfer deleted successfully.'));
    }

    /**
     * عرض سجل العمولات التفصيلي الشامل (كشف حساب الطلبات).
     */
    public function commissions(Request $request): View
    {
        $data = $this->financeService->commissions($request->query());

        return view('admin.providers.finance.commissions', $data);
    }

    /**
     * تصدير سجل العمولات التفصيلي إلى ملف Excel (.xlsx).
     */
    public function exportCommissions(Request $request): BinaryFileResponse
    {
        return $this->financeService->exportCommissions($request->query());
    }

    /**
     * تسوية عمولة أو التبديل بين معلقة ومسددة.
     */
    public function toggleStatus(Request $request, int $id): RedirectResponse
    {
        $entry = $this->financeService->toggleStatus($id);

        $message = $entry->status?->code === 'settled'
            ? __('Commission marked as received successfully.')
            : __('Commission status reverted to pending successfully.');

        return back()->with('status', $message);
    }
}
