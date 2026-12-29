<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Document;
use App\Models\Loan;
use App\Models\MailAccount;
use App\Models\MailFile;
use App\Models\MailLabel;
use App\Services\ClientStatement;
use App\Services\Mail\FilePreview;
use App\Services\Mail\Inbox;
use App\Services\Mailbox;
use App\Support\SafeHtml;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** What lies around the writing of a message: files and how they are looked at, labels, the signature and meetings. */
class MailToolController extends Controller
{
    public function upload(Request $request): JsonResponse
    {
        $id = Tenant::require();
        $isInline = $request->boolean('inline');
        $request->validate(['file' => ['required', 'file', 'mimes:'.($isInline ? 'jpg,jpeg,png,gif,webp' : MailFile::TYPES), 'max:'.Document::maxKilobytes()]],
            ['file.mimes' => 'This kind of file cannot be sent.', 'file.max' => 'A file may be at most '.round(Document::maxKilobytes() / 1024, 1).' MB.', 'file.uploaded' => 'A file may be at most '.round(Document::maxKilobytes() / 1024, 1).' MB.']);
        $file = $request->file('file');

        return $this->given(MailFile::keep($id, $file->getClientOriginalName(), $file->getContent(), ['user_id' => $request->user()->id, 'is_inline' => $isInline]));
    }

    /** Shows a file in the browser when it is a kind that is safe to show, else downloads it. */
    public function file(Request $request, MailFile $file, FilePreview $preview): Response
    {
        abort_unless($file->institution_id === Tenant::require() && ($file->notification_log_id !== null || $file->user_id === $request->user()->id), 404);
        abort_unless(Storage::disk('local')->exists($file->path), 404);
        $look = $request->boolean('download') ? 'none' : $file->look();
        if ($look === 'page') {
            return response()->view('campaigns._file_page', ['file' => $file, 'page' => $preview->page($file)])->header('Content-Security-Policy', "sandbox; default-src 'none'; style-src 'unsafe-inline'");
        }

        return Storage::disk('local')->response($file->path, $file->name, ['Content-Type' => $look === 'none' ? 'application/octet-stream' : $file->mime], $look === 'none' ? 'attachment' : 'inline');
    }

    /** Papers in the system that can go along: those of the clients the message is for, and their statement. */
    public function papers(Request $request): JsonResponse
    {
        Tenant::require();
        $data = $request->validate(['clients' => ['required', 'array', 'max:'.Mailbox::MOST], 'clients.*' => ['integer']]);

        return response()->json(Client::whereKey($data['clients'])->get()->map(fn (Client $client): array => [
            'client' => $client->full_name,
            'papers' => [
                ['take' => 'statement:'.$client->id, 'name' => 'Statement of the last three months', 'kind' => 'PDF', 'icon' => 'ph-file-pdf'],
                ...$this->papersOf($client)->get()->map(fn (Document $paper) => ['take' => 'document:'.$paper->id, 'name' => $paper->name, 'kind' => $paper->type, 'icon' => 'ph-file-text'])->all(),
            ],
        ]));
    }

    public function takePaper(Request $request, ClientStatement $statements): JsonResponse
    {
        $id = Tenant::require();
        [$kind, $number] = explode(':', $request->validate(['take' => ['required', 'regex:/^(statement|document):\d+$/'], 'client' => ['nullable', 'integer']])['take']);
        if ($kind === 'statement') {
            $client = Client::findOrFail((int) $number);
            $to = CarbonImmutable::today();
            $file = ['statement-'.$client->client_no.'-'.$to->toDateString().'.pdf', $statements->pdf($client, $to->subMonthsNoOverflow(3), $to)];
        } else {
            $paper = Document::whereIn('documentable_type', [(new Client)->getMorphClass(), (new Loan)->getMorphClass()])->findOrFail((int) $number);
            abort_unless($paper->documentable !== null && (int) $paper->documentable->institution_id === $id && Storage::disk('local')->exists($paper->path), 404);
            $file = [$paper->name, (string) Storage::disk('local')->get($paper->path)];
        }

        return $this->given(MailFile::keep($id, $file[0], $file[1], ['user_id' => $request->user()->id]));
    }

