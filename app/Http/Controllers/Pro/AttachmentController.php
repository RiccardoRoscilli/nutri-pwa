<?php

namespace App\Http\Controllers\Pro;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    /** Apre un allegato dallo storage privato: solo chi gestisce il paziente, mai in cache, sempre a registro. */
    public function show(Attachment $attachment)
    {
        Gate::authorize('manage-patient', $attachment->patient);
        abort_unless(Storage::disk('local')->exists($attachment->private_path), 404);
        Audit::log('attachment.downloaded', $attachment);

        return Storage::disk('local')->response($attachment->private_path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }
}
