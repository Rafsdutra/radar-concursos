<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Notifications\ManagePushSubscriptions;
use App\Http\Requests\PushSubscriptionRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/** Registro do push (Web Push / VAPID) por dispositivo e envio de teste. */
class PushSubscriptionController extends Controller
{
    public function __construct(private readonly ManagePushSubscriptions $push) {}

    public function store(PushSubscriptionRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $this->push->subscribe($user, $request->endpoint(), $request->publicKey(), $request->authToken(), $request->contentEncoding());

        return response()->json(['ok' => true]);
    }

    public function destroy(PushSubscriptionRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $this->push->unsubscribe($user, $request->endpoint());

        return response()->json(['ok' => true]);
    }

    public function test(#[CurrentUser] User $user): RedirectResponse
    {
        $this->push->sendTest($user);

        return back()->with('success', 'Push de teste enviado.');
    }
}
