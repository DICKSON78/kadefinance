<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/** A file kept with a loan, a client, an employee, or an insured, a policy or a claim. It is stored privately and served by DocumentController. */
class Document extends Model
{
    public const LOAN_TYPES = ['Identity card', 'Application letter', 'Salary slip', 'Bank statement', 'Business licence', 'Local government letter', 'Collateral document', 'Photo', 'Other'];

    public const STAFF_TYPES = ['Contract', 'Identity card', 'Curriculum vitae', 'Certificate', 'Medical certificate', 'Warning letter', 'Photo', 'Other'];

    public const FILES = 'pdf,jpg,jpeg,png,webp,doc,docx';

    private const MAX_KB = 5120;

    protected $fillable = ['institution_id', 'type', 'name', 'path', 'size', 'created_by'];

    protected static function booted(): void
    {
        static::deleted(fn (Document $document) => Storage::disk('local')->delete($document->path));
    }

    /** The largest file accepted, never more than what PHP itself lets through. */
    public static function maxKilobytes(): int
    {
        return (int) min(self::MAX_KB, UploadedFile::getMaxFilesize() / 1024);
    }

    /** The largest request PHP reads; all files of a form have to fit in it together. */
    public static function maxRequestKilobytes(): int
    {
        $limit = ini_parse_quantity((string) ini_get('post_max_size'));

        return $limit > 0 ? intdiv($limit, 1024) : 32768;
    }

    /** @return list<string> */
    public static function fileRules(): array
    {
        return ['file', 'mimes:'.self::FILES, 'max:'.self::maxKilobytes()];
    }

    public static function attach(Loan|Client|PayrollEmployee|Insurance\Customer|Insurance\Policy|Insurance\Claim $to, UploadedFile $file, string $type): self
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

    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
