<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\OpeningData;
use App\Support\Csv;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Clients, running loans and savings balances from a spreadsheet, for an institution that starts using the system. */
class ImportController extends Controller
{
    public function index(): View
    {
        return view('admin.import', ['columns' => OpeningData::COLUMNS, 'most' => OpeningData::MAX_ROWS]);
    }

    public function template(string $type): StreamedResponse
    {
        abort_unless(isset(OpeningData::COLUMNS[$type]), 404);

        return Csv::download("{$type}.csv", [array_keys(OpeningData::COLUMNS[$type]), OpeningData::EXAMPLES[$type]]);
    }

    public function store(Request $request, OpeningData $data): RedirectResponse
    {
        abort_unless(Tenant::currentId(), 403, 'Choose an institution first.');
        $input = $request->validate([
            'type' => ['required', Rule::in(array_keys(OpeningData::COLUMNS))],
            'as_of' => ['required', 'date', 'before_or_equal:today'],
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:4096'],
        ]);

        try {
            $result = $data->import($input['type'], $request->file('file')->getRealPath(), $input['as_of'], $request->user());
        } catch (\DomainException $problem) {
            return back()->withErrors(['file' => $problem->getMessage()])->withInput();
        }

        if ($result['problems']) {
            return back()->with('problems', $result['problems'])->withInput();
        }

        AuditLog::record('IMPORT', Tenant::institution(), $input['type'], number_format($result['saved'])." {$input['type']} brought in from a file");

        return redirect()->route('admin.import')->with('success', number_format($result['saved'])." {$input['type']} brought in.");
    }
}
