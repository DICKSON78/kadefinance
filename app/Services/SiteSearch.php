<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Insurance\Claim;
use App\Models\Insurance\Customer;
use App\Models\Insurance\Policy;
use App\Models\Loan;
use App\Models\PayrollSalary;
use App\Models\SavingsAccount;
use App\Models\User;
use App\Support\AppRegistry;
use App\Support\Lists;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** What the search box at the top finds: the screens a person may open, and the records behind them. */
class SiteSearch
{
    private const EACH = 5;

    /** @return list<array{name: string, items: list<array{title: string, note: string, url: string, icon: string}>}> */
    public function find(User $user, string $text): array
    {
        $text = trim($text);
        if (mb_strlen($text) < 2) {
            return [];
        }

        $found = [['name' => 'Pages', 'items' => $this->pages($user, $text)]];
        $digits = preg_replace('/[\s\-]/', '', $text);
        // The long number of a payslip, as its check page shows it.
        $slips = preg_match('/^\d{16}$/', $digits) ? [['name' => 'Payslips', 'model' => PayrollSalary::class, 'by' => ['slip_code'], 'with' => ['employee'], 'list' => 'payroll.index', 'show' => 'payroll.payslip', 'icon' => 'ph-barcode', 'title' => fn (PayrollSalary $one): string => (string) $one->employee?->full_name, 'note' => fn (PayrollSalary $one): string => $this->line('Payslip', $one->payroll_month, $one->status)]] : [];
        $slips && $text = $digits;
        foreach ([...$slips, ...$this->kinds($user)] as $kind) {
            if (! AppRegistry::mayOpen(['route' => $kind['list']], $user) || ! AppRegistry::mayOpen(['route' => $kind['show']], $user)) {
                continue;
            }
            $found[] = ['name' => $kind['name'], 'items' => $kind['model']::query()->where($kind['only'] ?? [])->with($kind['with'] ?? [])->tap(fn (Builder $query) => Lists::search($query, $text, $kind['by'] ?? null))->latest('id')->limit(self::EACH)->get()
                ->map(fn (Model $record): array => ['title' => $kind['title']($record), 'note' => $kind['note']($record), 'url' => route($kind['show'], $record), 'icon' => $kind['icon']])->all()];
        }

        return array_values(array_filter($found, fn (array $group): bool => $group['items'] !== []));
    }

    /** @return list<array{title: string, note: string, url: string, icon: string}> */
    private function pages(User $user, string $text): array
    {
        $words = preg_split('/\s+/u', Str::lower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return collect(AppRegistry::visibleTo($user))
            ->flatMap(fn (array $app): array => array_map(fn (array $entry): array => ['title' => $entry['label'], 'note' => $app['name'], 'url' => route($entry['route']), 'icon' => $entry['icon']], $app['entries']))
            ->filter(fn (array $page): bool => collect($words)->every(fn (string $word): bool => str_contains(Str::lower($page['title'].' '.$page['note']), $word)))
            // A page whose own name fits comes before one that only belongs to an app of that name.
            ->sortBy(fn (array $page): int => str_contains(Str::lower($page['title']), $words[0]) ? 0 : 1)
            ->unique('url')->take(self::EACH)->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function kinds(User $user): array
    {
        if ($user->isSuperAdmin()) {
            return [['name' => 'Institutions', 'model' => Institution::class, 'list' => 'saas.institutions', 'show' => 'saas.institutions.show', 'icon' => 'ph-bank', 'title' => fn (Institution $one): string => $one->name, 'note' => fn (Institution $one): string => (string) $one->code]];
        }

        return [
            ['name' => 'Clients', 'model' => Client::class, 'list' => 'clients.index', 'show' => 'clients.show', 'icon' => 'ph-user', 'title' => fn (Client $one): string => $one->full_name, 'note' => fn (Client $one): string => $this->line($one->client_no, $one->phone)],
            ['name' => 'Loans', 'model' => Loan::class, 'with' => ['client'], 'list' => 'loans.index', 'show' => 'loans.show', 'icon' => 'ph-hand-coins', 'title' => fn (Loan $one): string => $one->loan_no, 'note' => fn (Loan $one): string => $this->line($one->client?->full_name, str_replace('_', ' ', (string) $one->status))],
            ['name' => 'Savings', 'model' => SavingsAccount::class, 'with' => ['client'], 'list' => 'savings.index', 'show' => 'savings.show', 'icon' => 'ph-piggy-bank', 'title' => fn (SavingsAccount $one): string => $one->account_no, 'note' => fn (SavingsAccount $one): string => (string) $one->client?->full_name],
            ['name' => 'VICOBA groups', 'model' => Group::class, 'only' => ['is_vicoba' => true], 'list' => 'vicoba.groups', 'show' => 'vicoba.show', 'icon' => 'ph-users-three', 'title' => fn (Group $one): string => $one->name, 'note' => fn (Group $one): string => (string) $one->code],
            ['name' => 'Customers', 'model' => Customer::class, 'list' => 'ins.customers.index', 'show' => 'ins.customers.show', 'icon' => 'ph-user', 'title' => fn (Customer $one): string => $one->name, 'note' => fn (Customer $one): string => $this->line($one->customer_no, $one->phone)],
            ['name' => 'Policies', 'model' => Policy::class, 'by' => ['policy_no', 'quote_no', 'customer.name', 'customer.phone', 'items.identifier'], 'with' => ['customer'], 'list' => 'ins.policies.index', 'show' => 'ins.policies.show', 'icon' => 'ph-shield-check', 'title' => fn (Policy $one): string => $one->number(), 'note' => fn (Policy $one): string => $this->line($one->customer?->name, $one->status)],
            ['name' => 'Claims', 'model' => Claim::class, 'by' => ['claim_no', 'policy.policy_no', 'policy.customer.name'], 'with' => ['policy.customer'], 'list' => 'ins.claims.index', 'show' => 'ins.claims.show', 'icon' => 'ph-warning-octagon', 'title' => fn (Claim $one): string => $one->claim_no, 'note' => fn (Claim $one): string => $this->line($one->policy?->customer?->name, $one->status)],
        ];
    }

    private function line(?string ...$parts): string
    {
        return implode(', ', array_filter($parts));
    }
}
