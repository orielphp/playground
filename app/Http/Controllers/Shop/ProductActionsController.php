<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Resources\Shop\ProductResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Uploads\Upload;

/**
 * The products table's own routes: the bulk delete and the image upload. The bulk route asks the resource's `deleteAny` and
 * resolves the selection through the table the page drew. The visibility toggles and the price and stock adjustments are closures on the resource.
 */
class ProductActionsController extends Controller
{
    public function upload(Request $request): JsonResponse
    {
        $file = ProductResource::imagesField()->validateUpload($request);

        return response()->json(Upload::receive($file, 'images')->toArray());
    }
}
