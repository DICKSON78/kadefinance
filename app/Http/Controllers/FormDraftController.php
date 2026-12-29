<?php

namespace App\Http\Controllers;

use App\Models\FormDraft;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FormDraftController extends Controller
{
    /** Fields that belong to the sending of the form and not to its content. */
    private const NOT_CONTENT = ['_token', '_method', '_once', '_draft', '_draft_page', '_draft_query'];

    /** Keeps a long form as it is now, finished or not. Files and passwords are never kept. */
    public function store(Request $request): JsonResponse
    {
        $place = $request->validate([
            '_draft' => ['nullable', 'integer'],
            '_draft_page' => ['required', 'string', 'max:191', 'regex:#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*$#'],
            '_draft_query' => ['nullable', 'string', 'max:500'],
        ]);
        $data = $this->withoutSecrets($request->except([...self::NOT_CONTENT, ...array_keys($request->allFiles())]));
        abort_if(strlen((string) json_encode($data)) > 200_000, 422, 'This form is too long to keep as a draft.');

        FormDraft::mine()->where('updated_at', '<', now()->subDays(FormDraft::KEPT_DAYS))->delete();
        $draft = FormDraft::mine()->where('page', $place['_draft_page'])->find($place['_draft'] ?? 0) ?? new FormDraft(['user_id' => $request->user()->id, 'page' => $place['_draft_page']]);
        $draft->fill(['query' => $place['_draft_query'] ?? null, 'data' => $data])->save();

        return response()->json(['id' => $draft->id]);
    }

    /** Opens the page again with everything that was written. */
    public function show(int $draft): RedirectResponse
    {
        $draft = FormDraft::mine()->findOrFail($draft);

        return redirect('/'.$draft->page.($draft->query ? '?'.$draft->query : ''))->withInput([...$draft->data, '_draft' => $draft->id]);
    }

    public function destroy(int $draft): Response
    {
        FormDraft::mine()->findOrFail($draft)->delete();

        return response()->noContent();
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function withoutSecrets(array $data): array
    {
        $kept = [];
        foreach ($data as $key => $value) {
            if (! preg_match('/password|secret|api_key|token/i', (string) $key)) {
                $kept[$key] = is_array($value) ? $this->withoutSecrets($value) : $value;
            }
        }

        return $kept;
    }
}
