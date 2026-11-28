<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\Input;
use App\Services\ProductRateService;
use App\Utils\JsonResponse;
use App\Utils\Request;

final class ProductRateController
{
    /** Every product's rate changes (paginated). */
    public function changes(Request $request): void
    {
        JsonResponse::success((new ProductRateService())->changes($request->user, [
            'q' => $request->query('q'),
            'year' => $request->query('year'),
            'month' => $request->query('month'),
            'status' => $request->query('status'),
            'limit' => $request->query('limit'),
            'offset' => $request->query('offset'),
        ]));
    }

    public function index(Request $request): void
    {
        $id = Input::pathId($request->params, 'Product not found.');
        JsonResponse::success((new ProductRateService())->history($request->user, $id));
    }

    public function preview(Request $request): void
    {
        $id = Input::pathId($request->params, 'Product not found.');
        JsonResponse::success((new ProductRateService())->preview($request->user, $id, $request->query('effectiveFrom')));
    }

    public function store(Request $request): void
    {
        $id = Input::pathId($request->params, 'Product not found.');
        JsonResponse::success((new ProductRateService())->add($request->user, $id, $request->json()), 201);
    }
}
