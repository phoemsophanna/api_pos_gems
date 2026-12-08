<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\SubCategory;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Helpers\ActivityLogger;

class SubCategoryController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $data = SubCategory::orderBy('id', 'desc')->paginate(request('per_page', 10));
        $data->each(function($q) {
            $category = Category::find($q->categoryId);
            $q->category = $category ? $category->title : "";
        });

        return response()->json($data, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $dataForm = [
            "categoryId" => request("categoryId", null),
            "title" => request("title", null),
            "titleKm" => request("titleKm", null),
            "slug" => request("slug", null),
            "image" => request("image", null),
            "ordering" => request("ordering", 0),
            "isActive" => request("isActive", true)
        ];

        $result = $this->_onSave($request->id, $dataForm);

        if (!$result) {
            return response()->json([
                'message' => 'Save record is failed.',
                'status' => 'failed'
            ], 200);
        }

        return response()->json([
            'message' => 'Save record is successfully.',
            'status' => 'success',
            'result' => $result
        ], 200);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request)
    {
        $model = SubCategory::findOrFail($request->id);
        $category = Category::find($model->categoryId);

        if ($category) {
            $category->label = $category->title;
            $category->value = $category->id;
        }

        $model->category = $category;
        
        return response()->json([
            'message' => 'Get SubCategory detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }
    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $model = SubCategory::findOrFail($id);
        ActivityLogger::log('delete', 'SubCategory', 'Delete SubCategory: '.$model->title, $model->toArray(), null);
        $model->delete();

        return response()->json([
            'message' => 'Delete successfully.',
            'status' => 'success'
        ], 200);
    }

    private function _onSave($id, $data)
    {
        try {
            if ($id) {
                $model = SubCategory::find($id);
                ActivityLogger::log('update', 'SubCategory', 'Update SubCategory: '.$model->title, $model->toArray(), $data);
                $model->update($data);
                return $model;
            } else {
                ActivityLogger::log('create', 'SubCategory', 'Create SubCategory: '.$data['title'], null, $data);
                return SubCategory::create($data);
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
        return true;
    }
}
