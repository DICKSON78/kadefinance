<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BillingInvoice;
use App\Models\Institution;
use App\Models\SupportMessage;
use App\Models\SupportRequest;
use App\Models\User;
use App\Support\Tenant;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Requests of institutions to the platform: help, and room for more branches than the plan has. */
class SupportDesk
{
    public function __construct(private readonly Alerts $alerts, private readonly SubscriptionService $subscriptions) {}

    /** @param  array{kind: string, subject: string, body: string, page?: ?string, branches?: ?int}  $data */
    public function ask(Institution $institution, User $by, array $data, ?UploadedFile $file = null): SupportRequest
    {
        if ($data['kind'] === SupportRequest::BRANCHES && $this->branchesAsked($institution)) {
            throw new DomainException('You already asked for branches. Write in that request instead of a second one.');
        }

        $request = DB::transaction(function () use ($institution, $by, $data, $file): SupportRequest {
            $request = SupportRequest::create([
                'institution_id' => $institution->id, 'number' => $this->nextNumber(), 'kind' => $data['kind'], 'subject' => $data['subject'],
                'page' => $data['page'] ?? null, 'branches_asked' => $data['branches'] ?? null, 'created_by' => $by->id,
            ]);
            $this->write($request, $by, $data['body'], false, $file);

            return $request;
        });
        $this->alerts->supportAsked($request);

        return $request;
    }

    public function answer(SupportRequest $request, User $by, string $body, bool $fromPlatform, ?UploadedFile $file = null): void
    {
        DB::transaction(function () use ($request, $by, $body, $fromPlatform, $file): void {
            $this->write($request, $by, $body, $fromPlatform, $file);
            // Writing in one that was closed opens it again.
            $request->update(['status' => $fromPlatform ? SupportRequest::ANSWERED : SupportRequest::WAITING, 'closed_at' => null]);
        });
        $fromPlatform ? $this->alerts->supportAnswered($request) : $this->alerts->supportAsked($request);
    }

    /**
     * The latest talks for the icon in the header, each with its last words.
     *
     * @return array{badge: int, rows: list<array<string, mixed>>}
     */
    public function inHeader(User $user): array
    {
        $institution = Tenant::currentId();
        if (! $institution && ! $user->isSuperAdmin()) {
            return ['badge' => 0, 'rows' => []];
        }
        $new = $user->unreadNotifications()->where('data->icon', Alerts::SUPPORT)->get(['data'])->pluck('data.url');
        $rows = SupportRequest::with(['institution:id,name', 'lastMessage'])->when($institution, fn ($query) => $query->where('institution_id', $institution)->seenBy($user))->latest('updated_at')->limit(5)->get();

        return ['badge' => $new->unique()->count(), 'rows' => $rows->map(function (SupportRequest $one) use ($institution, $new): array {
            $url = route($institution ? 'support.show' : 'saas.support.show', $one, absolute: false);

            return [
                'url' => $url, 'icon' => SupportRequest::KINDS[$one->kind][0] ?? Alerts::SUPPORT, 'title' => ($institution ? '' : $one->institution->name.': ').$one->subject, 'isNew' => $new->contains($url),
                'who' => (bool) $one->lastMessage?->from_platform === (bool) $institution ? ($institution ? 'FedhaDesk' : 'They') : 'You',
                'words' => Str::limit(trim((string) $one->lastMessage?->body), 200), 'time' => $one->updated_at->locale('en')->diffForHumans(short: true),
            ];
        })->all()];
    }

    /** Opening a talk is reading it. */
    public function read(SupportRequest $request, User $by): void
    {
        $by->unreadNotifications()->whereIn('data->url', [route('support.show', $request, absolute: false), route('saas.support.show', $request, absolute: false)])->update(['read_at' => now()]);
    }

    public function close(SupportRequest $request): void
    {
        $request->update(['status' => SupportRequest::CLOSED, 'closed_at' => now()]);
    }

    /** Room for more branches: at once when it is free, or when its invoice is paid. */
    public function give(SupportRequest $request, User $by, int $branches, float $price, ?string $note): void
    {
        if ($request->kind !== SupportRequest::BRANCHES || $request->branches_given !== null) {
            throw new DomainException('This request was answered already.');
        }
        DB::transaction(function () use ($request, $by, $branches, $price, $note): void {
            $invoice = $price > 0 ? $this->subscriptions->extraInvoice($request->institution, $price, "Room for {$branches} more branches ({$request->number})") : null;
            $request->update(['branches_given' => $branches, 'billing_invoice_id' => $invoice?->id, 'status' => SupportRequest::ANSWERED]);
            $said = $invoice ? "You can have {$branches} more. Invoice {$invoice->invoice_no} for TZS ".number_format($price).' is under Plan & Billing; they open when it is paid.' : "You can now open {$branches} more.";
            $this->write($request, $by, trim($said."\n".$note), true);
            if (! $invoice) {
                $this->open($request);
            }
        });
        $this->alerts->supportAnswered($request);
    }

    /** The invoice for more branches was paid. */
    public function paid(BillingInvoice $invoice): void
    {
        $request = SupportRequest::where('billing_invoice_id', $invoice->id)->where('status', '!=', SupportRequest::CLOSED)->lockForUpdate()->first();
        if ($request) {
            $this->open($request);
        }
    }

    public function branchesAsked(Institution $institution): ?SupportRequest
    {
        return SupportRequest::open()->where('institution_id', $institution->id)->where('kind', SupportRequest::BRANCHES)->first();
    }

    private function open(SupportRequest $request): void
    {
        $request->institution->increment('extra_branches', (int) $request->branches_given);
        AuditLog::record('UPDATE', $request->institution, $request->number, "Room for {$request->branches_given} more branches given by the platform");
        $this->close($request);
    }

    private function write(SupportRequest $request, User $by, string $body, bool $fromPlatform, ?UploadedFile $file = null): SupportMessage
    {
        return $request->messages()->create([
            'user_id' => $by->id, 'from_platform' => $fromPlatform, 'body' => $body,
            'file_path' => $file?->store("support/{$request->institution_id}", 'local'), 'file_name' => $file?->getClientOriginalName(),
        ]);
    }

    private function nextNumber(): string
    {
        $start = 'SUP-'.now()->year.'-';
        $last = SupportRequest::where('number', 'like', $start.'%')->lockForUpdate()->orderByDesc('id')->value('number');

        return $start.str_pad((string) ((int) substr((string) $last, strlen($start)) + 1), 4, '0', STR_PAD_LEFT);
    }
}
