<?php
declare(strict_types=1);

namespace KycIran\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use KycIran\Services\Kyc;
use KycIran\Services\OtpService;
use KycIran\Support\KycException;

final class KycController extends Controller
{
    public function __construct(private Kyc $kyc, private OtpService $otp)
    {
    }

    public function status(Request $request): JsonResponse
    {
        return response()->json($this->kyc->status((int) $request->user()->getAuthIdentifier()));
    }

    public function sendOtp(Request $request): JsonResponse
    {
        $request->validate(['mobile' => 'required|string|max:20']);
        try {
            $ttl = $this->otp->send((int) $request->user()->getAuthIdentifier(), (string) $request->input('mobile'));
        } catch (KycException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getCode() ?: 422);
        }
        return response()->json(['sent' => true, 'expires_in' => $ttl]);
    }

    public function submit(Request $request, string $step): JsonResponse
    {
        try {
            $row = $this->kyc->submit((int) $request->user()->getAuthIdentifier(), $step, $request->except(['file']), $request->file('file'));
        } catch (KycException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getCode() ?: 422);
        }
        return response()->json(['step' => $step, 'status' => $row->status] + $this->kyc->status((int) $request->user()->getAuthIdentifier()), 201);
    }
}
