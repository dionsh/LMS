<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\Session;
use App\Models\Post;
use App\Models\PostCategory;
use App\Services\CoverImages;
use App\Services\PostForm;
use App\Services\Posts;
use App\Support\Clock;
use App\Support\Paginator;

/**
 * /admin/lajmet — the news of the public website (W6): find posts by title,
 * section and state; write one as a draft or publish it at once; read it as
 * it will appear; change it, its cover and whether it leads "Në fokus";
 * publish it, take it back to a draft, delete it. Every change is logged.
 */
final class PostController extends AdminController
{
    /** ?gjendja= → Post::search() state */
    public const STATES = ['skicat' => 'draft', 'te-publikuara' => 'published', 'ne-fokus' => 'featured'];

    /** GET /admin/lajmet?q=&kategoria=&gjendja=&faqja= */
    public function index(): Response
    {
        $filters = ['q' => mb_substr($this->request->param('q'), 0, 100)];
        $categories = $this->categories();

        $kategoria = $this->request->param('kategoria');
        $category = ctype_digit($kategoria) ? ($categories[(int) $kategoria] ?? null) : null;
        if ($category !== null) {
            $filters['category_id'] = (int) $category['id'];
        }

        $gjendja = $this->request->param('gjendja');
        $state = self::STATES[$gjendja] ?? null;
        if ($state !== null) {
            $filters['state'] = $state;
        }

        $paginator = Paginator::fromRequest($this->request, Post::countSearch($filters));

        return $this->page('admin/posts', [
            'title'      => 'Lajmet',
            'posts'      => Post::search($filters, $paginator->perPage, $paginator->offset()),
            'paginator'  => $paginator,
            'filters'    => $filters,
            'categories' => $categories,
            'category'   => $category,
            'state'      => $state !== null ? $gjendja : '',
            'counts'     => Post::counts(),
            'query'      => array_filter([
                'q'         => $filters['q'],
                'kategoria' => $category['id'] ?? null,
                'gjendja'   => $state !== null ? $gjendja : null,
            ]),
        ], 'posts');
    }

    /** GET /admin/lajmet/shto (?kategoria= chooses the section) */
    public function create(): Response
    {
        $kategoria = $this->request->param('kategoria');
        $categories = $this->categories();
        // The section asked for, else the first one (Lajme)
        $preselect = ctype_digit($kategoria) && isset($categories[(int) $kategoria]) ? (int) $kategoria : array_key_first($categories);

        return $this->form(null, PostForm::blank($preselect), []);
    }

    /** POST /admin/lajmet/shto — veprimi=publiko publishes at once, anything else saves a draft */
    public function store(): Response
    {
        $values = PostForm::read($this->request);
        [$cover, $coverError] = CoverImages::check($this->request->file('cover'));
        $errors = PostForm::validate($values, $this->categories(), $coverError);

        if ($errors !== []) {
            return $this->form(null, $values, $errors, 422, $cover !== null);
        }

        $publish = $this->request->string('veprimi') === 'publiko';
        $post = Posts::create(PostForm::data($values), $cover, $publish, (int) Auth::id(), Clock::now());
        Session::flash('success', $publish ? 'Lajmi u publikua.' : 'Lajmi u ruajt si skicë. Nuk shfaqet në faqen e shkollës derisa ta publikoni.');

        return redirect('/admin/lajmet/' . $post['id']);
    }

    /** GET /admin/lajmet/{id} — the post as it will read on the site, and what can be done with it */
    public function show(int $id): Response
    {
        $post = $this->findOrFail($id);

        return $this->page('admin/post', [
            'title' => $post['title'],
            'post'  => $post,
        ], 'posts');
    }

    /** GET /admin/lajmet/{id}/ndrysho */
    public function edit(int $id): Response
    {
        $post = $this->findOrFail($id);

        return $this->form($post, PostForm::fromPost($post), []);
    }

    /** POST /admin/lajmet/{id}/ndrysho — veprimi=publiko also publishes a draft */
    public function update(int $id): Response
    {
        $post = $this->findOrFail($id);
        $values = PostForm::read($this->request);
        [$cover, $coverError] = CoverImages::check($this->request->file('cover'));
        $errors = PostForm::validate($values, $this->categories(), $coverError);

        if ($errors !== []) {
            return $this->form($post, $values, $errors, 422, $cover !== null);
        }

        $publish = $this->request->string('veprimi') === 'publiko';
        $changed = Posts::update($post, PostForm::data($values), $cover, $values['remove_cover'] === '1', $publish, (int) Auth::id(), Clock::now());
        Session::flash('success', match (true) {
            $publish && $post['status'] === 'draft' => 'Lajmi u publikua.',
            $changed                                => 'Ndryshimet u ruajtën.',
            default                                 => 'Nuk kishte asgjë për të ndryshuar.',
        });

        return redirect('/admin/lajmet/' . $id);
    }

    /** POST /admin/lajmet/{id}/publiko */
    public function publish(int $id): Response
    {
        $post = $this->findOrFail($id);

        if ($post['status'] === 'published') {
            Session::flash('success', 'Lajmi është tashmë i publikuar.');
        } else {
            Posts::publish($post, (int) Auth::id(), Clock::now());
            Session::flash('success', 'Lajmi u publikua.');
        }

        return redirect('/admin/lajmet/' . $id);
    }

    /** POST /admin/lajmet/{id}/skice — off the public site, back among the drafts */
    public function unpublish(int $id): Response
    {
        $post = $this->findOrFail($id);

        if ($post['status'] === 'draft') {
            Session::flash('success', 'Lajmi është tashmë skicë.');
        } else {
            Posts::unpublish($post, (int) Auth::id());
            Session::flash('success', 'Lajmi u kthye në skicë: nuk shfaqet më në faqen e shkollës.');
        }

        return redirect('/admin/lajmet/' . $id);
    }

    /** POST /admin/lajmet/{id}/fshij */
    public function destroy(int $id): Response
    {
        $post = $this->findOrFail($id);
        Posts::delete($post, (int) Auth::id());
        Session::flash('success', 'Lajmi “' . $post['title'] . '” u fshi.');

        return redirect('/admin/lajmet');
    }

    private function findOrFail(int $id): array
    {
        return Post::find($id) ?? throw new HttpException(404);
    }

    /** @return array<int, array> the sections, in their order, keyed by id */
    private function categories(): array
    {
        return array_column(PostCategory::all(), null, 'id');
    }

    /** @param bool $coverLost a photo was chosen but the form had errors: it has to be chosen again */
    private function form(?array $post, array $values, array $errors, int $status = 200, bool $coverLost = false): Response
    {
        return $this->page('admin/post-form', [
            'title'      => $post !== null ? 'Ndrysho lajmin' : 'Lajm i ri',
            'post'       => $post,
            'values'     => $values,
            'errors'     => $errors,
            'categories' => PostCategory::all(),
            'coverLost'  => $coverLost,
        ], 'posts', $status);
    }
}
