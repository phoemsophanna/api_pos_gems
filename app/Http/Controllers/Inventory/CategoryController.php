<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Helpers\ActivityLogger;

class CategoryController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $data = Category::orderBy('id', 'desc')->paginate(request('per_page', 10));

        return response()->json($data, 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $dataForm = [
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
        $model = Category::findOrFail($request->id);
        
        return response()->json([
            'message' => 'Get Category detail success.',
            'status' => 'success',
            'model' => $model
        ], 200);
    }

    public function dropdown()
    {
        $roles = Category::where("isActive", true)->get();
        $roles->each(function($query) {
            $query->value = $query->id;
            $query->label = $query->title;
        });
        return response()->json([
            "status" => "success",
            "data" => $roles
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $model = Category::findOrFail($id);
        ActivityLogger::log('delete', 'Category', 'Delete Category: '.$model->title, $model->toArray(), null);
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
                $model = Category::find($id);
                ActivityLogger::log('update', 'Category', 'Update Category: '.$model->title, $model->toArray(), $data);
                $model->update($data);
                return $model;
            } else {
                ActivityLogger::log('create', 'Category', 'Create Category: '.$data['title'], null, $data);
                return Category::create($data);
            }
        } catch (Exception $error) {
            Log::info('Error: ' . $error->getMessage());
            return false;
        }
        return true;
    }
}
