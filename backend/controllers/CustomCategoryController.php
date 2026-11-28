<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\CustomCategoryService;
use App\Services\Input;
use App\Utils\JsonResponse;
use App\Utils\Request;

/** Extra category tables and their items (Products > Category). */
final class CustomCategoryController
{
    public function storeTable(Request $request): void
    {
        JsonResponse::success(['table' => (new CustomCategoryService())->createTable($request->json())], 201);
    }

    public function updateTable(Request $request): void
    {
        $id = Input::pathId($request->params, 'Category table not found.');
        JsonResponse::success(['table' => (new CustomCategoryService())->updateTable($id, $request->json())]);
    }

    public function deleteTable(Request $request): void
    {
        $id = Input::pathId($request->params, 'Category table not found.');
        JsonResponse::success(['table' => (new CustomCategoryService())->deleteTable($id)]);
    }

    public function storeItem(Request $request): void
    {
        $id = Input::pathId($request->params, 'Category table not found.');
        JsonResponse::success(['item' => (new CustomCategoryService())->createItem($id, $request->json())], 201);
    }

    public function updateItem(Request $request): void
    {
        $id = Input::pathId($request->params, 'Item not found.');
        JsonResponse::success(['item' => (new CustomCategoryService())->updateItem($id, $request->json())]);
    }

    public function deleteItem(Request $request): void
    {
        $id = Input::pathId($request->params, 'Item not found.');
        JsonResponse::success(['item' => (new CustomCategoryService())->deleteItem($id)]);
    }
}
