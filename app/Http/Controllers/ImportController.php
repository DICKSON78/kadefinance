<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\OfficeData;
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
        return view('admin.import', ['columns' => OpeningData::COLUMNS + OfficeData::COLUMNS, 'most' => OpeningData::MAX_ROWS]);
    }

    public function template(string $type): StreamedResponse
    {
        $columns = OpeningData::COLUMNS + OfficeData::COLUMNS;
        abort_unless(isset($columns[$type]), 404);

        return Csv::download("{$type}.csv", [array_keys($columns[$type]), (OpeningData::EXAMPLES + OfficeData::EXAMPLES)[$type]]);
    }

    public function store(Request $request, OpeningData $data, OfficeData $office): RedirectResponse
    {
        abort_unless(Tenant::currentId(), 403, 'Choose an institution first.');
        $input = $request->validate([
            'type' => ['required', Rule::in(array_keys(OpeningData::COLUMNS + OfficeData::COLUMNS))],
            'as_of' => ['nullable', 'required_if:type,loans,savings', 'date', 'before_or_equal:today'],
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:4096'],
        ]);

        try {
            $path = $request->file('file')->getRealPath();
            $result = isset(OfficeData::COLUMNS[$input['type']]) ? $office->import($input['type'], $path, $request->user()) : $data->import($input['type'], $path, $input['as_of'] ?? today()->toDateString(), $request->user());
        } catch (\DomainException $problem) {
            return back()->withErrors(['file' => $problem->getMessage()])->withInput();
        }

        if ($result['problems']) {
            return back()->with('problems', $result['problems'])->withInput();
        }

        $what = $input['type'] === 'journals' ? 'journal lines' : str_replace('_', ' ', $input['type']);
        AuditLog::record('IMPORT', Tenant::institution(), $input['type'], number_format($result['saved'])." {$what} brought in from a file");

        return redirect()->route('admin.import')->with('success', number_format($result['saved'])." {$what} brought in.".($input['type'] === 'journals' ? ' They are drafts: look at them in Accounting and post them.' : ''));
    }
}
