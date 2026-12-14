<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * The file's content must match its (allowed) extension (NFR-03), so a renamed .exe cannot pass as a .pdf.
 *
 * Laravel's `mimes` rule alone is too strict for Office files: .docx, .xlsx and .pptx are ZIP archives
 * inside and many servers detect them as application/zip; old .doc/.xls/.ppt often show up as a generic
 * "OLE" document. Those container types are accepted for those extensions only.
 *
 *   'file' => ['file', 'extensions:pdf,docx', new AllowedUploadType(['pdf', 'docx'])]
 */
class AllowedUploadType implements ValidationRule
{
    private const OFFICE_ZIP = ['docx', 'xlsx', 'pptx'];

    private const OFFICE_OLE = ['doc', 'xls', 'ppt'];

    private const OLE_MIMES = ['application/x-ole-storage', 'application/cdfv2', 'application/vnd.ms-office',
        'application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-powerpoint'];

    /** @param list<string> $allowed lower-case extensions */
    public function __construct(private array $allowed) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return;                                     // the `file` rule reports this
        }

        $extension = strtolower($value->getClientOriginalExtension());
        $mime = strtolower((string) $value->getMimeType());
        $guessed = $value->guessExtension();

        $matches = in_array($extension, $this->allowed, true) && (
            $guessed === $extension
            || (in_array($extension, ['jpg', 'jpeg'], true) && in_array($guessed, ['jpg', 'jpeg'], true))
            || ($extension === 'txt' && str_starts_with($mime, 'text/'))
            || (in_array($extension, self::OFFICE_ZIP, true) && $mime === 'application/zip')
            || (in_array($extension, self::OFFICE_OLE, true) && in_array($mime, self::OLE_MIMES, true))
        );

        if (! $matches) {
            $fail('validation.mimes')->translate(['values' => implode(', ', $this->allowed)]);
        }
    }
}
