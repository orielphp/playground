<?php

namespace App\Http\Controllers\HR;

use App\Enums\HR\ExpenseStatus;
use App\Http\Controllers\Controller;
use App\Models\HR\Expense;
use App\Resources\HR\ExpenseResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Uploads\Upload;

/**
 * The expenses' own routes: the status actions of a row and of the view page's header, the bulk delete and the receipt upload. Each status action refuses an expense not in the status its button is drawn for, and asks the resource's `update`.
 */
class ExpenseActionsController extends Controller
{
    public function upload(Request $request): JsonResponse
    {
        $file = ExpenseResource::receiptField()->validateUpload($request);

        return response()->json(Upload::receive($file, 'receipt_path')->toArray());
    }

    /** As the demo's before() hook: an expense with no amount is refused with a toast and left a draft. */
    public function submit(Expense $expense): RedirectResponse
    {
        $this->authorizeFrom($expense, ExpenseStatus::Draft);

        if ((float) $expense->total_amount <= 0) {
            Notification::make()->title('Cannot submit an expense with no amount')->danger()->send();

            return back();
        }

        $expense->update(['status' => ExpenseStatus::Submitted, 'submitted_at' => now()]);

        Notification::make()->title("Expense {$expense->expense_number} submitted for approval")->success()->send();

        return back();
    }

    public function approve(Expense $expense): RedirectResponse
    {
        $this->authorizeFrom($expense, ExpenseStatus::Submitted);

        $expense->update(['status' => ExpenseStatus::Approved, 'approved_at' => now()]);

        Notification::make()->title('Expense approved')->success()->send();

        return back();
    }

    public function reject(Request $request, Expense $expense): RedirectResponse
    {
        $this->authorizeFrom($expense, ExpenseStatus::Submitted);

        $data = $request->validate(['rejection_reason' => ['required', 'string', 'max:65535']]);

        $expense->update(['status' => ExpenseStatus::Rejected, 'notes' => $data['rejection_reason']]);

        Notification::make()->title('Expense rejected')->danger()->send();

        return back();
    }

    public function reimburse(Expense $expense): RedirectResponse
    {
        $this->authorizeFrom($expense, ExpenseStatus::Approved);

        $expense->update(['status' => ExpenseStatus::Reimbursed]);

        Notification::make()->title('Expense reimbursed')->success()->send();

        return back();
    }

    /** Drawn on every status, as in the demo: back to a draft with the reason as the notes. */
    public function flag(Request $request, Expense $expense): RedirectResponse
    {
        ExpenseResource::authorizeMutation('update', $expense);

        $data = $request->validate(['flag_reason' => ['required', 'string', 'max:65535']]);

        $expense->update(['status' => ExpenseStatus::Draft, 'notes' => $data['flag_reason']]);

        Notification::make()->title('Expense flagged and returned to draft')->warning()->send();

        return back();
    }

    public function bulkDelete(Request $request): RedirectResponse
    {
        $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
            'records.*' => ['string'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        ExpenseResource::authorizeMutation('deleteAny');

        $count = Expense::query()->whereKey(ExpenseResource::getTable()->selectedKeys($request))->get()->each->delete()->count();

        Notification::make()->title(trans_choice('1 expense deleted|:count expenses deleted', $count, ['count' => $count]))->success()->send();

        return back();
    }

    private function authorizeFrom(Expense $expense, ExpenseStatus $from): void
    {
        ExpenseResource::authorizeMutation('update', $expense);

        abort_unless($expense->status === $from, 409, "The expense is {$expense->status->getLabel()}.");
    }
}
