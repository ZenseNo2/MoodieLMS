<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\UserCsvImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-06: bulk-import users (NRP/NIP, name, email, role) from a CSV file.
 */
class UserImportController extends Controller
{
    public function create(): View
    {
        return view('admin.users.import');
    }

    public function store(Request $request, UserCsvImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'default_password' => ['nullable', 'string', 'min:8'],
            'update_existing' => ['sometimes', 'boolean'],
        ]);

        $result = $importer->import(
            $request->file('file')->getRealPath(),
            $request->input('default_password') ?: null,
            $request->boolean('update_existing'),
        );

        activity('user.imported', null, "CSV import: {$result['created']} created, {$result['updated']} updated, ".count($result['errors']).' errors');

        return redirect()->route('admin.users.import')->with('importResult', $result);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, UserCsvImporter::COLUMNS);
            fputcsv($out, ['5025231001', 'Budi Santoso', 'budi@example.com', 'student', '']);
            fputcsv($out, ['198501012010121001', 'Dr. Sari Wulandari', 'sari@example.com', 'lecturer', '']);
            fclose($out);
        }, 'moodie-users-template.csv', ['Content-Type' => 'text/csv']);
    }
}
