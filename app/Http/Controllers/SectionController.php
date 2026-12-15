<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Section;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Course sections, one per week or topic (FR-08): add, rename and reorder.
 * The order lives in sections.position, so it stays after a reload.
 */
class SectionController extends Controller
{
    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorize('manage', $course);

        $data = $request->validate(['title' => ['required', 'string', 'max:255']]);

        $section = $course->sections()->create([
            'title' => trim($data['title']),
            'position' => (int) $course->sections()->max('position') + 1,
        ]);

        activity('section.created', $section, 'Added section '.$section->title.' to '.$course->code);

        return redirect()->to(route('courses.show', $course).'#section-'.$section->id)
            ->with('status', __('Section added.'));
    }

    public function update(Request $request, Course $course, Section $section): RedirectResponse
    {
        $this->authorize('manage', $course);

        $data = $request->validate(['title' => ['required', 'string', 'max:255']]);
        $section->update(['title' => trim($data['title'])]);

        return redirect()->to(route('courses.show', $course).'#section-'.$section->id)
            ->with('status', __('Section renamed.'));
    }

    /** Swap the section with its neighbour above or below. */
    public function move(Request $request, Course $course, Section $section): RedirectResponse
    {
        $this->authorize('manage', $course);

        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

        DB::transaction(function () use ($course, $section, $direction) {
            // Renumber first so positions are unique, even for old data with equal positions.
            $ids = $course->sections()->orderBy('id')->pluck('id')->all();
            $index = array_search($section->id, $ids, true);
            $swap = $direction === 'up' ? $index - 1 : $index + 1;

            if ($swap >= 0 && $swap < count($ids)) {
                [$ids[$index], $ids[$swap]] = [$ids[$swap], $ids[$index]];
            }

            foreach ($ids as $position => $id) {
                Section::whereKey($id)->update(['position' => $position]);
            }
        });

        return redirect()->to(route('courses.show', $course).'#section-'.$section->id);
    }
}
