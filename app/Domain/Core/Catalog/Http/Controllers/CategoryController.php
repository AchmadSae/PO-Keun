<?php

namespace App\Domain\Core\Catalog\Http\Controllers;

use App\Domain\Core\Catalog\Http\Requests\CategoryRequest;
use App\Domain\Core\Catalog\Http\Requests\StoreCategoryRequest;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Services\CategoryService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $categories) {}

    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        // get categories
        $categories = Category::when(request()->search, function ($categories) {
            $categories = $categories->whereLike('name', '%'.request()->search.'%');
        })->latest()->paginate(2);

        // return inertia
        return Inertia::render('Dashboard/Categories/Index', [
            'categories' => $categories,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        return Inertia::render('Dashboard/Categories/Create');
    }

    public function store(StoreCategoryRequest $request)
    {
        $this->categories->create($request->validated(), $request->file('image'));

        return to_route('categories.index');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function edit(Category $category)
    {
        return Inertia::render('Dashboard/Categories/Edit', [
            'category' => $category,
        ]);
    }

    public function update(CategoryRequest $request, Category $category)
    {
        $this->categories->update($category, $request->validated(), $request->file('image'));

        return to_route('categories.index');
    }

    public function destroy(Category $category)
    {
        try {
            $this->categories->delete($category);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return to_route('categories.index');
    }
}
