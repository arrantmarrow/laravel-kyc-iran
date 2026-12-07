<?php
declare(strict_types=1);

namespace KycIran\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\StreamedResponse;
use KycIran\Models\KycAudit;
use KycIran\Models\KycFile;
use KycIran\Models\KycStep;
use KycIran\Services\Audit;
use KycIran\Services\FileVault;
use KycIran\Services\Kyc;

final class AdminController extends Controller
{
    public function __construct(private Kyc $kyc, private FileVault $vault, private Audit $audit)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $q = KycStep::query()->orderBy('id', 'desc');
        $request->filled('status') ? $q->where('status', $request->query('status')) : $q->where('status', KycStep::NEEDS_REVIEW);
        $request->filled('step') && $q->where('step', $request->query('step'));
        $request->filled('user_id') && $q->where('user_id', (int) $request->query('user_id'));
        return response()->json($q->paginate(25)->through(fn (KycStep $s) => [
            'id' => $s->id, 'user_id' => $s->user_id, 'step' => $s->step, 'status' => $s->status,
            'submitted_at' => $s->updated_at,
        ]));
    }

    /** Everything about one user: decrypted data (card masked), files, level. Opening it is logged. */
    public function show(Request $request, int $user): JsonResponse
    {
        $this->audit->record('view_user', $user, null, (int) $request->user()->getAuthIdentifier());
        $steps = KycStep::where('user_id', $user)->get()->map(function (KycStep $s) {
            $d = is_array($s->data) ? $s->data : [];
            isset($d['card_number']) && $d['card_number'] = \KycIran\Support\Validators::maskCard($d['card_number']);
            return ['id' => $s->id, 'step' => $s->step, 'status' => $s->status, 'reject_reason' => $s->reject_reason, 'data' => $d];
        });
        return response()->json([
            'user_id' => $user, 'level' => $this->kyc->level($user), 'steps' => $steps,
            'files' => KycFile::where('user_id', $user)->get(['id', 'step', 'mime', 'size', 'created_at']),
        ]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $step = KycStep::findOrFail($id);
        $this->kyc->approve($step, (int) $request->user()->getAuthIdentifier());
        return response()->json(['id' => $id, 'status' => $step->status, 'level' => $this->kyc->level($step->user_id)]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $request->validate(['reason' => 'required|string|max:500']);
        $step = KycStep::findOrFail($id);
        $this->kyc->reject($step, (string) $request->input('reason'), (int) $request->user()->getAuthIdentifier());
        return response()->json(['id' => $id, 'status' => $step->status, 'level' => $this->kyc->level($step->user_id)]);
    }

    public function file(Request $request, int $id): StreamedResponse
    {
        $file = KycFile::findOrFail($id);
        $this->audit->record('view_file', $file->user_id, $file->step, (int) $request->user()->getAuthIdentifier(), ['file_id' => $id]);
        $bytes = $this->vault->read($file);
        return response()->streamDownload(fn () => print($bytes), 'kyc-' . $id, [
            'Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ], 'inline');
    }

    public function destroy(Request $request, int $user): JsonResponse
    {
        $this->kyc->deleteUserData($user, (int) $request->user()->getAuthIdentifier());
        return response()->json(['deleted' => true]);
    }

    public function audit(Request $request): JsonResponse
    {
        $q = KycAudit::query()->orderBy('id', 'desc');
        $request->filled('user_id') && $q->where('user_id', (int) $request->query('user_id'));
        return response()->json($q->paginate(50));
    }
}
