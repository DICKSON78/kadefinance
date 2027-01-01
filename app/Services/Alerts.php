<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\BranchTransfer;
use App\Models\ClientMove;
use App\Models\CollectionCase;
use App\Models\CrmTask;
use App\Models\Department;
use App\Models\GatewayPayout;
use App\Models\Institution;
use App\Models\Insurance\Claim;
use App\Models\Insurance\Policy;
use App\Models\Lead;
use App\Models\Letter;
use App\Models\Loan;
use App\Models\LoanOffer;
use App\Models\LoanSalesCheck;
use App\Models\LoanTransfer;
use App\Models\OfficeCabinet;
use App\Models\OfficeFile;
use App\Models\OfficeFileLoan;
use App\Models\OfficePaper;
use App\Models\OfficePaperStep;
use App\Models\OnlineMeeting;
use App\Models\OnlineMeetingPerson;
use App\Models\PayrollEmployee;
use App\Models\SkipRequest;
use App\Models\StaffAppraisal;
use App\Models\User;
use App\Notifications\Alert;
use App\Support\AppRegistry;
use App\Support\Tenant;
use Carbon\CarbonInterface;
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
        $signings = app(Signings::class);
        if ($signings->isOn('loan', $loan->institution_id)) {
            $this->signatureWaits($signings->first($loan), $signings->name('loan', $loan, ''), 'Prepared by', $this->path('loans.show', $loan));

            return;
        }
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

    /** The borrower answered on the client page. */
    public function offerAnswered(LoanOffer $offer): void
    {
        $loan = $offer->loan;
        $this->send($offer->is_agreed ? $this->owners($loan)->merge($this->staff($loan->institution_id, 'loans.disburse', $loan)) : $this->owners($loan), new Alert(
            $offer->is_agreed ? 'The borrower agreed' : 'The borrower does not want the loan', $this->describe($loan, (float) $loan->approved_amount).($offer->is_agreed ? ' can be paid out.' : ' was turned down'.($offer->reason ? ': '.$offer->reason : '').'.'), $this->path('loans.show', $loan), $offer->is_agreed ? 'ph-seal-check' : 'ph-x-circle',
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

    public function moneyNotSent(GatewayPayout $payout): void
    {
        if ($loan = $payout->loan) {
            $this->send($this->owners($loan)->merge($this->staff($loan->institution_id, 'loans.disburse'))->unique('id'), new Alert('The money was not sent', $this->describe($loan, $payout->amount).'. '.$payout->message, $this->path('loans.show', $loan), 'ph-warning'));
        }
    }

    public function ratesNotRead(int $institutionId, string $why): void
    {
        $this->send($this->staff($institutionId, 'accounting.manage'), new Alert('Look at the exchange rates', $why, $this->path('accounting.currencies'), 'ph-currency-circle-dollar'));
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

    public function collateralShort(int $institutionId, int $count): void
    {
        $this->send($this->staff($institutionId, 'loans.approve'), new Alert(
            'Collateral is worth too little', $count === 1 ? '1 more loan is not covered.' : "{$count} more loans are not covered.", $this->path('loans.collaterals'), 'ph-shield-warning',
        ));
    }

    /** A sale agreed for today could not be carried out. */
    public function saleFailed(LoanTransfer $transfer): void
    {
        $this->send($this->staff($transfer->institution_id, 'loans.sell'), new Alert(
            'A loan did not change hands', $transfer->loan->loan_no.', '.$transfer->partner->name.'. '.$transfer->note.'.', $this->path('accounting.sold_loans'), 'ph-swap',
        ));
    }

    public function skipAsked(SkipRequest $request): void
    {
        $this->send($this->staff($request->institution_id, 'loans.restructure'), new Alert('Somebody asks to skip an installment', $request->loan->loan_no.', '.$request->loan->client?->full_name.', due '.$request->due_on->format('d M Y').': '.$request->reason, $this->path('loans.show', $request->loan), 'ph-skip-forward'));
    }

    /** @param  Collection<int, User>  $people */
    public function meetingAsked(OnlineMeeting $meeting, Collection $people): void
    {
        $this->send($people, new Alert('You are asked to a meeting', $meeting->title.', '.$meeting->starts_at->format('D d M, H:i').'.', $this->path('meet.show', $meeting), 'ph-video-camera'));
    }

    public function meetingStarted(OnlineMeeting $meeting): void
    {
        $this->send($this->asked($meeting), new Alert('The meeting has started', $meeting->title.'. Join it now.', $this->path('meet.show', $meeting), 'ph-video-camera'));
    }

    public function meetingSoon(OnlineMeeting $meeting): void
    {
        $this->send($this->asked($meeting), new Alert('A meeting in a few minutes', $meeting->title.' at '.$meeting->starts_at->format('H:i').'.', $this->path('meet.show', $meeting), 'ph-clock'));
    }

    public function meetingMoved(OnlineMeeting $meeting): void
    {
        $this->send($this->asked($meeting), new Alert('A meeting has a new time', $meeting->title.' is now on '.$meeting->starts_at->format('D d M, H:i').'.', $this->path('meet.show', $meeting), 'ph-calendar-dots'));
    }

    public function meetingOff(OnlineMeeting $meeting): void
    {
        $this->send($this->asked($meeting), new Alert('A meeting was cancelled', $meeting->title.' of '.$meeting->starts_at->format('D d M, H:i').': '.$meeting->cancel_reason, $this->path('meet.show', $meeting), 'ph-calendar-x'));
    }

    /** @return Collection<int, User> */
    private function asked(OnlineMeeting $meeting): Collection
    {
        return User::whereIn('id', OnlineMeetingPerson::withoutGlobalScopes()->where('online_meeting_id', $meeting->id)->select('user_id'))->where('is_active', true)->get()->toBase();
    }

    /** A file somebody has to answer for, or a letter they have to answer. */
    public function officeFileGiven(OfficeFile $file): void
    {
        $isLetter = $file->kind === OfficeFile::LETTER_IN;
        $this->send($this->answersFor($file, false), new Alert($isLetter ? 'A letter for you' : 'A file for you', $file->number.', '.$file->publicName().($isLetter && $file->answer_by ? '. Answer it by '.$file->answer_by->format('d M Y') : '').'.', $this->path('files.show', $file), $file->icon()));
    }

    public function officeFileEnds(OfficeFile $file): void
    {
        $days = (int) today()->diffInDays($file->ends_on);
        $this->send($this->answersFor($file), new Alert($file->kindName().' ends '.($days === 0 ? 'today' : "in {$days} days"), $file->publicName().($file->party && ! $file->isLocked() ? ', '.$file->party : '').', '.$file->ends_on->format('d M Y').'. Renew it, or write that it has ended.', $this->path('files.show', $file), 'ph-calendar-x'));
    }

    public function officeLetterWaits(OfficeFile $file): void
    {
        $this->send($this->answersFor($file), new Alert($file->answer_by->lt(today()) ? 'The answer to a letter is late' : 'A letter waits for an answer', $file->publicName().($file->party && ! $file->isLocked() ? ', from '.$file->party : '').', by '.$file->answer_by->format('d M Y').'.', $this->path('files.show', $file), 'ph-envelope-simple-open'));
    }

    /** Whoever took the paper hears it, and whoever gave it out. */
    public function officePaperLate(OfficeFileLoan $loan): void
    {
        $this->send(User::whereKey(array_filter([$loan->user_id, $loan->given_by]))->where('is_active', true)->get()->toBase(), new Alert('A paper did not come back', ($loan->file()->withoutGlobalScopes()->first()?->publicName() ?? 'A file').', taken by '.$loan->name.', was due on '.$loan->back_by->format('d M Y').'.', $this->path('files.show', $loan->office_file_id), 'ph-hand-arrow-up'));
    }

    /** @return Collection<int, User> Whoever answers for it, or else those who look after the cabinets. */
    private function answersFor(OfficeFile $file, bool $orManagers = true): Collection
    {
        $owner = User::whereKey($file->owner_id)->where('is_active', true)->get()->toBase();

        return $owner->isEmpty() && $orManagers ? $this->staff($file->institution_id, 'files.manage') : $owner;
    }

    /** It is their turn to sign. */
    public function officePaperWaits(OfficePaperStep $step): void
    {
        $paper = $step->paper;
        $days = (int) $step->began_at?->diffInDays(now());
        $this->send(User::whereKey($step->user_id)->where('is_active', true)->get()->toBase(), new Alert($days >= 2 ? "A paper waits {$days} days for you" : 'A paper waits for your signature', $paper->number.', '.$paper->publicName().', from '.(User::find($paper->author_id)->name ?? 'a colleague').'.', $this->path('files.written.show', $paper), 'ph-signature'));
    }

    /** The author hears what was decided; the department that was asked hears that it can begin. */
    public function officePaperDecided(OfficePaper $paper, User $by, ?string $note = null): void
    {
        [$title, $icon] = match ($paper->status) {
            OfficePaper::APPROVED => ['Your paper is approved', 'ph-seal-check'], OfficePaper::REFUSED => ['Your paper is refused', 'ph-x-circle'], default => ['Your paper came back to be changed', 'ph-arrow-u-up-left'],
        };
        $this->send(User::whereKey($paper->author_id)->where('is_active', true)->get()->toBase(), new Alert($title, $paper->number.', '.$paper->publicName().', by '.$by->name.($note && ! $paper->isLocked() ? ': '.$note : '').'.', $this->path('files.written.show', $paper), $icon));
        if ($paper->status === OfficePaper::APPROVED && $paper->to_department_id) {
            $this->send($this->ofDepartment($paper->to_department_id)->reject(fn (User $user): bool => in_array($user->id, [$paper->author_id, $by->id], true)), new Alert('A request for your department', $paper->number.', '.$paper->publicName().'. It is approved; mark it when it is done.', $this->path('files.written.show', $paper), 'ph-hand-arrow-up'));
        }
    }

    public function officePaperDone(OfficePaper $paper): void
    {
        $this->send(User::whereKey($paper->author_id)->where('is_active', true)->get()->toBase(), new Alert('What you asked for is done', $paper->number.', '.$paper->publicName().'.', $this->path('files.written.show', $paper), 'ph-check-circle'));
    }

    /** Somebody wrote the wrong code again and again. */
    public function officeLockTried(OfficeCabinet|OfficeFile|OfficePaper $holder, User $by): void
    {
        $told = User::whereKey($holder->locked_by)->where('is_active', true)->get()->toBase()->concat($this->staff($holder->institution_id, 'files.manage'))->unique('id')->reject(fn (User $user): bool => $user->is($by));
        $this->send($told, new Alert('Wrong codes were tried', $by->name.' wrote five wrong code numbers on '.($holder->number ?? $holder->name).'.', $this->lockedPlace($holder), 'ph-warning'));
    }

    public function officeLockChanged(OfficeCabinet|OfficeFile|OfficePaper $holder, User $before, User $by): void
    {
        $this->send(collect([$before]), new Alert('Your code number was changed', $by->name.' put a new code on '.($holder->number ?? $holder->name).'.', $this->lockedPlace($holder), 'ph-lock-key'));
    }

    private function lockedPlace(OfficeCabinet|OfficeFile|OfficePaper $holder): string
    {
        return $this->path(match (true) {
            $holder instanceof OfficeCabinet => 'files.cabinet', $holder instanceof OfficeFile => 'files.show', default => 'files.written.show'
        }, $holder);
    }

    /** @return Collection<int, User> Its head and everybody who works in it. */
    private function ofDepartment(int $id): Collection
    {
        $department = Department::withoutGlobalScopes()->find($id);

        return $department ? User::where('is_active', true)->where(fn ($any) => $any->whereKey($department->head_id)->orWhereIn('id', $department->people()->select('users.id')))->get()->toBase() : collect();
    }

    public function leadCame(Lead $lead): void
    {
        $staff = $lead->officer ? collect([$lead->officer]) : $this->staff($lead->institution_id, 'clients.manage')->filter(fn (User $user) => ! $user->branch_id || ! $lead->branch_id || $user->branch_id === $lead->branch_id);
        $this->send($staff, new Alert('Somebody wants a loan', $lead->full_name.($lead->amount ? ', TZS '.number_format($lead->amount) : '').'. Call '.$lead->phone.'.', $this->path('leads.show', $lead), 'ph-user-focus'));
    }

    /** A business sells less than its loan was built on. */
    public function salesShort(LoanSalesCheck $check): void
    {
        $this->send($this->owners($check->loan), new Alert(
            $check->result === 'Breach' ? 'Sales repay too little' : 'Sales bring less than expected', $this->describe($check->loan, (float) $check->received).' came in of TZS '.number_format((float) $check->expected).' expected.', $this->path('loans.show', $check->loan), 'ph-chart-line-down',
        ));
    }

    public function clientMoveAsked(ClientMove $move): void
    {
        $staff = User::where('institution_id', $move->institution_id)->where('is_active', true)->with('roles')->get()->filter(fn (User $user) => Gate::forUser($user)->allows('clients.move') && app(ClientMoves::class)->mayAnswer($move, $user));
        $this->send($staff->toBase(), new Alert('A client wants to move', $move->client->full_name.' should go to '.$move->toBranch->name.'.', $this->path('clients.moves'), 'ph-arrows-left-right'));
    }

    public function clientMoveAnswered(ClientMove $move): void
    {
        $this->send(User::whereKey(array_filter([$move->asked_by, $move->to_officer_id]))->where('is_active', true)->get()->toBase(), new Alert(
            $move->status === 'Accepted' ? 'The client moved' : 'The client stays', $move->client->full_name.($move->status === 'Accepted' ? ' is now at '.$move->toBranch->name.'.' : ': '.($move->decision_note ?: 'the other branch did not agree').'.'), $this->path('clients.moves'), 'ph-arrows-left-right',
        ));
    }

    public function branchCashSent(BranchTransfer $transfer): void
    {
        $staff = $this->staff($transfer->institution_id, 'till.open')->filter(fn (User $user) => ! $user->branch_id || $user->branch_id === $transfer->to_branch_id);
        $this->send($staff, new Alert('Cash is on the way', 'TZS '.number_format($transfer->amount).' from '.$transfer->fromBranch->name.'. Count it when it comes.', $this->path('accounting.branch_cash'), 'ph-truck'));
    }

    public function caseNeedsWork(CollectionCase $case, string $text): void
    {
        $this->send(User::whereKey($case->assigned_to)->where('is_active', true)->get()->toBase(), new Alert('A late loan needs you', $text, $this->path('loans.cases.show', $case), 'ph-phone-call'));
    }

    /** An employee asked for something, or the office wrote it down for them. */
    public function staffRequest(PayrollEmployee $employee, string $what, string $route): void
    {
        $this->send($this->staff($employee->institution_id, 'hr.manage'), new Alert(
            'Staff request', "{$employee->full_name} asks for {$what}.", $this->path($route), 'ph-user-list',
        ));
    }

    public function staffRequestDecided(PayrollEmployee $employee, string $what, bool $approved): void
    {
        $this->send(User::whereKey($employee->user_id)->where('is_active', true)->get(), new Alert(
            $approved ? 'Request approved' : 'Request rejected', "Your request for {$what} was ".($approved ? 'approved.' : 'rejected.'), $this->path('hr.me'), $approved ? 'ph-check-circle' : 'ph-x-circle',
        ));
    }

    /** So that nobody's salary is turned to another account without the owner knowing. */
    public function payPlaceChanged(PayrollEmployee $employee): void
    {
        $this->send(User::whereKey($employee->user_id)->where('is_active', true)->get(), new Alert('Your salary goes to another place', "From now on it is paid to {$employee->payPlace()}. If you did not ask for this, tell the office today.", $this->path('hr.me'), 'ph-bank'));
    }

    public function appraisal(StaffAppraisal $appraisal, string $title, string $text): void
    {
        $this->send(User::whereKey($appraisal->employee?->user_id)->where('is_active', true)->get(), new Alert($title, $text, $this->path('hr.me').'#appraisals', 'ph-chart-line-up'));
    }

    /** The employee finished the own marks. */
    public function appraisalReady(StaffAppraisal $appraisal): void
    {
        $reviewers = $appraisal->reviewer ? collect([$appraisal->reviewer]) : $this->staff($appraisal->institution_id, 'hr.manage');
        $this->send($reviewers, new Alert('A review waits for you', "{$appraisal->employee->full_name}, {$appraisal->title}.", $this->path('hr.appraisals.show', $appraisal), 'ph-chart-line-up'));
    }

    /** A contract or a probation that runs out while nobody looks goes on by itself, so it is said in time. */
    public function employmentEnds(PayrollEmployee $employee, string $what, CarbonInterface $on): void
    {
        $days = (int) today()->diffInDays($on);
        $this->send($this->staff($employee->institution_id, 'hr.manage'), new Alert("{$what} ends ".($days === 0 ? 'today' : "in {$days} days"), "{$employee->full_name}, {$on->format('d M Y')}. Decide whether it goes on, and give it in writing.", $this->path('hr.staff.show', $employee), 'ph-calendar-x'));
    }

    /** Groups report to the Bank of Tanzania or their council after every quarter. */
    public function vicobaQuarterWaits(int $institutionId, int $count, CarbonInterface $ended): void
    {
        $this->send($this->staff($institutionId, 'vicoba.manage'), new Alert('Quarterly reports of the groups', $count.' '.Str::plural('group', $count).' did not send the report of the quarter that ended on '.$ended->endOfQuarter()->format('d M Y').' yet.', $this->path('vicoba.quarter', ['quarter' => $ended->year.'-'.$ended->quarter]), 'ph-chart-bar'));
    }

    /** An underwriter may not accept this risk alone. */
    public function quoteReferred(Policy $policy): void
    {
        $this->send($this->staff($policy->institution_id, 'ins.approve'), new Alert(
            'Quotation to approve', "{$policy->quote_no}, {$policy->customer->name}, sum insured TZS ".number_format((float) $policy->sum_insured).'.', $this->path('ins.policies.show', $policy), 'ph-shield-warning',
        ));
    }

    public function quoteDecided(Policy $policy, bool $approved): void
    {
        $this->send(User::whereKey($policy->created_by)->where('is_active', true)->get()->toBase(), new Alert(
            $approved ? 'Quotation approved' : 'Quotation declined', "{$policy->quote_no}, {$policy->customer->name}".($approved ? ' can be issued.' : ' was declined.'), $this->path('ins.policies.show', $policy), $approved ? 'ph-check-circle' : 'ph-x-circle',
        ));
    }

    public function claimRegistered(Claim $claim): void
    {
        $this->send($this->staff($claim->institution_id, 'ins.claims'), new Alert(
            'New claim', $this->describeClaim($claim, (float) $claim->estimate).'. Acknowledge it within 48 hours.', $this->path('ins.claims.show', $claim), 'ph-first-aid-kit',
        ));
    }

    /** The assessor has reported; somebody has to decide. */
    public function claimWaits(Claim $claim): void
    {
        $claim->refresh();
        $this->send($this->staff($claim->institution_id, 'ins.claims_approve'), new Alert(
            'Claim to decide', $this->describeClaim($claim, (float) $claim->assessed_amount).' was assessed.', $this->path('ins.claims.show', $claim), 'ph-gavel',
        ));
    }

    public function claimDecided(Claim $claim): void
    {
        $approved = $claim->status !== 'Rejected';
        $this->send($this->staff($claim->institution_id, 'ins.claims'), new Alert(
            $approved ? 'Claim approved' : 'Claim rejected', $this->describeClaim($claim, (float) ($claim->approved_amount ?? $claim->estimate)).($approved ? '. Send the discharge voucher.' : '. Tell the claimant in writing.'), $this->path('ins.claims.show', $claim), $approved ? 'ph-check-circle' : 'ph-x-circle',
        ));
    }

    public function approvalAsked(ApprovalRequest $held): void
    {
        $this->send($this->staff($held->institution_id, 'approvals.decide')->where('id', '!==', $held->made_by), new Alert(
            'A second person is needed', $held->describe().'. Asked by '.$held->maker->name.'.', $this->path('approvals.index', ['open' => $held->id]), 'ph-check-square-offset',
        ));
    }

    public function approvalDecided(ApprovalRequest $held): void
    {
        $agreed = $held->status === 'Agreed';
        $this->send(User::whereKey($held->made_by)->where('is_active', true)->get()->toBase(), new Alert(
            $agreed ? 'Agreed and done' : 'Refused', $held->describe().($held->note ? ': '.$held->note : '.'), $this->path('approvals.index', ['open' => $held->id]), $agreed ? 'ph-check-circle' : 'ph-x-circle',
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

    /** Emails came to the mailbox of the institution. */
    public function mailCame(int $institutionId, int $count): void
    {
        $this->send($this->staff($institutionId, 'messages.manage'), new Alert($count === 1 ? 'New email' : 'New emails', $count === 1 ? 'One message came to your mailbox.' : "{$count} messages came to your mailbox.", $this->path('campaigns.mailings'), 'ph-envelope-simple'));
    }

    /** Somebody wrote a letter that waits for this signature. */
    /** @param  Collection<int, User>  $people */
    public function signatureWaits(Collection $people, string $paper, string $step, string $path): void
    {
        $this->send($people->toBase(), new Alert('Waits for your signature', "{$paper}. You sign as: {$step}.", $path, 'ph-signature'));
    }

    /** @param  list<?int>  $people */
    public function signingSentBack(array $people, string $paper, string $reason, string $path): void
    {
        $this->send(User::whereKey(array_filter($people))->where('is_active', true)->get()->toBase(), new Alert('Sent back, to be signed again', "{$paper}: {$reason}", $path, 'ph-arrow-u-up-left'));
    }

    public function letterWaits(Letter $letter): void
    {
        $this->send(User::whereKey($letter->signer_id)->where('is_active', true)->get(), new Alert('Letter to sign', "{$letter->letter_no} to {$letter->receiver()}: {$letter->subject}", $this->path('letters.open', $letter), 'ph-signature'));
    }

    /** The writer hears what became of it. */
    public function letterDecided(Letter $letter): void
    {
        $isSigned = $letter->isSigned();
        $this->send(User::whereKey($letter->created_by)->where('is_active', true)->get(), new Alert($isSigned ? 'Letter signed' : 'Letter sent back', "{$letter->letter_no} to {$letter->receiver()}".($isSigned ? ' can be printed and sent.' : ': '.$letter->note), $this->path('letters.open', $letter), $isSigned ? 'ph-seal-check' : 'ph-arrow-u-up-left'));
    }

    /** An institution asks us to connect its mail server. */
    public function mailAsked(Institution $institution, string $address): void
    {
        $owners = User::where('is_active', true)->with('roles')->get()->filter(fn (User $user) => $user->isSuperAdmin());
        $this->send($owners, new Alert('Connect a mail server', "{$institution->name} asks for {$address}.", $this->path('saas.institutions.show', $institution), 'ph-plugs-connected'));
    }

    public function mailConnected(int $institutionId): void
    {
        $this->send($this->staff($institutionId, 'messages.manage'), new Alert('Your mail is connected', 'Emails now leave from your own address.', $this->path('campaigns.mailings'), 'ph-plugs-connected'));
    }

    /**
     * Work that stays in front of the user until somebody does it, read or not.
     *
     * @return list<array{title: string, body: string, icon: string, url: string, loans: list<string>}>
     */
    public function waitingFor(User $user): array
    {
        // Nothing leads to an app that was closed to them.
        return array_values(array_filter($this->allWaitingFor($user), fn (array $one): bool => AppRegistry::reaches($one['url'], $user)));
    }

    /** @return list<array<string, mixed>> */
    private function allWaitingFor(User $user): array
    {
        if (! Tenant::currentId()) {
            return [];
        }

        if (Tenant::institution()?->isInsurer()) {
            return [...$this->insuranceWaiting($user), ...$this->toSign($user), ...$this->writtenPapers($user), ...$this->secondPerson($user)];
        }

        $decisions = $user->can('loans.approve') && ! app(Signings::class)->isOn('loan') ? Loan::where('status', 'Pending')->get(['id', 'created_by'])->filter(fn (Loan $loan) => $user->can('loans.approve', $loan)) : collect();
        $leads = $user->can('clients.manage') ? Lead::open()->where(fn ($query) => $query->whereNull('assigned_to')->orWhere('assigned_to', $user->id))->where(fn ($query) => $query->where('status', 'New')->orWhereDate('follow_up_on', '<=', today()))->get(['id']) : collect();
        $tasks = $user->can('crm.use') ? CrmTask::open()->where('assigned_to', $user->id)->whereDate('due_on', '<=', today())->get(['id']) : collect();
        $skips = $user->can('loans.restructure') ? Loan::whereIn('id', SkipRequest::where('status', SkipRequest::WAITING)->select('loan_id'))->get(['id']) : collect();
        $payouts = $user->can('loans.disburse') ? Loan::where('status', 'Approved')->get(['id']) : collect();

        return array_values(array_filter([
            $this->stampMissing($user),
            $this->waiting($decisions, 'application', 'Waiting for a decision', 'ph-tray', $this->path('loans.applications')),
            $this->waiting($skips, 'request', 'Borrowers who ask to skip an installment', 'ph-skip-forward', $this->path('loans.index')),
            $this->waiting($tasks, 'task', 'Calls and visits for today', 'ph-check-square', $this->path('crm.tasks'), 'crm.tasks'),
            $this->waiting($leads, 'lead', 'People to call about a loan', 'ph-user-focus', $this->path('leads.index'), 'leads.show'),
            $this->waiting($payouts, 'approved loan', 'Ready to be paid out', 'ph-hand-deposit', $this->path('loans.index', ['status' => 'Approved'])),
            ...$this->toSign($user),
            ...$this->writtenPapers($user),
            ...$this->secondPerson($user),
        ]));
    }

    /** @return array{title: string, body: string, icon: string, url: string, loans: list<string>}|null */
    private function stampMissing(User $user): ?array
    {
        if (! $user->can('settings.manage') || ! isset(AppRegistry::visibleTo($user)['mfi']) || Stamp::isUploaded(Tenant::require())) {
            return null;
        }

        return [
            'title' => 'Upload the company stamp', 'body' => 'No loan is approved or paid out without it', 'icon' => 'ph-seal-warning',
            'url' => $this->path('letters.letterhead'), 'loans' => [$this->path('letters.letterhead')],
        ];
    }

    /** @return list<array{title: string, body: string, icon: string, url: string, loans: list<string>}> */
    private function toSign(User $user): array
    {
        $papers = app(Signings::class)->waitingFor($user);

        return $papers->isEmpty() ? [] : [[
            'title' => $papers->count().' to sign', 'body' => $papers->count() === 1 ? $papers[0]['title'].', '.$papers[0]['body'] : 'Papers that wait for your signature', 'icon' => 'ph-signature',
            'url' => $papers->count() === 1 ? $papers[0]['url'] : $this->path('approvals.index'), 'loans' => $papers->pluck('url')->all(),
        ]];
    }

    /** Papers and requests of the office whose next signature is theirs. @return list<array{title: string, body: string, icon: string, url: string, loans: list<string>}> */
    private function writtenPapers(User $user): array
    {
        if (! $user->can('files.use') || ! (Tenant::institution()?->appInstalled('files') ?? true)) {
            return [];
        }
        $papers = OfficePaper::query()->waitingFor($user)->get(['id', 'number', 'title', 'lock_code']);

        return $papers->isEmpty() ? [] : [[
            'title' => $papers->count().' '.Str::plural('office paper', $papers->count()).' to sign', 'body' => $papers->count() === 1 ? $papers[0]->number.', '.$papers[0]->publicName() : 'Papers and requests of the office', 'icon' => 'ph-signature',
            'url' => $papers->count() === 1 ? $this->path('files.written.show', $papers[0]) : $this->path('files.requests'), 'loans' => $papers->map(fn (OfficePaper $paper) => $this->path('files.written.show', $paper))->all(),
        ]];
    }

    /** @return list<array{title: string, body: string, icon: string, url: string, loans: list<string>}> */
    private function secondPerson(User $user): array
    {
        $held = $user->can('approvals.decide') ? ApprovalRequest::where('status', ApprovalRequest::WAITING)->where('made_by', '!=', $user->id)->pluck('id') : collect();

        return $held->isEmpty() ? [] : [[
            'title' => $held->count().' to agree to', 'body' => 'A colleague needs a second person', 'icon' => 'ph-check-square-offset', 'url' => $this->path('approvals.index'),
            'loans' => $held->map(fn (int $id) => $this->path('approvals.index', ['open' => $id]))->all(),
        ]];
    }

    /** @return list<array{title: string, body: string, icon: string, url: string, loans: list<string>}> */
    private function insuranceWaiting(User $user): array
    {
        $referred = $user->can('ins.approve') ? Policy::where('status', 'Referred')->get(['id']) : collect();
        $open = $user->can('ins.claims') ? Claim::open()->with('movements')->get() : collect();
        $decide = $user->can('ins.claims_approve') ? $open->filter(fn (Claim $claim) => $claim->nextStep()['key'] === 'decided_on') : collect();
        $late = $open->diff($decide)->filter(fn (Claim $claim) => $claim->isLate());

        return array_values(array_filter([
            $this->waiting($referred, 'quotation', 'Waiting for approval', 'ph-shield-warning', $this->path('ins.quotes', ['status' => 'Referred']), 'ins.policies.show'),
            $this->waiting($decide, 'claim', 'Waiting for a decision', 'ph-gavel', $this->path('ins.claims.index'), 'ins.claims.show'),
            $this->waiting($late, 'claim', 'Past the time allowed', 'ph-clock-countdown', $this->path('ins.claims.index', ['status' => 'late']), 'ins.claims.show'),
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
     * @param  Collection<int, Loan|Policy|Claim>  $loans
     * @return array{title: string, body: string, icon: string, url: string, loans: list<string>}|null
     */
    private function waiting(Collection $loans, string $noun, string $body, string $icon, string $url, string $route = 'loans.show'): ?array
    {
        if ($loans->isEmpty()) {
            return null;
        }

        return [
            'title' => $loans->count().' '.Str::plural($noun, $loans->count()),
            'body' => $body,
            'icon' => $icon,
            'url' => $url,
            'loans' => $loans->map(fn (Loan|Policy|Claim|Lead|CrmTask $row) => $this->path($route, $row))->values()->all(),
        ];
    }

    /** @return Collection<int, User> Active staff of the institution who hold the ability. */
    private function staff(?int $institutionId, string $ability, mixed $subject = null): Collection
    {
        return User::where('institution_id', $institutionId)->where('is_active', true)->with('roles')->get()
            // An auditor looks on; the work belongs to others.
            ->filter(fn (User $user) => $institutionId && ! $user->isAuditor() && Gate::forUser($user)->allows($ability, $subject ?? []))->toBase();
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

    private function describeClaim(Claim $claim, float $amount): string
    {
        return "{$claim->claim_no}, {$claim->claimant_name}, TZS ".number_format($amount);
    }

    private function path(string $route, mixed $parameters = []): string
    {
        return route($route, $parameters, absolute: false);
    }
}
