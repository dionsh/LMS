<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Core\Validator;
use App\Support\Format;
use App\Support\Input;

/**
 * Reads and checks the form for an announcement (W7). The administrator
 * writes to everyone, the students, the teachers or one class; a teacher only
 * to a class they teach or lead. It shows from the moment it is saved until
 * the end of the day chosen in "Shfaqet deri më" — or, without a day, until it
 * is deleted — and a pinned one stays at the top of the list.
 */
final class AnnouncementForm
{
    public const TITLE_MAX = 200;
    public const BODY_MAX = 5000;

    public static function read(Request $request): array
    {
        return [
            'title'      => $request->string('title'),
            'body'       => $request->string('body'),
            'audience'   => $request->string('audience'),
            'class_id'   => $request->string('class_id'),
            'expires_on' => $request->string('expires_on'),
            'is_pinned'  => $request->string('is_pinned') === '1' ? '1' : '',
        ];
    }

    /** A new one: for everyone (the administrator), or for a class (a teacher; the only one is chosen). */
    public static function blank(string $audience, ?int $classId = null): array
    {
        return [
            'title'      => '',
            'body'       => '',
            'audience'   => $audience,
            'class_id'   => $classId !== null ? (string) $classId : '',
            'expires_on' => '',
            'is_pinned'  => '',
        ];
    }

    public static function fromAnnouncement(array $announcement): array
    {
        return [
            'title'      => (string) $announcement['title'],
            'body'       => (string) $announcement['body'],
            'audience'   => (string) $announcement['audience'],
            'class_id'   => $announcement['class_id'] !== null ? (string) $announcement['class_id'] : '',
            'expires_on' => self::storedDate($announcement) ?? '',
            'is_pinned'  => (int) $announcement['is_pinned'] === 1 ? '1' : '',
        ];
    }

    /**
     * @param list<string>      $audiences    who this author may write to (a teacher: ['class'])
     * @param array<int, mixed> $classes      the classes they may write to, keyed by id
     * @param array|null        $announcement the one being edited: its class and its day may stay as they
     *                                        were, even when the class is no longer theirs or the day has passed
     * @param string            $today        Y-m-d
     * @return array<string, string>
     */
    public static function validate(array $values, array $audiences, array $classes, ?array $announcement, string $today): array
    {
        $v = new Validator($values);

        $v->required('title', 'Shkruani titullin e njoftimit.')
          ->maxLength('title', self::TITLE_MAX, 'Titulli mund të ketë deri në ' . self::TITLE_MAX . ' karaktere.')
          ->required('body', 'Shkruani tekstin e njoftimit.')
          ->maxLength('body', self::BODY_MAX, 'Teksti mund të ketë deri në ' . Format::number(self::BODY_MAX) . ' karaktere.');

        $v->rule('audience', in_array($values['audience'], $audiences, true), 'Zgjidhni për kë është njoftimi.');

        if ($values['audience'] === 'class') {
            $classId = ctype_digit($values['class_id']) ? (int) $values['class_id'] : null;
            $v->rule('class_id', $classId !== null && (isset($classes[$classId]) || self::keepsClass($announcement, $classId)),
                'Zgjidhni klasën nga lista.');
        }

        $date = Input::date($values['expires_on']);
        $v->rule('expires_on', $values['expires_on'] === '' || $date !== null, 'Shkruani datën si dd.mm.vvvv, p.sh. 15.12.2026.')
          ->rule('expires_on', $date === null || $date >= $today || $date === self::storedDate($announcement),
                 'Data nuk mund të jetë në të kaluarën. Lëreni bosh që njoftimi të shfaqet derisa ta fshini.');

        return $v->errors();
    }

    /**
     * Typed values for Announcement::create()/update(): a class only for a
     * class, and the chosen day shown to its end (23:59:59).
     */
    public static function data(array $values): array
    {
        $date = Input::date($values['expires_on']);

        return [
            'title'      => $values['title'],
            'body'       => $values['body'],
            'audience'   => $values['audience'],
            'class_id'   => $values['audience'] === 'class' ? (int) $values['class_id'] : null,
            'is_pinned'  => $values['is_pinned'] === '1',
            'expires_at' => $date !== null ? $date . ' 23:59:59' : null,
        ];
    }

    /** "2026-12-15" from expires_at, or null when it has no last day. */
    private static function storedDate(?array $announcement): ?string
    {
        return $announcement !== null && $announcement['expires_at'] !== null ? substr((string) $announcement['expires_at'], 0, 10) : null;
    }

    private static function keepsClass(?array $announcement, int $classId): bool
    {
        return $announcement !== null && $announcement['class_id'] !== null && (int) $announcement['class_id'] === $classId;
    }
}
