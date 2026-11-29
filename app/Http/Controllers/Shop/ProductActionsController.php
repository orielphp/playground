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
 * The products table's own routes: the row menu's price and stock writes with the read that
 * prefills their modals, the bulk delete and the image upload. Each write asks the resource's `update` (or `delete`) policy hook,
 * and the bulk route resolves the selection through the table the page drew. The visibility toggles are closures on the resource.
 */
class ProductActionsController extends Controller
{
    public function upload(Request $request): JsonResponse
    {
        $file = ProductResource::imagesField()->validateUpload($request);

        return response()->json(Upload::receive($file, 'images')->toArray());
    }

    /** What the Adjust price and Adjust stock modals open with: the row's own values, read under the write's ability. */
    public function adjustments(Product $product): JsonResponse
    {
        ProductResource::authorizeMutation('update', $product);

        return response()->json($product->only(['price', 'old_price', 'qty']));
    }

    public function adjustPrice(Request $request, Product $product): RedirectResponse
    {
        ProductResource::authorizeMutation('update', $product);

        $product->update($request->validate([
            'price' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,6}(\.\d{0,2})?$/'],
            'old_price' => ['nullable', 'numeric', 'min:0', 'regex:/^\d{1,6}(\.\d{0,2})?$/'],
        ]));

        Notification::make()->title('Price adjusted')->success()->send();

        return back();
    }

    public function adjustStock(Request $request, Product $product): RedirectResponse
    {
        ProductResource::authorizeMutation('update', $product);

        // The demo accepts a negative quantity; the column is unsigned.
        $product->update($request->validate(['qty' => ['required', 'integer', 'min:0']]));

        Notification::make()->title('Stock adjusted')->success()->send();

        return back();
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
