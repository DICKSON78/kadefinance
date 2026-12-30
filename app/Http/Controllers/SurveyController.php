<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Survey;
use App\Models\SurveyReply;
use App\Support\Csv;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Surveys of clients. The points of the answers give a score, such as how likely the client is to be poor. */
class SurveyController extends Controller
{
    public function index(): View
    {
        return view('surveys.index', ['surveys' => Survey::withCount('replies')->withAvg('replies', 'score')->latest('id')->get()]);
    }

    public function create(): View
    {
        return view('surveys.form', ['survey' => new Survey(['questions' => [['part' => '', 'text' => '', 'answers' => [['text' => '', 'points' => 0], ['text' => '', 'points' => 0]]]], 'bands' => []])]);
    }

    public function edit(Survey $survey): View
    {
        return view('surveys.form', ['survey' => $survey, 'used' => $survey->replies()->exists()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $survey = Survey::create([...$this->data($request), 'institution_id' => Tenant::currentId(), 'is_active' => true, 'created_by' => $request->user()->id]);
        AuditLog::record('CREATE', $survey, $survey->name, 'Survey added');

        return redirect()->route('surveys.show', $survey)->with('success', 'Saved. Open a client to ask the questions.');
    }

    public function update(Request $request, Survey $survey): RedirectResponse
    {
        $data = [...$this->data($request), 'is_active' => $request->boolean('is_active')];
        // Answers that were given keep the questions they were given to.
        if ($survey->replies()->exists() && $data['questions'] != $survey->questions) {
            $new = Survey::create([...$data, 'institution_id' => $survey->institution_id, 'created_by' => $request->user()->id]);
            $survey->update(['is_active' => false]);
            AuditLog::record('UPDATE', $new, $new->name, 'New questions; the survey before it is closed');

            return redirect()->route('surveys.show', $new)->with('success', 'Clients answered the old questions already, so this is a new survey and the old one is closed.');
        }
        $survey->update($data);
        AuditLog::record('UPDATE', $survey, $survey->name, 'Survey changed');

        return redirect()->route('surveys.show', $survey)->with('success', 'Saved.');
    }

    public function show(Request $request, Survey $survey): View|StreamedResponse
    {
        $replies = $survey->replies()->with(['client.branch', 'user'])->latest('taken_on')->latest('id');
        if ($request->query('export') === 'csv') {
            $lines = [['Date', 'Client number', 'Client', 'Branch', 'Score', 'Result', 'Likelihood %', ...array_column($survey->questions, 'text')]];
            foreach ($replies->lazy(200) as $reply) {
                $lines[] = [$reply->taken_on->toDateString(), $reply->client?->client_no, $reply->client?->full_name, $reply->client?->branch?->name, $reply->score, $reply->band, $reply->likelihood,
                    ...array_map(fn (int $i) => $survey->questions[$i]['answers'][$reply->answers[$i] ?? -1]['text'] ?? '', array_keys($survey->questions))];
            }

            return Csv::download('survey-'.$survey->id.'-'.today()->toDateString().'.csv', $lines);
        }
        // The newest answers of each client count once.
        $latest = SurveyReply::whereIn('id', SurveyReply::where('survey_id', $survey->id)->groupBy('client_id')->selectRaw('MAX(id)'))->get();

        return view('surveys.show', [
            'survey' => $survey, 'answered' => $survey->replies()->count(), 'replies' => $replies->listing(), 'clients' => $latest->count(), 'average' => $latest->avg('score'), 'likelihood' => $latest->whereNotNull('likelihood')->avg('likelihood'),
            'bands' => $latest->groupBy(fn (SurveyReply $reply) => $reply->band ?? 'No result')->map->count()->sortDesc(),
        ]);
    }

    public function destroy(Survey $survey): RedirectResponse
    {
        if ($survey->replies()->exists()) {
            return back()->withErrors(['general' => 'Clients answered this survey. Close it instead, so the answers are kept.']);
        }
        $survey->delete();
        AuditLog::record('DELETE', $survey, $survey->name, 'Survey removed');

        return redirect()->route('surveys.index')->with('success', 'Removed.');
    }

    public function ask(Survey $survey, Client $client): View
    {
        abort_unless($survey->isOpen(), 403, 'This survey is closed.');

        return view('surveys.ask', ['client' => $client, 'survey' => $survey]);
    }

    public function answer(Request $request, Survey $survey, Client $client): RedirectResponse
    {
        abort_unless($survey->isOpen(), 403, 'This survey is closed.');
        $rules = ['taken_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']];
        $names = [];
        foreach ($survey->questions as $i => $question) {
            $rules["answers.{$i}"] = ['required', 'integer', 'between:0,'.(count($question['answers']) - 1)];
            $names["answers.{$i}"] = '"'.$question['text'].'"';
        }
        $data = $request->validate($rules, ['answers.*.required' => 'Choose an answer to :attribute.'], $names);
        $answers = array_map('intval', $data['answers']);
        $score = collect($survey->questions)->map(fn (array $question, int $i) => (int) $question['answers'][$answers[$i]]['points'])->sum();
        $band = $survey->bandOf($score);
        $reply = SurveyReply::create(['institution_id' => $client->institution_id, 'survey_id' => $survey->id, 'client_id' => $client->id, 'user_id' => $request->user()->id, 'taken_on' => $data['taken_on'], 'answers' => $answers, 'score' => $score, 'band' => $band['name'] ?? null, 'likelihood' => $band['likelihood'] ?? null]);
        AuditLog::record('CREATE', $reply, $client->client_no, $survey->name.': '.$score.' points');

        return redirect()->route('clients.show', $client)->with('success', $survey->name.': '.$score.' points'.($band ? ', '.$band['name'] : '').'.');
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'questions' => ['required', 'array', 'min:1', 'max:100'],
            'questions.*.part' => ['nullable', 'string', 'max:100'],
            'questions.*.text' => ['required', 'string', 'max:300'],
            'questions.*.answers' => ['required', 'array', 'min:2', 'max:15'],
            'questions.*.answers.*.text' => ['required', 'string', 'max:200'],
            'questions.*.answers.*.points' => ['required', 'integer', 'between:-1000,1000'],
            'bands' => ['nullable', 'array', 'max:50'],
            'bands.*.name' => ['required', 'string', 'max:100'],
            'bands.*.from' => ['required', 'integer'],
            'bands.*.to' => ['required', 'integer', 'gte:bands.*.from'],
            'bands.*.likelihood' => ['nullable', 'numeric', 'between:0,100'],
        ], ['questions.*.answers.min' => 'Each question needs two answers or more.']);
        $bands = collect($data['bands'] ?? [])->map(fn (array $band) => ['name' => $band['name'], 'from' => (int) $band['from'], 'to' => (int) $band['to'], 'likelihood' => isset($band['likelihood']) ? (float) $band['likelihood'] : null])->sortBy('from')->values();
        foreach ($bands->skip(1) as $i => $band) {
            if ($band['from'] <= $bands[$i - 1]['to']) {
                throw ValidationException::withMessages(['bands' => $bands[$i - 1]['name'].' and '.$band['name'].' share some points.']);
            }
        }

        return [
            ...$data, 'bands' => $bands->all(),
            'questions' => array_map(fn (array $question) => ['part' => $question['part'] ?? '', 'text' => $question['text'], 'answers' => array_map(fn (array $answer) => ['text' => $answer['text'], 'points' => (int) $answer['points']], array_values($question['answers']))], array_values($data['questions'])),
        ];
    }
}
