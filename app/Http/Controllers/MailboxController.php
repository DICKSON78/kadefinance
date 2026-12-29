<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Document;
use App\Models\InstitutionSetting;
use App\Models\LoanProduct;
use App\Models\MailAccount;
use App\Models\MailDraft;
use App\Models\MailFile;
use App\Models\Mailing;
use App\Models\MailLabel;
use App\Models\NotificationLog;
use App\Models\SavedReport;
use App\Models\User;
use App\Services\Mail\Inbox;
use App\Services\Mailbox;
use App\Support\MessageText;
use App\Support\SafeHtml;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MailboxController extends Controller
{
    private const HEAVIEST = 20_971_520;

    public function __construct(private readonly Mailbox $mailbox) {}

    public function index(Request $request): View
    {
        $id = Tenant::require();
        $user = $request->user();
        $receives = Inbox::account($id) !== null;
        $labels = MailLabel::where('institution_id', $id)->orderBy('name')->get();
        $folder = (string) $request->query('folder', $receives ? 'inbox' : 'sent');
        abort_unless(isset(Mailbox::FOLDERS[$folder]) || isset(Mailbox::LABELS[$folder]) || $labels->contains(fn (MailLabel $label) => $folder === 'label-'.$label->id), 404);
        $search = trim((string) $request->query('q')) ?: null;
        $filter = array_filter($request->validate(array_fill_keys(['from', 'to', 'subject', 'words', 'without'], ['nullable', 'string', 'max:120']) + ['since' => ['nullable', 'date'], 'until' => ['nullable', 'date'], 'files' => ['nullable', 'boolean'], 'unread' => ['nullable', 'boolean']]));
        $isList = ! in_array($folder, ['scheduled', 'drafts'], true);
        $open = $isList && $request->integer('m') ? NotificationLog::where('institution_id', $id)->find($request->integer('m')) : null;
        if ($open) {
            $this->seen($open);
        }
        $messages = $isList ? $this->mailbox->messages($id, $user, $folder, $search, $filter)->with('label')->latest('sent_at')->latest('id')->paginate(30)->withQueryString() : null;
        $own = MailDraft::with('attached')->where('institution_id', $id)->where('user_id', $user->id);
        $sender = InstitutionSetting::group($id, 'smtp_host', ['smtp_from_address', 'smtp_username']);
        $mailLeaves = filled($sender['smtp_host']) || ! in_array(config('mail.default'), ['log', 'array'], true);

        return view('campaigns.mailbox', [
            'folder' => $folder, 'search' => $search, 'filter' => $filter, 'messages' => $messages, 'open' => $open, 'people' => $isList ? $this->mailbox->people([...$messages->items(), ...($open ? [$open] : [])]) : [],
            'counts' => $this->mailbox->counts($id, $user), 'stars' => DB::table('mail_stars')->where('user_id', $user->id)->pluck('notification_log_id')->flip(), 'own' => $labels,
            'drafts' => $folder === 'drafts' ? (clone $own)->whereNull('send_at')->latest('updated_at')->get() : collect(),
            'later' => $folder === 'scheduled' ? (clone $own)->whereNotNull('send_at')->orderBy('send_at')->get() : collect(),
            'mailings' => $folder === 'scheduled' ? Mailing::with('report', 'product')->when($search, fn ($query) => $query->where('name', 'like', "%{$search}%"))->orderByDesc('is_active')->orderBy('next_on')->get() : collect(),
            'mailing' => $folder === 'scheduled' ? Mailing::with('report', 'product')->find($request->integer('m')) : null,
            'reports' => SavedReport::orderBy('name')->get(['id', 'name']), 'products' => LoanProduct::orderBy('name')->get(['id', 'name']),
            'from' => $sender['smtp_from_address'] ?: (filter_var($sender['smtp_username'], FILTER_VALIDATE_EMAIL) ?: (string) config('mail.from.address')),
            // Without an account of its own, the institution sends through the platform, which may only write messages down.
            'leaves' => $mailLeaves, 'smsLeaves' => ! in_array(InstitutionSetting::group($id, 'sms_gateway', [])['sms_gateway'], [null, '', 'log'], true),
            'receives' => $receives, 'account' => $receives ? MailAccount::where('institution_id', $id)->first() : null,
            'to' => $request->integer('client') ? Client::find($request->integer('client')) : null, 'again' => old('draft') ? (clone $own)->find((int) old('draft')) : null,
        ]);
    }

    /** One message, for the reading side. */
    public function show(NotificationLog $message): View
    {
        $this->ensureOurs($message);
        $this->seen($message);
        $message->load('label');

        return view('campaigns._message', ['message' => $message, 'person' => $this->mailbox->people([$message])[Mailbox::key(Mailbox::other($message))] ?? null, 'own' => MailLabel::where('institution_id', $message->institution_id)->orderBy('name')->get()]);
    }

    /**
     * The words of a message as a page of their own, for the frame they are read in. Nothing in it can run, and
     * pictures of other sites are fetched only when the reader asks for them.
     */
    public function body(Request $request, NotificationLog $message): Response
    {
        $this->ensureOurs($message);
        $far = $request->boolean('pictures') ? ' https:' : '';

        return response()->view('campaigns._message_page', ['message' => $message, 'isPrint' => $request->boolean('print'), 'hasFar' => $far !== ''])
            ->header('Content-Security-Policy', "sandbox allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-modals; default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:{$far}; font-src 'none'; form-action 'none'; base-uri 'none'")
            ->header('Referrer-Policy', 'no-referrer');
    }

    /** Everything the writing window needs to answer a message or to send it on. */
    public function answer(Request $request, NotificationLog $message): JsonResponse
    {
        $this->ensureOurs($message);
        $kind = $request->validate(['kind' => ['required', 'in:reply,all,forward,again']])['kind'];
        $isSms = $message->channel === 'sms';
        $other = Mailbox::other($message);
        $person = $this->mailbox->people([$message])[Mailbox::key($other)] ?? null;
        $back = $message->isIncoming() ? (string) ($message->people['reply_to'] ?? null ?: $other) : $other;
        $to = $person ? [['value' => 'client:'.$person->id, 'name' => $person->full_name]] : ($isSms || $back === '' ? [] : [['value' => $back, 'name' => $message->from_name && $message->isIncoming() ? $message->from_name : $back]]);
        if ($person && $back !== '' && $message->isIncoming() && mb_strtolower($back) !== mb_strtolower((string) $person->email)) {
            $to = [['value' => $back, 'name' => $person->full_name]];
        }
        $us = array_map('mb_strtolower', array_filter([InstitutionSetting::getValue($message->institution_id, 'smtp_from_address'), InstitutionSetting::getValue($message->institution_id, 'smtp_username'), InstitutionSetting::getValue($message->institution_id, 'imap_username'), $other, $back]));
        $others = $kind !== 'all' ? [] : collect([...($message->people['to'] ?? []), ...($message->people['cc'] ?? [])])->unique()->reject(fn (string $one) => in_array(mb_strtolower($one), $us, true))->map(fn (string $one) => ['value' => $one, 'name' => $one])->values()->all();
        $subject = (string) preg_replace('/^((re|fwd?): ?)+/i', '', (string) $message->subject);
        $written = $message->html !== null ? SafeHtml::clean($message->html) : nl2br(e((string) $message->content));
        $quote = $kind === 'again' ? $written : '<br><br><div>'.($kind === 'forward' ? '---------- Forwarded message ----------<br>From: '.e($message->isIncoming() ? trim($message->from_name.' <'.$message->from_email.'>') : 'us').'<br>Date: '.$message->sent_at?->format('D, d M Y, H:i').'<br>Subject: '.e((string) $message->subject).'<br><br>'
            : 'On '.$message->sent_at?->format('D, d M Y').' at '.$message->sent_at?->format('H:i').', '.e($message->isIncoming() ? ($message->from_name ?: $message->from_email) : 'we').' wrote:').'</div><blockquote style="margin-left:8px;padding-left:12px;border-left:2px solid #C3C9DA">'.$written.'</blockquote>';
        $files = in_array($kind, ['forward', 'again'], true) ? $message->attached()->where('is_inline', false)->get()->map(function (MailFile $file) use ($request): array {
            $copy = $file->replicate(['notification_log_id'])->fill(['user_id' => $request->user()->id]);
            $copy->save();

            return $copy->forWindow();
        })->all() : [];

        return response()->json([
            'channel' => $isSms ? 'sms' : 'email', 'to' => $kind === 'forward' ? [] : $to, 'cc' => $others, 'subject' => $isSms ? '' : match ($kind) {
                'forward' => 'Fwd: '.$subject, 'again' => (string) $message->subject, default => 'Re: '.$subject,
            },
            'body' => $isSms && $kind !== 'reply' ? (string) $message->content : '', 'html' => $isSms ? null : $quote, 'files' => $files, 'answer' => in_array($kind, ['reply', 'all'], true) && ! $isSms ? $message->id : null,
        ]);
    }

    /** Marks one or many: read, unread, put away, brought back, or given a label. */
    public function mark(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer'], 'do' => ['required', 'in:read,unread,archive,back,label'], 'label' => ['nullable', 'integer', Tenant::exists('mail_labels')]]);
        $rows = NotificationLog::where('institution_id', Tenant::require())->whereKey($data['ids']);
        if ($data['do'] !== 'label') {
            $rows->where('direction', 'in');
        }
        $rows->update(match ($data['do']) {
            'read' => ['read_at' => now()], 'unread' => ['read_at' => null], 'archive' => ['archived_at' => now(), 'read_at' => DB::raw('coalesce(read_at, sent_at)')], 'back' => ['archived_at' => null], default => ['mail_label_id' => $data['label'] ?? null],
        });

        return response()->json($this->mailbox->counts(Tenant::require(), $request->user()));
    }

    public function star(Request $request, NotificationLog $message): JsonResponse
    {
        $this->ensureOurs($message);
        $row = ['user_id' => $request->user()->id, 'notification_log_id' => $message->id];
        $isStarred = DB::table('mail_stars')->where($row)->delete() === 0;
        if ($isStarred) {
            DB::table('mail_stars')->insertOrIgnore($row);
        }

        return response()->json(['starred' => $isStarred]);
    }

    /** People whose name, number, phone or address begins to look like what is typed. */
    public function people(Request $request): JsonResponse
    {
        Tenant::require();
        $text = trim((string) $request->query('q'));
        $sms = $request->query('channel') === 'sms';
        if (mb_strlen($text) < 2) {
            return response()->json([]);
        }
        $clients = Client::where('is_active', true)->where($sms ? 'phone' : 'email', '!=', '')->whereNotNull($sms ? 'phone' : 'email')
            ->where(fn ($any) => collect(['first_name', 'last_name', 'client_no', 'phone', 'email'])->each(fn (string $column) => $any->orWhere($column, 'like', "%{$text}%")))->orderBy('first_name')->limit(8)->get()
            ->map(fn (Client $client): array => ['value' => 'client:'.$client->id, 'name' => $client->full_name, 'address' => $sms ? $client->phone : $client->email]);
        $staff = $sms ? collect() : User::where('institution_id', Tenant::currentId())->where('is_active', true)->where(fn ($any) => $any->where('name', 'like', "%{$text}%")->orWhere('email', 'like', "%{$text}%"))->limit(4)->get()
            ->map(fn (User $user): array => ['value' => $user->email, 'name' => $user->name, 'address' => $user->email]);

        $writers = $sms ? collect() : NotificationLog::where('institution_id', Tenant::currentId())->where('direction', 'in')->where('from_email', '!=', '')->where(fn ($any) => $any->where('from_name', 'like', "%{$text}%")->orWhere('from_email', 'like', "%{$text}%"))->limit(20)->get(['from_name', 'from_email'])->unique('from_email')->take(4)
            ->map(fn (NotificationLog $one): array => ['value' => $one->from_email, 'name' => $one->from_name ?: $one->from_email, 'address' => $one->from_email]);

        return response()->json($clients->toBase()->concat($staff->toBase()->concat($writers)->unique('address')->whereNotIn('address', $clients->pluck('address')))->values());
    }

    /** Sends now, or keeps it until its time. */
    public function send(Request $request): RedirectResponse
    {
        $id = Tenant::require();
        $isSms = $request->input('channel') === 'sms';
        $data = $request->validate($this->rules($isSms, true), ['to.required' => 'Write who gets it.', 'to.max' => 'At most '.Mailbox::MOST.' people. For more, make a campaign.', 'body.required_without' => 'Write something first.', 'send_at.after' => 'Choose a time that has not passed.']);
        $draft = $this->write($request, $data, fn (string $field) => $this->named($data[$field] ?? []));
        if (blank($draft->body) && ! $draft->attached()->exists()) {
            throw ValidationException::withMessages(['body' => 'Write something first.'])->redirectTo($this->back($draft));
        }
        $this->ensureReachable($draft);
        if ($draft->send_at) {
            return redirect()->route('campaigns.mailings', ['folder' => 'scheduled'])->with('success', 'It goes out on '.$draft->send_at->format('d M Y').' at '.$draft->send_at->format('H:i').'.');
        }
        $done = $this->mailbox->send($draft);

        return redirect()->route('campaigns.mailings', ['folder' => $done['sent'] ? ($isSms ? 'sms' : 'sent') : 'failed'])
            ->with($done['failed'] ? 'error' : 'success', $done['failed'] ? "{$done['sent']} sent, {$done['failed']} not delivered. Open them to see why." : ($done['sent'] === 1 ? 'Sent.' : "Sent to {$done['sent']} people."));
    }

    /** Keeps what is being written, while it is written. */
    public function draft(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules($request->input('channel') === 'sms', false));
        // A message that waited for its time is a draft again once somebody opens it.
        $draft = $this->write($request, $data, fn (string $field) => $data[$field === 'to' ? 'recipients' : $field] ?? []);

        return response()->json(['id' => $draft->id]);
    }

    public function discard(Request $request, MailDraft $draft): RedirectResponse|JsonResponse
    {
        abort_unless($draft->user_id === $request->user()->id, 404);
        $this->mailbox->discard($draft);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', 'The draft is gone.');
    }

    /** A message that waits for its time goes back to the drafts. */
    public function hold(Request $request, MailDraft $draft): JsonResponse
    {
        abort_unless($draft->user_id === $request->user()->id && $draft->sending_at === null, 404);
        $draft->update(['send_at' => null]);

        return response()->json($draft->load('attached')->forWindow());
    }

    /** @return array<string, list<mixed>> */
    private function rules(bool $isSms, bool $isSending): array
    {
        $people = $isSending ? ['to' => ['required', 'array', 'min:1', 'max:'.Mailbox::MOST], 'to.*' => ['required', 'string', 'max:255', 'distinct'], 'cc.*' => ['required', 'string', 'max:255'], 'bcc.*' => ['required', 'string', 'max:255']] : [];
        foreach ($isSending ? [] : ['recipients', 'cc', 'bcc'] as $field) {
            $people += ["{$field}.*.value" => ['required', 'string', 'max:255'], "{$field}.*.name" => ['required', 'string', 'max:255'], ...($field === 'recipients' ? ['recipients' => ['nullable', 'array', 'max:'.Mailbox::MOST]] : [])];
        }

        return $people + [
            'channel' => ['required', 'in:email,sms'], 'cc' => ['nullable', 'array', 'max:'.Mailbox::MOST], 'bcc' => ['nullable', 'array', 'max:'.Mailbox::MOST],
            'subject' => [$isSending && ! $isSms ? 'required' : 'nullable', 'string', 'max:150'], 'body' => [$isSending && $isSms ? 'required' : 'nullable', 'string', 'max:'.($isSms ? 640 : 20000)], 'html' => ['nullable', 'string', 'max:500000'],
            'files' => ['nullable', 'array', 'max:5'], 'files.*' => $this->fileRules(), 'attached' => ['nullable', 'array', 'max:20'], 'attached.*' => ['nullable', 'integer'],
            'draft' => ['nullable', 'integer'], 'id' => ['nullable', 'integer'], 'together' => ['nullable', 'boolean'], 'answer' => ['nullable', 'integer'], 'label' => ['nullable', 'integer', Tenant::exists('mail_labels')], 'send_at' => ['nullable', 'date', 'after:now', 'before:+1 year'],
        ];
    }

    /** @return list<string> */
    private function fileRules(): array
    {
        return ['file', 'mimes:'.MailFile::TYPES, 'max:'.Document::maxKilobytes()];
    }

    /**
     * Puts what was written into its draft, with its files.
     *
     * @param  array<string, mixed>  $data
     * @param  \Closure(string): list<array{value: string, name: string}>  $people
     */
    private function write(Request $request, array $data, \Closure $people): MailDraft
    {
        $id = Tenant::require();
        $isSms = $data['channel'] === 'sms';
        $draft = MailDraft::where('institution_id', $id)->where('user_id', $request->user()->id)->whereNull('sending_at')->find($data['draft'] ?? $data['id'] ?? 0) ?? new MailDraft(['institution_id' => $id, 'user_id' => $request->user()->id]);
        $html = $isSms || blank($data['html'] ?? null) ? null : SafeHtml::clean($data['html'], true);
        $draft->fill([
            'channel' => $data['channel'], 'recipients' => $people('to'), 'cc' => $isSms ? [] : $people('cc'), 'bcc' => $isSms ? [] : $people('bcc'), 'subject' => $data['subject'] ?? null,
            'html' => $html, 'body' => $html === null ? ($data['body'] ?? null) : Str::limit(SafeHtml::text($html), 15000), 'is_together' => (bool) ($data['together'] ?? false), 'mail_label_id' => $data['label'] ?? null, 'send_at' => $data['send_at'] ?? null,
            'answer_to' => NotificationLog::where('institution_id', $id)->whereKey($data['answer'] ?? 0)->value('id'),
        ])->save();
        $free = fn () => MailFile::where('institution_id', $id)->where('user_id', $request->user()->id)->whereNull('notification_log_id')->where(fn ($where) => $where->whereNull('mail_draft_id')->orWhere('mail_draft_id', $draft->id));
        if ($request->has('attached')) {
            $draft->attached()->where('is_inline', false)->whereKeyNot($data['attached'] ?? [])->get()->each->delete();
            $free()->where('is_inline', false)->whereKey($data['attached'] ?? [])->update(['mail_draft_id' => $draft->id]);
        }
        preg_match_all('#/campaigns/mailings/files/(\d+)"#', (string) $html, $pictures);
        $free()->where('is_inline', true)->whereKey($pictures[1])->update(['mail_draft_id' => $draft->id]);
        foreach ($isSms ? [] : $request->file('files', []) as $file) {
            MailFile::keep($id, $file->getClientOriginalName(), $file->getContent(), ['mail_draft_id' => $draft->id, 'user_id' => $request->user()->id]);
        }

        return $draft;
    }

    /**
     * @param  list<string>  $values
     * @return list<array{value: string, name: string}>
     */
    private function named(array $values): array
    {
        $names = Client::whereKey(collect($values)->filter(fn (string $one) => str_starts_with($one, 'client:'))->map(fn (string $one) => (int) substr($one, 7)))->get()->mapWithKeys(fn (Client $client) => ['client:'.$client->id => $client->full_name]);

        return array_values(array_map(fn (string $one) => ['value' => $one, 'name' => $names[$one] ?? $one], $values));
    }

    private function back(MailDraft $draft): string
    {
        request()->merge(['draft' => $draft->id]);

        return url()->previous();
    }

    private function ensureReachable(MailDraft $draft): void
    {
        $isSms = $draft->channel === 'sms';
        $to = array_column($draft->recipients ?? [], 'value');
        $copies = array_column([...($draft->cc ?? []), ...($draft->bcc ?? [])], 'value');
        $all = array_values(array_unique([...$to, ...$copies]));
        $text = $draft->subject.$draft->body;
        $idsOf = fn (array $values) => collect($values)->filter(fn (string $one) => str_starts_with($one, 'client:'))->map(fn (string $one) => (int) substr($one, 7));
        $ids = $idsOf($to);
        $known = Client::whereKey($idsOf($all))->get();
        $isTogether = $draft->is_together || $copies !== [];
        $weight = (int) $draft->attached()->sum('size');
        $problem = match (true) {
            $known->count() !== $idsOf($all)->count() => 'One of these clients was not found.',
            ($without = $known->first(fn (Client $client) => blank($isSms ? $client->phone : $client->email))) !== null => $without->full_name.' has no '.($isSms ? 'phone number.' : 'email address.'),
            $isSms && $ids->count() !== count($to) => 'An SMS goes to clients. Choose them from the list.',
            ($bad = collect($all)->first(fn (string $one) => ! str_starts_with($one, 'client:') && ! filter_var($one, FILTER_VALIDATE_EMAIL))) !== null => $bad.' is not an email address.',
            MessageText::unknown($text) !== [] => 'We do not know {'.implode('}, {', MessageText::unknown($text)).'}.',
            MessageText::needsLoan($text) => 'Words about a loan are filled in by campaigns, not here.',
            $ids->count() !== count($to) && preg_match('/\{[a-z_]+\}/', $text) === 1 => 'Words like {name} are filled in for clients only. Take them out, or send only to clients.',
            $isTogether && count($to) > 1 && preg_match('/\{[a-z_]+\}/', $text) === 1 => 'Words like {name} differ for each client, but this message goes to all of them together. Send each their own copy, or take the words out.',
            $weight > self::HEAVIEST => 'The files are '.round($weight / 1048576).' MB together. Most mail servers take at most 20 MB.',
            default => null,
        };
        if ($problem) {
            $draft->update(['send_at' => null]);
            throw ValidationException::withMessages(['to' => $problem])->redirectTo($this->back($draft));
        }
    }

    private function ensureOurs(NotificationLog $message): void
    {
        abort_unless($message->institution_id === Tenant::require(), 404);
    }

    private function seen(NotificationLog $message): void
    {
        if ($message->isIncoming() && $message->read_at === null) {
            $message->update(['read_at' => now()]);
        }
    }
}
