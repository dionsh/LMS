<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\Session;
use App\Models\PostCategory;
use App\Services\PostCategories;

/**
 * /admin/kategorite — the sections of the news (Lajme, Arritje, Aktivitete,
 * Shpallje …): add one, rename it or move it in the order, delete one that
 * holds no post. Every change is in the activity log.
 */
final class CategoryController extends AdminController
{
    /** GET /admin/kategorite */
    public function index(): Response
    {
        return $this->overview(['name' => '', 'sort_order' => ''], []);
    }

    /** POST /admin/kategorite/shto */
    public function store(): Response
    {
        $name = $this->request->string('name');
        $order = $this->request->string('sort_order');
        $errors = PostCategories::validate($name, $order, null);

        if ($errors !== []) {
            return $this->overview(['name' => $name, 'sort_order' => $order], $errors, 422);
        }

        PostCategories::create($name, $order, (int) Auth::id());
        Session::flash('success', 'Kategoria “' . $name . '” u shtua.');

        return redirect('/admin/kategorite');
    }

    /** POST /admin/kategorite/{id} — its name and its place in the order */
    public function update(int $id): Response
    {
        $category = $this->findOrFail($id);
        $name = $this->request->string('name');
        $order = $this->request->string('sort_order');
        $errors = PostCategories::validate($name, $order, $category);

        if ($errors !== []) {
            return $this->overview(['name' => '', 'sort_order' => ''], [], 422, [$id => ['values' => ['name' => $name, 'sort_order' => $order], 'errors' => $errors]]);
        }

        $changed = PostCategories::update($category, $name, $order, (int) Auth::id());
        Session::flash('success', $changed ? 'Kategoria u ruajt.' : 'Nuk kishte asgjë për të ndryshuar.');

        return redirect('/admin/kategorite');
    }

    /** POST /admin/kategorite/{id}/fshij — only one that holds no post */
    public function destroy(int $id): Response
    {
        $category = $this->findOrFail($id);

        if (!PostCategories::delete($category, (int) Auth::id())) {
            Session::flash('error', 'Kategoria “' . $category['name'] . '” ka lajme. Zhvendosini ato në një kategori tjetër para se ta fshini.');
        } else {
            Session::flash('success', 'Kategoria “' . $category['name'] . '” u fshi.');
        }

        return redirect('/admin/kategorite');
    }

    private function findOrFail(int $id): array
    {
        return PostCategory::find($id) ?? throw new HttpException(404);
    }

    /**
     * @param array<int, array{values: array, errors: array}> $editing a row whose changes were refused
     */
    private function overview(array $values, array $errors, int $status = 200, array $editing = []): Response
    {
        return $this->page('admin/categories', [
            'title'      => 'Kategoritë e lajmeve',
            'categories' => PostCategory::all(),
            'values'     => $values,
            'errors'     => $errors,
            'editing'    => $editing,
        ], 'posts', $status);
    }
}
