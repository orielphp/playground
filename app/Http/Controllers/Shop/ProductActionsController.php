<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Resources\Shop\ProductResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Uploads\Upload;

/**
 * The products' own routes: the image upload and the Shop editors' attachments. The bulk route asks the resource's `deleteAny` and
 * resolves the selection through the table the page drew. The visibility toggles and the price and stock adjustments are closures on the resource.
 */
class ProductActionsController extends Controller
{
    public function upload(Request $request): JsonResponse
    {
        $file = ProductResource::imagesField()->validateUpload($request);

        return response()->json(Upload::receive($file, 'images')->toArray());
    }

    /** Attach files for the Shop rich editors. */
    public function attach(Request $request): JsonResponse
    {
        $editor = ProductResource::richEditor('description');

        return response()->json($editor->saveUploadedFileAttachment($editor->validateFileAttachment($request)));
    }
}