    /** An invitation that calendars understand (RFC 5545). */
    public function meeting(Request $request): JsonResponse
    {
        $id = Tenant::require();
        $data = $request->validate(['title' => ['required', 'string', 'max:120'], 'starts_at' => ['required', 'date', 'after:now'], 'minutes' => ['required', 'integer', Rule::in([15, 30, 45, 60, 90, 120])], 'place' => ['nullable', 'string', 'max:160']]);
        $starts = CarbonImmutable::parse($data['starts_at']);
        $clean = fn (string $text): string => addcslashes(str_replace(["\r", "\n"], ' ', $text), '\\;,');
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//FedhaDesk//Mail//EN', 'METHOD:PUBLISH', 'BEGIN:VEVENT', 'UID:'.Str::uuid(), 'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'), 'DTSTART:'.$starts->utc()->format('Ymd\THis\Z'), 'DTEND:'.$starts->addMinutes((int) $data['minutes'])->utc()->format('Ymd\THis\Z'),
            'SUMMARY:'.$clean($data['title']), ...(filled($data['place'] ?? null) ? ['LOCATION:'.$clean($data['place'])] : []), 'END:VEVENT', 'END:VCALENDAR'];
        // A line holds at most 75 bytes; the rest goes on after a space.
        $contents = implode('', array_map(fn (string $line) => implode("\r\n ", $this->pieces($line))."\r\n", $lines));
        $file = MailFile::keep($id, 'meeting.ics', $contents, ['user_id' => $request->user()->id]);

        return response()->json($file->forWindow() + ['words' => '<div><b>'.e($data['title']).'</b><br>'.$starts->format('l, d F Y').', '.$starts->format('H:i').' to '.$starts->addMinutes((int) $data['minutes'])->format('H:i').(filled($data['place'] ?? null) ? '<br>'.e($data['place']) : '').'</div>']);
    }

    public function signature(Request $request): JsonResponse
    {
        $data = $request->validate(['signature' => ['nullable', 'string', 'max:5000']]);
        $signature = SafeHtml::clean((string) ($data['signature'] ?? ''), true);
        $request->user()->forceFill(['mail_signature' => SafeHtml::text($signature) === '' ? null : $signature])->save();

        return response()->json(['signature' => $request->user()->mail_signature]);
    }

    public function label(Request $request): RedirectResponse
    {
        $id = Tenant::require();
        $data = $request->validate(['name' => ['required', 'string', 'max:40', Rule::unique('mail_labels')->where('institution_id', $id)], 'colour' => ['required', Rule::in(MailLabel::COLOURS)]], ['name.unique' => 'There is a label with this name.']);
        MailLabel::create($data + ['institution_id' => $id]);

        return back()->with('success', 'Label added.');
    }

    public function dropLabel(MailLabel $label): RedirectResponse
    {
        abort_unless($label->institution_id === Tenant::require(), 404);
        $label->delete();

        return redirect()->route('campaigns.mailings')->with('success', 'The label is gone. Its messages stay.');
    }

    public function fetch(Inbox $inbox): JsonResponse
    {
        $id = Tenant::require();

        return response()->json(['new' => $inbox->fetch($id)] + $this->about($id));
    }

    public function counts(): JsonResponse
    {
        return response()->json($this->about(Tenant::require()));
    }

    /** @return array<string, mixed> */
    private function about(int $id): array
    {
        return ['counts' => app(Mailbox::class)->counts($id, Auth::user()), 'problem' => MailAccount::where('institution_id', $id)->value('problem')];
    }

    private function papersOf(Client $client): Builder
    {
        return Document::where(fn ($any) => $any->where(fn ($own) => $own->where('documentable_type', $client->getMorphClass())->where('documentable_id', $client->id))
            ->orWhere(fn ($loan) => $loan->where('documentable_type', (new Loan)->getMorphClass())->whereIn('documentable_id', Loan::where('client_id', $client->id)->select('id'))))->latest('id')->limit(30);
    }

    private function given(MailFile $file): JsonResponse
    {
        return response()->json($file->forWindow());
    }

    /** @return list<string> Never cut inside a letter. */
    private function pieces(string $line): array
    {
        $pieces = [''];
        foreach (mb_str_split($line) as $letter) {
            if (strlen(end($pieces)) + strlen($letter) > 73) {
                $pieces[] = '';
            }
            $pieces[array_key_last($pieces)] .= $letter;
        }

        return $pieces;
    }
}
