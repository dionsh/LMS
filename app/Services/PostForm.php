<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Core\Validator;
use App\Support\Format;

/**
 * Reads and checks the form for a news post (W6): its title, section, summary,
 * text (in the small markup of PostFormatter), cover photo with its caption,
 * and whether it leads "Në fokus". The photo itself is checked by CoverImages.
 */
final class PostForm
{
    public const TITLE_MAX = 220;
    public const EXCERPT_MAX = 400;
    public const BODY_MAX = 30000;
    public const CAPTION_MAX = 255;

    public static function read(Request $request): array
    {
        return [
            'title'         => $request->string('title'),
            'category_id'   => $request->string('category_id'),
            'excerpt'       => $request->string('excerpt'),
            'body'          => $request->string('body'),
            'cover_caption' => $request->string('cover_caption'),
            'is_featured'   => $request->string('is_featured') === '1' ? '1' : '',
            'remove_cover'  => $request->string('remove_cover') === '1' ? '1' : '',
        ];
    }

    public static function blank(?int $categoryId = null): array
    {
        return [
            'title'         => '',
            'category_id'   => $categoryId !== null ? (string) $categoryId : '',
            'excerpt'       => '',
            'body'          => '',
            'cover_caption' => '',
            'is_featured'   => '',
            'remove_cover'  => '',
        ];
    }

    public static function fromPost(array $post): array
    {
        return [
            'title'         => (string) $post['title'],
            'category_id'   => $post['category_id'] !== null ? (string) $post['category_id'] : '',
            'excerpt'       => (string) ($post['excerpt'] ?? ''),
            'body'          => (string) $post['body'],
            'cover_caption' => (string) ($post['cover_caption'] ?? ''),
            'is_featured'   => (int) $post['is_featured'] === 1 ? '1' : '',
            'remove_cover'  => '',
        ];
    }

    /**
     * @param array<int, mixed> $categories the sections, keyed by id
     * @param string|null       $coverError why the chosen photo was refused (CoverImages::check())
     * @return array<string, string>
     */
    public static function validate(array $values, array $categories, ?string $coverError): array
    {
        $v = new Validator($values);

        $v->required('title', 'Shkruani titullin e lajmit.')
          ->maxLength('title', self::TITLE_MAX, 'Titulli mund të ketë deri në ' . self::TITLE_MAX . ' karaktere.')
          ->rule('title', $values['title'] === '' || Slugger::slug($values['title']) !== '',
                 'Titulli duhet të ketë të paktën një shkronjë ose shifër.')
          ->rule('category_id', ctype_digit($values['category_id']) && isset($categories[(int) $values['category_id']]),
                 'Zgjidhni kategorinë e lajmit.')
          ->maxLength('excerpt', self::EXCERPT_MAX, 'Përmbledhja mund të ketë deri në ' . self::EXCERPT_MAX . ' karaktere.')
          ->required('body', 'Shkruani tekstin e lajmit.')
          ->maxLength('body', self::BODY_MAX, 'Teksti mund të ketë deri në ' . Format::number(self::BODY_MAX) . ' karaktere.')
          ->maxLength('cover_caption', self::CAPTION_MAX, 'Përshkrimi i fotografisë mund të ketë deri në ' . self::CAPTION_MAX . ' karaktere.');

        if ($coverError !== null) {
            $v->rule('cover', false, $coverError);
        }

        return $v->errors();
    }

    /**
     * Typed values for Post::create()/update(); the slug and the cover are
     * decided by Posts.
     *
     * @return array{category_id: int, title: string, excerpt: ?string, body: string, cover_caption: ?string, is_featured: bool}
     */
    public static function data(array $values): array
    {
        return [
            'category_id'   => (int) $values['category_id'],
            'title'         => $values['title'],
            'excerpt'       => $values['excerpt'] !== '' ? $values['excerpt'] : null,
            'body'          => $values['body'],
            'cover_caption' => $values['cover_caption'] !== '' ? $values['cover_caption'] : null,
            'is_featured'   => $values['is_featured'] === '1',
        ];
    }
}
