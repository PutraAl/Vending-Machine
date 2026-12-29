<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\NotificationFeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationFeedService $notificationFeedService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $feed = $this->notificationFeedService->buildForUser($request->user());

        return response()->json([
            'success' => true,
            'data' => $feed,
        ]);
    }
}
