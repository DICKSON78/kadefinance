<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** A file that came or went with a message, or waits in a draft. The same contents are stored once for an institution. */
class MailFile extends Model
{
    /** What may be attached. */
    public const TYPES = 'pdf,jpg,jpeg,png,gif,webp,doc,docx,xls,xlsx,csv,txt,ppt,pptx,ics';

    private const PICTURES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    protected $guarded = ['id'];

    protected $casts = ['is_inline' => 'boolean'];

    protected static function booted(): void
    {
        static::deleted(function (MailFile $file): void {
            if (! self::withoutGlobalScopes()->where('path', $file->path)->exists()) {
                Storage::disk('local')->delete($file->path);
            }
        });
    }

    /** @param  array<string, mixed>  $values */
    public static function keep(?int $institutionId, string $name, string $contents, array $values = []): self
    {
        $path = 'mail/'.($institutionId ?? 'platform').'/'.hash('sha256', $contents);
        if (! Storage::disk('local')->exists($path)) {
            Storage::disk('local')->put($path, $contents);
        }
        $found = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: 'application/octet-stream';

        return self::create($values + ['institution_id' => $institutionId, 'name' => self::cleanName($name), 'mime' => $found, 'size' => strlen($contents), 'path' => $path]);
    }

    private static function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\"]+/', ' ', $name));

        return $name === '' ? 'file' : (mb_strlen($name) > 150 ? mb_substr($name, 0, 120).'.'.Str::limit(pathinfo($name, PATHINFO_EXTENSION), 10, '') : $name);
    }

    public function contents(): string
    {
        return (string) Storage::disk('local')->get($this->path);
    }

    /** How it can be looked at: picture, pdf, page (we lay it out ourselves) or none. */
    public function look(): string
    {
        $ending = strtolower(pathinfo($this->name, PATHINFO_EXTENSION));

        return match (true) {
            in_array($this->mime, self::PICTURES, true) => 'picture',
            $this->mime === 'application/pdf' => 'pdf',
            in_array($ending, ['docx', 'xlsx'], true) && in_array($this->mime, ['application/zip', 'application/octet-stream'], true) || str_starts_with($this->mime, 'application/vnd.openxmlformats') && in_array($ending, ['docx', 'xlsx'], true) => 'page',
            in_array($ending, ['csv', 'txt', 'ics'], true) && (str_starts_with($this->mime, 'text/') || $this->mime === 'application/csv') => 'page',
            default => 'none',
        };
    }

    public function icon(): string
    {
        return match (true) {
            $this->look() === 'picture' => 'ph-image',
            default => match (strtolower(pathinfo($this->name, PATHINFO_EXTENSION))) {
                'pdf' => 'ph-file-pdf', 'doc', 'docx' => 'ph-file-doc', 'xls', 'xlsx' => 'ph-file-xls', 'csv' => 'ph-file-csv', 'ppt', 'pptx' => 'ph-file-ppt', 'ics' => 'ph-calendar-dots', default => 'ph-file-text',
            },
        };
    }

    public function weight(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }

    public function url(): string
    {
        return route('campaigns.mailings.file', $this->id, false);
    }

    /** @return array<string, mixed> */
    public function forWindow(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'weight' => $this->weight(), 'icon' => $this->icon(), 'look' => $this->look(), 'url' => $this->url()];
    }
}
