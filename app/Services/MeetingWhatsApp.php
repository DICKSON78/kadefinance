<?php

namespace App\Services;

use App\Models\OnlineMeeting;
use App\Models\OnlineMeetingPerson;

/** Words of a meeting to share on WhatsApp with a press, at no cost. The link opens only for a colleague who signs in and was asked. */
class MeetingWhatsApp
{
    /** A number as WhatsApp wants it: with the country and without signs. */
    public static function number(?string $phone): ?string
    {
        $digits = ltrim((string) preg_replace('/\D/', '', (string) $phone), '0');

        return strlen($digits) === 9 ? '255'.$digits : (strlen($digits) >= 11 ? $digits : null);
    }

    public function text(OnlineMeeting $meeting, string $name, bool $isMember = false): string
    {
        $when = $meeting->status === 'Live' ? 'Umeshaanza sasa' : 'Tarehe '.$meeting->starts_at->format('d/m/Y').' saa '.$meeting->starts_at->format('H:i');

        return "Habari {$name}. Umealikwa kwenye mkutano wa mtandaoni: {$meeting->title}. {$when}. Fungua ".($isMember ? self::portal($meeting).' na uingie kwa namba yako ya simu.' : route('meet.show', $meeting).' na uingie kwa akaunti yako ya FedhaDesk.');
    }

    /** The page of the meeting for members of the group. */
    public static function portal(OnlineMeeting $meeting): string
    {
        return route('portal.meeting', [$meeting->institution->code, $meeting->id]);
    }

    /** The address that opens WhatsApp with the words ready, to one colleague or to a group the host chooses there. */
    public function share(OnlineMeeting $meeting, ?OnlineMeetingPerson $person = null): ?string
    {
        $number = self::number($person?->behind()?->phone);

        return $person && ! $number ? null : 'https://wa.me/'.$number.'?text='.rawurlencode($this->text($meeting, $person->name ?? 'wote', $person ? $person->client_id !== null : $meeting->group_id !== null));
    }
}
