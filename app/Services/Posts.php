<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\ActivityLog;
use App\Models\Post;
use DateTimeInterface;
use Throwable;

/**
 * Saving news posts (W6): written as a draft or published at once, changed,
 * published, taken back to a draft, deleted.
 *
 * - A post's address comes from its title (Slugger) and is fixed from the
 *   moment it is first published, so links to it keep working.
 * - Its cover photo is stored with it, replaced or taken off; a photo no post
 *   uses any more is deleted from disk, and so is a new one when saving fails.
 * - Every change is in the activity log; saving one unchanged logs nothing.
 */
final class Posts
{
    /**
     * @param array      $data  PostForm::data()
     * @param array|null $cover a checked photo (CoverImages::check())
     * @return array the new post (Post::find())
     */
    public static function create(array $data, ?array $cover, bool $publish, int $adminId, DateTimeInterface $now): array
    {
        $path = $cover !== null ? CoverImages::store($cover) : null;

        try {
            $id = Database::transaction(static function () use ($data, $path, $publish, $adminId, $now): int {
                $id = Post::create(self::row($data, self::slugFor($data['title'], null), $path), $adminId);
                ActivityLog::record($adminId, 'post.created',
                    'Shkroi lajmin “' . $data['title'] . '”' . ($publish ? ' dhe e publikoi.' : ' si skicë.'), 'post', $id);

                if ($publish) {
                    Post::publish($id, $now);
                }

                return $id;
            });
        } catch (Throwable $e) {
            CoverImages::delete($path);
            throw $e;
        }

        return Post::find($id) ?? [];
    }

    /**
     * Saves the form over a post; publishes it too when asked and it is a draft.
     *
     * @param array      $post  Post::find()
     * @param array      $data  PostForm::data()
     * @param array|null $cover a new photo (CoverImages::check()), replacing the one it has
     * @return bool whether anything changed
     */
    public static function update(array $post, array $data, ?array $cover, bool $removeCover, bool $publish, int $adminId, DateTimeInterface $now): bool
    {
        $id = (int) $post['id'];
        $old = $post['cover_image'] !== null ? (string) $post['cover_image'] : null;
        $new = $cover !== null ? CoverImages::store($cover) : ($removeCover ? null : $old);
        // The address follows the title until the post is first published; after that it stays
        $slug = $post['published_at'] === null ? self::slugFor($data['title'], $id) : (string) $post['slug'];
        $row = self::row($data, $slug, $new);
        $changed = self::differs($post, $row);
        $publishing = $publish && $post['status'] === 'draft';

        if (!$changed && !$publishing) {
            return false;
        }

        try {
            Database::transaction(static function () use ($id, $row, $changed, $publishing, $adminId, $now): void {
                if ($changed) {
                    Post::update($id, $row);
                    ActivityLog::record($adminId, 'post.updated', 'Ndryshoi lajmin “' . $row['title'] . '”.', 'post', $id);
                }

                if ($publishing) {
                    Post::publish($id, $now);
                    ActivityLog::record($adminId, 'post.published', 'Publikoi lajmin “' . $row['title'] . '”.', 'post', $id);
                }
            });
        } catch (Throwable $e) {
            if ($new !== $old) {
                CoverImages::delete($new);
            }
            throw $e;
        }

        if ($new !== $old) {
            CoverImages::delete($old);
        }

        return true;
    }

    public static function publish(array $post, int $adminId, DateTimeInterface $now): void
    {
        Database::transaction(static function () use ($post, $adminId, $now): void {
            Post::publish((int) $post['id'], $now);
            ActivityLog::record($adminId, 'post.published', 'Publikoi lajmin “' . $post['title'] . '”.', 'post', (int) $post['id']);
        });
    }

    /** Off the public site, back among the drafts; it keeps its address and its first date. */
    public static function unpublish(array $post, int $adminId): void
    {
        Database::transaction(static function () use ($post, $adminId): void {
            Post::unpublish((int) $post['id']);
            ActivityLog::record($adminId, 'post.unpublished', 'E ktheu në skicë lajmin “' . $post['title'] . '”.', 'post', (int) $post['id']);
        });
    }

    /** The post and, once that is done, its cover photo. */
    public static function delete(array $post, int $adminId): void
    {
        Database::transaction(static function () use ($post, $adminId): void {
            Post::delete((int) $post['id']);
            ActivityLog::record($adminId, 'post.deleted', 'Fshiu lajmin “' . $post['title'] . '”.', 'post', (int) $post['id']);
        });

        CoverImages::delete($post['cover_image'] !== null ? (string) $post['cover_image'] : null);
    }

    /** A free address made from the title: "dy-nxenes-fitojne-hackathonin", or "…-2" when it is taken. */
    public static function slugFor(string $title, ?int $exceptId): string
    {
        $base = Slugger::slug($title);

        return Slugger::unique($base !== '' ? $base : 'lajm', static fn (string $slug): bool => Post::slugTaken($slug, $exceptId));
    }

    /** The row as stored: a caption only when there is a photo to describe. */
    private static function row(array $data, string $slug, ?string $cover): array
    {
        return [
            'category_id'   => $data['category_id'],
            'title'         => $data['title'],
            'slug'          => $slug,
            'excerpt'       => $data['excerpt'],
            'body'          => $data['body'],
            'cover_image'   => $cover,
            'cover_caption' => $cover !== null ? $data['cover_caption'] : null,
            'is_featured'   => $data['is_featured'],
        ];
    }

    private static function differs(array $post, array $row): bool
    {
        return (int) $row['category_id'] !== (int) $post['category_id']
            || $row['title'] !== (string) $post['title']
            || $row['slug'] !== (string) $post['slug']
            || $row['excerpt'] !== ($post['excerpt'] !== null ? (string) $post['excerpt'] : null)
            || $row['body'] !== (string) $post['body']
            || $row['cover_image'] !== ($post['cover_image'] !== null ? (string) $post['cover_image'] : null)
            || $row['cover_caption'] !== ($post['cover_caption'] !== null ? (string) $post['cover_caption'] : null)
            || $row['is_featured'] !== ((int) $post['is_featured'] === 1);
    }
}
