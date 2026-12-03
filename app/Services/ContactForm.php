<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Core\Validator;
use App\Models\ContactMessage;
use App\Support\Format;
use DateTimeImmutable;

/**
 * The public site's contact form (Kontakti → the administrator's inbox).
 *
 * - A hidden field (the honeypot) is left empty by people and filled by
 *   robots; a message with it filled is thanked for and quietly dropped.
 * - One network may send a few messages in a short while and a few more in
 *   a day (a whole school shares one address, so the limits are not tight).
 */
final class ContactForm
{
    public const NAME_MAX = 120;
    public const EMAIL_MAX = 190;
    public const SUBJECT_MAX = 200;
    public const MESSAGE_MAX = 5000;

    /** At most this many messages from one address in WINDOW_MINUTES … */
    public const WINDOW_MAX = 5;
    public const WINDOW_MINUTES = 10;
    /** … and this many in a day. */
    public const DAY_MAX = 20;

    /** The honeypot's field name: an ordinary-looking word robots like to fill. */
    public const TRAP = 'website';

    public static function read(Request $request): array
    {
        return [
            'name'    => $request->string('name'),
            'email'   => $request->string('email'),
            'subject' => $request->string('subject'),
            'message' => $request->string('message'),
        ];
    }

    public static function blank(): array
    {
        return ['name' => '', 'email' => '', 'subject' => '', 'message' => ''];
    }

    /** A robot filled the hidden field. */
    public static function isTrapped(Request $request): bool
    {
        return $request->string(self::TRAP) !== '';
    }

    /** @return array<string, string> */
    public static function validate(array $values): array
    {
        $v = new Validator($values);

        $v->required('name', 'Shkruani emrin tuaj.')
          ->maxLength('name', self::NAME_MAX, 'Emri mund të ketë deri në ' . self::NAME_MAX . ' karaktere.')
          ->required('email', 'Shkruani email-in tuaj, që t’ju përgjigjemi.')
          ->email('email', 'Shkruani një adresë email të vlefshme, p.sh. emri@shembull.com.')
          ->maxLength('email', self::EMAIL_MAX, 'Email-i mund të ketë deri në ' . self::EMAIL_MAX . ' karaktere.')
          ->required('subject', 'Shkruani temën e mesazhit.')
          ->maxLength('subject', self::SUBJECT_MAX, 'Tema mund të ketë deri në ' . self::SUBJECT_MAX . ' karaktere.')
          ->required('message', 'Shkruani mesazhin.')
          ->maxLength('message', self::MESSAGE_MAX, 'Mesazhi mund të ketë deri në ' . Format::number(self::MESSAGE_MAX) . ' karaktere.');

        return $v->errors();
    }

    /** Has this address sent as many messages as it may for now? */
    public static function isLimited(string $ip, DateTimeImmutable $now): bool
    {
        return ContactMessage::countFromSince($ip, $now->modify('-' . self::WINDOW_MINUTES . ' minutes')->format('Y-m-d H:i:s')) >= self::WINDOW_MAX
            || ContactMessage::countFromSince($ip, $now->modify('-1 day')->format('Y-m-d H:i:s')) >= self::DAY_MAX;
    }

    public static function store(array $values, string $ip): int
    {
        return ContactMessage::create($values['name'], $values['email'], $values['subject'], $values['message'], $ip !== '' ? $ip : null);
    }
}
