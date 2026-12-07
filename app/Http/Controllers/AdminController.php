<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use App\Models\product;
use App\Models\journal;
use App\Models\name;
use Illuminate\Support\Facades\Cookie;

class AdminController extends Controller
{
    public function login()
    {
        return view('login');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    }

    public function authenticate(Request $request): RedirectResponse
    {
        \Log::debug(json_encode($request->all()));
        $credentials = $request->validate([
            'name' => ['required'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials)) {
            $request->session()->regenerate();

            return redirect()->intended('dashboard');
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    public function journal()
    {
        return view('journal', [
            'journalEntries' => journal::with('product:id,name')
                ->select(['id', 'name', 'date', 'method', 'amount', 'product_id', 'total', 'notes', 'paid_at'])
                ->orderBy('id', 'DESC')
                ->paginate(15),
            'products' => product::all(),
        ]);
    }

    public function products()
    {
        return view('products', [
            'productEntries' => product::orderBy('id', 'DESC')->paginate(15),
        ]);
    }

    public function balances()
    {
        return view('balances', ['names' => name::orderBy('id', 'DESC')->paginate(10)]);
    }

    public function debts()
    {
        $debts = [];
        $totals = [];
        $journalEntries = journal::with('product:id,name')
            ->select(['id', 'name', 'date', 'method', 'amount', 'product_id', 'total', 'notes'])
            ->where('method', 'Debt')
            ->get();

        foreach ($journalEntries as $entry) {
            $debts[$entry['name']][] = $entry->toArray();
        }
        foreach ($debts as $name => $debtor) {
            $totals[$name] = 0;
            foreach ($debtor as $debt) {
                $totals[$name] += $debt['total'];
            }
        }
        return view('debts', ['debts' => $debts, 'totals' => $totals]);
    }

    public function myDebt(Request $request)
    {
        $debt = 0;
        $debts = [];
        if (Cookie::has('clientName') && $request->changeName != 'true') {
            $client = name::where('name', Cookie::get('clientName'))->first();
            if ($client) {
                $journalEntries = journal::with('product:id,name')
                    ->select(['id', 'name', 'date', 'method', 'amount', 'product_id', 'total', 'notes'])
                    ->where('method', 'Debt')
                    ->where('name', $client->name)
                    ->paginate(5);
                foreach ($journalEntries as $journalEntry) {
                    $debt += $journalEntry->total;
                    $debts[] = $journalEntry->toArray();
                }
            }
            return view('mydebt', [
                "clientName" => $client ? $client->name : null,
                "totalDebt" => $debt ?? null,
                "debts" => $debts
            ]);
        }
        else {
            return view('enter-name', []);
        }
       
    }
    public function exportProducts()
    {
        $productEntries = product::select(['id', 'name', 'quantity'])->get();
        $filename = "products_" . date("d-m-Y_H-i-s") . '_export.csv';

        $callback = function () use ($productEntries) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['id', 'name', 'quantity']);
            foreach ($productEntries as $entry) {
                fputcsv($output, [$entry->id, $entry->name, $entry->quantity]);
            }
            fclose($output);
        };

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function exportJournal()
    {
        $journalEntries = journal::with('product:id,name')
            ->select(['id', 'name', 'date', 'method', 'amount', 'product_id', 'total', 'notes', 'paid_at'])
            ->get();
        $filename = "journal_" . date("d-m-Y_H-i-s") . '_export.csv';

        $callback = function () use ($journalEntries) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['id', 'name', 'date', 'method', 'amount', 'product', 'total', 'notes', 'paid_at']);
            foreach ($journalEntries as $entry) {
                fputcsv($output, [
                    $entry->id,
                    $entry->name,
                    $entry->date,
                    $entry->method,
                    $entry->amount,
                    $entry->product->name,
                    $entry->total,
                    $entry->notes,
                    $entry->paid_at
                ]);
            }
            fclose($output);
        };

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function mobileLogin(Request $request) {
        $clientName = explode(' (', $request->name)[0];
        Cookie::queue('clientName', $clientName, 60 * 9999);
        
        // If new name, add to names table(for autocomplete)
        $nameExists = name::where('name', $clientName)->exists();
        if (!$nameExists) {
            $newName = new name;
            $newName->name = $clientName;
            $newName->save();
        }
        return redirect('/myDebt');
    }
}
