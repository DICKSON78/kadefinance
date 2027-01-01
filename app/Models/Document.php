<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/** A file kept with a loan, a client, a guarantor, an item of collateral, an employee, a file of the office, or an insured, a policy or a claim. It is stored privately and served by DocumentController. */
class Document extends Model
{
    public const AGREEMENT = 'Signed agreement';

    public const GOODS = 'Photo of the goods';

    public const WAITING = 'Waiting';

    public const ACCEPTED = 'Accepted';

    public const REFUSED = 'Refused';

    public const LOAN_TYPES = [self::AGREEMENT, 'Application letter', 'Guarantor statement', 'Salary slip', 'Bank statement', 'Business licence', 'TIN certificate', 'Collateral document', 'Local government letter', 'Employer letter', self::GOODS, 'Invoice of the seller', 'Photo', 'Other'];

    public const CLIENT_TYPES = ['ID card, front', 'ID card, back', 'Passport photo', 'Local government letter', 'Employer letter', 'Salary slip', 'Bank statement', 'Business licence', 'TIN certificate', 'Death certificate', 'Letter of administration', 'Photo', 'Other'];

    public const SAVINGS_TYPES = ['Signed account form', 'Minutes of the group', 'Letter of the owner', 'Order of a court', 'Other'];

    public const GUARANTOR_TYPES = ['Passport photo', 'ID card, front', 'ID card, back', 'Local government letter', 'Employer letter', 'Salary slip', 'Other'];

    public const COLLATERAL_TYPES = ['Photo of the item', 'Collateral document', 'Valuation report', 'Other'];

    public const COST_TYPES = ['Fiscal receipt (EFD)', 'Invoice', 'Delivery note', 'Payment slip', 'Contract', 'TIN certificate', 'Other'];

    /** Papers asked for when a person is registered: name of the field => what it is. */
    public const AT_REGISTRATION = ['id_front' => 'ID card, front', 'id_back' => 'ID card, back', 'local_letter' => 'Local government letter', 'employer_letter' => 'Employer letter'];

    /** They show who somebody is, so each time one is opened is written down. */
    private const PERSONAL = ['ID card, front', 'ID card, back', 'Identity card', 'Passport photo'];

    public const STAFF_TYPES = ['Contract', 'Identity card', 'Curriculum vitae', 'Certificate', 'Medical certificate', 'Warning letter', 'Photo', 'Other'];

    public const FILES = 'pdf,jpg,jpeg,png,webp,doc,docx';

    /** The office keeps workbooks too. */
    public const OFFICE_FILES = self::FILES.',xls,xlsx,ppt,pptx,txt';

    private const MAX_KB = 5120;

    /** A scanned contract has many pages. */
    private const OFFICE_MAX_KB = 20480;

    protected $fillable = ['institution_id', 'type', 'name', 'path', 'size', 'created_by', 'verdict', 'refusal_reason', 'expires_on', 'checked_by', 'checked_at'];

    protected $attributes = ['verdict' => self::WAITING];

    protected $casts = ['expires_on' => 'date', 'checked_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleted(fn (Document $document) => Storage::disk('local')->delete([$document->path, $document->thumbPath()]));
    }

    /** The largest file accepted, never more than what PHP itself lets through. */
    public static function maxKilobytes(bool $isOffice = false): int
    {
        return (int) min($isOffice ? self::OFFICE_MAX_KB : self::MAX_KB, UploadedFile::getMaxFilesize() / 1024);
    }

    /** The largest request PHP reads; all files of a form have to fit in it together. */
    public static function maxRequestKilobytes(): int
    {
        $limit = ini_parse_quantity((string) ini_get('post_max_size'));

        return $limit > 0 ? intdiv($limit, 1024) : 32768;
    }

    /** @return list<string> */
    public static function fileRules(bool $isOffice = false): array
    {
        return ['file', 'mimes:'.($isOffice ? self::OFFICE_FILES : self::FILES), 'max:'.self::maxKilobytes($isOffice)];
    }

    public static function attach(Loan|Client|SavingsAccount|Guarantor|Collateral|PayrollEmployee|Insurance\Customer|Insurance\Policy|Insurance\Claim|Expense|SupplierBill|Vendor|StaffClaim|JobApplicant|OfficeFile|OfficePaper|OnlineMeeting|ComplianceDutyRecord|InsuranceClaim $to, UploadedFile $file, string $type): self
    {
        return $to->documents()->create([
            'institution_id' => $to->institution_id,
            'type' => $type,
            'name' => $file->getClientOriginalName(),
            'path' => $file->store('documents/'.($to->institution_id ?? 'platform'), 'local'),
            'size' => $file->getSize(),
            'created_by' => Auth::id(),
        ]);
    }

    /** @param  array<string, UploadedFile|null>  $files  Field of AT_REGISTRATION => file. */
    public static function attachAll(Client|Guarantor $to, array $files): void
    {
        foreach (array_intersect_key(self::AT_REGISTRATION, array_filter($files)) as $field => $type) {
            self::attach($to, $files[$field], $type);
        }
    }

    /** @return array<string, list<string>> Rules of the papers asked for at registration. */
    public static function registrationRules(string $name = 'papers'): array
    {
        return [$name => ['nullable', 'array:'.implode(',', array_keys(self::AT_REGISTRATION))], $name.'.*' => ['nullable', ...self::fileRules()]];
    }

    /** image, pdf or file: how it can be looked at. */
    public function look(): string
    {
        return match (strtolower(pathinfo($this->path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg', 'png', 'webp' => 'image',
            'pdf' => 'pdf',
            default => 'file',
        };
    }

    public function thumbPath(): string
    {
        return $this->path.'.small.jpg';
    }

    public function isPersonal(): bool
    {
        return in_array($this->type, self::PERSONAL, true);
    }

    public function isExpired(): bool
    {
        return $this->expires_on?->lt(today()) ?? false;
    }

    /** Whether it may stand for a paper that is needed. */
    public function counts(): bool
    {
        return $this->verdict !== self::REFUSED && ! $this->isExpired();
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
