<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Models\ActivityLog;
use App\Models\PostCategory;

/**
 * The sections of the news (Lajme, Arritje, Aktivitete, Shpallje …): added,
 * renamed, put in order, and deleted while no post is in them. A section's
 * address follows its name. Every change is in the activity log.
 */
final class PostCategories
{
    public const NAME_MAX = 80;

    /**
     * @param array|null $category the one being changed
     * @return array<string, string>
     */
    public static function validate(string $name, string $order, ?array $category): array
    {
        $v = new Validator(['name' => $name, 'sort_order' => $order]);
        $slug = Slugger::slug($name);
        $exceptId = $category !== null ? (int) $category['id'] : null;

        $v->required('name', 'Shkruani emrin e kategorisë.')
          ->maxLength('name', self::NAME_MAX, 'Emri mund të ketë deri në ' . self::NAME_MAX . ' karaktere.')
          ->rule('name', $name === '' || $slug !== '', 'Emri duhet të ketë të paktën një shkronjë ose shifër.')
          ->rule('name', $name === '' || (!PostCategory::nameTaken($name, $exceptId) && !PostCategory::slugTaken($slug, $exceptId)),
                 'Një kategori me këtë emër ekziston tashmë.')
          ->rule('sort_order', $order === '' || (ctype_digit($order) && (int) $order >= 1 && (int) $order <= 99),
                 'Renditja është një numër nga 1 deri në 99.');

        return $v->errors();
    }

    public static function create(string $name, string $order, int $adminId): int
    {
        return Database::transaction(static function () use ($name, $order, $adminId): int {
            $id = PostCategory::create($name, Slugger::slug($name), $order !== '' ? (int) $order : PostCategory::nextSortOrder());
            ActivityLog::record($adminId, 'post_category.created', 'Shtoi kategorinë e lajmeve “' . $name . '”.', 'post_category', $id);

            return $id;
        });
    }

    /** @return bool whether anything changed */
    public static function update(array $category, string $name, string $order, int $adminId): bool
    {
        $sortOrder = $order !== '' ? (int) $order : (int) $category['sort_order'];
        if ($name === (string) $category['name'] && $sortOrder === (int) $category['sort_order']) {
            return false;
        }

        Database::transaction(static function () use ($category, $name, $sortOrder, $adminId): void {
            PostCategory::update((int) $category['id'], $name, Slugger::slug($name), $sortOrder);
            ActivityLog::record($adminId, 'post_category.updated',
                'Ndryshoi kategorinë e lajmeve “' . $category['name'] . '”' . ($name !== (string) $category['name'] ? ' në “' . $name . '”.' : '.'),
                'post_category', (int) $category['id']);
        });

        return true;
    }

    /** @return bool false when posts are still in it (they keep it) */
    public static function delete(array $category, int $adminId): bool
    {
        if ((int) $category['posts'] > 0) {
            return false;
        }

        Database::transaction(static function () use ($category, $adminId): void {
            PostCategory::delete((int) $category['id']);
            ActivityLog::record($adminId, 'post_category.deleted', 'Fshiu kategorinë e lajmeve “' . $category['name'] . '”.', 'post_category', (int) $category['id']);
        });

        return true;
    }
}
