<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Validator;
use App\Models\ActivityLog;
use App\Models\Faq;
use App\Models\UsefulLink;
use App\Support\Format;

/**
 * The small lists of the public site: the questions of Pyetje të shpeshta
 * (with their answers, published or kept aside) and the useful links of the
 * footer (http(s) only). Each is added, changed, put in order and deleted;
 * every change is logged.
 */
final class SiteContent
{
    public const QUESTION_MAX = 300;
    public const ANSWER_MAX = 5000;
    public const LINK_TITLE_MAX = 150;
    public const LINK_URL_MAX = 500;
    public const LINK_DESCRIPTION_MAX = 300;

    // ------------------------------------------------------------------ questions

    /**
     * The answer's line breaks are stored as "\n", so the same text sent again is unchanged.
     *
     * @return array{question: string, answer: string, sort_order: string, is_published: bool}
     */
    public static function readFaq(Request $request): array
    {
        return [
            'question'     => $request->string('question'),
            'answer'       => str_replace(["\r\n", "\r"], "\n", $request->string('answer')),
            'sort_order'   => $request->string('sort_order'),
            'is_published' => $request->string('is_published') === '1',
        ];
    }

    /** @return array<string, string> */
    public static function validateFaq(array $values): array
    {
        $v = new Validator(['question' => $values['question'], 'answer' => $values['answer'], 'sort_order' => $values['sort_order']]);
        $v->required('question', 'Shkruani pyetjen.')
          ->maxLength('question', self::QUESTION_MAX, 'Pyetja mund të ketë deri në ' . self::QUESTION_MAX . ' karaktere.')
          ->required('answer', 'Shkruani përgjigjen.')
          ->maxLength('answer', self::ANSWER_MAX, 'Përgjigjja mund të ketë deri në ' . Format::number(self::ANSWER_MAX) . ' karaktere.')
          ->rule('sort_order', self::order($values['sort_order']) !== false, 'Renditja është një numër nga 1 deri në 999.');

        return $v->errors();
    }

    public static function createFaq(array $values, int $adminId): int
    {
        return Database::transaction(static function () use ($values, $adminId): int {
            $order = self::order($values['sort_order']);
            $id = Faq::create($values['question'], $values['answer'], is_int($order) ? $order : Faq::nextSortOrder(), $values['is_published']);
            ActivityLog::record($adminId, 'faq.created', mb_substr('Shtoi pyetjen “' . $values['question'] . '”' . ($values['is_published'] ? '.' : ' (e pa publikuar).'), 0, 255), 'faq', $id);

            return $id;
        });
    }

    /** @return bool whether anything changed */
    public static function updateFaq(array $faq, array $values, int $adminId): bool
    {
        $order = self::order($values['sort_order']);
        $order = is_int($order) ? $order : (int) $faq['sort_order'];
        if ($values['question'] === (string) $faq['question'] && $values['answer'] === (string) $faq['answer']
            && $order === (int) $faq['sort_order'] && $values['is_published'] === ((int) $faq['is_published'] === 1)) {
            return false;
        }

        Database::transaction(static function () use ($faq, $values, $order, $adminId): void {
            Faq::update((int) $faq['id'], $values['question'], $values['answer'], $order, $values['is_published']);
            ActivityLog::record($adminId, 'faq.updated', mb_substr('Ndryshoi pyetjen “' . $values['question'] . '”.', 0, 255), 'faq', (int) $faq['id']);
        });

        return true;
    }

    public static function deleteFaq(array $faq, int $adminId): void
    {
        Database::transaction(static function () use ($faq, $adminId): void {
            Faq::delete((int) $faq['id']);
            ActivityLog::record($adminId, 'faq.deleted', mb_substr('Fshiu pyetjen “' . $faq['question'] . '”.', 0, 255), 'faq', (int) $faq['id']);
        });
    }

    // ------------------------------------------------------------------ useful links

    /** @return array{title: string, url: string, description: string, sort_order: string} */
    public static function readLink(Request $request): array
    {
        return [
            'title'       => $request->string('title'),
            'url'         => $request->string('url'),
            'description' => $request->string('description'),
            'sort_order'  => $request->string('sort_order'),
        ];
    }

    /** @return array<string, string> */
    public static function validateLink(array $values): array
    {
        $v = new Validator($values);
        $v->required('title', 'Shkruani emrin e lidhjes.')
          ->maxLength('title', self::LINK_TITLE_MAX, 'Emri mund të ketë deri në ' . self::LINK_TITLE_MAX . ' karaktere.')
          ->required('url', 'Shkruani adresën.')
          ->maxLength('url', self::LINK_URL_MAX, 'Adresa mund të ketë deri në ' . self::LINK_URL_MAX . ' karaktere.')
          ->rule('url', $values['url'] === '' || SchoolSettings::isWebAddress($values['url']), 'Shkruani një adresë të plotë që fillon me https://')
          ->maxLength('description', self::LINK_DESCRIPTION_MAX, 'Përshkrimi mund të ketë deri në ' . self::LINK_DESCRIPTION_MAX . ' karaktere.')
          ->rule('sort_order', self::order($values['sort_order']) !== false, 'Renditja është një numër nga 1 deri në 999.');

        return $v->errors();
    }

    public static function createLink(array $values, int $adminId): int
    {
        return Database::transaction(static function () use ($values, $adminId): int {
            $order = self::order($values['sort_order']);
            $id = UsefulLink::create($values['title'], $values['url'], $values['description'] !== '' ? $values['description'] : null,
                                     is_int($order) ? $order : UsefulLink::nextSortOrder());
            ActivityLog::record($adminId, 'link.created', mb_substr('Shtoi lidhjen “' . $values['title'] . '”.', 0, 255), 'useful_link', $id);

            return $id;
        });
    }

    /** @return bool whether anything changed */
    public static function updateLink(array $link, array $values, int $adminId): bool
    {
        $order = self::order($values['sort_order']);
        $order = is_int($order) ? $order : (int) $link['sort_order'];
        $description = $values['description'] !== '' ? $values['description'] : null;
        if ($values['title'] === (string) $link['title'] && $values['url'] === (string) $link['url']
            && $description === $link['description'] && $order === (int) $link['sort_order']) {
            return false;
        }

        Database::transaction(static function () use ($link, $values, $description, $order, $adminId): void {
            UsefulLink::update((int) $link['id'], $values['title'], $values['url'], $description, $order);
            ActivityLog::record($adminId, 'link.updated', mb_substr('Ndryshoi lidhjen “' . $values['title'] . '”.', 0, 255), 'useful_link', (int) $link['id']);
        });

        return true;
    }

    public static function deleteLink(array $link, int $adminId): void
    {
        Database::transaction(static function () use ($link, $adminId): void {
            UsefulLink::delete((int) $link['id']);
            ActivityLog::record($adminId, 'link.deleted', mb_substr('Fshiu lidhjen “' . $link['title'] . '”.', 0, 255), 'useful_link', (int) $link['id']);
        });
    }

    /** '' → null (at the end), "1"–"999" → the number, anything else → false. */
    private static function order(string $value): int|false|null
    {
        if ($value === '') {
            return null;
        }

        return ctype_digit($value) && (int) $value >= 1 && (int) $value <= 999 ? (int) $value : false;
    }
}
