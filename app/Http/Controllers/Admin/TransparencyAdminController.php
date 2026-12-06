<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DonationFund;
use App\Models\FundExpense;
use App\Services\DonationTransparency;
use App\Services\ImageOptimizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Admin > Funds & Expenses (donation transparency): the funds donors choose,
// and what was spent from each with the receipt and a photo of the work.
class TransparencyAdminController extends Controller
{
    public function index(Request $request)
    {
        $expenses = FundExpense::with('fund')->withSum('allocations', 'amount')
            ->when($request->filled('fund'), fn ($q) => $q->where('fund_id', $request->fund))
            ->orderByDesc('spent_on')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('admin.transparency.index', [
            'totals' => DonationTransparency::fundTotals(),
            'funds' => DonationFund::orderBy('sort_order')->get(),
            'expenses' => $expenses,
        ]);
    }

    public function storeExpense(Request $request)
    {
        $data = $request->validate([
            'fund_id' => ['required', 'exists:donation_funds,id'],
            'amount' => ['required', 'numeric', 'min:1'],
            'spent_on' => ['required', 'date', 'before_or_equal:today'],
            'title_ur' => ['required', 'string', 'max:255'],
            'title_en' => ['nullable', 'string', 'max:255'],
            'receipt' => ['required', 'image', 'max:8192'],
            'work_photo' => ['nullable', 'image', 'max:8192'],
        ]);
        $data['receipt_path'] = ImageOptimizer::store($request->file('receipt'), 'transparency/receipts', 'public', maxDimension: 1600, quality: 80);
        if ($request->hasFile('work_photo')) {
            $data['work_photo_path'] = ImageOptimizer::store($request->file('work_photo'), 'transparency/work', 'public', maxDimension: 1600, quality: 80);
        }
        unset($data['receipt'], $data['work_photo']);
        $data['created_by'] = $request->user()->id;
        $expense = FundExpense::create($data);

        // Pay it from the fund's donations, oldest first, and tell those donors.
        DonationTransparency::allocate($expense->fund_id);

        return back()->with('status', 'Expense saved. The donors whose money paid for it have been told.');
    }

    public function destroyExpense(FundExpense $expense)
    {
        $fundId = $expense->fund_id;
        foreach ([$expense->receipt_path, $expense->work_photo_path] as $p) {
            if ($p) {
                Storage::disk('public')->delete($p);
            }
        }
        $expense->delete(); // its allocations go with it
        DonationTransparency::allocate($fundId);

        return back()->with('status', 'Expense removed and the fund recalculated.');
    }

    public function storeFund(Request $request)
    {
        $data = $request->validate([
            'name_ur' => ['required', 'string', 'max:100'],
            'name_en' => ['required', 'string', 'max:100'],
            'description_ur' => ['nullable', 'string', 'max:500'],
            'description_en' => ['nullable', 'string', 'max:500'],
        ]);
        $data['slug'] = Str::slug($data['name_en'], '_') ?: 'fund_' . Str::random(5);
        if (DonationFund::where('slug', $data['slug'])->exists()) {
            $data['slug'] .= '_' . Str::lower(Str::random(4));
        }
        $data['sort_order'] = (int) DonationFund::max('sort_order') + 1;
        DonationFund::create($data);

        return back()->with('status', 'Fund added.');
    }

    public function updateFund(Request $request, DonationFund $fund)
    {
        $data = $request->validate([
            'name_ur' => ['required', 'string', 'max:100'],
            'name_en' => ['required', 'string', 'max:100'],
            'description_ur' => ['nullable', 'string', 'max:500'],
            'description_en' => ['nullable', 'string', 'max:500'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $fund->update($data);

        return back()->with('status', 'Fund updated.');
    }
}
