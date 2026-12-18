<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\SalesOrder;
use Illuminate\Support\Facades\Storage;

/** Files are stored privately and only served after a permission check. */
class AttachmentController extends Controller
{
    public function show(Attachment $attachment)
    {
        $u = auth()->user();
        $owner = $attachment->attachable;
        $allowed = $u->isSuperuser() || $u->hasRole('operations')
            || ($owner instanceof SalesOrder && ($owner->sales_user_id === $u->id || $owner->project?->pm_user_id === $u->id))
            || ($owner instanceof \App\Models\DeliveryOrder && $u->canDo('delivery.manage'))
            || ($owner instanceof \App\Models\Bast && $owner->project?->pm_user_id === $u->id)
            || ($owner instanceof \App\Models\Invoice && $u->canDo('invoices.manage'));
        abort_unless($allowed, 403);

        return Storage::disk($attachment->disk)->response($attachment->path, $attachment->original_name);
    }
}
