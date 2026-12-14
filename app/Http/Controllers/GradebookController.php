<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Services\GradebookService;
use App\Support\Score;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Course grades (FR-22 to FR-24).
 *  - lecturers and admins: every student × every assignment and quiz, with the total (FR-22), and a CSV export (FR-23)
 *  - students: their own grades and feedback per item (FR-24)
 */
class GradebookController extends Controller
{
    public const PER_PAGE = 25;                     // NFR-05

    public function __construct(private GradebookService $gradebook) {}

    public function index(Request $request, Course $course): View
    {
        $this->authorize('view', $course);

        $user = $request->user();
        $items = $this->gradebook->items($course);
        $maxTotal = $this->gradebook->maxTotal($items);

        if (! $user->can('manage', $course)) {
            $mine = $this->gradebook->grades($items, collect([$user->id]))[$user->id];

            return view('grades.mine', [
                'course' => $course,
                'items' => $items,
                'grades' => $mine,
                'maxTotal' => $maxTotal,
            ]);
        }

        $students = $course->students()->orderBy('users.name')
            ->paginate(self::PER_PAGE, ['users.id', 'users.name', 'users.nrp_nip', 'users.avatar_path']);

        return view('grades.index', [
            'course' => $course,
            'items' => $items,
            'students' => $students,
            'grades' => $this->gradebook->grades($items, $students->getCollection()->pluck('id')),
            'maxTotal' => $maxTotal,
        ]);
    }

    /** Every student's grades as CSV for Excel or Google Sheets (FR-23). */
    public function export(Course $course): StreamedResponse
    {
        $this->authorize('manage', $course);

        $items = $this->gradebook->items($course);
        $maxTotal = $this->gradebook->maxTotal($items);
        $students = $course->students()->orderBy('users.name')->get(['users.id', 'users.name', 'users.nrp_nip']);
        $grades = $this->gradebook->grades($items, $students->pluck('id'));

        activity('grades.exported', $course, 'Exported grades of '.$course->code);

        $filename = Str::slug($course->code.' grades').'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($items, $maxTotal, $students, $grades) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");               // UTF-8 BOM so Excel shows names with accents correctly

            $header = ['NRP', __('Name')];
            foreach ($items as $item) {
                $header[] = $item->title.' ('.Score::format($item->max).')';
            }
            fputcsv($out, array_map($this->cell(...), [...$header, __('Total').' ('.Score::format($maxTotal).')', '%']));

            foreach ($students as $student) {
                $row = [$student->nrp_nip, $student->name];
                foreach ($items as $item) {
                    $cell = $grades[$student->id]['cells'][$item->key];
                    $row[] = $cell->score !== null ? Score::format($cell->score) : '';
                }
                $total = $grades[$student->id]['total'];
                $row[] = Score::format($total);
                $row[] = Score::format(GradebookService::percent($total, $maxTotal));
                fputcsv($out, array_map($this->cell(...), $row));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Stop spreadsheet apps from running text as a formula (CSV injection): "=…" becomes "'=…". */
    protected function cell(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($value)
            ? "'".$value
            : $value;
    }
}
