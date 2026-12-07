<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Currencies\CreateCurrency;
use App\Actions\Currencies\SetCurrencyEnabled;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCurrencyRequest;
use App\Http\Requests\Admin\UpdateCurrencyRequest;
use App\Models\Pas\Currency;
use App\Services\CurrencyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class CurrencyController extends Controller
{
    public function index(CurrencyService $currencies): Response
    {
        Gate::authorize('viewAny', Currency::class);

        return Inertia::render('admin/currencies/index', [
            'currencies' => $currencies->catalog(),
            'availableCurrencies' => $currencies->availableCurrencies(),
            'can' => [
                'create' => Gate::allows('create', Currency::class),
                'update' => Gate::allows('update', new Currency),
            ],
        ]);
    }

    public function store(StoreCurrencyRequest $request, CreateCurrency $create): RedirectResponse
    {
        $create->execute($request->validated('code'), (bool) $request->validated('is_enabled'));

        return to_route('admin.currencies.index')->with('success', 'Currency added.');
    }

    public function update(UpdateCurrencyRequest $request, Currency $currency, SetCurrencyEnabled $setEnabled): RedirectResponse
    {
        $setEnabled->execute($currency, (bool) $request->validated('is_enabled'));

        return to_route('admin.currencies.index')->with('success', 'Currency availability updated.');
    }
}
