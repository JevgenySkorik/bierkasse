<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\journal;
use App\Models\product;
use App\Models\name;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Facades\Cookie;
use Carbon\Carbon;

class JournalController extends Controller
{
    public function index(): View
    {
        return view('index', [
            'journalEntries' => journal::with('product:id,name')
                ->select(['id', 'name', 'date', 'method', 'amount', 'product_id', 'total', 'notes', 'paid_at'])
                ->orderBy('id', 'DESC')
                ->paginate(15),
            'products' => product::all(),
        ]);
    }

    public function mobile(Request $request, $param = null): View
    {
        $preselectedProds = [];
        if ($param != null) {
            $productIDs = explode('+', $param);
            foreach ($productIDs as $prodID) {
                $productEntry = product::where('id', $prodID)->first();
                $preSelected = [
                    "name" => $productEntry->name,
                    "price" => $productEntry->price,
                    "quantity" => $productEntry->quantity
                ];
                $preselectedProds[] = $preSelected;
            }
        }
        $debt = 0;
        if (Cookie::has('clientName')) {
            $client = name::where('name', Cookie::get('clientName'))->first();
            if ($client !== null) {
                $debt = 0;
                $journalEntries = journal::where('method', 'Debt')->where('name', $client->name)->get();
                foreach ($journalEntries as $journalEntry) {
                    $debt += $journalEntry->total;
                }
            }
        } else {
            $debt = "-";
        }
        return view('mobile', [
            'products' => product::all(),
            'preselectedProds' => $preselectedProds,
            'clientName' => $request->cookie('clientName', ''),
            'debt' => "€ " . $debt
        ]);
    }

    public function addJournalEntry(Request $request): RedirectResponse
    {
        $clientName = $request->name;
        if (isset($request['isMobile'])) {
            Cookie::queue('clientName', $clientName, 60 * 9999);
        }
        // If new name, add to names table(for autocomplete)
        $nameExists = name::where('name', $clientName)->exists();
        if (!$nameExists) {
            $newName = new name;
            $newName->name = $clientName;
            $newName->save();
        }

        // Add new entry
        $products = $request->products;
        $amounts = $request->amounts;

        $request->validate([
            'amounts.*' => 'gt:0',
        ]);

        $nameEntry = name::where('name', $clientName)->first();

        foreach ($products as $index => $product) {
            $productParts = explode('|', $product);
            $productName = $productParts[0];
            $productPrice = floatval($productParts[1]);

            $newJournalEntry = new journal;
            $newJournalEntry->name = $clientName;
            $newJournalEntry->product_id = product::where('name', $productName)->first()['id'];
            $newJournalEntry->amount = $amounts[$index];

            //Update product quantity
            $currentQuantity = product::where('name', $productName)->first()['quantity']; // Get current quantity for this product
            $editedProduct = product::where('name', $productName)->first();

            if ($amounts[$index] < $currentQuantity) {
                $editedProduct->quantity = $currentQuantity - $amounts[$index];
            } else {
                $editedProduct->quantity = 0;
            }
            $editedProduct->save();

            $newJournalEntry->date = $request->date;
            $newJournalEntry->method = $request->method;
            $subTotal = $productPrice * $amounts[$index];

            $newJournalEntry->total = $subTotal;
            $newJournalEntry->notes = $request->notes;

            $newJournalEntry->save();
        }

        if (isset($request['isMobile'])) {
            return redirect('/mobile');
        }
        return redirect('/');
    }

    public function addProductEntry(Request $request): RedirectResponse
    {
        $request->validate([
            'price' => 'gt:0',
        ]);

        $newProductEntry = new product;
        $newProductEntry->name = $request->name;
        $newProductEntry->price = $request->price;

        if (!Product::where('name', $newProductEntry->name)->exists()) {
            $newProductEntry->save();
        } else {
            return back()->withErrors(['error' => __('messages.delete_prod')]);
        }

        session()->flash('success', __('messages.prod_create'));
        return redirect('products');
    }

    public function updateProductEntries(Request $request): RedirectResponse
    {
        foreach ($request->entries as $index => $entry) {
            $productEntry = product::find($index);

            if (isset($entry['delete'])) {
                $productEntry->delete();
                continue;
            }

            $productEntry->name = $entry['name'];
            $productEntry->price = $entry['price'];
            $productEntry->alternative_price = $entry['alternative_price'] ?? 0;
            $productEntry->quantity = $entry['quantity'];
            $productEntry->save();
        }
        session()->flash('success', __('messages.prod_success'));
        return redirect('products');
    }

    public function updateJournalEntries(Request $request): RedirectResponse
    {
        foreach ($request->entries as $index => $entry) {
            $journalEntry = journal::find($index);

            if (isset($entry['remove'])) {
                $journalEntry->delete();
                continue;
            }

            $journalEntry->name = $entry['name'];
            $journalEntry->product_id = product::where('name', $entry['product'])->first()['id'];
            $journalEntry->method = $entry['method'];
            $journalEntry->amount = $entry['amount'];
            $journalEntry->date = $entry['date'];
            $journalEntry->total = $entry['total'];
            $journalEntry->notes = $entry['notes'];
            $journalEntry->save();
        }
        session()->flash('success', __('messages.journal_upd'));
        return redirect('journal');
    }

    public function updateDebts(Request $request): RedirectResponse
    {
        if (!is_null($request->debts)) {
            foreach ($request->debts as $index => $debt) {
                $debtEntry = journal::find($index);
                if (isset($debt['pay'])) {
                    $debtEntry->method = 'Cash';
                    $debtEntry->save();
                    $debtEntry->paid_at = Carbon::now();
                    $debtEntry->save();
                }
            }
        }
        if($request['fromMyDebt']) {
            session()->flash('success', __('messages.debt_upd'));
            return redirect('mobile');
        }
        session()->flash('success', __('messages.debt_upd'));
        return redirect('debts');
    }


}

