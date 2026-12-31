<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Collateral;
use App\Models\Document;
use App\Models\Guarantor;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\User;
use App\Support\Pictures;
use Illuminate\Support\Collection;

/**
 * The papers a loan needs before it is approved and before it is paid out. The institution says which,
 * and a product may ask for others. A director may go on without one, in writing.
 *
 * @phpstan-type Paper array{key: string, label: string, when: string, state: string, document: Document|null, kind: string, id: int, type: string, photo: string|null}
 */
class LoanPapers
{
    public const SETTING = 'loan_papers';

    public const APPROVE = 'approve';

    public const PAY = 'pay';

    public const TIMES = [self::APPROVE => 'Before approval', self::PAY => 'Before payout'];

    /** Key => what it is called, whose it is, and the kinds of document that count as it. */
    public const PAPERS = [
        'passport' => ['Passport photo of the borrower', 'client', ['Passport photo']],
        'id_front' => ['ID card of the borrower, front', 'client', ['ID card, front', 'Identity card']],
        'id_back' => ['ID card of the borrower, back', 'client', ['ID card, back']],
        'local_letter' => ['Local government letter', 'client', ['Local government letter']],
        'employer_letter' => ['Letter of the employer', 'client', ['Employer letter']],
        'application' => ['Application letter', 'loan', ['Application letter']],
        'salary_slip' => ['Salary slip', 'loan', ['Salary slip']],
        'bank_statement' => ['Bank statement', 'loan', ['Bank statement']],
        'business_licence' => ['Business licence', 'loan', ['Business licence']],
        'tin' => ['TIN certificate', 'loan', ['TIN certificate']],
        'guarantor_photo' => ['Passport photo of the guarantor', 'guarantor', ['Passport photo']],
        'guarantor_id' => ['ID card of the guarantor', 'guarantor', ['ID card, front', 'Identity card']],
        'collateral_photo' => ['Photo of the collateral', 'collateral', ['Photo of the item']],
        'collateral_paper' => ['Title or card of the collateral', 'collateral', ['Collateral document']],
        'guarantor_statement' => ['Statement signed by the guarantors', 'loan', ['Guarantor statement']],
        'agreement' => ['Loan agreement, signed', 'loan', [Document::AGREEMENT]],
    ];

    /** What an institution that has not chosen asks for. */
    private const START = ['passport' => self::APPROVE, 'id_front' => self::APPROVE, 'agreement' => self::PAY];

    /** @return array<string, string> Paper => when it is needed. */
    public static function asked(?int $institutionId): array
    {
        $saved = $institutionId ? InstitutionSetting::getValue($institutionId, self::SETTING) : null;

        return self::clean($saved === null ? self::START : (json_decode((string) $saved, true) ?: []));
    }

    /**
     * @param  array<string, mixed>  $choices
     * @return array<string, string>
     */
    public static function clean(array $choices): array
    {
        return array_filter(array_intersect_key($choices, self::PAPERS), fn ($when) => isset(self::TIMES[$when]));
    }

    /** @return list<Paper> Every paper this loan needs, and where it stands. */
    public function of(Loan $loan): array
    {
        $asked = $loan->product?->papers !== null ? self::clean($loan->product->papers) : self::asked((int) $loan->institution_id);
        $rows = [];

        foreach (array_intersect_key(self::PAPERS, $asked) as $key => [$label, $of, $types]) {
            foreach ($this->owners($loan, $of) as $owner) {
                $needed = $key === 'guarantor_statement' ? count($this->owners($loan, 'guarantor')) : 1;
                $found = $this->files($loan, $owner)->whereIn('type', $types)->sortByDesc('id');
                $good = $found->filter(fn (Document $document) => $document->counts());
                $photo = in_array($key, ['passport', 'guarantor_photo'], true) ? $owner->photoUrl() : null;
                if ($needed === 0) {
                    continue;
                }
                $rows[] = [
                    'key' => $key, 'when' => $asked[$key], 'kind' => $of, 'id' => (int) $owner->getKey(), 'type' => $types[0], 'photo' => $photo,
                    'label' => $label.match (true) {
                        $owner instanceof Guarantor => ', '.$owner->full_name,
                        $owner instanceof Collateral => ', '.$owner->description,
                        default => '',
                    },
                    'document' => $good->first() ?? $found->first(),
                    'state' => match (true) {
                        $good->count() >= $needed => $good->take($needed)->every(fn (Document $document) => $document->verdict === Document::ACCEPTED) ? 'accepted' : 'waiting',
                        $photo !== null => 'accepted',
                        $found->isEmpty() || $good->isNotEmpty() => 'missing',
                        default => $found->first()->verdict === Document::REFUSED ? 'refused' : 'expired',
                    },
                ];
            }
        }

        return $rows;
    }

    /**
     * What is still missing, in words.
     *
     * @return list<string>
     */
    public function missing(Loan $loan, string $when): array
    {
        if (! $loan->exists) {
            return [];
        }
        $rows = array_filter($this->of($loan), fn (array $row) => ($when === self::PAY || $row['when'] === $when) && ! in_array($row['state'], ['accepted', 'waiting'], true));

        return array_values(array_map(fn (array $row) => $row['label'].['missing' => '', 'refused' => ' (refused)', 'expired' => ' (expired)'][$row['state']], $rows));
    }

    /** @throws \DomainException when papers are missing and nobody who may has said why it goes on. */
    public function ensureMayPay(Loan $loan, User $user, ?string $note): void
    {
        // What a director already let through at the approval is not asked twice.
        $missing = $this->missing($loan, self::PAY);
        if (filled($loan->approval_note)) {
            $missing = array_values(array_diff($missing, $this->missing($loan, self::APPROVE)));
        }
        if ($missing === []) {
            return;
        }
        if (! ($user->isAdministrator() && filled($note))) {
            throw new \DomainException('Papers still missing: '.implode('; ', $missing).'. '.($user->isAdministrator() ? 'Add them, or write why the loan is paid out without them.' : 'Add them on the loan, or ask a director.'));
        }
        $loan->update(['papers_note' => $note]);
    }

    /** The face of a borrower or guarantor for a printed paper: the photo on file, else a passport photo among their papers. */
    public static function face(Client|Guarantor|null $person): ?string
    {
        if (! $person) {
            return null;
        }
        $photo = $person instanceof Client ? $person->profile_photo : $person->photo;
        if ($person->photoUrl() && $face = Pictures::passport($photo)) {
            return $face;
        }
        $paper = $person->documents->where('type', 'Passport photo')->sortByDesc('id')->first(fn (Document $document) => $document->counts() && $document->look() === 'image');

        return Pictures::passport($paper?->path);
    }

    /** @return list<Loan|Client|Guarantor|Collateral> */
    private function owners(Loan $loan, string $of): array
    {
        return array_values(match ($of) {
            'client' => array_filter([$loan->client]),
            'guarantor' => collect([$loan->guarantor1, $loan->guarantor2])->filter()->unique('id')->all(),
            'collateral' => $loan->collaterals->where('status', 'Active')->whereNull('security_id')->all(),
            default => [$loan],
        });
    }

    /** @return Collection<int, Document> The borrower's own papers may be kept with them or with the loan. */
    private function files(Loan $loan, Loan|Client|Guarantor|Collateral $owner): Collection
    {
        return $owner instanceof Loan || $owner instanceof Client
            ? collect($loan->documents)->concat($loan->client?->documents ?? [])
            : collect($owner->documents);
    }
}
