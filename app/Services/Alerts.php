<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\User;
use App\Notifications\Alert;
use App\Support\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Tells the staff who have to act next. The person who caused the event is never
 * told, and a failure here never undoes the work that caused it.
 */
class Alerts
{
    public function applicationSubmitted(Loan $loan): void
    {
        $this->send($this->staff($loan->institution_id, 'loans.approve', $loan), new Alert(
            'New loan application', $this->describe($loan, (float) $loan->applied_amount).' waits for a decision.', $this->path('loans.show', $loan), 'ph-tray',
        ));
    }

    public function loanApproved(Loan $loan): void
    {
        $this->send($this->staff($loan->institution_id, 'loans.disburse')->merge($this->owners($loan)), new Alert(
            'Loan approved', $this->describe($loan, (float) $loan->approved_amount).' can be paid out.', $this->path('loans.show', $loan), 'ph-check-circle',
        ));
    }

    public function loanRejected(Loan $loan): void
    {
        $this->send($this->owners($loan), new Alert(
            'Loan rejected', $this->describe($loan, (float) $loan->applied_amount).' was rejected. Tell the applicant why.', $this->path('loans.show', $loan), 'ph-x-circle',
        ));
    }

    public function loanDisbursed(Loan $loan): void
    {
        $this->send($this->owners($loan), new Alert(
            'Loan paid out', $this->describe($loan, (float) $loan->disbursed_amount).' has reached the borrower.', $this->path('loans.show', $loan), 'ph-hand-deposit',
        ));
    }

    public function mobilePaymentReceived(Loan $loan, float $amount): void
    {
        $this->send($this->staff($loan->institution_id, 'loans.repay')->merge($this->owners($loan)), new Alert(
            'Mobile payment received', 'TZS '.number_format($amount)." for {$loan->loan_no}, {$loan->client?->full_name}.", $this->path('loans.show', $loan), 'ph-device-mobile',
        ));
    }

    public function loansFellLate(int $institutionId, int $count): void
    {
        $this->send($this->staff($institutionId, 'loans.apply'), new Alert(
            'Installments missed', $count === 1 ? '1 loan fell behind today.' : "{$count} loans fell behind today.", $this->path('loans.active'), 'ph-warning',
        ));
    }

    public function invoiceIssued(int $institutionId, string $invoiceNo, float $amount): void
    {
        $this->send($this->staff($institutionId, 'billing.manage'), new Alert(
            'Plan renewal due', "Invoice {$invoiceNo} for TZS ".number_format($amount).' is ready to pay.', $this->path('billing.index'), 'ph-receipt',
        ));
    }

    public function institutionJoined(string $name): void
    {
        $owners = User::where('is_active', true)->with('roles')->get()->filter(fn (User $user) => $user->isSuperAdmin());

        $this->send($owners, new Alert('New institution', "{$name} has registered.", $this->path('saas.institutions'), 'ph-bank'));
    }

    /**
     * Work that stays in front of the user until somebody does it, read or not.
     *
     * @return list<array{title: string, body: string, icon: string, url: string, loans: list<string>}>
     */
    public function waitingFor(User $user): array
    {
        if (! Tenant::currentId()) {
            return [];
        }

        $decisions = $user->can('loans.approve') ? Loan::where('status', 'Pending')->get(['id', 'created_by'])->filter(fn (Loan $loan) => $user->can('loans.approve', $loan)) : collect();
        $payouts = $user->can('loans.disburse') ? Loan::where('status', 'Approved')->get(['id']) : collect();

        return array_values(array_filter([
            $this->waiting($decisions, 'application', 'Waiting for a decision', 'ph-tray', $this->path('loans.applications')),
            $this->waiting($payouts, 'approved loan', 'Ready to be paid out', 'ph-hand-deposit', $this->path('loans.index', ['status' => 'Approved'])),
        ]));
    }

    /**
     * The number on the bell. An unread alert about a loan already counted as waiting is not counted again.
     *
     * @param  list<array{loans: list<string>}>  $waiting
     */
    public function badge(User $user, array $waiting): int
    {
        $loans = array_merge(...array_column($waiting, 'loans'));

        return count($loans) + $user->unreadNotifications()->get(['data'])->whereNotIn('data.url', $loans)->count();
    }

    /**
     * @param  Collection<int, Loan>  $loans
     * @return array{title: string, body: string, icon: string, url: string, loans: list<string>}|null
     */
    private function waiting(Collection $loans, string $noun, string $body, string $icon, string $url): ?array
    {
        if ($loans->isEmpty()) {
            return null;
        }

        return [
            'title' => $loans->count().' '.Str::plural($noun, $loans->count()),
            'body' => $body,
            'icon' => $icon,
            'url' => $url,
            'loans' => $loans->map(fn (Loan $loan) => $this->path('loans.show', $loan))->values()->all(),
        ];
    }

    /** @return Collection<int, User> Active staff of the institution who hold the ability. */
    private function staff(?int $institutionId, string $ability, mixed $subject = null): Collection
    {
        return User::where('institution_id', $institutionId)->where('is_active', true)->with('roles')->get()
            ->filter(fn (User $user) => $institutionId && Gate::forUser($user)->allows($ability, $subject ?? []))->toBase();
    }

    /** @return Collection<int, User> Whoever prepared the loan and whoever looks after it. */
    private function owners(Loan $loan): Collection
    {
        return User::whereIn('id', array_filter([$loan->created_by, $loan->loan_officer_id]))
            ->where('institution_id', $loan->institution_id)->where('is_active', true)->get()->toBase();
    }

    /** @param  Collection<int, User>  $users */
    private function send(Collection $users, Alert $alert): void
    {
        rescue(fn () => Notification::send($users->unique('id')->where('id', '!==', Auth::id())->values(), $alert));
    }

    private function describe(Loan $loan, float $amount): string
    {
        return "{$loan->loan_no}, {$loan->client?->full_name}, TZS ".number_format($amount);
    }

    private function path(string $route, mixed $parameters = []): string
    {
        return route($route, $parameters, absolute: false);
    }
}
