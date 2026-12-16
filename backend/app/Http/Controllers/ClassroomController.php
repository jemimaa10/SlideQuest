<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddClassDeckRequest;
use App\Http\Requests\JoinClassroomRequest;
use App\Http\Requests\StoreClassroomRequest;
use App\Models\Classroom;
use App\Models\Deck;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Classes for lecturers: make a class, give it decks, let students join with a code,
 * and see every student's best score on every deck (also as a CSV for a spreadsheet).
 */
class ClassroomController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('classes.index', [
            'teaching' => $user->teaching()->withCount(['students', 'decks'])->latest()->get(),
            'joined' => $user->classrooms()->with('teacher:id,name')->withCount('decks')->latest('classroom_user.created_at')->get(),
        ]);
    }

    public function store(StoreClassroomRequest $request): RedirectResponse
    {
        $classroom = $request->user()->teaching()->create($request->validated());

        return redirect()->route('classes.show', $classroom)->with('status', __('app.classes.created'));
    }

    public function show(Request $request, Classroom $classroom): View
    {
        $user = $request->user();
        $classroom->load(['teacher:id,name', 'decks' => fn ($q) => $q->orderBy('classroom_deck.created_at')]);
        $best = $classroom->bestPlays();

        if (! $classroom->isTaughtBy($user)) {
            return view('classes.student', ['classroom' => $classroom, 'mine' => $best[$user->id] ?? []]);
        }

        return view('classes.show', [
            'classroom' => $classroom,
            'students' => $classroom->students()->orderBy('name')->get(),
            'best' => $best,
            // own decks that can still be given to the class
            'available' => $user->decks()->whereNotIn('id', $classroom->decks->pluck('id'))->latest()->get()->filter->isPlayable(),
        ]);
    }

    public function destroy(Classroom $classroom): RedirectResponse
    {
        $classroom->delete();

        return redirect()->route('classes.index')->with('status', __('app.classes.deleted', ['name' => $classroom->name]));
    }

    /** Student: type the code. */
    public function join(JoinClassroomRequest $request): RedirectResponse
    {
        return $this->joinWith($request->user(), Classroom::where('code', $request->input('code'))->firstOrFail());
    }

    /** Student: open the link the lecturer shared. */
    public function joinLink(Request $request, string $code): RedirectResponse
    {
        $classroom = Classroom::where('code', Str::upper($code))->first();
        if ($classroom === null) {
            return redirect()->route('classes.index')->withErrors(['code' => __('app.classes.bad_code')]);
        }

        return $this->joinWith($request->user(), $classroom);
    }

    private function joinWith(User $user, Classroom $classroom): RedirectResponse
    {
        if (! $classroom->isTaughtBy($user)) {
            $classroom->students()->syncWithoutDetaching([$user->id]);
        }

        return redirect()->route('classes.show', $classroom)->with('status', __('app.classes.joined', ['name' => $classroom->name]));
    }

    public function leave(Request $request, Classroom $classroom): RedirectResponse
    {
        $classroom->students()->detach($request->user()->id);

        return redirect()->route('classes.index')->with('status', __('app.classes.left', ['name' => $classroom->name]));
    }

    public function addDeck(AddClassDeckRequest $request, Classroom $classroom): RedirectResponse
    {
        $classroom->decks()->syncWithoutDetaching([(int) $request->input('deck_id')]);

        return back()->with('status', __('app.classes.deck_added'));
    }

    public function removeDeck(Classroom $classroom, Deck $deck): RedirectResponse
    {
        $classroom->decks()->detach($deck->id);

        return back()->with('status', __('app.classes.deck_removed', ['title' => $deck->title]));
    }

    public function removeStudent(Classroom $classroom, User $user): RedirectResponse
    {
        $classroom->students()->detach($user->id);

        return back()->with('status', __('app.classes.student_removed', ['name' => $user->name]));
    }

    /** Lecturer: the score table as a CSV file (opens in Excel or Google Sheets). */
    public function export(Classroom $classroom): StreamedResponse
    {
        $decks = $classroom->decks()->orderBy('classroom_deck.created_at')->get();
        $students = $classroom->students()->orderBy('name')->get();
        $best = $classroom->bestPlays();

        return response()->streamDownload(function () use ($decks, $students, $best) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads it as UTF-8
            fputcsv($out, array_merge([__('app.classes.student'), 'Username'], $decks->pluck('title')->all(), [__('app.classes.average')]));
            foreach ($students as $student) {
                $scores = $decks->map(fn (Deck $deck) => isset($best[$student->id][$deck->id]) ? $best[$student->id][$deck->id]->percent() : null);
                $played = $scores->filter(fn ($s) => $s !== null);
                fputcsv($out, array_merge(
                    [$student->name, $student->username],
                    $scores->map(fn ($s) => $s === null ? '' : $s)->all(),
                    [$played->isEmpty() ? '' : (int) round($played->avg())],
                ));
            }
            fclose($out);
        }, Str::slug($classroom->name).'-scores.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
