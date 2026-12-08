<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Carat;
use App\Models\Category;
use App\Models\Color;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\Shape;
use App\Models\Size;
use App\Models\Store;
use App\Models\Stock;
use App\Models\SubCategory;
use App\Models\Unit;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $lang = $request->header("Accept-Language");
        $categoryId = request("categoryId", "");
        $subcategoryId = request("subcategoryId", "");
        $search = request("query", "");
        $storeId = request("storeId", "");
        $store = $storeId ? Store::where("id", $storeId)->first() : null;
        $isSuperAdminAll = !$store && auth()->user() && auth()->user()->isSuperAdmin == 1;
        $storeId = $store ? $store->id : 1;
        $warehouseId = $store ? $store->warehouseId : 1;

        $products = Product::where(function ($query) use ($search) {
            $query->where("name", "LIKE", "%$search%")->orWhere("sku", "LIKE", "%$search%");
        })->when($categoryId != "", function ($query) use ($categoryId) {
            $query->where("categoryId", $categoryId);
        })->when($subcategoryId != "", function ($query) use ($subcategoryId) {
            $query->where("subcategoryId", $subcategoryId);
        })->where("isActive", true)
            ->whereExists(function ($query) use ($storeId, $warehouseId, $isSuperAdminAll) {
                $query->selectRaw('1')
                    ->from('stocks')
                    ->whereColumn('stocks.productId', 'products.id')
                    ->when(!$isSuperAdminAll, function ($q) use ($warehouseId) {
                        $q->where('stocks.warehouseId', request('warehouseId', $warehouseId));
                    })
                    ->where('stocks.quantity', '>', 0);
            })->orderBy("ordering")->paginate(request("per_page", 15));

        $products->each(function ($query) use ($lang, $storeId, $warehouseId, $isSuperAdminAll) {
            $unit = Unit::where('id', $query->unitId)->first();
            $query->unit = $unit ? $unit->appr : "";
            $images = json_decode($query->images);
            $query->imagePreview = count($images) > 0 ? $images[0] : null;
            $query->qty = Stock::when(!$isSuperAdminAll, function ($q) use ($warehouseId) {
                    $q->where("warehouseId", request("warehouseId", $warehouseId));
                })
                ->where("productId", $query->id)->sum("quantity");
            $color = Color::where("id", $query->colorId)->first();
            if ($color) {
                $query->color = $color ? ($lang == "km" && !empty($color->nameKm) ? $color->nameKm : $color->name) : null;
            }
            $shape = Shape::where("id", $query->shapeId)->first();
            if ($shape) {
                $query->shape = $shape ? ($lang == "km" && !empty($shape->nameKm) ? $shape->nameKm : $shape->name) : null;
            }
            $size = Size::where("id", $query->sizeId)->first();
            if ($size) {
                $query->size = $size ? ($lang == "km" && !empty($size->nameKm) ? $size->nameKm : $size->name) : null;
            }
            $carat = Carat::where("id", $query->caratId)->first();
            if ($carat) {
                $query->carat = $carat ? ($lang == "km" && !empty($carat->nameKm) ? $carat->nameKm : $carat->name) : null;
            }
            $category = Category::find($query->categoryId);
            $query->category = $category ? $category->title : "";
            $query->productName = $lang == "km" && !empty($query->nameKm) ? $query->nameKm : $query->name;
        });

        return response()->json($products);
    }

    public function show(Request $request)
    {
        $lang = $request->header("Accept-Language");
        $storeId = request("storeId", "");
        $store = $storeId ? Store::where("id", $storeId)->first() : null;
        $isSuperAdminAll = !$store && auth()->user() && auth()->user()->isSuperAdmin == 1;
        $warehouseId = $store ? $store->warehouseId : 1;
        $model = Product::findOrFail($request->id);

        $images = json_decode($model->images);
        $model->imagePreview = count($images) > 0 ? $images[0] : null;
        $category = Category::find($model->categoryId);
        $model->categoryTitle = $category ? $category->title : null;
        $subcategory = SubCategory::find($model->subcategoryId);
        $model->subcategoryTitle = $subcategory ? $subcategory->title : null;
        $brand = Brand::find($model->brandId);
        $model->brandTitle = $brand ? $brand->title : null;
        $unit = Unit::where('id', $model->unitId)->first();
        $model->unit = $unit ? $unit->appr : "";
        $model->qty = Stock::when(!$isSuperAdminAll, function ($q) use ($warehouseId) {
                $q->where("warehouseId", request("warehouseId", $warehouseId));
            })
            ->where("productId", $model->id)->sum("quantity");
        $model->productName = $lang == "km" && !empty($model->nameKm) ? $model->nameKm : $model->name;
        $model->description = $lang == "km" && !empty($model->descriptionKm) ? $model->descriptionKm : $model->description;

        $variations = ProductVariation::where("productId", $request->id)->get();
        $variations->each(function ($productVariation) use ($lang, $model, $warehouseId, $isSuperAdminAll) {
            $names = [];
            $color = Color::where("id", $productVariation->colorId)->first();
            if ($color) {
                array_push($names, ($lang == "km" && !empty($color->nameKm) ? $color->nameKm : $color->name));
            }
            $shape = Shape::where("id", $productVariation->shapeId)->first();
            if ($shape) {
                array_push($names, ($lang == "km" && !empty($shape->nameKm) ? $shape->nameKm : $shape->name));
            }
            $size = Size::where("id", $productVariation->sizeId)->first();
            if ($size) {
                array_push($names, ($lang == "km" && !empty($size->nameKm) ? $size->nameKm : $size->name));
            }
            $carat = Carat::where("id", $productVariation->caratId)->first();
            if ($carat) {
                array_push($names, ($lang == "km" && !empty($carat->nameKm) ? $carat->nameKm : $carat->name));
            }
            $productVariation->color = $color ? ($lang == "km" && !empty($color->nameKm) ? $color->nameKm : $color->name) : null;
            $productVariation->shape = $shape ? ($lang == "km" && !empty($shape->nameKm) ? $shape->nameKm : $shape->name) : null;
            $productVariation->size = $size ? ($lang == "km" && !empty($size->nameKm) ? $size->nameKm : $size->name) : null;
            $productVariation->carat = $carat ? ($lang == "km" && !empty($carat->nameKm) ? $carat->nameKm : $carat->name) : null;
            $productVariation->label = implode(", ", $names);
            $productVariation->qty = Stock::when(!$isSuperAdminAll, function ($q) use ($warehouseId) {
                    $q->where("warehouseId", request("warehouseId", $warehouseId));
                })
                ->where("productId", $model->id)
                ->where("variantId", $productVariation->id)
                ->sum("quantity");
        });
        $model->variations = $variations;

        return response()->json([
            'message' => 'Get Product detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }
}
