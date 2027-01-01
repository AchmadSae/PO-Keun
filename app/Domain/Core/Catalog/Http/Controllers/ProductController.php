<?php

namespace App\Domain\Core\Catalog\Http\Controllers;

use App\Domain\Core\Catalog\Http\Requests\ProductRequest;
use App\Domain\Core\Catalog\Http\Requests\StoreProductRequest;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Services\ProductService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $products) {}

    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        // get products
        $products = Product::when(request()->search, function ($products) {
            $products = $products->whereLike('title', '%'.request()->search.'%');
        })->with('category')->latest()->paginate(5);

        // return inertia
        return Inertia::render('Dashboard/Products/Index', [
            'products' => $products,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        // get categories
        $categories = Category::all();

        // return inertia
        return Inertia::render('Dashboard/Products/Create', [
            'categories' => $categories,
        ]);
    }

    public function store(StoreProductRequest $request)
    {
        $this->products->create($request->validated(), $request->file('image'), $request->user()?->id);

        return to_route('products.index');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function edit(Product $product)
    {
        // get categories
        $categories = Category::all();

        return Inertia::render('Dashboard/Products/Edit', [
            'product' => $product,
            'categories' => $categories,
        ]);
    }

    public function update(ProductRequest $request, Product $product)
    {
        $this->products->update($product, $request->validated(), $request->file('image'));

        return to_route('products.index');
    }

    public function destroy(Product $product)
    {
        try {
            $this->products->delete($product);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back();
    }
}
