<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop\Product;
use App\Resources\Shop\ProductResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;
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

    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate(self::SELECTION);

        ProductResource::authorizeMutation('deleteAny');

        $count = 0;

        Product::query()->whereKey(ProductResource::getTable()->selectedKeys($request))->each(function (Product $product) use (&$count): void {
            $count += (int) $product->delete();
        });

        Notification::make()->title(trans_choice('1 product deleted|:count products deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }

    private const array SELECTION = [
        'mode' => ['required', 'in:explicit,all'],
        'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
        'records.*' => ['string'],
        'deselected' => ['array'],
        'deselected.*' => ['string'],
    ];
}
