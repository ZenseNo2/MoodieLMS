<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Reads a CSV with header: nrp_nip,name,email,role,password (FR-06).
 * Comma or semicolon separated (Excel in Indonesian locale saves with ";").
 */
class UserCsvImporter
{
    public const COLUMNS = ['nrp_nip', 'name', 'email', 'role', 'password'];

    /**
     * @return array{created:int, updated:int, skipped:int, errors: array<int, string>}
     */
    public function import(string $path, ?string $defaultPassword = null, bool $updateExisting = false): array
    {
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

        $handle = fopen($path, 'r');
        if ($handle === false) {
            $result['errors'][] = __('The file could not be read.');

            return $result;
        }

        $firstLine = (string) fgets($handle);
        rewind($handle);
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $header = fgetcsv($handle, 0, $delimiter, '"', '\\');
        if (! $header) {
            $result['errors'][] = __('The file is empty.');

            return $result;
        }

        $header = array_map(fn ($h) => Str::of((string) $h)->replace("\u{FEFF}", '')->trim()->lower()->snake()->toString(), $header);
        $missing = array_diff(['nrp_nip', 'name', 'role'], $header);
        if ($missing) {
            $result['errors'][] = __('Missing columns: :columns', ['columns' => implode(', ', $missing)]);

            return $result;
        }

        $line = 1;
        DB::transaction(function () use ($handle, $delimiter, $header, $defaultPassword, $updateExisting, &$result, &$line) {
            while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
                $line++;
                if ($row === [null] || count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue; // blank line
                }

                $data = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), null));
                $data = array_map(fn ($v) => $v === null ? null : trim((string) $v), $data);
                $data['role'] = strtolower((string) ($data['role'] ?? ''));
                $data['email'] = ($data['email'] ?? '') !== '' ? $data['email'] : null;

                $existing = User::where('nrp_nip', $data['nrp_nip'])->first();

                if ($existing && ! $updateExisting) {
                    $result['skipped']++;

                    continue;
                }

                $validator = Validator::make($data, [
                    'nrp_nip' => ['required', 'max:30', 'regex:/^[0-9A-Za-z.\-]+$/'],
                    'name' => ['required', 'max:255'],
                    'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($existing?->id)],
                    'role' => ['required', Rule::in(User::ROLES)],
                ]);

                if ($validator->fails()) {
                    $result['errors'][] = __('Row :line: :error', ['line' => $line, 'error' => $validator->errors()->first()]);

                    continue;
                }

                $password = ($data['password'] ?? '') !== '' ? $data['password'] : ($defaultPassword ?? $data['nrp_nip']);

                if ($existing) {
                    $existing->update(array_filter([
                        'name' => $data['name'],
                        'email' => $data['email'],
                        'role' => $data['role'],
                        'password' => ($data['password'] ?? '') !== '' ? $data['password'] : null,
                    ], fn ($v) => $v !== null));
                    $result['updated']++;
                } else {
                    User::create([
                        'nrp_nip' => $data['nrp_nip'],
                        'name' => $data['name'],
                        'email' => $data['email'],
                        'role' => $data['role'],
                        'password' => $password,
                        'locale' => 'id',
                        'is_active' => true,
                    ]);
                    $result['created']++;
                }
            }
        });

        fclose($handle);

        return $result;
    }
}
